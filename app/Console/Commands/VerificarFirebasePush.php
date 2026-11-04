<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Contracts\FirebaseAccessTokenProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

final class VerificarFirebasePush extends Command
{
    protected $signature = 'tracking:verificar-push';

    protected $description = 'Verifica autenticación y disponibilidad de Firebase Cloud Messaging HTTP v1';

    public function handle(FirebaseAccessTokenProvider $tokens): int
    {
        $projectId = trim((string) config('firebase_tracking.project_id'));
        if ($projectId === '') {
            $this->error('FIREBASE_PROJECT_ID no está configurado.');

            return self::FAILURE;
        }

        $respuesta = Http::withToken($tokens->obtener())
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(12)
            ->post('https://fcm.googleapis.com/v1/projects/'.rawurlencode($projectId).'/messages:send', [
                'validate_only' => true,
                'message' => [
                    'token' => 'token-de-validacion-no-entregable',
                    'notification' => ['title' => 'Validación', 'body' => 'Validación técnica'],
                ],
            ]);

        $estadoGoogle = data_get($respuesta->json(), 'error.status');
        if ($respuesta->successful() || ($respuesta->status() === 400 && $estadoGoogle === 'INVALID_ARGUMENT')) {
            $this->info('Firebase Cloud Messaging HTTP v1 está habilitado y Laravel posee autorización.');

            return self::SUCCESS;
        }

        $this->error('No fue posible validar FCM. Estado HTTP '.$respuesta->status().' ('.($estadoGoogle ?: 'sin detalle').').');

        return self::FAILURE;
    }
}
