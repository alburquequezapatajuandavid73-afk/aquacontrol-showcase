<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Models\IncidenciaReparto;
use App\Models\RepartoLote;
use App\Services\DeliveryService;
use App\Support\DestinoPedido;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

final class RepartidorController extends Controller
{
    public function __construct(private readonly DeliveryService $delivery) {}

    public function lotes(Request $request): JsonResponse
    {
        $lotes = RepartoLote::query()
            ->with('repartidor')
            ->with(['entregas' => fn ($query) => $query
                ->whereIn('estado', ['ASIGNADO', 'EN_RUTA'])
                ->with(['pedido.cliente', 'pedido.sede', 'pedido.zonaReparto', 'pedido.detalles.producto', 'incidencias'])
                ->orderBy('id')])
            ->withCount([
                'entregas as total_pedidos',
                'entregas as pedidos_completados' => fn ($query) => $query
                    ->whereIn('estado', ['ENTREGADO', 'CON_INCIDENCIA']),
            ])
            ->where('repartidor_id', $request->user()->getKey())
            ->whereIn('estado', [RepartoLote::ASIGNADO, RepartoLote::EN_RUTA])
            ->latest('asignado_at')
            ->get()
            ->map(fn (RepartoLote $lote): array => $this->datosLote($lote));

        return response()->json(['success' => true, 'message' => 'Lotes de reparto obtenidos.', 'data' => $lotes]);
    }

    public function historial(Request $request): JsonResponse
    {
        $data = $request->validate([
            'periodo' => ['nullable', Rule::in(['hoy', 'semana', 'todos'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $periodo = $data['periodo'] ?? 'hoy';
        $query = Delivery::query()
            ->with(['pedido.cliente', 'pedido.sede', 'pedido.zonaReparto', 'pedido.detalles.producto', 'incidencias.detalle.producto', 'lote'])
            ->where('repartidor_id', $request->user()->getKey())
            ->whereIn('estado', ['ENTREGADO', 'CON_INCIDENCIA'])
            ->latest('hora_entrega');

        if ($periodo === 'hoy') {
            $query->whereDate('hora_entrega', today());
        } elseif ($periodo === 'semana') {
            $query->where('hora_entrega', '>=', now()->startOfWeek());
        }

        $pagina = $query->paginate(20)->withQueryString();
        $pedidos = collect($pagina->items())
            ->map(fn (Delivery $entrega): array => $this->datosEntrega($entrega))
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Historial de reparto obtenido.',
            'data' => $pedidos,
            'meta' => [
                'current_page' => $pagina->currentPage(),
                'last_page' => $pagina->lastPage(),
                'per_page' => $pagina->perPage(),
                'total' => $pagina->total(),
            ],
        ]);
    }

    public function resumen(Request $request): JsonResponse
    {
        $repartidor = $request->user()->load([
            'sede', 'zonasReparto', 'ultimaUbicacionReparto',
            'lotePendiente.entregas.pedido.detalles', 'loteEnRuta',
        ]);
        $repartidorId = (int) $repartidor->getKey();
        $hoy = today();
        $entregados = Delivery::query()->where('repartidor_id', $repartidorId)
            ->where('estado', 'ENTREGADO')->whereDate('hora_entrega', $hoy)->count();
        $incidencias = Delivery::query()->where('repartidor_id', $repartidorId)
            ->where('estado', 'CON_INCIDENCIA')->whereDate('hora_entrega', $hoy)->count();
        $pendientes = Delivery::query()->where('repartidor_id', $repartidorId)
            ->whereIn('estado', ['ASIGNADO', 'EN_RUTA'])->count();
        $efectivoPendiente = Delivery::query()
            ->join('pedidos', 'pedidos.id', '=', 'deliveries.pedido_id')
            ->where('deliveries.repartidor_id', $repartidorId)
            ->whereIn('deliveries.estado', ['ASIGNADO', 'EN_RUTA'])
            ->whereRaw('LOWER(pedidos.metodo_pago) = ?', ['efectivo'])
            ->sum('pedidos.total');
        $placa = RepartoLote::query()->where('repartidor_id', $repartidorId)
            ->whereIn('estado', [RepartoLote::ASIGNADO, RepartoLote::EN_RUTA])
            ->latest('asignado_at')->value('vehiculo_placa');
        $estadoReparto = $repartidor->estadoReparto();
        $unidadesLote = $repartidor->unidadesEnLotePendiente();
        $cupoRestante = $repartidor->cupoRestante();
        $principal = $repartidor->zonasReparto->firstWhere('pivot.prioridad', 'PRINCIPAL');
        $ultimaUbicacion = $repartidor->ultimaUbicacionReparto;
        $ubicacionReciente = $ultimaUbicacion?->capturado_at?->gte(
            now()->subMinutes((int) config('reparto.mapa.ubicacion_atrasada_minutos', 15))
        ) ?? false;

        return response()->json([
            'success' => true,
            'message' => 'Resumen operativo obtenido.',
            'data' => [
                'entregados_hoy' => $entregados,
                'incidencias_hoy' => $incidencias,
                'pendientes' => $pendientes,
                'efectivo_pendiente' => (float) $efectivoPendiente,
                'vehiculo_placa' => $placa ?: $repartidor->vehiculo_placa_predeterminada,
                'capacidad_vehiculo_unidades' => $repartidor->capacidad_vehiculo_unidades,
                'unidades_en_lote' => $unidadesLote,
                'cupo_restante' => $cupoRestante,
                'sede_base' => $repartidor->sede ? ['id' => $repartidor->sede->id, 'nombre' => $repartidor->sede->nombre] : null,
                'zona_principal' => $principal ? ['id' => $principal->id, 'nombre' => $principal->nombre] : null,
                'zonas_apoyo' => $repartidor->zonasReparto
                    ->where('pivot.prioridad', 'APOYO')
                    ->map(fn ($zona): array => ['id' => $zona->id, 'nombre' => $zona->nombre])->values(),
                // en_ruta → ya salió; con_lote → preparando o lleno; disponible → libre;
                // no_disponible → interruptor manual apagado o usuario inactivo.
                'estado_operativo' => match ($estadoReparto) {
                    'en_ruta' => 'en_ruta',
                    'preparando', 'lleno' => 'con_lote',
                    'libre' => 'disponible',
                    default => 'no_disponible',
                },
                'estado_reparto' => $estadoReparto,
                'disponible_reparto' => (bool) $repartidor->disponible_reparto,
                'conexion' => $ubicacionReciente ? 'ubicacion_reciente' : 'sin_conexion',
                'ultima_ubicacion_at' => $ultimaUbicacion?->capturado_at?->toISOString(),
            ],
        ]);
    }

    public function iniciar(Request $request, int $lote): JsonResponse
    {
        $resultado = $this->delivery->iniciarLote($lote, (int) $request->user()->getKey());

        return response()->json([
            'success' => true,
            'message' => 'Ruta iniciada. El lote completo está en camino.',
            'data' => $this->datosLote($resultado->load(['repartidor', 'entregas.pedido.cliente', 'entregas.pedido.sede', 'entregas.pedido.zonaReparto', 'entregas.pedido.detalles.producto'])),
        ]);
    }

    public function actualizar(Request $request, int $pedido): JsonResponse
    {
        $data = $request->validate([
            'estado_entrega' => ['required', Rule::in([DeliveryService::ENTREGADO])],
            'envases_recogidos_vacio' => ['nullable', 'integer', 'min:0'],
            'monto_cobrado' => ['nullable', 'numeric', 'min:0'],
        ]);
        Delivery::query()->where('pedido_id', $pedido)
            ->where('repartidor_id', $request->user()->getKey())
            ->where('estado', 'EN_RUTA')->firstOrFail();

        try {
            $resultado = $this->delivery->avanzar($pedido, DeliveryService::ENTREGADO, (int) $request->user()->getKey(), $data);
        } catch (RuntimeException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
                'data' => [
                    'pedido_id' => $pedido,
                    'estado' => DeliveryService::EN_RUTA,
                ],
            ], 409);
        }

        return response()->json(['success' => true, 'message' => 'Pedido entregado correctamente.', 'data' => $resultado]);
    }

    public function incidencia(Request $request, int $pedido): JsonResponse
    {
        $data = $request->validate([
            'tipo' => ['required', Rule::in(IncidenciaReparto::TIPOS)],
            'pedido_detalle_id' => ['nullable', 'integer', 'exists:pedido_detalles,id'],
            'cantidad' => ['nullable', 'integer', 'min:0'],
            'observacion' => [
                'nullable', 'string', 'max:1000', 'min:5',
                Rule::requiredIf(fn (): bool => $request->input('tipo') === IncidenciaReparto::OTRA),
            ],
        ]);
        $tipo = (string) $data['tipo'];
        $incidencia = $this->delivery->registrarIncidencia($pedido, (int) $request->user()->getKey(), $data);

        return response()->json([
            'success' => true,
            'message' => IncidenciaReparto::debeReprogramar($tipo)
                ? 'Incidencia registrada. El pedido quedó pendiente de reprogramación.'
                : 'Incidencia registrada. El pedido quedó en la bandeja de incidencias y no se reprograma automáticamente.',
            'data' => $incidencia->load('merma'),
        ], 201);
    }

    /** @return array<string, mixed> */
    private function datosLote(RepartoLote $lote): array
    {
        $unidades = (int) $lote->entregas->sum(
            fn (Delivery $entrega): int => (int) ($entrega->pedido?->detalles->sum('cantidad') ?? 0)
        );

        return [
            'id' => $lote->id,
            'estado' => $lote->estado,
            'vehiculo_placa' => $lote->vehiculo_placa,
            'asignado_at' => $lote->asignado_at?->toISOString(),
            'iniciado_at' => $lote->iniciado_at?->toISOString(),
            'unidades' => $unidades,
            'capacidad' => $lote->repartidor?->capacidad_vehiculo_unidades,
            'ultima_ubicacion' => $lote->ultimaUbicacion ? [
                'latitud' => (float) $lote->ultimaUbicacion->latitud,
                'longitud' => (float) $lote->ultimaUbicacion->longitud,
                'precision_metros' => $lote->ultimaUbicacion->precision_metros !== null ? (float) $lote->ultimaUbicacion->precision_metros : null,
                'capturado_at' => $lote->ultimaUbicacion->capturado_at?->toISOString(),
            ] : null,
            'total_pedidos' => (int) ($lote->total_pedidos ?? $lote->entregas->count()),
            'pedidos_completados' => (int) ($lote->pedidos_completados ?? 0),
            'pedidos' => $lote->entregas->map(fn (Delivery $entrega): array => $this->datosEntrega($entrega))->values(),
        ];
    }

    /** @return array<string, mixed> */
    private function datosEntrega(Delivery $entrega): array
    {
        $pedido = $entrega->pedido;
        $destino = DestinoPedido::desde($pedido);

        return [
            'pedido_id' => $pedido->id,
            'codigo' => $pedido->codigo_comprobante,
            'estado' => in_array($entrega->estado, ['ENTREGADO', 'CON_INCIDENCIA'], true)
                ? strtolower($entrega->estado)
                : $pedido->estado_entrega,
            'lote_id' => $entrega->reparto_lote_id,
            'numero_intento' => (int) $entrega->numero_intento,
            'finalizado_at' => $entrega->hora_entrega?->toISOString(),
            'cliente' => $pedido->cliente?->nombre,
            'telefono' => $pedido->cliente?->telefono,
            'telefono_whatsapp' => $pedido->cliente?->telefonoParaWhatsapp(),
            'whatsapp_internacional' => $pedido->cliente?->whatsappInternacional(),
            // Campos planos conservados para versiones móviles anteriores.
            'direccion' => $destino['direccion'],
            'direccion_alias' => $destino['alias'],
            'latitud' => $destino['latitud'],
            'longitud' => $destino['longitud'],
            'precision_metros' => $destino['precision_metros'],
            'ubicacion_fuente' => $destino['fuente'],
            'ubicacion_capturada_at' => $destino['capturada_at'],
            'estado_verificacion_territorial' => $destino['estado_verificacion'],
            'distancia_zona_km' => $destino['distancia_zona_km'],
            'radio_zona_km' => $destino['radio_zona_km'],
            'sede' => $destino['sede'],
            'zona' => $destino['zona'],
            'distrito' => $destino['distrito'],
            'sector' => $destino['sector'],
            'referencia' => $destino['referencia'],
            'destino' => $destino,
            'nota_adicional' => $pedido->nota_adicional,
            'origen' => $pedido->origen,
            'metodo_pago' => $pedido->metodo_pago,
            'pasarela_pago' => $pedido->pasarela_pago,
            'estado_pago' => $pedido->estado_pago,
            'nro_operacion' => $pedido->nro_operacion,
            'total' => (float) $pedido->total,
            'cantidad_bidones' => (int) $pedido->detalles->sum('cantidad'),
            'productos' => $pedido->detalles->map(fn ($detalle): array => [
                'detalle_id' => $detalle->id,
                'producto_id' => $detalle->producto_id,
                'nombre' => $detalle->producto?->nombreProducto,
                'cantidad' => (int) $detalle->cantidad,
                'precio_unitario' => (float) $detalle->precio,
                'subtotal' => (float) $detalle->subtotal,
            ])->values(),
            'incidencias' => $entrega->incidencias->map(fn (IncidenciaReparto $incidencia): array => [
                'tipo' => $incidencia->tipo,
                'cantidad' => (int) $incidencia->cantidad,
                'observacion' => $incidencia->observacion,
                'producto' => $incidencia->detalle?->producto?->nombreProducto,
                'procesada_at' => $incidencia->procesada_at?->toISOString(),
            ])->values(),
        ];
    }
}
