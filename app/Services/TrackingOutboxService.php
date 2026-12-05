<?php

declare(strict_types=1);

namespace App\Services;

use App\Jobs\NotificarEstadoPedido;
use App\Jobs\PublicarTrackingPedido;
use App\Models\Pedido;
use App\Models\TrackingEvento;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TrackingOutboxService
{
    /** @var array<string, array{paso: int, mensaje: string}> */
    private const MENSAJES = [
        DeliveryService::PENDIENTE => [
            'paso' => 1,
            'mensaje' => 'Su pedido fue recibido. El despacho está en proceso.',
        ],
        DeliveryService::ASIGNADO => [
            'paso' => 1,
            'mensaje' => 'Su pedido fue asignado a un repartidor y está listo para salir.',
        ],
        DeliveryService::EN_RUTA => [
            'paso' => 2,
            'mensaje' => 'Su pedido está en el transporte de reparto. Llegará aproximadamente en menos de 10 minutos.',
        ],
        DeliveryService::ENTREGADO => [
            'paso' => 3,
            'mensaje' => 'Su pedido fue entregado exitosamente.',
        ],
        DeliveryService::CON_INCIDENCIA => [
            'paso' => 3,
            'mensaje' => 'La entrega presentó una incidencia. La planta revisará el caso.',
        ],
        DeliveryService::REPROGRAMACION_PENDIENTE => [
            'paso' => 4,
            'mensaje' => 'La entrega presentó una incidencia. Reprogramaremos el mismo pedido sin costo adicional.',
        ],
        DeliveryService::CANCELADO => [
            'paso' => 4,
            'mensaje' => 'El pedido fue cancelado por la planta. Si realizaste un pago anticipado, comunícate con la empresa para validar su devolución.',
        ],
    ];

    public function registrar(Pedido $pedido, string $estado, ?string $mensajePersonalizado = null): TrackingEvento
    {
        if (! DB::transactionLevel()) {
            throw new \LogicException('El evento de tracking debe registrarse dentro de la transacción del pedido.');
        }

        $pedido->tracking_version = ((int) $pedido->tracking_version) + 1;
        $pedido->save();

        $proyeccion = $this->proyectar($pedido, $estado);
        if (filled($mensajePersonalizado)) {
            $proyeccion['mensaje'] = trim((string) $mensajePersonalizado);
        }

        $entrega = $pedido->delivery()->with('incidencias.detalle.producto')->first();
        $incidencia = $entrega?->incidencias->sortByDesc('id')->first();
        $evento = TrackingEvento::create([
            'pedido_id' => $pedido->getKey(),
            'cliente_id' => $pedido->cliente_id,
            'version' => $pedido->tracking_version,
            'estado' => $proyeccion['estado'],
            'paso_activo' => $proyeccion['paso_activo'],
            'numero_intento' => (int) ($entrega?->numero_intento ?? 1),
            'incidencia_tipo' => $incidencia?->tipo,
            'incidencia_cantidad' => (int) ($incidencia?->cantidad ?? 0),
            'incidencia_producto' => $incidencia?->detalle?->producto?->nombreProducto,
            'incidencia_observacion' => $incidencia?->observacion,
            'mensaje' => $proyeccion['mensaje'],
            'estado_publicacion' => TrackingEvento::PENDIENTE,
        ]);

        // Sin worker (`sync`), Firebase se ejecuta al finalizar la respuesta. Así
        // el usuario no espera Firestore/FCM por cada pedido del lote. El evento
        // queda en PENDIENTE hasta que el job lo tome: si el proceso se interrumpe,
        // `tracking:publicar-pendientes` lo recupera.
        $diferir = $this->diferirAlFinalizarRespuesta();

        if ((bool) config('firebase_tracking.enabled')) {
            $evento->estado_publicacion = $diferir
                ? TrackingEvento::PENDIENTE
                : TrackingEvento::ENCOLADO;
            $despacho = PublicarTrackingPedido::dispatch($evento->getKey())
                ->onQueue((string) config('firebase_tracking.queue', 'tracking'));
            $diferir ? $despacho->afterResponse() : $despacho->afterCommit();
        }

        if ((bool) config('firebase_tracking.push_enabled')) {
            $evento->push_estado = $diferir
                ? TrackingEvento::PENDIENTE
                : TrackingEvento::ENCOLADO;
            $despacho = NotificarEstadoPedido::dispatch($evento->getKey())
                ->onQueue((string) config('firebase_tracking.push_queue', 'tracking'));
            $diferir ? $despacho->afterResponse() : $despacho->afterCommit();
        }

        if ($evento->isDirty()) {
            $evento->save();
        }

        return $evento;
    }

    /**
     * Solo se difiere cuando no existe un worker real. En pruebas se conserva el
     * despacho normal para que `Queue::fake()` y las aserciones sigan funcionando.
     */
    private function diferirAlFinalizarRespuesta(): bool
    {
        return (string) config('queue.default') === 'sync'
            && ! app()->runningUnitTests();
    }

    /**
     * Genera la misma representación para Firestore y para el endpoint REST de respaldo.
     *
     * @return array{estado: string, mensaje: string, paso_activo: int, version: int}
     */
    public function proyectar(Pedido $pedido, ?string $estado = null): array
    {
        if ($estado === null) {
            $evento = TrackingEvento::query()
                ->where('pedido_id', $pedido->getKey())
                ->where('version', (int) $pedido->tracking_version)
                ->first();
            if ($evento) {
                return [
                    'estado' => $evento->estado,
                    'mensaje' => $evento->mensaje,
                    'paso_activo' => (int) $evento->paso_activo,
                    'version' => (int) $evento->version,
                ];
            }
        }

        $estado = strtolower($estado ?? (string) $pedido->estado_entrega);
        $definicion = self::MENSAJES[$estado] ?? null;

        if (! $definicion) {
            throw ValidationException::withMessages([
                'estado_entrega' => "El estado {$estado} no admite mensajes de tracking.",
            ]);
        }

        $mensaje = $definicion['mensaje'];
        if ($estado === DeliveryService::ENTREGADO) {
            $mensaje .= strtolower((string) $pedido->metodo_pago) === 'credito'
                ? ' La Nota de venta interna estará disponible cuando cancele totalmente la deuda.'
                : ' Su comprobante de pago ya está disponible en la aplicación.';
        }

        $intento = max(1, (int) $pedido->deliveries()->max('numero_intento'));
        $paso = match ($estado) {
            DeliveryService::PENDIENTE => 1,
            DeliveryService::ASIGNADO => ($intento * 3) - 1,
            DeliveryService::EN_RUTA => $intento * 3,
            DeliveryService::ENTREGADO,
            DeliveryService::CON_INCIDENCIA,
            DeliveryService::REPROGRAMACION_PENDIENTE,
            DeliveryService::CANCELADO => ($intento * 3) + 1,
            default => $definicion['paso'],
        };

        return [
            'estado' => strtoupper($estado),
            'mensaje' => $mensaje,
            'paso_activo' => $paso,
            'version' => (int) $pedido->tracking_version,
        ];
    }
}
