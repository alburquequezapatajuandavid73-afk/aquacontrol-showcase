<?php

namespace App\Http\Controllers;

use App\Models\Actividad;
use App\Models\Inventario;
use App\Models\Merma;
use App\Models\MovimientoEnvase;
use App\Models\Produccion;
use App\Models\Producto;
use App\Services\EnvaseService;
use App\Services\LoteInventarioService;
use App\Services\ProductoLoteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MermaController extends Controller
{
    public function __construct(
        private readonly LoteInventarioService $lotes,
        private readonly EnvaseService $envases,
        private readonly ProductoLoteService $productoLotes,
    ) {}

    /**
     * Muestra el listado de mermas, el formulario y los filtros automáticos.
     */
    public function index(Request $request)
    {
        // 1. Obtenemos los insumos para poblar el select del formulario.
        // Incluimos los fondos CONTROL_ENVASE: una rotura física se registra
        // como merma del envase en planta.
        $insumos = Inventario::query()->where('activo', true)->where('controla_stock', true)
            ->orderByRaw("CASE WHEN naturaleza = 'CONTROL_ENVASE' THEN 1 ELSE 0 END")
            ->orderBy('nombre_insumo')->get();
        $productos = Producto::query()->where('estado', true)->orderBy('nombreProducto')->get();

        // 2. Iniciamos la consulta de mermas con sus relaciones
        $query = Merma::with(['user', 'inventario', 'producto', 'pedido', 'incidenciaReparto'])->latest();

        // 3. Filtro automático por Categoría (si el usuario selecciona uno)
        if ($request->filled('categoria')) {
            $query->where('categoria', $request->categoria);
        }

        // 4. Filtro automático por Insumo (si el usuario selecciona un insumo específico)
        if ($request->filled('inventario_id')) {
            $query->where('inventario_id', $request->inventario_id);
        }

        // 5. Paginamos los resultados (mantenemos los filtros en los enlaces de paginación)
        $mermas = $query->paginate(10)->withQueryString();

        return view('produccion.mermas', compact('insumos', 'productos', 'mermas'));
    }

    /**
     * Almacena una nueva merma y descuenta el stock automáticamente.
     */
    public function store(Request $request)
    {
        $request->merge(['tipo_elemento' => $request->input('tipo_elemento', 'INSUMO')]);
        $request->validate([
            'tipo_elemento' => 'required|in:INSUMO,PRODUCTO',
            'inventario_id' => 'nullable|required_if:tipo_elemento,INSUMO|exists:inventarios,id',
            'producto_id' => 'nullable|required_if:tipo_elemento,PRODUCTO|exists:productos,id',
            'cantidad' => 'required|numeric|gt:0',
            'categoria' => 'required|in:insumo,proceso,calidad',
            'motivo' => 'required|string|max:255',
            'etapa_proceso' => 'nullable|string|max:255',
            'observaciones' => 'nullable|string',
            'produccion_id' => 'nullable|exists:producciones,id',
            'afecta_envase' => 'nullable|boolean',
        ]);

        try {
            DB::transaction(function () use ($request) {
                $insumo = null;
                $producto = null;
                $loteProductoId = null;
                $consumioFondoFisico = false;
                if ($request->tipo_elemento === 'INSUMO') {
                    $insumo = Inventario::query()->lockForUpdate()->findOrFail($request->inventario_id);
                    $resultado = $this->lotes->consumir($insumo, (float) $request->cantidad, "Merma: {$request->motivo}", $request->produccion_id ? Produccion::findOrFail($request->produccion_id) : null, (int) auth()->id(), 'MERMA');
                    $costoTotal = (float) $resultado['costo_total'];
                    // El fondo CONTROL_ENVASE es la única dimensión física del
                    // envase: el consumo anterior ya descontó el saldo real.
                    $consumioFondoFisico = $insumo->naturaleza === 'CONTROL_ENVASE';
                } else {
                    $producto = Producto::query()->with('tipoEnvase')->lockForUpdate()->findOrFail($request->producto_id);
                    if (floor((float) $request->cantidad) !== (float) $request->cantidad) {
                        throw ValidationException::withMessages(['cantidad' => 'Los productos terminados se registran en unidades completas.']);
                    }
                    $resultado = $this->productoLotes->consumir(
                        $producto,
                        (float) $request->cantidad,
                        "Merma: {$request->motivo}",
                        (int) auth()->id(),
                        'MERMA_PRODUCTO',
                        (int) $producto->id,
                        'MERMA',
                    );
                    $costoTotal = (float) $resultado['costo_total'];
                    $loteProductoId = $resultado['lote_producto_id'];
                }
                $costoUnitario = (float) $request->cantidad > 0
                    ? $costoTotal / (float) $request->cantidad
                    : 0;
                $merma = Merma::create([
                    'user_id' => Auth::id(),
                    'inventario_id' => $request->inventario_id,
                    'producto_id' => $request->producto_id,
                    'cantidad' => $request->cantidad,
                    'categoria' => $request->categoria,
                    'motivo' => $request->motivo,
                    'etapa_proceso' => $request->etapa_proceso,
                    'observaciones' => $request->observaciones,
                    'produccion_id' => $request->produccion_id,
                    'lote_codigo' => $request->produccion_id ? Produccion::find($request->produccion_id)?->lote_codigo : null,
                    'lote_producto_id' => $loteProductoId,
                    'costo_unitario' => $costoUnitario,
                    'costo_total' => $costoTotal,
                ]);

                $tipoEnvaseId = match (true) {
                    $insumo?->naturaleza === 'CONTROL_ENVASE' => $this->envases->tipoIdDeInsumo($insumo),
                    $insumo?->naturaleza === 'ENVASE_NUEVO' => $this->envases->tipoIdDeInsumo($insumo),
                    $producto !== null && $request->boolean('afecta_envase') => $producto->tipo_envase_id,
                    default => null,
                };
                if ($tipoEnvaseId) {
                    // ENVASE_NUEVO y producto terminado con envase inutilizable
                    // descuentan además el fondo físico. CONTROL_ENVASE ya se
                    // descontó arriba, así que no se consume dos veces.
                    if (! $consumioFondoFisico) {
                        $planta = $this->envases->inventarioPlanta((int) $tipoEnvaseId);
                        $this->lotes->consumir($planta, (float) $request->cantidad, "Baja física de envase: {$request->motivo}", null, (int) auth()->id(), 'MERMA_ENVASE');
                    }
                    MovimientoEnvase::create([
                        'tipo_envase_id' => $tipoEnvaseId,
                        'user_id' => auth()->id(), 'tipo_movimiento' => 'BAJA_FISICA',
                        'cantidad' => (int) $request->cantidad, 'origen' => 'PLANTA', 'destino' => 'BAJA',
                        'observacion' => "{$request->motivo}. ".($request->observaciones ?? ''),
                    ]);
                }

                // 🚀 3. REGISTRO DE ACTIVIDAD (Dentro de la transacción)
                Actividad::registrar(
                    'stock', // O 'mermas', según los tipos que maneje tu tabla/modelo de actividades
                    'Merma registrada',
                    "Se registró una merma de {$request->cantidad} en '".($insumo?->nombre_insumo ?? $producto?->nombreProducto)."' por: {$request->motivo}"
                );
            });

            return redirect()->route('produccion.mermas')->with('success', 'Merma registrada y stock descontado correctamente.');

        } catch (\Exception $e) {
            return redirect()->back()->withInput()->withErrors(['error' => $e->getMessage()]);
        }
    }
}
