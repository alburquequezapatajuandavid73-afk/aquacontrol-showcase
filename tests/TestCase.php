<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use LogicException;

abstract class TestCase extends BaseTestCase
{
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
}
