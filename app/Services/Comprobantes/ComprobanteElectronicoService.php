<?php

declare(strict_types=1);

namespace App\Services\Comprobantes;

use App\Contracts\EmisorComprobanteElectronico;
use App\Data\ResultadoEmisionElectronica;
use App\Exceptions\EmisionElectronicaNoDisponibleException;
use App\Models\Venta;
use App\Support\TipoComprobante;

final class ComprobanteElectronicoService
{
    public function __construct(private readonly EmisorComprobanteElectronico $emisor) {}

    public function disponible(): bool
    {
        return (bool) config('comprobantes.electronicos.habilitado', false)
            && $this->emisor->disponible();
    }

    public function emitir(Venta $venta): ResultadoEmisionElectronica
    {
        if ($venta->tipo_comprobante === TipoComprobante::NOTA_VENTA) {
            throw new EmisionElectronicaNoDisponibleException(
                'La Nota de venta interna no debe enviarse a un emisor electrónico.'
            );
        }

        if (! $this->disponible()) {
            throw new EmisionElectronicaNoDisponibleException(
                'La emisión electrónica permanece desactivada hasta configurar y validar SUNAT o un PSE.'
            );
        }

        return $this->emisor->emitir($venta);
    }
}
