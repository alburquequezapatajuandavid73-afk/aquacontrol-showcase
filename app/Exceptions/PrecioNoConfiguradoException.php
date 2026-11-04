<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

final class PrecioNoConfiguradoException extends RuntimeException
{
    public function __construct(
        public readonly int $productoId,
        public readonly string $productoNombre,
    ) {
        parent::__construct(
            "El producto {$productoId} ({$productoNombre}) no tiene una tarifa comercial completa.",
        );
    }
}
