<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Data\ResultadoEmisionElectronica;
use App\Models\Venta;

/**
 * Puerto para una futura integración con SUNAT o un PSE.
 * El dominio comercial no debe depender de un proveedor concreto.
 */
interface EmisorComprobanteElectronico
{
    public function disponible(): bool;

    public function emitir(Venta $venta): ResultadoEmisionElectronica;
}
