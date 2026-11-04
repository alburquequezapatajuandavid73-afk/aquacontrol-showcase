<?php

use App\Contracts\EmisorComprobanteElectronico;
use App\Exceptions\EmisionElectronicaNoDisponibleException;
use App\Models\Venta;
use App\Services\Comprobantes\ComprobanteElectronicoService;
use App\Services\Comprobantes\EmisorElectronicoNoConfigurado;
use Tests\TestCase;

uses(TestCase::class);

it('mantiene desactivada la emisión electrónica y resuelve un emisor seguro', function () {
    $emisor = app(EmisorComprobanteElectronico::class);
    $servicio = app(ComprobanteElectronicoService::class);

    expect(config('comprobantes.electronicos.habilitado'))->toBeFalse()
        ->and(config('comprobantes.electronicos.driver'))->toBe('none')
        ->and($emisor)->toBeInstanceOf(EmisorElectronicoNoConfigurado::class)
        ->and($emisor->disponible())->toBeFalse()
        ->and($servicio->disponible())->toBeFalse();
});

it('nunca envía la nota interna al puerto de emisión electrónica', function () {
    $venta = new Venta(['tipo_comprobante' => 'NOTA_VENTA']);

    app(ComprobanteElectronicoService::class)->emitir($venta);
})->throws(
    EmisionElectronicaNoDisponibleException::class,
    'La Nota de venta interna no debe enviarse a un emisor electrónico.'
);

it('bloquea documentos electrónicos mientras no exista un proveedor configurado', function () {
    $venta = new Venta(['tipo_comprobante' => 'BOLETA']);

    app(ComprobanteElectronicoService::class)->emitir($venta);
})->throws(
    EmisionElectronicaNoDisponibleException::class,
    'La emisión electrónica permanece desactivada'
);
