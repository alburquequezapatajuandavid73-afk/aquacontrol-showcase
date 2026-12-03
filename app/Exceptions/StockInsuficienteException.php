<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

final class StockInsuficienteException extends RuntimeException
{
    public function __construct(
        public readonly int $productoId,
        public readonly string $productoNombre,
        public readonly float $disponible,
        public readonly float $reservado,
    ) {
        parent::__construct(
            "Stock disponible insuficiente para '{$productoNombre}'. "
            ."Disponible para vender: {$disponible}; reservado para reparto: {$reservado}."
        );
    }
}
