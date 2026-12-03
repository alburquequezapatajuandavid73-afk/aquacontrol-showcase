<?php

use App\Models\Actividad;
use App\Services\PrecioService;
use App\Support\EmpresaActual;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Borra eventos con más de 30 días automáticamente cada medianoche
Schedule::call(function () {
    Actividad::where('created_at', '<', now()->subDays(30))->delete();
})->daily();

// Recupera eventos que no pudieron llegar a Firebase sin interferir con Delivery.
Schedule::command('tracking:publicar-pendientes --limite=100')
    ->everyMinute()
    ->withoutOverlapping();

// Retira tokens de recuperación vencidos para minimizar datos sensibles retenidos.
Schedule::command('auth:clear-resets')->daily();

// Fase 0 vencimientos: marca lotes vencidos con saldo antes de la operación diaria,
// así el estado en base coincide con lo que el consumo FEFO ya descarta.
Schedule::command('inventario:marcar-vencidos')
    ->dailyAt('00:05')
    ->withoutOverlapping();
// Cada empresa publica y vence sus propias tarifas.
Schedule::call(fn () => app(EmpresaActual::class)->paraCada(fn () => app(PrecioService::class)->sincronizarVigencia()))
    ->everyMinute()
    ->name('tarifas:sincronizar-vigencia')
    ->withoutOverlapping();
Schedule::call(function (): void {
    DB::table('mobile_password_reset_tokens')
        ->where('expires_at', '<', now()->subDay())
        ->delete();
    DB::table('cliente_activation_tokens')
        ->where(function ($query): void {
            $query->where('expires_at', '<', now()->subDay())
                ->orWhere('used_at', '<', now()->subDay());
        })
        ->delete();
})->daily();
