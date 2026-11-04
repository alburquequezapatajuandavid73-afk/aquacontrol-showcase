<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\FirebaseAccessTokenProvider;
use App\Models\Pedido;
use App\Models\TrackingEvento;
use App\Support\DestinoPedido;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class FirestoreTrackingPublisher
{
    public function __construct(
        private readonly FirebaseAccessTokenProvider $tokens,
    ) {}

    public function publicar(TrackingEvento $evento): void
    {
        $pedido = $evento->pedido()->firstOrFail();
        $respuesta = $this->cliente()->patch($this->urlDocumento($evento->pedido_id), [
            'fields' => [
                'pedido_id' => ['integerValue' => (string) $evento->pedido_id],
                'cliente_id' => ['integerValue' => (string) $evento->cliente_id],
                'tracking_identity' => ['stringValue' => $pedido->trackingIdentity()],
                'estado' => ['stringValue' => $evento->estado],
                'mensaje' => ['stringValue' => $evento->mensaje],
                'paso_activo' => ['integerValue' => (string) $evento->paso_activo],
                'numero_intento' => ['integerValue' => (string) $evento->numero_intento],
                'incidencia' => ['mapValue' => ['fields' => [
                    'tipo' => ['stringValue' => (string) ($evento->incidencia_tipo ?? '')],
                    'cantidad' => ['integerValue' => (string) $evento->incidencia_cantidad],
                    'producto' => ['stringValue' => (string) ($evento->incidencia_producto ?? '')],
                    'observacion' => ['stringValue' => (string) ($evento->incidencia_observacion ?? '')],
                ]]],
                'version' => ['integerValue' => (string) $evento->version],
                'canal' => ['stringValue' => 'DELIVERY'],
                'destino' => $this->destinoFirestore($pedido),
                'actualizado_en' => [
                    'timestampValue' => ($evento->created_at ?? now())->clone()->utc()->toISOString(),
                ],
            ],
        ]);

        if (! $respuesta->successful()) {
            throw new RuntimeException('Firestore rechazó la publicación del tracking con estado HTTP '.$respuesta->status().'.');
        }
    }

    /** @return array{mapValue: array{fields: array<string, mixed>}} */
    private function destinoFirestore(Pedido $pedido): array
    {
        $destino = DestinoPedido::desde($pedido);
        $campos = [
            'alias' => ['stringValue' => (string) ($destino['alias'] ?? '')],
            'direccion' => ['stringValue' => (string) ($destino['direccion'] ?? '')],
            'referencia' => ['stringValue' => (string) ($destino['referencia'] ?? '')],
            'sede' => ['stringValue' => (string) ($destino['sede'] ?? '')],
            'zona' => ['stringValue' => (string) ($destino['zona'] ?? '')],
            'distrito' => ['stringValue' => (string) ($destino['distrito'] ?? '')],
            'sector' => ['stringValue' => (string) ($destino['sector'] ?? '')],
            'estado_verificacion' => ['stringValue' => (string) ($destino['estado_verificacion'] ?? '')],
            'tiene_coordenadas' => ['booleanValue' => (bool) $destino['tiene_coordenadas']],
            'destino_mapa' => ['stringValue' => (string) $destino['destino_mapa']],
        ];
        if ($destino['latitud'] !== null && $destino['longitud'] !== null) {
            $campos['latitud'] = ['doubleValue' => (float) $destino['latitud']];
            $campos['longitud'] = ['doubleValue' => (float) $destino['longitud']];
        }

        return ['mapValue' => ['fields' => $campos]];
    }

    public function verificarConexion(): void
    {
        $projectId = $this->projectId();
        $respuesta = $this->cliente()->get(
            'https://firestore.googleapis.com/v1/projects/'.rawurlencode($projectId).'/databases/(default)/documents/'.rawurlencode($this->coleccion()),
            ['pageSize' => 1],
        );

        if (! $respuesta->successful()) {
            throw new RuntimeException('No fue posible consultar Firestore. Estado HTTP '.$respuesta->status().'.');
        }
    }

    private function cliente(): PendingRequest
    {
        return Http::withToken($this->tokens->obtener())
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(12)
            ->retry(2, 300, throw: false);
    }

    private function urlDocumento(int $pedidoId): string
    {
        return 'https://firestore.googleapis.com/v1/projects/'.rawurlencode($this->projectId()).'/databases/(default)/documents/'.rawurlencode($this->coleccion()).'/'.$pedidoId;
    }

    private function projectId(): string
    {
        $projectId = trim((string) config('firebase_tracking.project_id'));
        if ($projectId === '') {
            throw new RuntimeException('FIREBASE_PROJECT_ID no está configurado.');
        }

        return $projectId;
    }

    private function coleccion(): string
    {
        return (string) config('firebase_tracking.collection', 'pedido_tracking');
    }
}
