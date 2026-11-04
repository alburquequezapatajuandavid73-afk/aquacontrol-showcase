<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\FirebaseAccessTokenProvider;
use Google\Auth\Credentials\ServiceAccountCredentials;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

final class GoogleServiceAccountTokenProvider implements FirebaseAccessTokenProvider
{
    public function obtener(): string
    {
        $projectId = (string) config('firebase_tracking.project_id');
        $cacheKey = 'firebase:google_apis:access_token:v2:'.$projectId;
        $tokenCache = Cache::get($cacheKey);

        if (is_string($tokenCache) && $tokenCache !== '') {
            return $tokenCache;
        }

        $credenciales = $this->leerCredenciales();
        $cliente = new ServiceAccountCredentials(
            [
                'https://www.googleapis.com/auth/datastore',
                'https://www.googleapis.com/auth/firebase.messaging',
            ],
            $credenciales,
        );
        $resultado = $cliente->fetchAuthToken();
        $token = $resultado['access_token'] ?? null;

        if (! is_string($token) || $token === '') {
            throw new RuntimeException('Google no devolvió un token válido para los servicios Firebase.');
        }

        $segundos = max(60, ((int) ($resultado['expires_in'] ?? 3600)) - 120);
        Cache::put($cacheKey, $token, now()->addSeconds($segundos));

        return $token;
    }

    /** @return array<string, mixed> */
    private function leerCredenciales(): array
    {
        $ruta = (string) config('firebase_tracking.credentials');
        if ($ruta === '' || ! is_file($ruta) || ! is_readable($ruta)) {
            throw new RuntimeException('No se encontró la credencial privada configurada para Firebase.');
        }

        $contenido = file_get_contents($ruta);
        $credenciales = is_string($contenido) ? json_decode($contenido, true) : null;
        if (! is_array($credenciales) || empty($credenciales['client_email']) || empty($credenciales['private_key'])) {
            throw new RuntimeException('La credencial de Firebase no tiene un formato válido.');
        }

        return $credenciales;
    }
}
