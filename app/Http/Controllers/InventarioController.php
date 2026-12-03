<?php

namespace App\Http\Controllers;

use App\Models\Actividad;
use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\LoteInventario;
use App\Models\MovimientoEnvase;
use App\Models\Producto;
use App\Models\ReservaStockPedido;
use App\Services\EnvaseService;
use App\Services\InventarioAlertasService;
use App\Services\LoteInventarioService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventarioController extends Controller
{
    public function __construct(
        private readonly LoteInventarioService $lotes,
        private readonly EnvaseService $envases,
        private readonly InventarioAlertasService $alertasService,
    ) {}

    /**
     * Muestra la pantalla unificada de inventarios (Racks e Insumos).
     */
    public function index(Request $request)
    {
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'categoria' => ['nullable', 'integer', 'exists:categorias,id'],
            'nivel' => ['nullable', 'in:critico,disponible'],
        ]);

        $productos = Producto::query()
            ->with(['categoria:id,nombre', 'tipoEnvase:id,nombre,capacidad_litros'])
            ->when($filtros['buscar'] ?? null, fn ($query, $buscar) => $query->where('nombreProducto', 'like', "%{$buscar}%"))
            ->when($filtros['categoria'] ?? null, fn ($query, $categoria) => $query->where('categoria_id', $categoria))
            ->when(($filtros['nivel'] ?? null) === 'critico', fn ($query) => $query->whereColumn('stock', '<=', 'stock_minimo'))
            ->when(($filtros['nivel'] ?? null) === 'disponible', fn ($query) => $query->whereColumn('stock', '>', 'stock_minimo'))
            ->orderByRaw('CASE WHEN stock <= stock_minimo THEN 0 ELSE 1 END')
            ->orderBy('nombreProducto')
            ->paginate(25)
            ->withQueryString();

        $categorias = Categoria::query()->where('estado', true)->orderBy('nombre')->get(['id', 'nombre']);
        $resumen = [
            'productos' => Producto::count(),
            'unidades' => (int) Producto::sum('stock'),
            'criticos' => Producto::whereColumn('stock', '<=', 'stock_minimo')->count(),
        ];
        $alertas = [
            'productos_sin_costo' => Producto::query()->where('estado', true)->where('costo_promedio', '<=', 0)->orderBy('nombreProducto')->limit(3)->get(),
            'lotes_vencidos' => LoteInventario::query()->where('saldo_actual', '>', 0)->whereDate('fecha_vencimiento', '<', today())->limit(3)->get(),
            'lotes_por_vencer' => LoteInventario::query()
                ->where('saldo_actual', '>', 0)
                ->where('estado', 'DISPONIBLE')
                ->whereNotNull('fecha_vencimiento')
                ->whereDate('fecha_vencimiento', '>=', today())
                ->whereDate('fecha_vencimiento', '<=', today()->addDays((int) config('inventario.dias_alerta_vencimiento', 7)))
                ->orderBy('fecha_vencimiento')
                ->limit(3)
                ->get(),
            'reservas_activas' => ReservaStockPedido::query()->where('estado', ReservaStockPedido::RESERVADA)->count(),
        ];

        return view('inventarios.index', compact('productos', 'categorias', 'resumen', 'filtros', 'alertas'));
    }

    /**
     * Notificable JSON de alertas para el frontend de inventarios (Bloque C).
     */
    public function alertas()
    {
        return response()->json($this->alertasService->notificables());
    }

    /**
     * Registra el ingreso de compras/stock de insumos.
     */
    public function guardarIngresoInsumo(Request $request)
    {
        return redirect()->route('compras.create')->with(
            'error',
            'El ingreso manual fue deshabilitado. Toda recepción de materias primas debe registrarse como compra.',
        );
    }

    public function ingresarLote(Request $request)
    {
        return $this->guardarIngresoInsumo($request);
    }

    public function devolverEnvases(Request $request)
    {
        $data = $request->validate([
            'cliente_id' => ['required', 'exists:clientes,id'],
            'cantidad' => ['required', 'integer', 'min:1'],
            'tipo_envase_id' => ['nullable', 'exists:tipos_envase,id'],
            'observacion' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($data): void {
            $cliente = Cliente::query()->lockForUpdate()->findOrFail($data['cliente_id']);
            $tipoEnvaseId = (int) ($data['tipo_envase_id'] ?? $this->envases->tipoPredeterminado()->id);
            if ($this->envases->generaCustodia($tipoEnvaseId)) {
                $this->envases->ajustarCustodiaCliente($cliente, $tipoEnvaseId, -$data['cantidad']);
                if ((int) $cliente->fresh()->envases_en_poder < 0) {
                    throw new \RuntimeException('La devolución supera los envases registrados en poder del cliente.');
                }
            }
            $planta = $this->envases->inventarioPlanta($tipoEnvaseId);
            $this->lotes->registrarIngresoConLote(
                $planta,
                (float) $data['cantidad'],
                'Devolución de envases vacíos de cliente',
                'RETORNO-'.$cliente->id.'-'.now()->format('YmdHisv'),
                (int) auth()->id(),
                (float) $planta->precio_unitario,
                'ENTREGA',
                'DEVOLUCION_ENVASE',
                $cliente->id,
            );
            MovimientoEnvase::create([
                'tipo_envase_id' => $tipoEnvaseId,
                'cliente_id' => $cliente->id, 'user_id' => auth()->id(), 'tipo_movimiento' => 'DEVOLUCION_VACIO',
                'cantidad' => $data['cantidad'], 'origen' => 'CLIENTE', 'destino' => 'PLANTA',
                'observacion' => $data['observacion'] ?? 'Devolución registrada en planta',
            ]);
            Actividad::registrar('envases', 'Envases devueltos', "{$cliente->nombre}: {$data['cantidad']} unidad(es)");
        });

        return back()->with('success', 'Devolución registrada con trazabilidad completa.');
    }
}
