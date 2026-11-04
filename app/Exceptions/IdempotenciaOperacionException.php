<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

final class IdempotenciaOperacionException extends RuntimeException
{
    public function __construct(string $message, public readonly string $codigo)
    {
        parent::__construct($message);
    }
}
