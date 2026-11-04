<?php

namespace Tests;

use App\Http\Middleware\ResolverEmpresaActual;
use App\Models\User;
use App\Support\EmpresaActual;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use LogicException;

abstract class TestCase extends BaseTestCase
{
    /**
     * El personal de plataforma solo opera módulos de una empresa después de "entrar" a ella.
     * Las pruebas de módulos actúan como soporte ya dentro de la empresa principal; las del
     * panel de plataforma lo desactivan para probar el modo sin empresa.
     */
    protected bool $soporteEntraAEmpresa = true;

    /** Impide que RefreshDatabase pueda ejecutarse sobre la base MySQL de trabajo. */
    protected function setUpTraits()
    {
        $conexion = (string) config('database.default');
        $base = (string) config("database.connections.{$conexion}.database");

        if ($conexion !== 'sqlite' || $base !== ':memory:') {
            throw new LogicException(
                "Pruebas bloqueadas: se esperaba SQLite :memory:, pero se resolvió {$conexion} ({$base}).",
            );
        }

        return parent::setUpTraits();
    }

    public function be(Authenticatable $user, $guard = null)
    {
        parent::be($user, $guard);

        if ($this->soporteEntraAEmpresa && $user instanceof User && $user->tieneAlcanceGlobal()
            && ! session()->has(ResolverEmpresaActual::SESION_EMPRESA)) {
            $this->withSession([ResolverEmpresaActual::SESION_EMPRESA => app(EmpresaActual::class)->predeterminadaId()]);
        }

        return $this;
    }
}
