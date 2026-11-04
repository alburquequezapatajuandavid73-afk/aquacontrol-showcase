<?php

use App\Models\CierreCaja;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\User;
use App\Models\Venta;
use App\Services\CierreCajaService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('incluye pasarela y referencia en el cierre de caja y el PDF diario', function () {
    $usuario = User::create([
        'usuario' => 'auditor-pdf', 'email' => 'auditor-pdf@example.test', 'dni' => '12344321',
        'password' => 'secret123', 'estado' => true,
    ]);
    $cliente = Cliente::create([
        'email' => 'cliente-pdf@example.test', 'password' => 'secret123', 'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente PDF', 'documento' => '87651234', 'direccion' => 'Av. Prueba 123',
        'condicion_pago' => 'Contado', 'comprobante_predeterminado' => 'Boleta', 'estado' => true,
    ]);
    $empresa = empresaPrueba(['razon_social' => 'AquaVida Test SAC', 'ruc' => '20123456789', 'direccion' => 'Planta 1']);
    $cierre = CierreCaja::create([
        'fecha_cierre' => today('America/Lima'), 'turno' => 'mañana', 'monto_inicial' => 100,
        'total_efectivo' => 10, 'total_yape_plin' => 50, 'total_yape' => 20, 'total_plin' => 30,
        'total_transferencia' => 40, 'total_credito' => 50, 'total_sistema' => 150,
        'total_real_entregado' => 110, 'descuadrado' => 0, 'estado' => 'CERRADO',
        'abierto_at' => now()->subHours(6), 'cerrado_at' => now(), 'user_id' => $usuario->id,
    ]);

    foreach ([
        ['metodo' => 'EFECTIVO', 'pasarela' => null, 'referencia' => null, 'total' => 10],
        ['metodo' => 'BILLETERA_DIGITAL', 'pasarela' => 'YAPE', 'referencia' => 'YA-0001', 'total' => 20],
        ['metodo' => 'BILLETERA_DIGITAL', 'pasarela' => 'PLIN', 'referencia' => 'PL-0002', 'total' => 30],
        ['metodo' => 'TRANSFERENCIA', 'pasarela' => null, 'referencia' => 'TR-12345678901234567890123456789', 'total' => 40],
        ['metodo' => 'CREDITO', 'pasarela' => null, 'referencia' => null, 'total' => 50],
    ] as $indice => $pago) {
        Venta::create([
            'fechaVenta' => now()->subMinutes(5 - $indice), 'tipo_comprobante' => 'NOTA_VENTA',
            'serie' => 'NV01', 'correlativo' => $indice + 1, 'total' => $pago['total'],
            'metodoPago' => $pago['metodo'], 'metodo_pago_origen' => $pago['metodo'],
            'pasarela_pago' => $pago['pasarela'], 'nro_operacion_pago' => $pago['referencia'],
            'estadoVenta' => $pago['metodo'] === 'CREDITO' ? 'PENDIENTE' : 'COMPLETADA',
            'tipo_entrega' => 'planta', 'cliente_id' => $cliente->id, 'user_id' => $usuario->id,
            'cierre_caja_id' => $cierre->id,
        ]);
    }

    $servicio = app(CierreCajaService::class);
    $resumen = $servicio->calcularTotales($cierre);
    $consolidado = $servicio->consolidarDia(today('America/Lima'));
    $htmlCierre = view('ventas.pdf_cierre', [
        'cierre' => $cierre->load('usuario'), 'ventas' => $resumen['ventas'],
        'abonos' => $resumen['abonos'], 'empresa' => $empresa,
    ])->render();
    $htmlDiario = view('ventas.pdf_cierre_diario', compact('consolidado', 'empresa') + ['generadoPor' => $usuario])->render();

    expect($htmlCierre)->toContain('Yape', 'Plin', 'YA-0001', 'PL-0002', 'TR-12345678901234567890123456789')
        ->and($htmlDiario)->toContain('Yape', 'Plin', 'YA-0001', 'PL-0002', 'TR-12345678901234567890123456789');

    expect(Pdf::loadHTML($htmlCierre)->output())->toStartWith('%PDF-')
        ->and(Pdf::loadHTML($htmlDiario)->output())->toStartWith('%PDF-');
});
