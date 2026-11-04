<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

final class TarifaVencidaException extends RuntimeException
{
    public function __construct(
        public readonly ?string $versionAnterior = null,
        public readonly ?string $fechaFinAnterior = null,
    ) {
        parent::__construct(
            'No existe una tarifa activa y vigente.'
            .($versionAnterior !== null ? " La última vigencia fue \"{$versionAnterior}\"." : '')
            .($fechaFinAnterior !== null ? " Venció el {$fechaFinAnterior}." : '')
            .' Publica una nueva versión para habilitar el catálogo.',
        );
    }
}
