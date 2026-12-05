<?php

namespace App\Providers;

use App\Contracts\EmisorComprobanteElectronico;
use App\Contracts\FirebaseAccessTokenProvider;
use App\Models\Empresa;
use App\Models\Inventario;
use App\Models\Producto;
use App\Models\Sede;
use App\Models\User;
use App\Services\Comprobantes\EmisorElectronicoNoConfigurado;
use App\Services\GoogleServiceAccountTokenProvider;
use App\Services\SedeOperativaService;
use App\Support\EmpresaActual;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(EmpresaActual::class);
        $this->app->singleton(
            FirebaseAccessTokenProvider::class,
            GoogleServiceAccountTokenProvider::class,
        );
        $this->app->bind(
            EmisorComprobanteElectronico::class,
            EmisorElectronicoNoConfigurado::class,
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->isProduction() && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Password::defaults(fn () => Password::min(10)->letters()->mixedCase()->numbers());

        // Fase 0 agilidad: calcular el layout UNA vez por petición.
        // Antes `layouts.*` re-ejecutaba este cómputo también en
        // `layouts.sidebar`/`layouts.navigation`/`layouts.guest`, duplicando
        // consultas sin alterar la salida. El `@include` propaga las variables.
        // No se cachea con TTL el saldo para no ocultar alertas reales.
        View::composer('layouts.app', function ($view): void {
            $usuario = auth()->user();
            $esPlataforma = $usuario instanceof User && $usuario->tieneAlcanceGlobal();
            // Modo plataforma: el soporte está en su panel. Las pantallas de plataforma siempre se
            // presentan así, aunque haya una empresa abierta en soporte, para no mezclar menús.
            $empresaActual = app(EmpresaActual::class);
            $enModoPlataforma = $empresaActual->enModoPlataforma() || ($esPlataforma && request()->routeIs('plataforma.*'));
            if ($enModoPlataforma) {
                $view->with([
                    'esPersonalPlataforma' => true,
                    'enModoPlataforma' => true,
                    'empresaEnSoporte' => $empresaActual->enModoPlataforma() ? null : $empresaActual->modelo(),
                    'empresasPlataformaGlobal' => Empresa::query()->activas()->orderBy('razon_social')->get(['id', 'razon_social', 'nombre_comercial']),
                    'sedeOperativaGlobal' => null,
                    'puedeCambiarSedeOperativaGlobal' => false,
                    'sedesOperativasGlobal' => collect(),
                    'alertasStockCritico' => collect(),
                ]);

                return;
            }

            $view->with([
                'esPersonalPlataforma' => $esPlataforma,
                'enModoPlataforma' => false,
                'empresaEnSoporte' => null,
                'empresasPlataformaGlobal' => $esPlataforma
                    ? Empresa::query()->activas()->orderBy('razon_social')->get(['id', 'razon_social', 'nombre_comercial'])
                    : collect(),
                'sedeOperativaGlobal' => request()->attributes->get(SedeOperativaService::REQUEST_ATTRIBUTE),
                'puedeCambiarSedeOperativaGlobal' => $esPlataforma,
                'sedesOperativasGlobal' => $esPlataforma
                    ? Sede::query()->activas()->orderByDesc('es_principal')->orderBy('nombre')->get(['id', 'nombre', 'es_principal'])
                    : collect(),
                'alertasStockCritico' => collect()
                    ->merge(Inventario::query()
                        ->where('activo', true)
                        ->where('controla_stock', true)
                        // Los fondos CONTROL_ENVASE son saldos técnicos por presentación.
                        // La reposición se alerta desde el artículo ENVASE_NUEVO configurado.
                        ->where('naturaleza', '!=', 'CONTROL_ENVASE')
                        ->whereColumn('stock_actual', '<=', 'stock_minimo_alerta')
                        ->get())
                    ->merge(Producto::query()->where('estado', true)->whereColumn('stock', '<=', 'stock_minimo')->get()),
            ]);
        });
        // Comparte los datos de la empresa en contexto con todas las vistas.
        View::composer('*', function ($view): void {
            $empresaActual = app(EmpresaActual::class);
            $view->with('empresaGlobal', $empresaActual->enModoPlataforma() ? null : $empresaActual->modelo());
        });
    }
}
