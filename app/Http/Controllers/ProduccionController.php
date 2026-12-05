<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\RegistrarSaldoInicialEnvasesRequest;
use App\Models\Actividad;
use App\Models\Categoria;
use App\Models\CategoriaInsumo;
use App\Models\Cliente;
use App\Models\DetalleProduccion;
use App\Models\Inventario;
use App\Models\LoteInventario;
use App\Models\LoteProducto;
use App\Models\Merma;
use App\Models\Produccion;
use App\Models\Producto;
use App\Models\TipoEnvase;
use App\Services\EnvaseService;
use App\Services\InventarioService;
use App\Services\LoteInventarioService;
use App\Services\SaldoInicialEnvaseService;
use App\Support\ReglaEmpresa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

final class ProduccionController extends Controller
{
    public function __construct(
        private readonly InventarioService $inventarioService,
        private readonly LoteInventarioService $loteInventarioService,
        private readonly SaldoInicialEnvaseService $saldoInicialEnvases,
        private readonly EnvaseService $envases,
    ) {}

    public function configurarStockInicial(RegistrarSaldoInicialEnvasesRequest $request)
    {
        $data = $request->validated();
        $this->saldoInicialEnvases->registrar([
            'tipo_envase_id' => (int) $data['tipo_envase_id'],
            'cantidad' => (int) $data['cantidad'],
            'costo_unitario' => isset($data['costo_unitario']) ? (float) $data['costo_unitario'] : null,
            'fecha_inventario' => (string) $data['fecha_inventario'],
            'justificacion' => (string) $data['justificacion'],
        ], (int) $request->user()->getKey());

        return back()->with('success', 'Saldo de apertura registrado por presentación, con lote y asiento inmutable en Kardex.');
    }

    public function materiaPrimaIndex(Request $request)
    {
        $filtros = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'categoria' => ['nullable', 'integer', 'exists:categorias_insumo,id'],
            'naturaleza' => ['nullable', 'in:MATERIA_PRIMA,EMPAQUE,ENVASE_NUEVO,LIMPIEZA,EPP,MANTENIMIENTO,ADMINISTRATIVO'],
            'estado_stock' => ['nullable', 'in:critico,disponible'],
        ]);
        $productos = Producto::with('insumos')->orderBy('id')->get();
        $insumos = Inventario::query()
            ->where('naturaleza', '!=', 'CONTROL_ENVASE')
            ->where('activo', true)
            ->when(filled($filtros['search'] ?? null), function ($query) use ($filtros): void {
                $termino = trim((string) $filtros['search']);
                $query->where(fn ($filtro) => $filtro
                    ->where('nombre_insumo', 'like', "%{$termino}%")
                    ->orWhere('slug', 'like', "%{$termino}%"));
            })
            ->when($filtros['categoria'] ?? null, fn ($query, $categoria) => $query->where('categoria_insumo_id', $categoria))
            ->when($filtros['naturaleza'] ?? null, fn ($query, $naturaleza) => $query->where('naturaleza', $naturaleza))
            ->when(($filtros['estado_stock'] ?? null) === 'critico', fn ($query) => $query->whereColumn('stock_actual', '<=', 'stock_minimo_alerta'))
            ->when(($filtros['estado_stock'] ?? null) === 'disponible', fn ($query) => $query->whereColumn('stock_actual', '>', 'stock_minimo_alerta'))
            ->with(['categoria', 'tipoEnvase'])
            ->with(['proveedores:id,razon_social', 'siguienteLote'])
            ->withCount([
                'productos',
                'lotes as lotes_disponibles_count' => fn ($query) => $query
                    ->where('saldo_actual', '>', 0)
                    ->where('estado', 'DISPONIBLE')
                    ->where(fn ($filtro) => $filtro->whereNull('fecha_vencimiento')->orWhereDate('fecha_vencimiento', '>=', today())),
                'lotes as lotes_vencidos_count' => fn ($query) => $query->where('saldo_actual', '>', 0)->whereDate('fecha_vencimiento', '<', today()),
            ])
            ->withSum([
                'lotes as saldo_vencido' => fn ($query) => $query->where('saldo_actual', '>', 0)->whereDate('fecha_vencimiento', '<', today()),
            ], 'saldo_actual')
            ->orderBy('id')
            ->get();

        $alertasStock = $insumos->filter(
            fn (Inventario $insumo): bool => (float) $insumo->stock_actual <= (float) $insumo->stock_minimo_alerta,
        )->count();
        // Fase 0 vencimientos: insumos con saldo vencido que ya no puede consumirse.
        $insumosConLotesVencidos = $insumos
            ->filter(fn (Inventario $insumo): bool => (int) ($insumo->lotes_vencidos_count ?? 0) > 0)
            ->values();
        $totalEnvasesClientes = Cliente::sum('envases_en_poder') ?? 0;
        // Este fondo representa todos los envases físicamente dentro de la planta,
        // sin distinguir vacíos/llenos. Producción no cambia la custodia; una venta
        // con "Envases Nuevos" en su receta sí la transfiere al cliente.
        $totalEnvasesPlanta = $this->envases->totalPlanta();
        $categoriasInsumo = CategoriaInsumo::query()->where('activo', true)->orderBy('nombre')->get();
        $categoriasGestion = CategoriaInsumo::query()->withCount('insumos')->orderByDesc('activo')->orderBy('nombre')->get();
        $tiposEnvase = TipoEnvase::query()
            ->where('activo', true)
            ->withCount(['insumos', 'productos', 'movimientos', 'saldosClientes'])
            ->orderBy('capacidad_litros')
            ->get();
        $aperturasEnvase = $this->saldoInicialEnvases->opciones();

        return view('produccion.materiaprima', compact(
            'productos',
            'insumos',
            'totalEnvasesClientes',
            'alertasStock',
            'totalEnvasesPlanta',
            'filtros',
            'categoriasInsumo',
            'categoriasGestion',
            'tiposEnvase',
            'aperturasEnvase',
            'insumosConLotesVencidos',
        ));
    }

    public function lotes(Request $request, int $inventario): View
    {
        $filtros = $request->validate(['estado' => ['nullable', 'in:DISPONIBLE,AGOTADO,VENCIDO,ANULADO']]);
        $insumo = Inventario::query()->withCount('productos')->findOrFail($inventario);
        $lotes = LoteInventario::query()
            ->where('inventario_id', $insumo->id)
            ->with(['detalleCompra.compra.proveedor', 'detalleCompra.compra.recibidoPor'])
            ->withCount('consumos')
            ->when($filtros['estado'] ?? null, function ($query, string $estado) {
                if ($estado === 'VENCIDO') {
                    return $query->where('saldo_actual', '>', 0)->whereDate('fecha_vencimiento', '<', today());
                }

                return $query->where('estado', $estado);
            })
            ->orderByRaw('CASE WHEN fecha_vencimiento IS NULL THEN 1 ELSE 0 END')
            ->orderBy('fecha_vencimiento')
            ->orderByDesc('fecha_ingreso')
            ->paginate(25)
            ->withQueryString();

        return view('produccion.lotes', [
            'insumo' => $insumo,
            'lotes' => $lotes,
            'estado' => $filtros['estado'] ?? null,
            'saldoLotes' => (float) LoteInventario::where('inventario_id', $insumo->id)->where('saldo_actual', '>', 0)->sum('saldo_actual'),
            'vencidos' => $insumo->naturaleza === 'CONTROL_ENVASE'
                ? 0
                : LoteInventario::where('inventario_id', $insumo->id)->where('saldo_actual', '>', 0)->whereDate('fecha_vencimiento', '<', today())->count(),
        ]);
    }

    /**
     * Baja manual de un lote vencido: descuenta stock, registra merma y Kardex.
     */
    public function darDeBajaLote(Request $request, int $inventario, int $lote)
    {
        $data = $request->validate(['motivo' => ['nullable', 'string', 'max:255']]);

        $insumo = Inventario::query()->findOrFail($inventario);
        $loteModel = LoteInventario::query()
            ->where('inventario_id', $insumo->id)
            ->findOrFail($lote);

        try {
            $resultado = $this->loteInventarioService->darDeBajaVencido(
                $loteModel,
                (int) $request->user()->getKey(),
                $data['motivo'] ?? null,
            );
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with(
            'success',
            "Lote {$loteModel->codigo_lote}: {$resultado['cantidad']} {$insumo->unidad_medida} dados de baja. Stock y Kardex actualizados.",
        );
    }

    public function index()
    {
        return view('produccion.index', [
            'categorias' => Categoria::with('productos.insumos')->orderBy('id')->get(),
            'insumos' => Inventario::orderBy('id')->get(),
        ]);
    }

    public function abastecer(Request $request)
    {
        $data = $request->validate([
            'productos' => ['required', 'array'],
            'productos.*.producto_id' => ['nullable', 'exists:productos,id'],
            'productos.*.cantidad' => ['nullable', 'integer', 'min:0'],
            'productos.*.insumos_reutilizados' => ['nullable', 'array'],
            'productos.*.insumos_reutilizados.*' => ['nullable', 'numeric', 'min:0'],
            'productos.*.mermas' => ['nullable', 'array'],
            'productos.*.mermas.*.inventario_id' => ['required_with:productos.*.mermas.*.cantidad', 'exists:inventarios,id'],
            'productos.*.mermas.*.cantidad' => ['nullable', 'numeric', 'min:0'],
            'productos.*.mermas.*.motivo' => ['nullable', 'string', 'max:255'],
            'observaciones' => ['nullable', 'string', 'max:500'],
            'ph_medido' => ['nullable', 'numeric', 'between:0,14'], 'ppm_tds' => ['nullable', 'numeric', 'min:0'],
            'turbidez_ntu' => ['nullable', 'numeric', 'min:0'], 'operador_id' => ['nullable', 'exists:users,id'],
        ]);
        $lote = 'LOTE-'.now()->format('YmdHis').'-'.strtoupper(Str::random(4));

        try {
            $ordenes = DB::transaction(function () use ($data, $lote): int {
                $procesadas = 0;
                foreach ($data['productos'] as $clave => $entrada) {
                    $cantidad = (int) ($entrada['cantidad'] ?? 0);
                    if ($cantidad < 1) {
                        continue;
                    }
                    $producto = Producto::query()
                        ->with('insumos')
                        ->lockForUpdate()
                        ->findOrFail((int) ($entrada['producto_id'] ?? $clave));
                    $reutilizados = $entrada['insumos_reutilizados'] ?? [];
                    $mermas = collect($entrada['mermas'] ?? [])->filter(fn ($m) => (float) ($m['cantidad'] ?? 0) > 0)->keyBy('inventario_id');

                    $produccion = Produccion::create([
                        'lote_codigo' => $lote, 'producto_id' => $producto->id,
                        'cantidad_programada' => $cantidad, 'cantidad_producida' => $cantidad, 'estado' => 'completado',
                        'observaciones' => $data['observaciones'] ?? 'Producción registrada desde terminal.',
                        'user_id' => Auth::id(), 'operador_id' => $data['operador_id'] ?? Auth::id(),
                        'ph_medido' => $data['ph_medido'] ?? null, 'ppm_tds' => $data['ppm_tds'] ?? null,
                        'turbidez_ntu' => $data['turbidez_ntu'] ?? null,
                    ]);
                    $costoProduccion = 0.0;
                    $costoMerma = 0.0;
                    foreach ($producto->insumos as $insumo) {
                        $requerida = (float) $insumo->pivot->cantidad_consumida * $cantidad;
                        $retornada = $insumo->es_reutilizable ? min($requerida, (float) ($reutilizados[$insumo->id] ?? 0)) : 0;
                        $consumida = max(0, $requerida - $retornada);
                        $costo = (float) $insumo->precio_unitario;
                        $costoConsumo = 0.0;
                        if ($consumida > 0) {
                            $consumo = $this->loteInventarioService->consumir(
                                $insumo,
                                $consumida,
                                "Consumo producción {$producto->nombreProducto}",
                                $produccion,
                                (int) Auth::id(),
                            );
                            $costoConsumo = $consumo['costo_total'];
                            $costo = $consumida > 0 ? $costoConsumo / $consumida : $costo;
                        }
                        DetalleProduccion::create([
                            'produccion_id' => $produccion->id, 'inventario_id' => $insumo->id,
                            'cantidad_requerida' => $requerida, 'cantidad_consumida' => $consumida,
                            'costo_unitario' => $costo, 'costo_total' => round($costoConsumo, 2),
                        ]);
                        $costoProduccion += $costoConsumo;

                        $mermaEntrada = $mermas->get($insumo->id);
                        if ($mermaEntrada) {
                            $cantidadMerma = (float) $mermaEntrada['cantidad'];
                            $consumoMerma = $this->loteInventarioService->consumir(
                                $insumo,
                                $cantidadMerma,
                                'Merma de producción: '.($mermaEntrada['motivo'] ?? 'Pérdida de proceso'),
                                $produccion,
                                (int) Auth::id(),
                                'MERMA',
                            );
                            $costoMermaLinea = $consumoMerma['costo_total'];
                            $costoMermaUnitario = $cantidadMerma > 0 ? $costoMermaLinea / $cantidadMerma : $costo;
                            Merma::create([
                                'user_id' => Auth::id(), 'inventario_id' => $insumo->id, 'produccion_id' => $produccion->id,
                                'lote_codigo' => $lote, 'cantidad' => $cantidadMerma, 'categoria' => $mermaEntrada['categoria'] ?? 'proceso',
                                'motivo' => $mermaEntrada['motivo'] ?? 'Merma durante producción',
                                'etapa_proceso' => $mermaEntrada['etapa_proceso'] ?? null, 'observaciones' => $mermaEntrada['observaciones'] ?? null,
                                'costo_unitario' => $costoMermaUnitario, 'costo_total' => round($costoMermaLinea, 2),
                            ]);
                            $costoMerma += $costoMermaLinea;
                        }
                    }
                    $costoTotal = $costoProduccion + $costoMerma;
                    $produccion->update(['costo_merma' => round($costoMerma, 2), 'costo_total' => round($costoTotal, 2)]);

                    // Fase D-lite: la vida útil se configura en el producto. Si
                    // está definida, cada lote nace con su fecha de vencimiento
                    // calculada desde el día de producción; si no, queda NULL.
                    $fechaProduccion = today();
                    $vidaUtilDias = (int) ($producto->vida_util_dias ?? 0);
                    $fechaVencimiento = $vidaUtilDias > 0
                        ? $fechaProduccion->copy()->addDays($vidaUtilDias)
                        : null;

                    $costoUnitarioLote = $cantidad > 0 ? round($costoTotal / $cantidad, 4) : 0.0;
                    $loteProducto = LoteProducto::create([
                        'producto_id' => $producto->id,
                        'produccion_id' => $produccion->id,
                        'codigo_lote' => "{$lote}-P{$producto->id}-{$produccion->id}",
                        'origen' => LoteProducto::ORIGEN_PRODUCCION,
                        'fecha_produccion' => $fechaProduccion,
                        'fecha_vencimiento' => $fechaVencimiento,
                        'cantidad_inicial' => $cantidad,
                        'saldo_actual' => $cantidad,
                        'costo_unitario' => $costoUnitarioLote,
                        'estado' => LoteProducto::ESTADO_DISPONIBLE,
                    ]);
                    $produccion->update(['lote_producto_id' => $loteProducto->id]);

                    $this->inventarioService->registrarIngreso(
                        $producto,
                        $cantidad,
                        'Producción / Abastecimiento de Racks',
                        $loteProducto->codigo_lote,
                        $costoUnitarioLote,
                        Auth::id(),
                        'ENTREGA',
                        'PRODUCCION',
                        $produccion->id,
                        $loteProducto->id,
                    );
                    $procesadas++;
                }
                if ($procesadas === 0) {
                    throw new RuntimeException('Ingrese al menos una cantidad de producción mayor a cero.');
                }
                Actividad::registrar('produccion', 'Producción completada', "Lote {$lote}: {$procesadas} orden(es)");

                return $procesadas;
            });

            return back()->with('success', "Producción completada: {$ordenes} orden(es), con consumos y mermas auditados.");
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        }
    }

    /** Compatibilidad segura: este endpoint legado ya no modifica inventario. */
    public function comprarLote(Request $request)
    {
        return redirect()->route('compras.create')->with(
            'error',
            'El ingreso directo fue deshabilitado. Registra proveedor, comprobante y lotes desde Compras.',
        );
    }

    public function storeInsumo(Request $request)
    {
        $data = $request->validate([
            'nombre_insumo' => ['required', 'string', 'max:255'], 'unidad_medida' => ['required', 'in:UND,KG,G,MG,LTS,ML,GAL'],
            'stock_minimo_alerta' => ['required', 'numeric', 'min:0'], 'stock_actual' => ['required', 'numeric', 'min:0'],
            'es_reutilizable' => ['required', 'boolean'],
            'categoria_insumo_id' => ['required', 'exists:categorias_insumo,id'],
            'naturaleza' => ['required', 'in:MATERIA_PRIMA,EMPAQUE,ENVASE_NUEVO,LIMPIEZA,EPP,MANTENIMIENTO,ADMINISTRATIVO'],
            'controla_stock' => ['required', 'boolean'],
            'permite_receta' => ['required', 'boolean'],
            'requiere_lote' => ['required', 'boolean'],
            'requiere_vencimiento' => ['required', 'boolean'],
            'tipo_envase_id' => ['nullable', 'required_if:naturaleza,ENVASE_NUEVO', 'exists:tipos_envase,id'],
            'ubicacion' => ['nullable', 'string', 'max:100'],
        ]);
        $data = $this->aplicarReglasCategoria($data);
        $inicial = (float) $data['stock_actual'];
        $data['stock_actual'] = 0;
        $data['slug'] = Str::slug($data['nombre_insumo'], '_');
        DB::transaction(function () use ($data, $inicial): void {
            $insumo = Inventario::create($data);
            if ($inicial > 0) {
                $this->loteInventarioService->registrarIngresoConLote(
                    $insumo,
                    $inicial,
                    'Alta de insumo con stock inicial',
                    'APERTURA-'.$insumo->id.'-'.now()->format('YmdHis'),
                    (int) Auth::id(),
                    (float) $insumo->precio_unitario,
                    'APERTURA',
                    'APERTURA',
                    $insumo->id,
                );
            }
            Actividad::registrar('materia_prima', 'Insumo creado', $insumo->nombre_insumo);
        });

        return back()->with('success', 'Insumo registrado correctamente.');
    }

    public function storeTipoEnvase(Request $request)
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:100', ReglaEmpresa::unica('tipos_envase', 'nombre')],
            'capacidad_litros' => ['required', 'numeric', 'gt:0', 'max:99999'],
            'material' => ['nullable', 'string', 'max:60'],
            'retornable' => ['required', 'boolean'],
        ]);
        $base = Str::upper(Str::slug($data['nombre'], '_')) ?: 'ENVASE';
        $codigo = Str::limit($base, 40, '');
        $secuencia = 2;
        while (TipoEnvase::query()->where('codigo', $codigo)->exists()) {
            $sufijo = '_'.$secuencia++;
            $codigo = Str::limit($base, 40 - strlen($sufijo), '').$sufijo;
        }
        TipoEnvase::query()->create([...$data, 'codigo' => $codigo, 'activo' => true]);
        Actividad::registrar('inventario', 'Tipo de envase creado', $data['nombre']);

        return back()->with('success', 'Presentación de envase registrada. Ya puede asignarse a insumos y productos.');
    }

    public function updateTipoEnvase(Request $request, int $id)
    {
        $tipoEnvase = TipoEnvase::query()->withCount(['insumos', 'productos', 'movimientos', 'saldosClientes'])->findOrFail($id);
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:100', ReglaEmpresa::unica('tipos_envase', 'nombre')->ignore($tipoEnvase->id)],
            'capacidad_litros' => ['required', 'numeric', 'gt:0', 'max:99999'],
            'material' => ['nullable', 'string', 'max:60'],
            'retornable' => ['required', 'boolean'],
        ]);

        $enUso = $tipoEnvase->insumos_count + $tipoEnvase->productos_count
            + $tipoEnvase->movimientos_count + $tipoEnvase->saldos_clientes_count > 0;
        $cambioCapacidad = abs((float) $data['capacidad_litros'] - (float) $tipoEnvase->capacidad_litros) > 0.0001;
        $cambioRetornable = (bool) $data['retornable'] !== (bool) $tipoEnvase->retornable;

        if ($enUso && ($cambioCapacidad || $cambioRetornable)) {
            throw ValidationException::withMessages([
                'capacidad_litros' => 'La capacidad y condición retornable quedan protegidas cuando la presentación ya tiene operaciones. Puedes corregir su nombre o material.',
            ]);
        }

        $tipoEnvase->update($data);
        Actividad::registrar('inventario', 'Tipo de envase actualizado', $tipoEnvase->nombre);

        return back()->with('success', 'Tipo de envase actualizado correctamente.');
    }

    public function updateInsumo(Request $request, int $id)
    {
        $data = $request->validate(['nombre_insumo' => ['required', 'string'], 'unidad_medida' => ['required', 'string'],
            'stock_minimo_alerta' => ['required', 'numeric', 'min:0'], 'es_reutilizable' => ['nullable', 'boolean'],
            'categoria_insumo_id' => ['required', 'exists:categorias_insumo,id'],
            'naturaleza' => ['required', 'in:MATERIA_PRIMA,EMPAQUE,ENVASE_NUEVO,LIMPIEZA,EPP,MANTENIMIENTO,ADMINISTRATIVO'],
            'controla_stock' => ['nullable', 'boolean'], 'permite_receta' => ['nullable', 'boolean'],
            'requiere_lote' => ['nullable', 'boolean'], 'requiere_vencimiento' => ['nullable', 'boolean'],
            'tipo_envase_id' => ['nullable', 'required_if:naturaleza,ENVASE_NUEVO', 'exists:tipos_envase,id'],
            'ubicacion' => ['nullable', 'string', 'max:100']]);
        $data = $this->aplicarReglasCategoria($data);
        DB::transaction(function () use ($data, $id): void {
            $insumo = Inventario::findOrFail($id);
            $insumo->update([
                ...$data,
                'es_reutilizable' => (bool) ($data['es_reutilizable'] ?? false),
                'controla_stock' => (bool) ($data['controla_stock'] ?? false),
                'permite_receta' => (bool) ($data['permite_receta'] ?? false),
                'requiere_lote' => (bool) ($data['requiere_lote'] ?? false),
                'requiere_vencimiento' => (bool) ($data['requiere_vencimiento'] ?? false),
            ]);
            Actividad::registrar('materia_prima', 'Insumo actualizado', $insumo->nombre_insumo);
        });

        return back()->with('success', 'Insumo actualizado.');
    }

    public function destroyInsumo(int $id)
    {
        $insumo = Inventario::findOrFail($id);
        if ((float) $insumo->stock_actual !== 0.0 || $insumo->productos()->exists()) {
            return back()->with('error', 'No se puede eliminar un insumo con stock o recetas asociadas.');
        }
        $insumo->delete();

        return back()->with('success', 'Insumo eliminado.');
    }

    private function aplicarReglasCategoria(array $data): array
    {
        $categoria = CategoriaInsumo::query()->findOrFail($data['categoria_insumo_id']);
        $naturalezasProductivas = ['MATERIA_PRIMA', 'EMPAQUE', 'ENVASE_NUEVO'];
        $puedeParticiparEnReceta = $categoria->permite_receta
            && in_array($data['naturaleza'], $naturalezasProductivas, true);

        if ($data['naturaleza'] !== 'ENVASE_NUEVO') {
            $data['tipo_envase_id'] = null;
        }

        if (! $puedeParticiparEnReceta) {
            $data['permite_receta'] = false;
        }

        // "Reutilizable" significa que una unidad recuperada reduce el consumo
        // de material nuevo en producción; no implica custodia de cliente.
        if (! $puedeParticiparEnReceta || ! (bool) ($data['permite_receta'] ?? false)) {
            $data['es_reutilizable'] = false;
        }

        return $data;
    }
}
