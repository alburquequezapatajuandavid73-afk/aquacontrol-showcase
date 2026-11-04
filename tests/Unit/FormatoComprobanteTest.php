<?php

use App\Support\FormatoComprobante;

it('distingue el formato de salida del tipo documental', function () {
    expect(array_column(FormatoComprobante::catalogo(), 'codigo'))
        ->toBe([FormatoComprobante::TICKET_80MM, FormatoComprobante::PDF_A4])
        ->and(FormatoComprobante::habilitados())->toBe([FormatoComprobante::TICKET_80MM])
        ->and(FormatoComprobante::asegurarHabilitado(' ticket_80mm '))->toBe(FormatoComprobante::TICKET_80MM);
});

it('impide solicitar un formato que aún no tiene renderizador', function () {
    FormatoComprobante::asegurarHabilitado(FormatoComprobante::PDF_A4);
})->throws(InvalidArgumentException::class, 'Por ahora AquaVida solo permite el formato Ticket térmico 80 mm');
