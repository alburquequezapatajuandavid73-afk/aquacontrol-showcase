<?php

declare(strict_types=1);

namespace App\Services\Comprobantes;

use App\Contracts\EmisorComprobanteElectronico;
use App\Data\ResultadoEmisionElectronica;
use App\Exceptions\EmisionElectronicaNoDisponibleException;
use App\Models\Venta;

final class EmisorElectronicoNoConfigurado implements EmisorComprobanteElectronico
{
    public function disponible(): bool
    {
        return false;
    }

    public function emitir(Venta $venta): ResultadoEmisionElectronica
    {
        throw new EmisionElectronicaNoDisponibleException(
            'La emisión electrónica aún no está configurada. La operación conserva únicamente su Nota de venta interna.'
        );
    }
}
