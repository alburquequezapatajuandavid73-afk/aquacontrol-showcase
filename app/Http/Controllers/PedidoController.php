<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\StockInsuficienteException;
use App\Http\Requests\StorePedidoMovilRequest;
use App\Models\Cliente;
use App\Models\ClienteDireccion;
use App\Models\IncidenciaReparto;
use App\Models\MedioPagoEmpresa;
use App\Models\Pedido;
use App\Models\Sede;
use App\Models\User;
use App\Models\ZonaReparto;
use App\Services\ClasificacionTerritorialService;
use App\Services\DeliveryService;
use App\Services\HistorialIncidenciasService;
use App\Services\MediosCobroDisponiblesService;
use App\Services\PedidoService;
use App\Services\PlanificacionRepartoService;
use App\Services\ResumenPendientesRepartoService;
use App\Services\SedeOperativaService;
use App\Services\TrackingOutboxService;
use App\Services\VerificacionPagoPedidoService;
use App\Support\DestinoPedido;
use App\Support\MetodoPago;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class PedidoController extends Controller
{
    public function __construct(
        private readonly PedidoService $pedidos,
        private readonly DeliveryService $delivery,
        private readonly TrackingOutboxService $tracking,
        private readonly PlanificacionRepartoService $planificacion,
        private readonly ResumenPendientesRepartoService $resumenPendientes,
        private readonly SedeOperativaService $sedesOperativas,
        private readonly ClasificacionTerritorialService $territorios,
        private readonly MediosCobroDisponiblesService $mediosCobro,
        private readonly VerificacionPagoPedidoService $verificacionesPago,
        private readonly HistorialIncidenciasService $historialIncidencias,
    ) {}

    public function index(Request $request)
    {
        $sedeOperativa = $this->sedesOperativas->resolverDesdeRequest($request);
        $actor = $request->user();
        $sedeFiltro = $actor instanceof User ? $this->sedesOperativas->sedeFiltro($actor) : null;
        $filtros = $request->validate([
            'estado' => ['nullable', 'in:pendiente,reprogramacion_pendiente,asignado,en_ruta,entregado,con_incidencia,cancelado'],
            'vista' => ['nullable', Rule::in(['mapa'])],
            'buscar' => ['nullable', 'string', 'max:100'],
            'sede_id' => ['nullable', 'integer', 'exists:sedes,id'],
            'zona_id' => ['nullable', 'integer', 'exists:zonas_reparto,id'],
            'repartidor_id' => ['nullable', 'integer', 'exists:users,id'],
            'compatibilidad' => ['nullable', Rule::in(['todos', 'compatible', 'sin_clasificar', 'pago_pendiente'])],
        ]);
        $vistaMapa = ($filtros['vista'] ?? null) === 'mapa';
        $estadoActual = $vistaMapa
            ? DeliveryService::EN_RUTA
            : ($filtros['estado'] ?? DeliveryService::PENDIENTE);
        $buscar = trim((string) ($filtros['buscar'] ?? ''));
        $repartidorSeleccionado = isset($filtros['repartidor_id'])
            ? User::query()->role('Repartidor')->where('estado', true)
            ->with(['sede', 'zonasReparto.sede', 'lotePendiente.entregas.pedido.detalles', 'loteEnRuta'])
            ->withCount(['lotesReparto as carga_activa' => fn($q) => $q->whereIn('estado', ['asignado', 'en_ruta'])])
            ->find($filtros['repartidor_id'])
            : null;

        if ($repartidorSeleccionado && in_array($estadoActual, [DeliveryService::PENDIENTE, DeliveryService::REPROGRAMACION_PENDIENTE], true)) {
            // Se muestran todos para no ocultar urgencias o destinos por corregir. La
            // planificación asistida ordena primero la cobertura del repartidor y solo
            // preselecciona pedidos compatibles dentro de su capacidad.
            $filtros['compatibilidad'] ??= 'todos';
        }

        $query = Pedido::query()
            ->with(['cliente', 'sede', 'zonaReparto.sede', 'detalles.producto', 'delivery.repartidor', 'delivery.lote'])
            ->where('estado_entrega', $estadoActual)
            ->when($buscar !== '', function ($query) use ($buscar): void {
                $query->where(function ($coincidencia) use ($buscar): void {
                    $coincidencia->where('codigo_comprobante', 'like', "%{$buscar}%")
                        ->orWhere('direccion_envio', 'like', "%{$buscar}%")
                        ->orWhere('distrito_entrega', 'like', "%{$buscar}%")
                        ->orWhere('sector_entrega', 'like', "%{$buscar}%")
                        ->orWhereHas('cliente', fn($cliente) => $cliente->where('nombre', 'like', "%{$buscar}%")
                            ->orWhere('telefono', 'like', "%{$buscar}%")
                            ->orWhere('documento', 'like', "%{$buscar}%"));
                });
            })
            ->when(isset($filtros['sede_id']), fn($q) => $q->where('sede_id', $filtros['sede_id']))
            ->when(isset($filtros['zona_id']), fn($q) => $q->where('zona_reparto_id', $filtros['zona_id']));

        if ($actor instanceof User) {
            $query = $this->sedesOperativas->aplicarAlcance($query, $actor);
        }

        if ($repartidorSeleccionado && in_array($estadoActual, [DeliveryService::PENDIENTE, DeliveryService::REPROGRAMACION_PENDIENTE], true)) {
            $zonasIds = $repartidorSeleccionado->zonasReparto
                ->sortBy(fn(ZonaReparto $zona): int => $zona->pivot->prioridad === 'PRINCIPAL' ? 0 : 1)
                ->pluck('id')->map(fn($id) => (int) $id)->all();
            $compatibilidad = $filtros['compatibilidad'];
            if ($compatibilidad === 'compatible') {
                $zonasIds === [] ? $query->whereRaw('1 = 0') : $query->whereIn('zona_reparto_id', $zonasIds);
            } elseif ($compatibilidad === 'sin_clasificar') {
                $query->where(function ($sinClasificar): void {
                    $sinClasificar->whereNull('sede_id')
                        ->orWhereNull('zona_reparto_id')
                        ->orWhere('clasificacion_entrega', '!=', 'CLASIFICADA');
                });
            } elseif ($compatibilidad === 'pago_pendiente') {
                $query->whereIn('estado_verificacion_pago', [Pedido::PAGO_PENDIENTE_REVISION, Pedido::PAGO_OBSERVADO]);
            }
        } elseif ($repartidorSeleccionado) {
            $query->whereHas('delivery', fn($delivery) => $delivery->where('repartidor_id', $repartidorSeleccionado->id));
        }

        // La planificación pagina el DOM, no la capacidad de asignación: `asignarLote`
        // sigue aceptando hasta 200. Renderizar 200 tarjetas produce ~2 MB de HTML y
        // bloquea el navegador; con 60 la bandeja mantiene contexto y responde rápido.
        $porPagina = in_array($estadoActual, [DeliveryService::PENDIENTE, DeliveryService::REPROGRAMACION_PENDIENTE], true)
            ? max(1, (int) config('reparto.pedidos_por_pagina', 60))
            : 25;
        $pedidos = $query->latest('pedidos.id')->paginate($porPagina)->withQueryString();
        $clasificacionesPedidos = [];
        $compatiblesPlanificacion = [];
        $sugerencias = [];
        $resumenPlanificacion = null;
        $unidadesComprometidas = $repartidorSeleccionado?->unidadesEnLotePendiente() ?? 0;

        if ($repartidorSeleccionado && in_array($estadoActual, [DeliveryService::PENDIENTE, DeliveryService::REPROGRAMACION_PENDIENTE], true)) {
            $ordenados = $this->planificacion->ordenar($pedidos->getCollection(), $repartidorSeleccionado);
            $pedidos->setCollection($ordenados);
            $clasificacionesPedidos = $this->planificacion->clasificaciones($ordenados, $repartidorSeleccionado);
            $compatiblesPlanificacion = $this->planificacion->compatibles($ordenados, $repartidorSeleccionado);
            $sugerencias = $this->planificacion->sugerencias($ordenados, $repartidorSeleccionado, $unidadesComprometidas);
            $resumenPlanificacion = $this->planificacion->resumen(
                $ordenados,
                $repartidorSeleccionado,
                $unidadesComprometidas,
                $clasificacionesPedidos,
                $sugerencias,
            );
        }
        $conteosQuery = Pedido::query();
        if ($actor instanceof User) {
            $conteosQuery = $this->sedesOperativas->aplicarAlcance($conteosQuery, $actor);
        }
        $conteos = $conteosQuery->selectRaw('estado_entrega, COUNT(*) as total')->groupBy('estado_entrega')->pluck('total', 'estado_entrega');
        // El resumen global muestra las entregas del día sin perder el total histórico.
        $entregadosHoyQuery = Pedido::query()->where('estado_entrega', DeliveryService::ENTREGADO);
        if ($actor instanceof User) {
            $entregadosHoyQuery = $this->sedesOperativas->aplicarAlcance($entregadosHoyQuery, $actor);
        }
        $conteos['entregado_hoy'] = $entregadosHoyQuery
            ->where(function ($query): void {
                $query->whereDate('updated_at', today())
                    ->orWhereHas('delivery', fn($delivery) => $delivery->whereDate('hora_entrega', today()));
            })
            ->count();
        $sedesQuery = Sede::query()->where('activo', true);
        if ($actor instanceof User) {
            $sedesQuery = $this->sedesOperativas->limitarSedes($sedesQuery, $actor);
        }
        $sedes = $sedesQuery->with(['zonas' => fn($q) => $q->where('activo', true)->orderBy('nombre')])->orderBy('nombre')->get();
        $sedeFiltroId = $filtros['sede_id'] ?? null;

        if (filled($sedeFiltroId)) {
            $sedeSeleccionada = $sedes->firstWhere(
                'id',
                (int) $sedeFiltroId
            );

            $zonas = $sedeSeleccionada?->zonas ?? collect();
        } else {
            $zonas = $sedes->flatMap->zonas->values();
        }
        $repartidoresQuery = User::query()->role('Repartidor')->where('estado', true);
        if ($actor instanceof User) {
            $repartidoresQuery = $this->sedesOperativas->aplicarAlcance($repartidoresQuery, $actor, 'sede_id');
        }
        $repartidores = $repartidoresQuery
            ->with(['sede', 'zonasReparto', 'lotePendiente.entregas.pedido.detalles', 'loteEnRuta'])
            ->withCount(['lotesReparto as carga_activa' => fn($q) => $q->whereIn('estado', ['asignado', 'en_ruta'])])
            ->orderBy('usuario')->get();
        // La lista de disponibles es un subconjunto de la lista ya cargada; se
        // deriva en memoria para no repetir el mismo eager load y los cálculos
        // de cupo por cada repartidor. "Disponible" = activo, sin ruta en curso
        // y con cupo en su lote preparado (si ya tiene uno).
        $repartidoresDisponibles = $repartidores
            ->filter(fn (User $repartidor): bool => $repartidor->disponible_reparto
                && ! $repartidor->estaEnRuta()
                && ($repartidor->cupoRestante() ?? 1) > 0)
            ->values();
        $repartidoresLibres = $repartidoresDisponibles;
        $resumenOperativo = $this->resumenPendientes->obtener($sedeFiltro);

        return view('pedidos.index', compact('pedidos', 'estadoActual', 'repartidores', 'repartidoresDisponibles', 'repartidoresLibres', 'repartidorSeleccionado', 'sedes', 'zonas', 'conteos', 'buscar', 'filtros', 'clasificacionesPedidos', 'compatiblesPlanificacion', 'sugerencias', 'resumenPlanificacion', 'resumenOperativo', 'sedeOperativa', 'vistaMapa', 'unidadesComprometidas'));
    }

    /**
     * Vista consolidada: las cinco bandejas operativas y la bandeja de atención
     * en una sola pantalla, para supervisar el reparto sin cambiar de ventana.
     */
    public function panel(Request $request)
    {
        $sedeOperativa = $this->sedesOperativas->resolverDesdeRequest($request);
        $actor = $request->user();
        $sedeFiltro = $actor instanceof User ? $this->sedesOperativas->sedeFiltro($actor) : null;
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'sede_id' => ['nullable', 'integer', 'exists:sedes,id'],
        ]);
        $buscar = trim((string) ($filtros['buscar'] ?? ''));
        $sedeId = $filtros['sede_id'] ?? null;

        $base = Pedido::query()
            ->with(['cliente', 'sede', 'zonaReparto.sede', 'delivery.repartidor', 'delivery.lote'])
            ->when($buscar !== '', function ($query) use ($buscar): void {
                $query->where(function ($coincidencia) use ($buscar): void {
                    $coincidencia->where('codigo_comprobante', 'like', "%{$buscar}%")
                        ->orWhere('direccion_envio', 'like', "%{$buscar}%")
                        ->orWhere('distrito_entrega', 'like', "%{$buscar}%")
                        ->orWhere('sector_entrega', 'like', "%{$buscar}%")
                        ->orWhereHas('cliente', fn($cliente) => $cliente->where('nombre', 'like', "%{$buscar}%")
                            ->orWhere('telefono', 'like', "%{$buscar}%")
                            ->orWhere('documento', 'like', "%{$buscar}%"));
                });
            })
            ->when(filled($sedeId), fn($query) => $query->where('sede_id', $sedeId));

        if ($actor instanceof User) {
            $base = $this->sedesOperativas->aplicarAlcance($base, $actor);
        }

        // Un límite por bandeja mantiene la vista rápida y deja la exploración
        // completa en la bandeja detallada de cada estado.
        $limitePorBandeja = 15;
        $estadosPanel = [
            DeliveryService::PENDIENTE,
            DeliveryService::ASIGNADO,
            DeliveryService::EN_RUTA,
            DeliveryService::ENTREGADO,
            DeliveryService::REPROGRAMACION_PENDIENTE,
            DeliveryService::CON_INCIDENCIA,
        ];

        $pedidosPorEstado = [];
        foreach ($estadosPanel as $estado) {
            $pedidosPorEstado[$estado] = (clone $base)
                ->where('estado_entrega', $estado)
                ->latest('pedidos.id')
                ->limit($limitePorBandeja)
                ->get();
        }

        $atencionQuery = (clone $base)
            ->whereIn('estado_entrega', [DeliveryService::PENDIENTE, DeliveryService::REPROGRAMACION_PENDIENTE, DeliveryService::CON_INCIDENCIA])
            ->where(function ($query): void {
                $query->whereNull('sede_id')
                    ->orWhereNull('zona_reparto_id')
                    ->orWhere('clasificacion_entrega', '!=', ClienteDireccion::CLASIFICADA)
                    ->orWhereIn('estado_verificacion_pago', [Pedido::PAGO_PENDIENTE_REVISION, Pedido::PAGO_OBSERVADO]);
            });
        $totalAtencion = (clone $atencionQuery)->count();
        $atencion = $atencionQuery
            ->latest('pedidos.id')
            ->limit($limitePorBandeja)
            ->get();

        $conteosQuery = Pedido::query();
        if ($actor instanceof User) {
            $conteosQuery = $this->sedesOperativas->aplicarAlcance($conteosQuery, $actor);
        }
        $conteos = $conteosQuery->selectRaw('estado_entrega, COUNT(*) as total')->groupBy('estado_entrega')->pluck('total', 'estado_entrega');
        $entregadosHoyQuery = Pedido::query()->where('estado_entrega', DeliveryService::ENTREGADO);
        if ($actor instanceof User) {
            $entregadosHoyQuery = $this->sedesOperativas->aplicarAlcance($entregadosHoyQuery, $actor);
        }
        $conteos['entregado_hoy'] = $entregadosHoyQuery
            ->where(function ($query): void {
                $query->whereDate('updated_at', today())
                    ->orWhereHas('delivery', fn($delivery) => $delivery->whereDate('hora_entrega', today()));
            })
            ->count();

        $resumenOperativo = $this->resumenPendientes->obtener($sedeFiltro);
        $sedesQuery = Sede::query()->where('activo', true);
        if ($actor instanceof User) {
            $sedesQuery = $this->sedesOperativas->limitarSedes($sedesQuery, $actor);
        }
        $sedes = $sedesQuery->orderBy('nombre')->get();
        $resumenIncidencias = $this->historialIncidencias->resumenHoy($sedeFiltro);

        return view('pedidos.panel', compact(
            'pedidosPorEstado',
            'atencion',
            'totalAtencion',
            'conteos',
            'resumenOperativo',
            'sedes',
            'sedeOperativa',
            'buscar',
            'filtros',
            'limitePorBandeja',
            'resumenIncidencias',
        ));
    }

    /**
     * Historial unificado: incidencias de reparto + pedidos descartados por
     * pago, territorio u otra causa, con filtros por día y origen.
     */
    public function incidencias(Request $request)
    {
        $filtros = $request->validate([
            'dia' => ['nullable', Rule::in(['hoy', 'anteriores', 'todos'])],
            'origen' => ['nullable', Rule::in(['todos', 'reparto', 'cancelados'])],
            'tipo' => ['nullable', 'string', Rule::in(array_merge(
                ['todos'],
                IncidenciaReparto::TIPOS,
                Pedido::CATEGORIAS_CANCELACION,
            ))],
        ]);
        $filtros = [
            'dia' => $filtros['dia'] ?? 'hoy',
            'origen' => $filtros['origen'] ?? 'todos',
            'tipo' => $filtros['tipo'] ?? 'todos',
        ];

        $eventos = $this->historialIncidencias->paginar($filtros, $this->sedeFiltroDe($request));
        $resumen = $this->historialIncidencias->resumenHoy($this->sedeFiltroDe($request));

        return view('pedidos.incidencias', compact('eventos', 'filtros', 'resumen'));
    }

    /** API Flutter: el cliente y todos los importes se resuelven exclusivamente en servidor. */
    public function store(StorePedidoMovilRequest $request): JsonResponse
    {
        $data = $request->validated();
        /** @var Cliente $cliente */
        $cliente = $request->user();
        $comprobantePath = null;

        // La aplicación muestra solo las opciones activas, pero esta validación
        // también protege la API frente a clientes desactualizados o llamadas
        // directas que intenten usar un medio ya deshabilitado.
        $this->asegurarMedioCobroDigitalActivo($cliente, $data);

        try {
            if ($request->hasFile('comprobante_pago')) {
                $comprobantePath = $request->file('comprobante_pago')->store('comprobantes-pago', 'local');
                $data['comprobante_pago_path'] = $comprobantePath;
            }
            $pedido = $this->pedidos->crear($cliente, $data, Pedido::ORIGEN_APP_MOVIL);
        } catch (StockInsuficienteException $e) {
            $this->eliminarComprobanteTemporal($comprobantePath);
            return response()->json([
                'success' => false,
                'code' => 'STOCK_INSUFICIENTE',
                'message' => $e->getMessage(),
                'data' => null,
                'stock' => [
                    'producto_id' => $e->productoId,
                    'producto' => $e->productoNombre,
                    'disponible' => $e->disponible,
                    'reservado' => $e->reservado,
                ],
            ], 422);
        } catch (RuntimeException $e) {
            $this->eliminarComprobanteTemporal($comprobantePath);
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'data' => null], 422);
        } catch (Throwable $e) {
            $this->eliminarComprobanteTemporal($comprobantePath);
            Log::error('Error inesperado al registrar pedido móvil.', [
                'cliente_id' => $cliente->id,
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'No fue posible registrar el pedido. Inténtalo nuevamente.',
                'data' => null,
            ], 500);
        }

        $requiereClasificacion = $pedido->clasificacion_entrega !== ClienteDireccion::CLASIFICADA;
        $pedido->setAttribute('requiere_clasificacion', $requiereClasificacion);

        return response()->json([
            'success' => true,
            'message' => $requiereClasificacion
                ? 'Pedido recibido. La planta confirmará la cobertura antes de asignarlo a reparto.'
                : 'Pedido registrado correctamente.',
            'data' => $pedido->load('detalles.producto'),
        ], 201);
    }

    private function eliminarComprobanteTemporal(?string $path): void
    {
        if ($path && Storage::disk('local')->exists($path)) {
            Storage::disk('local')->delete($path);
        }
    }

    /** @param array<string, mixed> $data */
    private function asegurarMedioCobroDigitalActivo(Cliente $cliente, array $data): void
    {
        $tipo = match ($data['metodo_pago'] ?? null) {
            MetodoPago::BILLETERA_DIGITAL => $data['pasarela_pago'] ?? null,
            MetodoPago::TRANSFERENCIA => MedioPagoEmpresa::TRANSFERENCIA_BANCARIA,
            default => null,
        };

        if (! in_array($tipo, MedioPagoEmpresa::TIPOS, true)) {
            return;
        }

        $direccion = isset($data['cliente_direccion_id'])
            ? ClienteDireccion::query()
            ->whereKey($data['cliente_direccion_id'])
            ->where('cliente_id', $cliente->id)
            ->where('activo', true)
            ->first()
            : null;
        $resultado = $this->mediosCobro->resolver($direccion?->sede_id);

        if (! $resultado['medios']->contains('tipo', $tipo)) {
            throw ValidationException::withMessages([
                'metodo_pago' => 'El medio de pago seleccionado ya no está habilitado por la empresa. Actualiza el carrito y selecciona otra opción.',
            ]);
        }
    }

    public function misPedidos(Request $request): JsonResponse
    {
        $pedidos = Pedido::with(['detalles.producto', 'delivery.incidencias.detalle.producto', 'sede', 'zonaReparto'])
            ->where('cliente_id', $request->user()->id)
            ->latest()
            ->get()
            ->map(fn(Pedido $pedido): array => [
                ...$pedido->toArray(),
                'destino' => DestinoPedido::desde($pedido),
            ]);

        return response()->json([
            'success' => true,
            'message' => 'Pedidos obtenidos.',
            'data' => $pedidos,
        ]);
    }

    public function tracking(Request $request, int $id): JsonResponse
    {
        $pedido = Pedido::with('delivery.incidencias.detalle.producto')->where('cliente_id', $request->user()->id)->findOrFail($id);
        $proyeccion = $this->tracking->proyectar($pedido);
        $etiquetas = [
            DeliveryService::PENDIENTE => 'En Preparación',
            DeliveryService::ASIGNADO => 'Asignado',
            DeliveryService::EN_RUTA => 'En Ruta',
            DeliveryService::ENTREGADO => 'Entregado',
            DeliveryService::CON_INCIDENCIA => 'Con incidencia',
            DeliveryService::REPROGRAMACION_PENDIENTE => 'Reprogramación pendiente',
            DeliveryService::CANCELADO => 'Cancelado',
        ];
        $incidencia = $pedido->delivery?->incidencias->sortByDesc('id')->first();
        $requiereClasificacion = $pedido->clasificacion_entrega !== ClienteDireccion::CLASIFICADA;

        return response()->json([
            'success' => true,
            'message' => 'Estado obtenido.',
            'data' => [
                'pedido_id' => $pedido->id,
                'cliente_id' => $pedido->cliente_id,
                'tracking_identity' => $pedido->trackingIdentity(),
                'codigo' => $pedido->codigo_comprobante,
                'estado' => $pedido->estado_entrega,
                'etiqueta' => $requiereClasificacion && $pedido->estado_entrega === DeliveryService::PENDIENTE
                    ? 'Cobertura por confirmar'
                    : ($etiquetas[$pedido->estado_entrega] ?? $pedido->estado_entrega),
                'mensaje' => $proyeccion['mensaje'],
                'paso_activo' => $proyeccion['paso_activo'],
                'hora_salida' => $pedido->delivery?->hora_salida,
                'hora_entrega' => $pedido->delivery?->hora_entrega,
                'numero_intento' => (int) ($pedido->delivery?->numero_intento ?? 1),
                'incidencia' => $incidencia ? [
                    'tipo' => $incidencia->tipo,
                    'cantidad' => (int) $incidencia->cantidad,
                    'producto' => $incidencia->detalle?->producto?->nombreProducto,
                    'observacion' => $incidencia->observacion,
                ] : null,
                'requiere_clasificacion' => $requiereClasificacion,
                'destino' => DestinoPedido::desde($pedido),
                'version' => $proyeccion['version'],
                'canal' => 'DELIVERY',
                'actualizado_en' => $pedido->updated_at?->toISOString(),
            ],
        ]);
    }

    public function asignarLote(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'pedidos' => ['required', 'array', 'min:1', 'max:200'],
            'pedidos.*' => ['required', 'integer', 'distinct', 'exists:pedidos,id'],
            'repartidor_id' => ['required', 'integer', 'exists:users,id'],
            'vehiculo_placa' => ['nullable', 'string', 'max:15'],
        ]);

        $repartidor = User::query()->findOrFail($data['repartidor_id']);
        $sedeFiltro = $this->sedeFiltroDe($request);
        if ($sedeFiltro !== null) {
            abort_if(
                $sedeFiltro <= 0,
                403,
                'Su cuenta no tiene una sucursal activa asignada.',
            );
            abort_unless((int) $repartidor->sede_id === $sedeFiltro, 403, 'El repartidor no pertenece a su sucursal.');
            $ajenos = Pedido::query()
                ->whereIn('id', $data['pedidos'])
                ->where(fn ($query) => $query->where('sede_id', '!=', $sedeFiltro)->orWhereNull('sede_id'))
                ->exists();
            abort_if($ajenos, 403, 'Uno o más pedidos no pertenecen a su sucursal.');
        }

        $lote = $this->delivery->asignarLote(
            $data['pedidos'],
            (int) $data['repartidor_id'],
            (int) $request->user()->getKey(),
            $data['vehiculo_placa'] ?? $repartidor->vehiculo_placa_predeterminada,
        );

        $detalle = $this->delivery->ultimaAsignacion();
        $capacidad = $detalle['capacidad'] ?? null;
        $mensaje = $detalle && $detalle['agregado']
            ? "Pedidos agregados al lote #{$lote->id}. El lote queda con {$detalle['unidades']}".($capacidad !== null ? "/{$capacidad}" : '').' unidades; el repartidor aún no inició la ruta.'
            : "Lote #{$lote->id} asignado correctamente. El repartidor debe iniciar la ruta desde la app.";

        return redirect()->route('pedidos.index', ['estado' => DeliveryService::ASIGNADO])
            ->with('success', $mensaje);
    }

    public function actualizarCobertura(Request $request, Pedido $pedido): RedirectResponse
    {
        $this->sedesOperativas->autorizarSedeDe($request->user(), $pedido->sede_id);
        abort_unless(in_array($pedido->estado_entrega, [DeliveryService::PENDIENTE, DeliveryService::REPROGRAMACION_PENDIENTE], true), 422, 'Solo se puede reclasificar un pedido pendiente.');
        $data = $request->validate([
            'zona_reparto_id' => ['required', 'integer', Rule::exists('zonas_reparto', 'id')->where('activo', true)],
        ]);
        $zona = ZonaReparto::query()->with('sede')->where('activo', true)->findOrFail($data['zona_reparto_id']);
        $this->sedesOperativas->autorizarSedeDe($request->user(), $zona->sede_id);
        $this->territorios->reclasificarPedido($pedido, $zona, $request->user()?->getKey());

        return back()->with('success', "{$pedido->codigo_comprobante} clasificado en {$zona->nombre}.");
    }

    public function cancelar(Request $request, Pedido $pedido): RedirectResponse
    {
        $this->sedesOperativas->autorizarSedeDe($request->user(), $pedido->sede_id);
        $data = $request->validate([
            'motivo_cancelacion' => ['required', 'string', 'min:10', 'max:500'],
            'categoria_cancelacion' => ['nullable', Rule::in(Pedido::CATEGORIAS_CANCELACION)],
        ]);
        $this->pedidos->cancelar(
            $pedido,
            (int) $request->user()->getKey(),
            $data['motivo_cancelacion'],
            $data['categoria_cancelacion'] ?? null,
        );

        return redirect()->route('pedidos.index', ['estado' => DeliveryService::PENDIENTE])
            ->with('success', "{$pedido->codigo_comprobante} fue cancelado y su stock reservado quedó disponible.");
    }

    /** Muestra la evidencia desde el disco privado solo a personal de reparto autorizado. */
    public function verComprobantePago(Request $request, Pedido $pedido): BinaryFileResponse
    {
        $this->sedesOperativas->autorizarSedeDe($request->user(), $pedido->sede_id);
        $ruta = (string) $pedido->comprobante_pago_path;
        // La ruta solo nace desde StorePedidoMovilRequest y se persiste en el
        // disco privado. La autorización de este endpoint se resuelve por el
        // módulo de reparto, nunca por una URL pública de storage.
        abort_if($ruta === '', 404);

        $respuesta = response()->file(Storage::disk('local')->path($ruta), [
            'Content-Disposition' => 'inline',
        ]);
        $respuesta->headers->set('Cache-Control', 'private, no-store');

        return $respuesta;
    }

    public function confirmarComprobantePago(Request $request, Pedido $pedido): RedirectResponse
    {
        $this->sedesOperativas->autorizarSedeDe($request->user(), $pedido->sede_id);
        $this->verificacionesPago->confirmar($pedido, (int) $request->user()->getKey());

        return back()->with('success', "Comprobante de {$pedido->codigo_comprobante} confirmado. Ya puede planificarse si su destino es válido.");
    }

    /** Filtro de sede del usuario web: null sin restricción, id propio o -1 sin sucursal activa. */
    private function sedeFiltroDe(Request $request): ?int
    {
        $actor = $request->user();

        return $actor instanceof User
            ? $this->sedesOperativas->sedeFiltro($actor)
            : null;
    }
}
