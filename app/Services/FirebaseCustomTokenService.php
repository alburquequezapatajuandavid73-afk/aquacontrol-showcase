<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Cliente;
use Firebase\JWT\JWT;
use RuntimeException;

final class FirebaseCustomTokenService
{
    public function crearPara(Cliente $cliente): string
    {
        $credenciales = $this->leerCredenciales();
        $ahora = now()->timestamp;

        return JWT::encode([
            'iss' => $credenciales['client_email'],
            'sub' => $credenciales['client_email'],
            'aud' => 'https://identitytoolkit.googleapis.com/google.identity.identitytoolkit.v1.IdentityToolkit',
            'iat' => $ahora,
            'exp' => $ahora + 3600,
            'uid' => 'cliente_'.$cliente->getKey(),
            'claims' => [
                'cliente_id' => (int) $cliente->getKey(),
                'canal' => 'flutter',
            ],
        ], $credenciales['private_key'], 'RS256', $credenciales['private_key_id'] ?? null);
    }

    /** @return array<string, mixed> */
    private function leerCredenciales(): array
    {
        $ruta = (string) config('firebase_tracking.credentials');
        $contenido = is_file($ruta) && is_readable($ruta) ? file_get_contents($ruta) : false;
        $credenciales = is_string($contenido) ? json_decode($contenido, true) : null;

        if (! is_array($credenciales) || empty($credenciales['client_email']) || empty($credenciales['private_key'])) {
            throw new RuntimeException('No se encontró una credencial válida para emitir el token Firebase.');
        }

        return $credenciales;
    }
}
