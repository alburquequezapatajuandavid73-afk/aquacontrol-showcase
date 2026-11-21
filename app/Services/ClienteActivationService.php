<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Actividad;
use App\Models\Cliente;
use App\Models\User;
use App\Notifications\ClienteActivationLink;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ClienteActivationService
{
    public function invalidarInvitaciones(Cliente $cliente): void
    {
        DB::table('cliente_activation_tokens')
            ->where('cliente_id', $cliente->getKey())
            ->whereNull('used_at')
            ->update(['used_at' => now(), 'updated_at' => now()]);
    }

    public function enviarInvitacion(Cliente $cliente, ?User $solicitante = null, ?string $ip = null, ?string $emailFinal = null): bool
    {
        $email = Str::lower(trim((string) ($emailFinal ?? $cliente->email)));
        if ($email === '' || $cliente->acceso_app_estado !== Cliente::ACCESO_PENDIENTE || ! $cliente->estado) {
            return false;
        }

        $throttleSeconds = (int) config('auth.client_activation.throttle', 60);
        $reciente = DB::table('cliente_activation_tokens')
            ->where('cliente_id', $cliente->getKey())
            ->whereNull('used_at')
            ->where('created_at', '>=', now()->subSeconds($throttleSeconds))
            ->exists();
        if ($reciente) {
            return false;
        }

        $expiresInMinutes = (int) config('auth.client_activation.expire', 30);
        $token = Str::random(64);

        DB::transaction(function () use ($cliente, $solicitante, $ip, $token, $expiresInMinutes, $email): void {
            // El correo final sólo se persiste cuando el enlace realmente se envía,
            // así evitamos cambios de correo "huérfanos" por intentos throttled.
            if (Str::lower(trim((string) $cliente->email)) !== $email) {
                $cliente->forceFill(['email' => $email])->save();
            }

            $this->invalidarInvitaciones($cliente);

            DB::table('cliente_activation_tokens')->insert([
                'cliente_id' => $cliente->getKey(),
                'token_hash' => hash('sha256', $token),
                'requested_by_user_id' => $solicitante?->getKey(),
                'requested_ip' => $ip,
                'expires_at' => now()->addMinutes($expiresInMinutes),
                'used_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 3);

        Notification::route('mail', $email)
            ->notify((new ClienteActivationLink($token, $expiresInMinutes))->afterCommit());

        return true;
    }

    public function clientePorTokenValido(string $token, bool $lock = false): ?Cliente
    {
        $query = DB::table('cliente_activation_tokens')
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('used_at');
        if ($lock) {
            $query->lockForUpdate();
        }
        $registro = $query->first();

        if (! $registro || Carbon::parse($registro->expires_at)->isPast()) {
            return null;
        }

        return Cliente::query()
            ->whereKey($registro->cliente_id)
            ->where('estado', true)
            ->where('acceso_app_estado', Cliente::ACCESO_PENDIENTE)
            ->first();
    }

    public function activar(string $token, string $password): Cliente
    {
        return DB::transaction(function () use ($token, $password): Cliente {
            $cliente = $this->clientePorTokenValido($token, lock: true);
            if (! $cliente) {
                throw ValidationException::withMessages([
                    'token' => 'El enlace de activación es inválido, venció o ya fue utilizado.',
                ]);
            }

            $cliente->forceFill([
                'password' => $password,
                'acceso_app_estado' => Cliente::ACCESO_ACTIVO,
                'acceso_app_activado_at' => now(),
                'email_verified_at' => now(),
            ])->save();
            $cliente->tokens()->delete();

            DB::table('cliente_activation_tokens')
                ->where('cliente_id', $cliente->getKey())
                ->whereNull('used_at')
                ->update(['used_at' => now(), 'updated_at' => now()]);

            Actividad::registrar(
                'seguridad',
                'Cuenta móvil de cliente activada',
                "Cliente #{$cliente->getKey()} definió su contraseña mediante un enlace de un solo uso.",
            );

            return $cliente;
        }, 3);
    }
}
