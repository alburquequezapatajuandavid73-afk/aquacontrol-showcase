<?php

declare(strict_types=1);

namespace App\Data;

final readonly class ResultadoEmisionElectronica
{
    public function __construct(
        public bool $aceptado,
        public ?string $codigoExterno = null,
        public ?string $mensaje = null,
    ) {}
}
