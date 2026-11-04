<?php

use App\Support\TipoComprobante;

it('publica el catálogo futuro pero habilita únicamente la nota de venta', function () {
    expect(array_column(TipoComprobante::catalogo(), 'codigo'))
        ->toBe([TipoComprobante::NOTA_VENTA, TipoComprobante::BOLETA, TipoComprobante::FACTURA])
        ->and(TipoComprobante::habilitados())->toBe([TipoComprobante::NOTA_VENTA])
        ->and(TipoComprobante::asegurarHabilitado(' nota_venta '))->toBe(TipoComprobante::NOTA_VENTA);
});

it('impide habilitar boleta o factura por manipulación del cliente', function (string $tipo) {
    TipoComprobante::asegurarHabilitado($tipo);
})->with([TipoComprobante::BOLETA, TipoComprobante::FACTURA])
    ->throws(InvalidArgumentException::class, 'Por ahora AquaVida solo permite emitir Nota de venta interna');
