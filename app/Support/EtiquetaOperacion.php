<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

final class EtiquetaOperacion
{
    /**
     * Convierte valores técnicos persistidos en etiquetas legibles sin modificar su valor original.
     */
    public static function de(?string $valor, string $alternativa = 'No definido'): string
    {
        if ($valor === null || trim($valor) === '') {
            return $alternativa;
        }

        $normalizado = Str::of($valor)
            ->trim()
            ->lower()
            ->replace(['-', ' '], '_')
            ->replaceMatches('/_+/', '_')
            ->toString();

        return match ($normalizado) {
            'delivery' => 'Reparto',
            'planta' => 'Venta en planta',
            'en_ruta' => 'En ruta',
            'nota_venta' => 'Nota de venta interna',
            'guia_remision' => 'Guía de remisión',
            'credito' => 'Crédito',
            'yape_plin', 'yape_/_plin' => 'Yape o Plin',
            default => Str::of($normalizado)->replace('_', ' ')->ucfirst()->toString(),
        };
    }
}
