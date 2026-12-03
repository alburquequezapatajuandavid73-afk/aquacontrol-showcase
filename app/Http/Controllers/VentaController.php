<?php

namespace App\Http\Controllers;

use App\Exceptions\IdempotenciaOperacionException;
use App\Http\Requests\RegistrarAbonoRequest;
use App\Models\Actividad;
use App\Models\CierreCaja;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Inventario;
use App\Models\MovimientoEnvase;
use App\Models\OperacionIdempotente;
use App\Models\Pedido;
use App\Models\Sede;
use App\Models\User;
use App\Models\Venta;
use App\Models\ZonaReparto;
use App\Services\AccesoComercialService;
use App\Services\CierreCajaService;
use App\Services\ClasificacionTerritorialService;
use App\Services\ClienteActivationService;
use App\Services\CobranzaService;
use App\Services\DeliveryService;
use App\Services\EnvaseService;
use App\Services\IdempotenciaOperacionService;
use App\Services\LoteInventarioService;
use App\Services\PedidoService;
use App\Services\PrecioService;
use App\Services\ProductoLoteService;
use App\Services\SedeOperativaService;
use App\Services\StockDisponibleService;
use App\Services\VentaInmediataService;
use App\Support\EmpresaActual;
use App\Support\FormatoComprobante;
use App\Support\MetodoPago;
use App\Support\ReglaEmpresa;
use App\Support\TipoComprobante;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class VentaController extends Controller
{
    public function __construct(
        private readonly PrecioService $precioService,
        private readonly CobranzaService $cobranzaService,
        private readonly LoteInventarioService $loteInventarioService,
        private readonly CierreCajaService $cierreCajaService,
        private readonly PedidoService $pedidoService,
        private readonly EnvaseService $envaseService,
        private readonly ClasificacionTerritorialService $territorios,
        private readonly SedeOperativaService $sedesOperativas,
        private readonly StockDisponibleService $stockDisponible,
        private readonly IdempotenciaOperacionService $idempotencia,
        private readonly AccesoComercialService $accesoComercial,
        private readonly ClienteActivationService $activacionClientes,
        private readonly VentaInmediataService $ventasInmediatas,
        private readonly ProductoLoteService $productoLotes,
    ) {}

    /**
     * Muestra la lista histórica de despachos comerciales.
     */
    public function index(Request $request)
    {

        $horaActual = Carbon::now('America/Lima');
        $sedeOperativa = $this->sedesOperativas->resolverDesdeRequest($request);

        // 1. Manejo de Filtros de Fecha con zona horaria explícita

        $mesFiltro = $request->input('mes_filtro', $horaActual->format('Y-m'));

        $diaFiltro = $request->input('dia_filtro', $horaActual->format('Y-m-d'));

        // 2. DETECCIÓN INTELIGENTE DE TURNO + OPCIÓN "TODO EL DÍA"

        $turnoSeleccionado = $request->input('turno_filtro');

        if ($request->has('turno_filtro')) {

            // Si el usuario interactuó con el select

            if ($turnoSeleccionado === '') {

                $turnoFiltro = null; // Trae todo el día

                $valorSelect = '';   // Mantiene seleccionado "-- Todo el Día --"

            } else {

                $turnoFiltro = strtolower(trim($turnoSeleccionado));

                $valorSelect = $turnoFiltro;

            }

        } else {

            // CARGA INICIAL: Automático según la hora actual

            $turnoFiltro = $horaActual->hour < 14 ? 'mañana' : 'tarde';

            $valorSelect = $turnoFiltro; // Muestra marcado el turno automático por defecto

        }

        // 3. Construir la Query Base con Relaciones Eager Loading

        $query = Venta::with(['cliente', 'detalles.producto', 'user', 'cobradoPor', 'cierreCaja.sede'])
            ->when($sedeOperativa, fn ($query) => $query->whereHas(
                'cierreCaja',
                fn ($cajas) => $cajas->where('sede_id', $sedeOperativa->getKey())
            ))
            ->when(! $sedeOperativa, fn ($query) => $query->whereRaw('1 = 0'));

        // 4. Aplicar Filtro de Mes o Día Específico

        if ($diaFiltro) {

            $query->whereDate('fechaVenta', $diaFiltro);

        } else {

            $fechaInicio = Carbon::parse($mesFiltro.'-01', 'America/Lima')->startOfMonth();

            $fechaFin = Carbon::parse($mesFiltro.'-01', 'America/Lima')->endOfMonth();

            $query->whereBetween('fechaVenta', [$fechaInicio, $fechaFin]);

        }

        // 5. Aplicar Filtro de Turno SOLO si $turnoFiltro tiene un valor (mañana o tarde)

        if ($turnoFiltro === 'mañana') {

            $query->whereRaw("TIME(fechaVenta) >= '00:00:00' AND TIME(fechaVenta) <= '13:59:59'");

        } elseif ($turnoFiltro === 'tarde') {

            $query->whereRaw("TIME(fechaVenta) >= '14:00:00' AND TIME(fechaVenta) <= '23:59:59'");

        }

        // Si $turnoFiltro es null (porque eligió "Todo el día"), no filtra por hora y trae todo.

        // 6. Obtener las ventas procesadas

        $ventas = $query->orderBy('fechaVenta', 'asc')->get();

        // 7. Métricas Express para el Header de la Vista

        $efectivo = 0;

        $yape = 0;

        $plin = 0;

        $digitalHistorico = 0;

        $transferencias = 0;

        $credito = 0;

        foreach ($ventas as $venta) {

            match (MetodoPago::categoriaResumen($venta->metodoPago, $venta->pasarela_pago)) {
                'efectivo' => $efectivo += (float) $venta->total,
                'yape' => $yape += (float) $venta->total,
                'plin' => $plin += (float) $venta->total,
                'digital_legacy' => $digitalHistorico += (float) $venta->total,
                'transferencia' => $transferencias += (float) $venta->total,
                'credito' => $credito += (float) $venta->total,
                default => null,
            };

        }

        $totalLiquidoPeriodo = $efectivo + $yape + $plin + $digitalHistorico + $transferencias + $credito;

        $totalCreditoPeriodo = $credito;

        $totalesPorMetodo = [

            'EFECTIVO' => $efectivo,

            'YAPE' => $yape,

            'PLIN' => $plin,

            'DIGITAL_HISTORICO' => $digitalHistorico,

            'TRANSFERENCIA' => $transferencias,

        ];

        $cierresHistoricos = CierreCaja::with(['usuario:id,usuario', 'cerradoPor:id,usuario', 'sede:id,nombre'])
            ->where('estado', 'CERRADO')
            ->when($sedeOperativa, fn ($query) => $query->where('sede_id', $sedeOperativa->getKey()))
            ->when(! $sedeOperativa, fn ($query) => $query->whereRaw('1 = 0'))
            ->latest('cerrado_at')
            ->limit(20)
            ->get();
        $cajaAbierta = $sedeOperativa ? $this->cierreCajaService->cajaAbiertaDeSede($sedeOperativa) : null;

        return view('ventas.index', compact(

            'ventas',

            'mesFiltro',

            'diaFiltro',

            'turnoFiltro',

            'valorSelect', // Variable de control para la vista

            'totalesPorMetodo',

            'totalLiquidoPeriodo',

            'totalCreditoPeriodo',
            'cierresHistoricos',
            'cajaAbierta',
            'sedeOperativa'

        ));

    }

    /**
     * Muestra el formulario interactivo de despacho de agua.
     */
    public function create(Request $request)
    {

        $tarifaActiva = $this->precioService->configuracionVigente(true);

        $clientesQuery = Cliente::query();
        $sedesQuery = Sede::query()->where('activo', true);
        $actor = $request->user();
        if ($actor instanceof User) {
            $clientesQuery = $this->sedesOperativas->aplicarAlcance($clientesQuery, $actor);
            $sedesQuery = $this->sedesOperativas->limitarSedes($sedesQuery, $actor);
        }
        $clientes = $clientesQuery->orderBy('nombre', 'asc')->get();

        $productos = $this->stockDisponible->anexarDisponibilidad(
            $this->precioService->productosVendibles('planta')
        );
        $productos->loadMissing('categoria');

        $sedes = $sedesQuery
            ->with(['zonas' => fn ($q) => $q->where('activo', true)->orderBy('nombre')])
            ->orderBy('nombre')->get();
        $sedeOperativa = $this->sedesOperativas->resolverDesdeRequest($request);
        $cajaAbierta = $sedeOperativa ? $this->cierreCajaService->cajaAbiertaDeSede($sedeOperativa) : null;

        if ($tarifaActiva) {

            foreach ($productos as $producto) {

                $precioAsignado = $tarifaActiva->detalles->where('producto_id', $producto->id)->first();

                $producto->precio_planta = $precioAsignado ? $precioAsignado->precio_planta : 0.00;

                $producto->precio_delivery = $precioAsignado ? $precioAsignado->precio_delivery : 0.00;

                $producto->precio_mayor_planta = $precioAsignado ? $precioAsignado->precio_mayor_planta : 0.00;

                $producto->precio_mayor_delivery = $precioAsignado ? $precioAsignado->precio_mayor_delivery : 0.00;

            }

        } else {

            foreach ($productos as $producto) {

                $producto->precio_planta = 0.00;

                $producto->precio_delivery = 0.00;

                $producto->precio_mayor_planta = 0.00;

                $producto->precio_mayor_delivery = 0.00;

            }

        }

        $tiposComprobante = TipoComprobante::catalogo();
        $formatosComprobante = FormatoComprobante::catalogo();

        return view('ventas.create', compact('tarifaActiva', 'clientes', 'productos', 'sedes', 'sedeOperativa', 'cajaAbierta', 'tiposComprobante', 'formatosComprobante'));

    }

    /**
     * Guarda la venta (Nota de Venta Interna), determina si va a ventas o deudas,

     * descuenta del inventario y soporta tanto la web como la API de Flutter.
     */
    public function store(Request $request)
    {

        $opcionPago = strtoupper(trim((string) $request->input('metodoPago')));
        $numeroOperacion = MetodoPago::normalizarReferencia($request->input('nro_operacion_pago'));
        $requiereOperacion = in_array($opcionPago, ['YAPE', 'PLIN', 'TRANSFERENCIA'], true);
        $productosNormalizados = collect($request->input('productos', []))
            ->map(function ($linea): array {
                $linea = is_array($linea) ? $linea : [];
                $linea['id'] = $linea['id'] ?? $linea['producto_id'] ?? null;

                return $linea;
            })
            ->values()
            ->all();
        $request->merge([
            'metodoPago' => $opcionPago,
            'nro_operacion_pago' => $numeroOperacion,
            'tipo_comprobante' => TipoComprobante::normalizar($request->input('tipo_comprobante', TipoComprobante::NOTA_VENTA)),
            'formato_comprobante' => FormatoComprobante::normalizar($request->input('formato_comprobante', FormatoComprobante::TICKET_80MM)),
            'productos' => $productosNormalizados,
            'is_express' => $request->boolean('is_express'),
            'operation_uuid' => $request->input('operation_uuid') ?: $request->header('Idempotency-Key'),
        ]);

        $esExpress = $request->boolean('is_express');
        $esReparto = $request->input('tipo_entrega') === 'delivery';
        $requiereNuevaDireccion = $esReparto && ! $request->filled('cliente_direccion_id');
        $reglaDocumentoExpress = $request->input('express_tipo_cliente') === 'Empresa' ? 'digits:11' : 'digits:8';
        $claveRecibida = (string) $request->input('operation_uuid', '');
        $clienteIdOperacionPrevia = $claveRecibida !== ''
            ? (Venta::query()->where('operacion_uuid', $claveRecibida)->value('cliente_id')
                ?? Pedido::query()->where('operacion_uuid', $claveRecibida)->value('cliente_id'))
            : null;

        $request->validate([

            'cliente_id' => ['required'],

            'tipo_entrega' => ['required', Rule::in(['planta', 'delivery'])],

            'tipo_comprobante' => ['required', Rule::in(TipoComprobante::habilitados())],

            'formato_comprobante' => ['required', Rule::in(FormatoComprobante::habilitados())],

            'metodoPago' => ['required', Rule::in(['EFECTIVO', 'YAPE', 'PLIN', 'TRANSFERENCIA', 'CREDITO'])],

            'nro_operacion_pago' => [
                'nullable', 'string', 'min:3', 'max:32', 'regex:/^[A-Z0-9-]+$/',
                Rule::requiredIf($requiereOperacion),
                Rule::prohibitedIf(! $requiereOperacion),
            ],

            'productos' => ['required', 'array', 'min:1'],

            'productos.*.id' => ['required', 'integer', 'distinct', 'exists:productos,id'],

            'productos.*.cantidad' => ['required', 'integer', 'min:0'],

            'cliente_direccion_id' => ['nullable', 'integer', 'exists:cliente_direcciones,id'],

            'direccion_alias' => [Rule::requiredIf($requiereNuevaDireccion), 'nullable', 'string', 'max:50'],

            'direccion_envio' => [Rule::requiredIf($requiereNuevaDireccion), 'nullable', 'string', 'max:500'],

            'referencia_entrega' => ['nullable', 'string', 'max:500'],

            'nota_adicional' => ['nullable', 'string', 'max:1000'],

            'zona_reparto_id' => ['nullable', 'integer', Rule::exists('zonas_reparto', 'id')->where('activo', true)],

            'zona_sugerida' => [Rule::requiredIf($requiereNuevaDireccion && ! $request->filled('zona_reparto_id')), 'nullable', 'string', 'max:150'],

            'is_express' => ['required', 'boolean'],

            'operation_uuid' => ['nullable', 'uuid'],

            'express_tipo_cliente' => [Rule::requiredIf($esExpress), 'nullable', Rule::in(['Persona', 'Empresa'])],

            'express_nombre' => [Rule::requiredIf($esExpress), 'nullable', 'string', 'max:255'],

            'express_dni' => [
                Rule::requiredIf($esExpress), 'nullable', 'numeric', $reglaDocumentoExpress,
                ReglaEmpresa::unica('clientes', 'documento')->ignore($clienteIdOperacionPrevia),
            ],

            'express_telefono' => [Rule::requiredIf($esExpress && $esReparto), 'nullable', 'digits:9'],

            'express_telefono_whatsapp' => ['nullable', 'digits:9'],

            'express_email' => [
                'nullable', 'email', 'max:255',
                ReglaEmpresa::unica('clientes', 'email')->ignore($clienteIdOperacionPrevia),
            ],

        ], [
            'tipo_comprobante.in' => 'Por ahora solo está disponible la Nota de venta interna. Boleta y Factura se habilitarán con la futura integración electrónica.',
            'formato_comprobante.in' => 'Por ahora solo está disponible el formato Ticket térmico 80 mm.',
            'metodoPago.in' => 'Selecciona Efectivo, Yape, Plin, Transferencia o Crédito.',
            'nro_operacion_pago.required' => 'El número de operación o referencia es obligatorio para este medio de pago.',
            'nro_operacion_pago.prohibited' => 'Efectivo y Crédito no deben incluir número de operación.',
            'nro_operacion_pago.regex' => 'El número de operación solo puede contener letras, números y guiones.',
            'nro_operacion_pago.min' => 'El número de operación debe tener al menos 3 caracteres.',
            'nro_operacion_pago.max' => 'El número de operación no puede superar los 32 caracteres.',
            'direccion_envio.required' => 'Ingresa la dirección donde se entregará el pedido.',
            'direccion_alias.required' => 'Indica un alias para la nueva dirección.',
            'zona_sugerida.required' => 'Describe la zona o sector cuando no figure en el catálogo.',
            'express_dni.digits' => 'El documento no tiene la cantidad de dígitos correspondiente a su tipo.',
            'express_dni.unique' => 'Este documento ya pertenece a un cliente registrado. Búscalo antes de continuar.',
            'express_telefono.required' => 'El teléfono es obligatorio para coordinar una entrega Express.',
            'express_telefono_whatsapp.digits' => 'El número de WhatsApp debe contener exactamente 9 dígitos.',
        ]);

        $pago = MetodoPago::desdeOpcion($opcionPago);

        $usuarioId = Auth::id();
        if (! $usuarioId) {
            abort(401, 'La venta requiere un usuario responsable autenticado.');
        }

        $sedeAlcance = $this->validarAlcanceComercial($request);
        if ($sedeAlcance !== null) {
            $request->attributes->set('venta_sede_alcance', $sedeAlcance);
        }

        $claveOperacion = (string) ($request->input('operation_uuid') ?: Str::uuid());
        $request->merge(['operation_uuid' => $claveOperacion]);

        try {
            $reclamo = $this->idempotencia->reclamar(
                $request->user(),
                $claveOperacion,
                $this->payloadIdempotencia($request),
            );
        } catch (IdempotenciaOperacionException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
                'code' => $exception->codigo,
            ], 409)->header('Idempotency-Key', $claveOperacion);
        }

        if ($reclamo['respuesta']) {
            return $reclamo['respuesta'];
        }

        /** @var OperacionIdempotente $operacionIdempotente */
        $operacionIdempotente = $reclamo['registro'];

        if ($request->input('tipo_entrega') === 'delivery') {
            try {
                $respuesta = $this->registrarPedidoReparto($request, $pago, $usuarioId);
            } catch (Throwable $exception) {
                $this->idempotencia->fallar($operacionIdempotente);
                throw $exception;
            }

            if ($respuesta->isSuccessful()) {
                $activacion = $this->activarAccesoExpressPendiente($request);
                if ($activacion !== null) {
                    $contenido = $respuesta->getData(true);
                    $contenido['cliente_acceso_app'] = $activacion;
                    $contenido['message'] .= $activacion['invitacion_enviada']
                        ? ' Enviamos al cliente un enlace para activar su acceso móvil.'
                        : ' Su acceso móvil queda pendiente hasta registrar un correo y enviar la activación.';
                    $respuesta->setData($contenido);
                }

                return $this->idempotencia->completar($operacionIdempotente, $respuesta);
            }

            $this->idempotencia->fallar($operacionIdempotente);

            return $respuesta;
        }

        $sedeOperativa = $this->sedesOperativas->resolverDesdeRequest($request);
        if (! $sedeOperativa) {
            $mensaje = 'Tu cuenta no tiene una sede operativa activa para registrar ventas.';
            $this->idempotencia->fallar($operacionIdempotente);

            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $mensaje, 'data' => null], 409)
                : redirect()->back()->with('error', $mensaje);
        }

        if (! $this->cierreCajaService->cajaAbiertaDeSede($sedeOperativa)) {
            $mensaje = "Debe abrir la caja de {$sedeOperativa->nombre} antes de registrar ventas.";
            $this->idempotencia->fallar($operacionIdempotente);

            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $mensaje, 'data' => null], 409)
                : redirect()->back()->with('error', $mensaje);
        }

        try {
            $resultado = $this->ventasInmediatas->registrar($request->user(), $sedeOperativa, [
                'operacion_uuid' => $claveOperacion,
                'cliente_id' => $request->input('cliente_id'),
                'is_express' => $request->boolean('is_express'),
                'express_tipo_cliente' => $request->input('express_tipo_cliente'),
                'express_nombre' => $request->input('express_nombre'),
                'express_dni' => $request->input('express_dni'),
                'express_telefono' => $request->input('express_telefono'),
                'express_telefono_whatsapp' => $request->input('express_telefono_whatsapp'),
                'express_email' => $request->input('express_email'),
                'sede_id' => $sedeAlcance,
                'tipo_comprobante' => $request->input('tipo_comprobante', 'NOTA_VENTA'),
                'formato_comprobante' => $request->input('formato_comprobante', FormatoComprobante::TICKET_80MM),
                'tipo_entrega' => 'planta',
                'metodo_pago' => $pago['metodo_pago'],
                'pasarela_pago' => $pago['pasarela_pago'],
                'nro_operacion_pago' => $request->input('nro_operacion_pago'),
                'fecha_limite_credito' => $request->input('fecha_limite_credito'),
                'productos' => $request->input('productos', []),
            ]);

            if ($resultado['cliente_express_id']) {
                $request->attributes->set('cliente_express_creado_id', $resultado['cliente_express_id']);
            }
            $activacion = $this->activarAccesoExpressPendiente($request);

            return $this->idempotencia->completar($operacionIdempotente, response()->json([
                'success' => true,
                'message' => 'Pedido registrado y procesado con éxito.',
                'venta_id' => $resultado['venta']->getKey(),
                'numero_nota' => $resultado['numero_nota'],
                'tipo_comprobante' => $resultado['venta']->tipo_comprobante,
                'formato_comprobante' => $resultado['venta']->formato_comprobante,
                'comprobante_url' => route('ventas.ticket', $resultado['venta']),
                'cliente_acceso_app' => $activacion,
            ], 201));
        } catch (Throwable $exception) {
            $this->idempotencia->fallar($operacionIdempotente);

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Error al procesar el pedido: '.$exception->getMessage(),
                ], 422);
            }

            return redirect()->back()->with('error', 'Error en el despacho: '.$exception->getMessage());
        }

    }

    /**
     * Ruta POS: crea un pedido pendiente para planificación, sin generar venta,
     * caja, ticket, lote, asignación ni salida definitiva de stock.
     *
     * @param  array{metodo_pago: string, pasarela_pago: string|null}  $pago
     */
    private function registrarPedidoReparto(Request $request, array $pago, int $usuarioId)
    {
        try {
            $pedido = DB::transaction(function () use ($request, $pago, $usuarioId): Pedido {
                $clienteId = $this->resolverClienteId($request, $usuarioId);
                $cliente = Cliente::query()->lockForUpdate()->findOrFail($clienteId);

                return $this->pedidoService->crear($cliente, [
                    'cliente_direccion_id' => $request->integer('cliente_direccion_id') ?: null,
                    'productos' => $request->input('productos', []),
                    'tipo_comprobante' => $request->input('tipo_comprobante', 'NOTA_VENTA'),
                    'formato_comprobante' => $request->input('formato_comprobante', FormatoComprobante::TICKET_80MM),
                    'metodo_pago' => $pago['metodo_pago'],
                    'pasarela_pago' => $pago['pasarela_pago'],
                    'nro_operacion' => $request->input('nro_operacion_pago'),
                    'direccion_envio' => trim((string) $request->input('direccion_envio')),
                    'referencia_entrega' => filled($request->input('referencia_entrega'))
                        ? trim((string) $request->input('referencia_entrega'))
                        : null,
                    'nota_adicional' => filled($request->input('nota_adicional'))
                        ? trim((string) $request->input('nota_adicional'))
                        : null,
                    'zona_reparto_id' => $request->integer('zona_reparto_id') ?: null,
                    'operacion_uuid' => $request->input('operation_uuid'),
                ], Pedido::ORIGEN_POS, $usuarioId);
            }, 3);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (RuntimeException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
                'data' => null,
            ], 422);
        } catch (Throwable $exception) {
            Log::error('No fue posible crear el pedido de reparto desde el POS.', [
                'usuario_id' => $usuarioId,
                'exception' => $exception,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'No fue posible crear el pedido de reparto. Inténtalo nuevamente.',
                'data' => null,
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => "{$pedido->codigo_comprobante} fue creado y enviado a planificación de reparto.",
            'tipo_operacion' => 'pedido_reparto',
            'pedido_id' => $pedido->id,
            'codigo_pedido' => $pedido->codigo_comprobante,
            'estado_entrega' => DeliveryService::PENDIENTE,
            'tipo_comprobante' => $pedido->tipo_comprobante,
            'formato_comprobante' => $pedido->formato_comprobante,
            'lote_id' => null,
            'venta_id' => null,
            'redirect_url' => route('pedidos.index', ['estado' => DeliveryService::PENDIENTE]),
        ], 201);
    }

    /** @return array<string, mixed> */
    private function payloadIdempotencia(Request $request): array
    {
        $productos = collect($request->input('productos', []))
            ->filter(fn (array $producto): bool => (int) ($producto['cantidad'] ?? 0) > 0)
            ->map(fn (array $producto): array => [
                'id' => (int) ($producto['id'] ?? $producto['producto_id'] ?? 0),
                'cantidad' => (int) ($producto['cantidad'] ?? 0),
            ])
            ->sortBy('id')
            ->values()
            ->all();

        return [
            'cliente_id' => (string) $request->input('cliente_id'),
            'is_express' => $request->boolean('is_express'),
            'express_tipo_cliente' => $request->input('express_tipo_cliente'),
            'express_nombre' => $request->input('express_nombre'),
            'express_dni' => $request->input('express_dni'),
            'express_telefono' => $request->input('express_telefono'),
            'express_email' => $request->input('express_email'),
            'tipo_entrega' => $request->input('tipo_entrega'),
            'tipo_comprobante' => $request->input('tipo_comprobante'),
            'formato_comprobante' => $request->input('formato_comprobante'),
            'metodo_pago' => $request->input('metodoPago'),
            'nro_operacion_pago' => $request->input('nro_operacion_pago'),
            'fecha_limite_credito' => $request->input('fecha_limite_credito'),
            'cliente_direccion_id' => $request->integer('cliente_direccion_id') ?: null,
            'direccion_alias' => $request->input('direccion_alias'),
            'direccion_envio' => $request->input('direccion_envio'),
            'referencia_entrega' => $request->input('referencia_entrega'),
            'nota_adicional' => $request->input('nota_adicional'),
            'zona_reparto_id' => $request->integer('zona_reparto_id') ?: null,
            'zona_sugerida' => $request->input('zona_sugerida'),
            'direccion_predeterminada' => $request->boolean('direccion_predeterminada'),
            'productos' => $productos,
        ];
    }

    /**
     * Comprueba que la operación comercial no cruce sucursales. Devuelve la
     * sede que debe forzarse (clientes express) o null cuando el usuario tiene
     * visión consolidada.
     */
    private function validarAlcanceComercial(Request $request): ?int
    {
        $actor = $request->user();
        $sedeFiltro = $actor instanceof User ? $this->sedesOperativas->sedeFiltro($actor) : null;
        if ($sedeFiltro === null) {
            return null;
        }

        if ($sedeFiltro <= 0) {
            throw ValidationException::withMessages([
                'cliente_id' => 'Su cuenta no tiene una sucursal activa asignada.',
            ]);
        }

        if (! $request->boolean('is_express')) {
            $cliente = Cliente::query()->where('estado', true)->find((int) $request->input('cliente_id'));
            if (! $cliente || (int) $cliente->sede_id !== $sedeFiltro) {
                throw ValidationException::withMessages([
                    'cliente_id' => 'El cliente seleccionado no pertenece a su sucursal.',
                ]);
            }
        }

        $zonaId = $request->integer('zona_reparto_id') ?: null;
        if ($zonaId !== null
            && ! ZonaReparto::query()->whereKey($zonaId)->where('sede_id', $sedeFiltro)->exists()) {
            throw ValidationException::withMessages([
                'zona_reparto_id' => 'La zona seleccionada pertenece a otra sucursal.',
            ]);
        }

        return $sedeFiltro;
    }

    private function resolverClienteId(Request $request, int $usuarioId): int
    {
        $sedeAlcance = $request->attributes->get('venta_sede_alcance');
        $sedeAlcance = is_numeric($sedeAlcance) ? (int) $sedeAlcance : null;

        if ($request->boolean('is_express')) {
            $email = mb_strtolower(trim((string) $request->input('express_email')));
            $nuevoCliente = Cliente::create([
                'tipo_cliente' => $request->input('express_tipo_cliente'),
                'nombre' => $request->input('express_nombre'),
                'documento' => $request->input('express_dni'),
                'telefono' => $request->input('express_telefono'),
                'telefono_whatsapp' => $request->input('express_telefono_whatsapp') ?: null,
                'email' => $email !== '' ? $email : null,
                'direccion' => null,
                'referencia' => null,
                'sede_id' => $sedeAlcance,
                'estado' => true,
                'password' => Str::random(64),
                'acceso_app_estado' => Cliente::ACCESO_PENDIENTE,
                'acceso_app_activado_at' => null,
                'creado_como_express' => true,
            ]);
            $request->attributes->set('cliente_express_creado_id', $nuevoCliente->getKey());

            Actividad::registrar(
                'cliente',
                'Nuevo cliente express',
                "{$nuevoCliente->nombre} fue registrado durante una operación comercial",
                $usuarioId,
                $nuevoCliente->sede_id !== null ? (int) $nuevoCliente->sede_id : null,
                Cliente::class,
                (int) $nuevoCliente->id,
                null,
                ['tipo_cliente' => $nuevoCliente->tipo_cliente, 'sede_id' => $nuevoCliente->sede_id],
            );

            $clienteId = (int) $nuevoCliente->id;
        } else {
            $clienteId = (int) Cliente::query()->where('estado', true)
                ->when($sedeAlcance !== null, fn ($query) => $query->where('sede_id', $sedeAlcance))
                ->findOrFail((int) $request->input('cliente_id'))->id;
        }

        if ($request->input('tipo_entrega') === 'delivery' && ! $request->filled('cliente_direccion_id')) {
            $cliente = Cliente::query()->findOrFail($clienteId);
            $direccion = $this->territorios->crearDireccion($cliente, [
                'alias' => $request->input('direccion_alias'),
                'direccion' => $request->input('direccion_envio'),
                'referencia' => $request->input('referencia_entrega'),
                'zona_reparto_id' => $request->integer('zona_reparto_id') ?: null,
                'zona_sugerida' => $request->input('zona_sugerida'),
                'es_predeterminada' => $request->boolean('direccion_predeterminada', $request->boolean('is_express')),
            ], $usuarioId);
            $request->merge(['cliente_direccion_id' => $direccion->id]);
        }

        return $clienteId;
    }

    /** @return array{estado:string,invitacion_enviada:bool}|null */
    private function activarAccesoExpressPendiente(Request $request): ?array
    {
        $clienteId = $request->attributes->get('cliente_express_creado_id');
        if (! is_numeric($clienteId)) {
            return null;
        }

        $cliente = Cliente::query()->find((int) $clienteId);
        if (! $cliente) {
            return null;
        }

        try {
            $enviada = $this->activacionClientes->enviarInvitacion(
                $cliente,
                $request->user(),
                $request->ip(),
            );
        } catch (Throwable $exception) {
            Log::warning('La operación comercial terminó, pero no se pudo programar la activación del cliente.', [
                'cliente_id' => $cliente->getKey(),
                'exception' => $exception,
            ]);
            $enviada = false;
        }

        return [
            'estado' => Cliente::ACCESO_PENDIENTE,
            'invitacion_enviada' => $enviada,
        ];
    }

    /**
     * Procesa el Cierre de Caja filtrando ventas estrictamente por fecha y turno.
     */
    public function abrirCaja(Request $request)
    {
        $data = $request->validate([
            'turno' => ['required', 'in:mañana,tarde'],
            'monto_inicial' => ['required', 'numeric', 'min:0'],
        ]);

        $usuario = $request->user();
        $sede = $this->sedesOperativas->resolverDesdeRequest($request);
        if (! $sede) {
            return back()->withInput()->with('error', 'Tu cuenta no tiene una sede operativa activa para abrir caja.');
        }

        try {
            $caja = $this->cierreCajaService->abrirCaja($sede, $usuario, $data['turno'], (float) $data['monto_inicial']);
            Actividad::registrar(
                'cierre_caja',
                'Apertura de caja',
                "Caja #{$caja->id} de {$sede->nombre}, turno {$data['turno']}, abierta con S/ {$data['monto_inicial']} por {$usuario->usuario}.",
                sedeId: (int) $sede->getKey(),
                sujetoType: CierreCaja::class,
                sujetoId: (int) $caja->id,
                nuevos: ['estado' => 'ABIERTO', 'turno' => $data['turno'], 'monto_inicial' => (float) $data['monto_inicial']],
            );
        } catch (RuntimeException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return back()->with('success', "Caja de {$sede->nombre} abierta para el turno {$data['turno']}.");
    }

    public function registrarAbono(RegistrarAbonoRequest $request, int $id)
    {
        $sede = $this->sedesOperativas->resolverDesdeRequest($request);
        if (! $sede) {
            return back()->withInput()->with('error', 'Tu cuenta no tiene una sede operativa activa para registrar cobranzas.');
        }

        try {
            $resultado = $this->cobranzaService->registrarAbono(
                $id,
                $request->user(),
                $sede,
                $request->validated(),
            );
        } catch (RuntimeException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return back()->with(
            'success',
            $resultado['pago_total']
                ? 'Pago total registrado. La venta quedó CANCELADA y el comprobante ya está disponible en la app.'
                : 'Abono aplicado correctamente. Saldo pendiente: S/ '.number_format($resultado['saldo'], 2)
        );
    }

    public function anular(Request $request, int $id)
    {
        abort_unless($request->user()?->can('anular ventas'), 403);
        $data = $request->validate(['justificacion' => ['required', 'string', 'min:10', 'max:1000']]);

        try {
            $this->anularVenta($id, $data, $request);
        } catch (RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Venta anulada y existencias revertidas.');
    }

    private function anularVenta(int $id, array $data, Request $request): void
    {
        DB::transaction(function () use ($id, $data, $request): void {
            $venta = Venta::with(['cierreCaja', 'detalles.producto.insumos'])->lockForUpdate()->findOrFail($id);
            $this->accesoComercial->autorizarOperacionVenta($request->user(), $venta);
            if (strtoupper($venta->estadoVenta) === 'ANULADO') {
                throw new RuntimeException('La venta ya fue anulada.');
            }
            foreach ($venta->detalles as $detalle) {
                $this->productoLotes->reintegrar(
                    $detalle->producto,
                    (float) $detalle->cantidad,
                    $detalle->lote_producto_id,
                    "Anulación venta #{$venta->id}",
                    (int) $request->user()->getKey(),
                    'VENTA',
                    (int) $venta->id,
                );
            }
            $envasesPorTipo = $venta->detalles->groupBy(fn ($detalle) => (int) ($detalle->producto?->tipo_envase_id ?: 0))
                ->map(fn ($detalles) => (int) $detalles->sum(fn ($detalle): float => (float) $detalle->cantidad * ($detalle->producto?->cantidadEnvasesPorUnidad() ?? 0)))
                ->filter();
            foreach ($envasesPorTipo as $tipoOriginal => $envases) {
                $tipoEnvaseId = (int) ($tipoOriginal ?: $this->envaseService->tipoPredeterminado()->id);
                $cliente = Cliente::lockForUpdate()->findOrFail($venta->cliente_id);

                if ($this->envaseService->generaCustodia($tipoEnvaseId)) {
                    $saldoTipo = (int) $cliente->envasesPorTipo()->where('tipo_envase_id', $tipoEnvaseId)->value('cantidad');
                    $retorno = min($envases, $saldoTipo);
                    if ($retorno > 0) {
                        $this->envaseService->ajustarCustodiaCliente($cliente, $tipoEnvaseId, -$retorno);
                    }
                } else {
                    // Envase descartable: no había custodia que revertir, pero al
                    // anular la venta las unidades vuelven físicamente a la planta.
                    $retorno = $envases;
                }

                if ($retorno <= 0) {
                    continue;
                }

                $planta = $this->envaseService->inventarioPlanta($tipoEnvaseId);
                $this->loteInventarioService->registrarIngresoConLote(
                    $planta,
                    $retorno,
                    "Reversión de envases por anulación de venta #{$venta->id}",
                    'ANULACION-VENTA-'.$venta->id.'-'.now()->format('YmdHisv'),
                    (int) $request->user()->getKey(),
                    (float) $planta->precio_unitario,
                    'ENTREGA',
                    'VENTA',
                    $venta->id,
                );
                MovimientoEnvase::create([
                    'tipo_envase_id' => $tipoEnvaseId,
                    'cliente_id' => $cliente->id, 'user_id' => $request->user()->getKey(), 'tipo_movimiento' => 'ANULACION_VENTA',
                    'cantidad' => $retorno, 'origen' => 'CLIENTE', 'destino' => 'RACK_LLENO', 'observacion' => $data['justificacion'],
                ]);
            }
            $venta->update(['estadoVenta' => 'ANULADO', 'motivo_anulacion' => $data['justificacion'], 'anulada_at' => now()]);
            $venta->deuda?->update(['saldo' => 0, 'estado' => 'ANULADA']);
            Actividad::registrar(
                'anulacion',
                'Venta anulada',
                "Venta #{$venta->id}: {$data['justificacion']}",
                sedeId: $venta->cierreCaja?->sede_id !== null ? (int) $venta->cierreCaja->sede_id : null,
                sujetoType: Venta::class,
                sujetoId: (int) $venta->id,
                anteriores: ['estadoVenta' => 'ACTIVA'],
                nuevos: ['estadoVenta' => 'ANULADO', 'motivo_anulacion' => $data['justificacion']],
            );
        });
    }

    public function procesarCierre(Request $request)
    {
        $data = $request->validate([
            'caja_id_previsualizada' => ['required', 'integer', 'min:1'],
            'efectivo_esperado_previsualizado' => ['required', 'numeric', 'min:0'],
            'total_real_entregado' => ['required', 'numeric', 'min:0'],
            'observaciones' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $sede = $this->sedesOperativas->resolverDesdeRequest($request);
            if (! $sede) {
                throw new RuntimeException('Tu cuenta no tiene una sede operativa activa para cerrar caja.');
            }

            $cierre = DB::transaction(function () use ($data, $request, $sede): CierreCaja {
                $caja = CierreCaja::query()
                    ->abierta()
                    ->where('sede_id', $sede->getKey())
                    ->lockForUpdate()
                    ->first();
                if (! $caja) {
                    throw new RuntimeException("No existe una caja abierta en {$sede->nombre} para cerrar.");
                }
                if ((int) $data['caja_id_previsualizada'] !== (int) $caja->getKey()) {
                    throw new RuntimeException('La caja activa cambió. Actualice el resumen antes de cerrar.');
                }

                $resumen = $this->cierreCajaService->calcularTotales($caja);
                $esperadoFisico = (float) $caja->monto_inicial + $resumen['efectivo'];
                if (abs((float) $data['efectivo_esperado_previsualizado'] - $esperadoFisico) >= 0.01) {
                    throw new RuntimeException('La caja recibió nuevas operaciones. Revise el resumen actualizado y vuelva a contar el efectivo.');
                }
                $descuadre = round((float) $data['total_real_entregado'] - $esperadoFisico, 2);
                $estadoCaja = $descuadre === 0.0
                    ? 'Caja cuadrada perfectamente.'
                    : ($descuadre > 0
                        ? 'Sobrante de S/ '.number_format($descuadre, 2)
                        : 'Faltante de S/ '.number_format(abs($descuadre), 2));

                $caja->update([
                    'fecha_cierre' => optional($caja->abierto_at)->timezone('America/Lima')->toDateString()
                        ?? now('America/Lima')->toDateString(),
                    'total_efectivo' => $resumen['efectivo'],
                    'total_yape_plin' => $resumen['digital'],
                    'total_yape' => $resumen['yape'],
                    'total_plin' => $resumen['plin'],
                    'total_transferencia' => $resumen['transferencia'],
                    'total_credito' => $resumen['credito'],
                    'total_sistema' => $resumen['total_sistema'],
                    'total_real_entregado' => $data['total_real_entregado'],
                    'descuadrado' => $descuadre,
                    'observaciones' => $data['observaciones'] ?? null,
                    'estado' => 'CERRADO',
                    'cerrado_at' => now(),
                    'cerrado_por_user_id' => $request->user()->getKey(),
                ]);

                Actividad::registrar(
                    'cierre_caja',
                    'Cierre de Caja - Turno '.strtoupper($caja->turno),
                    "Caja #{$caja->id} de {$sede->nombre} cerrada por {$request->user()->usuario} con S/ ".number_format((float) $data['total_real_entregado'], 2).". {$estadoCaja}",
                    sedeId: (int) $sede->getKey(),
                    sujetoType: CierreCaja::class,
                    sujetoId: (int) $caja->id,
                    anteriores: ['estado' => 'ABIERTO'],
                    nuevos: [
                        'estado' => 'CERRADO',
                        'total_real_entregado' => (float) $data['total_real_entregado'],
                        'descuadrado' => $descuadre,
                    ],
                );

                return $caja;
            }, 3);
        } catch (RuntimeException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->back()->with([
            'success' => 'Cierre de caja del turno '.strtoupper($cierre->turno).' procesado con éxito.',
            'descargar_cierre_id' => $cierre->id,
        ]);
    }

    /**
     * Entrega al modal un corte actualizado de la caja autenticada.
     */
    public function resumenCajaActiva(Request $request)
    {
        $sede = $this->sedesOperativas->resolverDesdeRequest($request);
        $caja = $sede ? $this->cierreCajaService->cajaAbiertaDeSede($sede) : null;

        if (! $caja) {
            return response()->json([
                'success' => false,
                'message' => $sede
                    ? "No existe una caja abierta en {$sede->nombre}."
                    : 'Tu cuenta no tiene una sede operativa activa.',
                'data' => null,
            ], 409);
        }

        return response()->json([
            'success' => true,
            'message' => 'Resumen de caja actualizado.',
            'data' => $this->cierreCajaService->resumenParaCierre($caja),
        ]);
    }

    /**
     * Muestra el ticket de una venta específica para impresión.
     */
    public function ticket(Request $request, int $id)
    {
        // Cargar la venta con sus relaciones necesarias para el ticket
        $venta = Venta::with([
            'cliente',
            'user', // Vendedor o cajero
            'cobradoPor',
            'deuda',
            'cierreCaja',
            'detalles.producto', // Detalles de la venta y el producto asociado a cada detalle
        ])->findOrFail($id);

        $this->accesoComercial->autorizarLecturaVenta($request->user(), $venta);

        abort_unless($venta->user, 409, 'La venta no tiene un usuario responsable asociado.');

        // Obtener configuración de la empresa
        $empresa = app(EmpresaActual::class)->modelo();

        // Retornar la vista del ticket pasando la venta y la empresa
        return view('ventas.ticket', compact('venta', 'empresa'));
    }

    /**
     * Genera y descarga el reporte PDF del cierre de caja según su fecha y turno.
     */
    public function descargarPdfCierre(Request $request, int $id)
    {
        $cierre = CierreCaja::with(['usuario:id,usuario', 'cerradoPor:id,usuario', 'sede:id,nombre'])->findOrFail($id);
        $this->accesoComercial->autorizarLecturaCierre($request->user(), $cierre);
        abort_unless($cierre->usuario, 409, 'El cierre no tiene un usuario responsable asociado.');
        $resumen = $this->cierreCajaService->calcularTotales($cierre);
        $ventas = $resumen['ventas'];
        $abonos = $resumen['abonos'];

        $empresa = app(EmpresaActual::class)->modelo();
        $pdf = Pdf::loadView('ventas.pdf_cierre', compact('cierre', 'ventas', 'abonos', 'empresa'));

        return $pdf->download("Cierre_Caja_#{$cierre->id}_{$cierre->fecha_cierre}_{$cierre->turno}.pdf");
    }

    /**
     * Genera un informe gerencial de todos los cierres finalizados del día.
     * No crea ni altera cierres operativos.
     */
    public function descargarPdfCierreDiario(Request $request)
    {
        $data = $request->validate([
            'fecha' => ['required', 'date'],
        ]);
        $fecha = Carbon::parse($data['fecha'], 'America/Lima')->startOfDay();
        $sede = $this->sedesOperativas->resolverDesdeRequest($request);
        if (! $sede) {
            return back()->with('error', 'Tu cuenta no tiene una sede operativa activa para generar el cierre diario.');
        }
        $consolidado = $this->cierreCajaService->consolidarDia($fecha, $sede);

        if ($consolidado['cierres']->isEmpty()) {
            return back()->with('error', 'No existen cierres finalizados para la fecha seleccionada.');
        }

        $empresa = app(EmpresaActual::class)->modelo();
        $generadoPor = $request->user();
        $pdf = Pdf::loadView('ventas.pdf_cierre_diario', compact('consolidado', 'empresa', 'generadoPor'));

        return $pdf->download("Cierre_Diario_{$fecha->format('Y-m-d')}.pdf");
    }

    /**
     * API: Devuelve las Notas de Venta o comprobantes de un cliente en específico.
     */
    public function misComprobantes(Request $request)
    {
        $ventas = Venta::query()
            ->comprobanteDisponible()
            ->where('cliente_id', $request->user()->id)
            ->with(['user:id,usuario', 'cobradoPor:id,usuario'])
            ->orderBy('fechaVenta', 'desc')
            ->get()
            ->map(function ($venta) {
                return [
                    'id' => $venta->id,
                    'numero_comprobante' => $venta->serie.'-'.str_pad($venta->correlativo, 5, '0', STR_PAD_LEFT),
                    'fecha_emision' => Carbon::parse($venta->fechaVenta)->format('d M Y'),
                    'total' => $venta->total,
                    'estado_pago' => $venta->estadoVenta,
                    'metodo_pago' => $venta->metodoPago,
                    'pasarela_pago' => $venta->pasarela_pago,
                    'nro_operacion' => $venta->nro_operacion_pago,
                    'canal_distribucion' => $venta->canal_etiqueta,
                    'procesado_por' => $venta->user?->usuario ?? 'Operador histórico no disponible',
                    'cobrado_por' => $venta->cobradoPor?->usuario,
                    'disponible_desde' => $venta->comprobante_disponible_at?->toIso8601String(),
                    'pdf_url' => url('/api/ventas/pdf/'.$venta->id),
                    'pdf_path' => '/api/ventas/pdf/'.$venta->id,
                ];
            });

        return response()->json([
            'success' => true,
            'message' => 'Comprobantes obtenidos.',
            'data' => $ventas,
        ]);
    }

    /**
     * API: Genera y visualiza (stream) el PDF del ticket.
     */
    /**
     * API: Genera y visualiza (stream) el PDF del ticket.
     */
    public function descargarPdf(Request $request, $id)
    {
        $venta = Venta::query()
            ->comprobanteDisponible()
            ->with(['cliente', 'detalles.producto', 'user', 'cobradoPor', 'deuda'])
            ->where('cliente_id', $request->user()->id)
            ->findOrFail($id);
        abort_unless($venta->user, 409, 'La venta no tiene un usuario responsable asociado.');
        $empresa = app(EmpresaActual::class)->modelo();

        // 1. CONVERTIR EL LOGO A BASE64 PARA DOMPDF
        $logoBase64 = null;
        if ($empresa && $empresa->logo) {
            $logoPath = storage_path('app/public/'.$empresa->logo);

            if (file_exists($logoPath)) {
                $logoData = file_get_contents($logoPath);
                $type = pathinfo($logoPath, PATHINFO_EXTENSION);
                $logoBase64 = 'data:image/'.$type.';base64,'.base64_encode($logoData);
            }
        }

        // Utilizamos la vista existente de tickets pasando también $logoBase64
        $pdf = Pdf::loadView('ventas.ticket', compact('venta', 'empresa', 'logoBase64'));

        // Customizamos el tamaño de papel para ticketera de 80mm de ancho
        $pdf->setPaper([0, 0, 226.77, 800], 'portrait');

        return $pdf->stream('comprobante_'.$venta->id.'.pdf');
    }
}
