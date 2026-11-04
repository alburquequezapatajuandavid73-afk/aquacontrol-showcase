<?php

namespace App\Support;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;

/**
 * Reglas de validación de base de datos acotadas a la empresa en contexto.
 *
 * Las reglas "unique"/"exists" de Laravel consultan la tabla sin pasar por los
 * modelos, por lo que no heredan el filtro de PerteneceAEmpresa.
 */
final class ReglaEmpresa
{
    public static function unica(string $tabla, string $columna = 'NULL'): Unique
    {
        return Rule::unique($tabla, $columna)->where('empresa_id', self::empresaId());
    }

    public static function existe(string $tabla, string $columna = 'NULL'): Exists
    {
        return Rule::exists($tabla, $columna)->where('empresa_id', self::empresaId());
    }

    private static function empresaId(): ?int
    {
        return app(EmpresaActual::class)->idParaRegistro();
    }
}
