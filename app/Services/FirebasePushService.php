<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\FirebaseAccessTokenProvider;
use App\Models\ClienteDispositivo;
use App\Models\TrackingEvento;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class FirebasePushService
{
    public function __construct(
        private readonly FirebaseAccessTokenProvider $tokens,
    ) {}

    public function enviarEstadoPedido(TrackingEvento $evento): int
    {
        $dispositivos = ClienteDispositivo::query()
            ->where('cliente_id', $evento->cliente_id)
            ->where('activo', true)
            ->get();

        if ($dispositivos->isEmpty()) {
            return 0;
        }

        $errores = [];
        $enviados = 0;
        foreach ($dispositivos as $dispositivo) {
            $respuesta = Http::withToken($this->tokens->obtener())
                ->acceptJson()
                ->asJson()
                ->connectTimeout(5)
                ->timeout(12)
                ->post($this->endpoint(), [
                    'message' => $this->mensaje($evento, $dispositivo->token_fcm),
                ]);

            if ($respuesta->successful()) {
                $enviados++;
                $dispositivo->forceFill(['ultimo_uso_at' => now()])->save();

                continue;
            }

            if ($this->tokenYaNoEsValido($respuesta)) {
                $dispositivo->forceFill(['activo' => false])->save();

                continue;
            }

            $errores[] = 'HTTP '.$respuesta->status();
        }

        if ($errores !== []) {
            throw new RuntimeException('FCM rechazó una o más notificaciones: '.implode(', ', array_unique($errores)).'.');
        }

        return $enviados;
    }

    /** @return array<string, mixed> */
    private function mensaje(TrackingEvento $evento, string $token): array
    {
        $titulo = match ($evento->estado) {
            'PENDIENTE' => 'Pedido recibido',
            'ASIGNADO' => 'Pedido asignado',
            'EN_RUTA' => 'Pedido en camino',
            'ENTREGADO' => 'Pedido entregado',
            'CON_INCIDENCIA' => 'Incidencia en la entrega',
            'REPROGRAMACION_PENDIENTE' => 'Pedido por reprogramar',
            default => 'Actualización de pedido',
        };

        $cuerpo = match ($evento->estado) {
            'PENDIENTE' => 'Tu pedido fue recibido.',
            'ASIGNADO' => 'Tu pedido ya tiene un repartidor asignado.',
            'EN_RUTA' => 'Tu pedido está en camino.',
            'ENTREGADO' => 'Tu pedido fue entregado. Revisa tu comprobante.',
            'CON_INCIDENCIA' => 'La entrega presentó una incidencia y será revisada por la planta.',
            'REPROGRAMACION_PENDIENTE' => $evento->mensaje,
            default => $evento->mensaje,
        };

        return [
            'token' => $token,
            'notification' => ['title' => $titulo, 'body' => $cuerpo],
            'data' => [
                'tipo' => 'pedido_tracking',
                'pedido_id' => (string) $evento->pedido_id,
                'estado' => $evento->estado,
                'paso_activo' => (string) $evento->paso_activo,
                'version' => (string) $evento->version,
            ],
            'android' => [
                'priority' => 'HIGH',
                'notification' => [
                    'channel_id' => (string) config('firebase_tracking.notification_channel', 'pedidos_channel'),
                    'tag' => 'pedido_'.$evento->pedido_id,
                    'sound' => 'default',
                    'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
                ],
            ],
        ];
    }

    private function tokenYaNoEsValido(Response $respuesta): bool
    {
        $codigo = data_get($respuesta->json(), 'error.details.0.errorCode');

        return $codigo === 'UNREGISTERED' || $respuesta->status() === 404;
    }

    private function endpoint(): string
    {
        $projectId = trim((string) config('firebase_tracking.project_id'));
        if ($projectId === '') {
            throw new RuntimeException('FIREBASE_PROJECT_ID no está configurado para FCM.');
        }

        return 'https://fcm.googleapis.com/v1/projects/'.rawurlencode($projectId).'/messages:send';
    }
}
