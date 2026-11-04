<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Actividad;
use App\Models\Cliente;
use App\Models\User;
use App\Notifications\MobilePasswordResetCode;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

final class MobilePasswordResetService
{
    public const GENERIC_MESSAGE = 'Si los datos corresponden a una cuenta activa, enviaremos un código de recuperación al correo registrado.';

    public function requestCode(string $perfil, string $email, ?string $ip): void
    {
        $email = Str::lower(trim($email));
        $account = $this->findAccount($perfil, $email);

        if (! $account) {
            return;
        }

        $cooldownSeconds = (int) config('auth.mobile_password_reset.throttle', 60);
        $recent = DB::table('mobile_password_reset_tokens')
            ->where('perfil', $perfil)
            ->where('email', $email)
            ->whereNull('used_at')
            ->where('created_at', '>=', now()->subSeconds($cooldownSeconds))
            ->exists();

        if ($recent) {
            return;
        }

        $expiresInMinutes = (int) config('auth.mobile_password_reset.expire', 10);
        $code = (string) random_int(100000, 999999);

        DB::transaction(function () use ($perfil, $email, $code, $expiresInMinutes, $ip): void {
            DB::table('mobile_password_reset_tokens')
                ->where('perfil', $perfil)
                ->where('email', $email)
                ->whereNull('used_at')
                ->update(['used_at' => now(), 'updated_at' => now()]);

            DB::table('mobile_password_reset_tokens')->insert([
                'perfil' => $perfil,
                'email' => $email,
                'token_hash' => Hash::make($code),
                'intentos' => 0,
                'expires_at' => now()->addMinutes($expiresInMinutes),
                'used_at' => null,
                'requested_ip' => $ip,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        try {
            Notification::route('mail', $email)
                ->notify(new MobilePasswordResetCode($code, $expiresInMinutes));
        } catch (Throwable $exception) {
            DB::table('mobile_password_reset_tokens')
                ->where('perfil', $perfil)
                ->where('email', $email)
                ->whereNull('used_at')
                ->update(['used_at' => now(), 'updated_at' => now()]);
            report($exception);
        }
    }

    public function resetPassword(string $perfil, string $email, string $code, string $password): bool
    {
        $email = Str::lower(trim($email));
        $maxAttempts = (int) config('auth.mobile_password_reset.max_attempts', 5);

        return DB::transaction(function () use ($perfil, $email, $code, $password, $maxAttempts): bool {
            $record = DB::table('mobile_password_reset_tokens')
                ->where('perfil', $perfil)
                ->where('email', $email)
                ->whereNull('used_at')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (! $record || Carbon::parse($record->expires_at)->isPast() || $record->intentos >= $maxAttempts) {
                return false;
            }

            if (! Hash::check($code, $record->token_hash)) {
                DB::table('mobile_password_reset_tokens')
                    ->where('id', $record->id)
                    ->update([
                        'intentos' => $record->intentos + 1,
                        'updated_at' => now(),
                    ]);

                return false;
            }

            $account = $this->findAccount($perfil, $email, lock: true);
            if (! $account) {
                return false;
            }

            $account->forceFill([
                'password' => $password,
                ...($account instanceof User ? ['remember_token' => Str::random(60)] : []),
            ])->save();
            $account->tokens()->delete();

            if ($account instanceof User) {
                DB::table('sessions')->where('user_id', $account->getKey())->delete();
            }

            event(new PasswordReset($account));
            Actividad::registrar(
                'seguridad',
                'Contraseña móvil restablecida',
                "Perfil {$perfil}; cuenta #{$account->getKey()}",
                $account instanceof User ? (int) $account->getKey() : null,
            );

            DB::table('mobile_password_reset_tokens')
                ->where('perfil', $perfil)
                ->where('email', $email)
                ->whereNull('used_at')
                ->update(['used_at' => now(), 'updated_at' => now()]);

            return true;
        });
    }

    private function findAccount(string $perfil, string $email, bool $lock = false): ?Model
    {
        $query = $perfil === 'cliente'
            ? Cliente::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->where('estado', true)
                ->where('acceso_app_estado', Cliente::ACCESO_ACTIVO)
            : User::query()->whereRaw('LOWER(email) = ?', [$email])->where('estado', true)->role('Repartidor');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }
}
