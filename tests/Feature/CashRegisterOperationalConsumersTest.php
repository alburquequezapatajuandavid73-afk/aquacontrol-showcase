<?php

use App\Actions\CompletarPedidoAction;
use App\Models\AbonoDeuda;
use App\Models\CierreCaja;
use App\Models\Cliente;
use App\Models\ConfiguracionPrecio;
use App\Models\Delivery;
use App\Models\DeudaCliente;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Sede;
use App\Models\TarifaProducto;
use App\Models\User;
use App\Models\Venta;
use App\Services\CierreCajaService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function sedeConsumidorCaja(string $codigo, bool $principal = false): Sede
{
    return Sede::create([
        'codigo' => $codigo,
        'nombre' => "Sede {$codigo}",
        'activo' => true,
        'es_principal' => $principal,
    ]);
}

function usuarioConsumidorCaja(Sede $sede, string $dni, string $nombre): User
{
    return User::factory()->create([
        'sede_id' => $sede->id,
        'dni' => $dni,
        'usuario' => $nombre,
        'estado' => true,
    ]);
}

function clienteConsumidorCaja(string $documento = '70112233'): Cliente
{
    return Cliente::create([
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente Caja Territorial',
        'documento' => $documento,
        'email' => $documento.'@cliente.test',
        'telefono' => '999888777',
        'password' => 'secret123',
        'condicion_pago' => 'Contado',
        'comprobante_predeterminado' => 'Boleta',
        'estado' => true,
    ]);
}

it('vincula una venta POS a la caja de la sede aunque otro usuario la haya abierto', function (): void {
    $sede = sedeConsumidorCaja('POS-COMPARTIDA', true);
    $cajero = usuarioConsumidorCaja($sede, '71000001', 'Cajero que abre');
    $vendedor = usuarioConsumidorCaja($sede, '71000002', 'Vendedor que opera');
    $cliente = clienteConsumidorCaja();
    $producto = Producto::create([
        'nombreProducto' => 'Agua POS territorial',
        'estado' => true,
        'unidad_medida' => 'UND',
        'stock_minimo' => 1,
        'stock' => 10,
        'tipoProducto' => 'DESCARTABLE',
    ]);
    $tarifa = ConfiguracionPrecio::create(['nombre_version' => 'Territorial', 'limite_unidades' => 10, 'activo' => true]);
    TarifaProducto::create([
        'configuracion_precio_id' => $tarifa->id,
        'producto_id' => $producto->id,
        'precio_planta' => 8,
        'precio_delivery' => 9,
        'precio_mayor_planta' => 7,
        'precio_mayor_delivery' => 8,
    ]);
    $caja = app(CierreCajaService::class)->abrirCaja($sede, $cajero, 'mañana', 50);

    $this->withoutMiddleware()->actingAs($vendedor)->postJson(route('ventas.store'), [
        'cliente_id' => $cliente->id,
        'tipo_entrega' => 'planta',
        'metodoPago' => 'EFECTIVO',
        'productos' => [['producto_id' => $producto->id, 'cantidad' => 1]],
    ])->assertCreated();

    $venta = Venta::query()->latest('id')->firstOrFail();
    expect($venta->cierre_caja_id)->toBe($caja->id)
        ->and($venta->user_id)->toBe($vendedor->id)
        ->and($caja->user_id)->toBe($cajero->id);
});

it('registra una cobranza en la caja de la sede y no en otra caja abierta', function (): void {
    $norte = sedeConsumidorCaja('COB-NORTE', true);
    $sur = sedeConsumidorCaja('COB-SUR');
    $cajeroNorte = usuarioConsumidorCaja($norte, '71000003', 'Cajero Norte');
    $cobradorNorte = usuarioConsumidorCaja($norte, '71000004', 'Cobrador Norte');
    $cajeroSur = usuarioConsumidorCaja($sur, '71000005', 'Cajero Sur');
    $cajaNorte = app(CierreCajaService::class)->abrirCaja($norte, $cajeroNorte, 'mañana', 0);
    $cajaSur = app(CierreCajaService::class)->abrirCaja($sur, $cajeroSur, 'mañana', 0);
    $cliente = clienteConsumidorCaja('70112234');
    $venta = Venta::create([
        'fechaVenta' => now(),
        'tipo_comprobante' => 'NOTA_VENTA',
        'serie' => 'NV01',
        'correlativo' => 1,
        'total' => 40,
        'metodoPago' => 'CREDITO',
        'estadoVenta' => Venta::ESTADO_PENDIENTE,
        'tipo_entrega' => 'planta',
        'cliente_id' => $cliente->id,
        'user_id' => $cajeroNorte->id,
        'cierre_caja_id' => $cajaNorte->id,
    ]);
    $deuda = DeudaCliente::create([
        'cliente_id' => $cliente->id,
        'venta_id' => $venta->id,
        'monto_original' => 40,
        'saldo' => 40,
        'fecha_limite' => today()->addWeek(),
        'estado' => DeudaCliente::ESTADO_PENDIENTE,
    ]);

    $this->withoutMiddleware()->actingAs($cobradorNorte)->post(route('ventas.deudas.abonos', $deuda), [
        'monto' => 10,
        'metodo_pago' => 'EFECTIVO',
    ])->assertRedirect()->assertSessionHas('success');

    $abono = AbonoDeuda::query()->firstOrFail();
    expect($abono->cierre_caja_id)->toBe($cajaNorte->id)
        ->and($abono->cierre_caja_id)->not->toBe($cajaSur->id)
        ->and($abono->user_id)->toBe($cobradorNorte->id);
});

it('aísla ventas y cobranzas por sede y rechaza un cobro cruzado', function (): void {
    $norte = sedeConsumidorCaja('VISTA-NORTE', true);
    $sur = sedeConsumidorCaja('VISTA-SUR');
    $usuarioNorte = usuarioConsumidorCaja($norte, '71000010', 'Operador Norte');
    $usuarioSur = usuarioConsumidorCaja($sur, '71000011', 'Operador Sur');
    $rol = Role::findOrCreate('Operador de caja territorial', 'web');
    $rol->update(['estado' => true]);
    $rol->givePermissionTo(Permission::findOrCreate('modulo ventas', 'web'));
    $usuarioNorte->assignRole($rol);
    $usuarioSur->assignRole($rol);
    $cajaNorte = app(CierreCajaService::class)->abrirCaja($norte, $usuarioNorte, 'mañana', 0);
    $cajaSur = app(CierreCajaService::class)->abrirCaja($sur, $usuarioSur, 'tarde', 0);
    $clienteNorte = clienteConsumidorCaja('70112240');
    $clienteNorte->update(['nombre' => 'Cliente visible Norte']);
    $clienteSur = clienteConsumidorCaja('70112241');
    $clienteSur->update(['nombre' => 'Cliente reservado Sur']);

    $crearDeuda = function (Cliente $cliente, User $usuario, CierreCaja $caja, int $correlativo): DeudaCliente {
        $venta = Venta::create([
            'fechaVenta' => now(), 'tipo_comprobante' => 'NOTA_VENTA', 'serie' => 'NV01',
            'correlativo' => $correlativo, 'total' => 25, 'metodoPago' => 'CREDITO',
            'estadoVenta' => Venta::ESTADO_PENDIENTE, 'tipo_entrega' => 'planta',
            'cliente_id' => $cliente->id, 'user_id' => $usuario->id, 'cierre_caja_id' => $caja->id,
        ]);

        return DeudaCliente::create([
            'cliente_id' => $cliente->id, 'venta_id' => $venta->id,
            'monto_original' => 25, 'saldo' => 25, 'fecha_limite' => today()->addWeek(),
            'estado' => DeudaCliente::ESTADO_PENDIENTE,
        ]);
    };

    $deudaNorte = $crearDeuda($clienteNorte, $usuarioNorte, $cajaNorte, 10);
    $deudaSur = $crearDeuda($clienteSur, $usuarioSur, $cajaSur, 11);

    $this->withMiddleware()->actingAs($usuarioNorte)->get(route('ventas.index', ['turno_filtro' => '']))
        ->assertOk()
        ->assertSee('Cliente visible Norte')
        ->assertDontSee('Cliente reservado Sur')
        ->assertSee('Opera Operador Norte');

    $this->withMiddleware()->actingAs($usuarioNorte)->get(route('cobranzas.index'))
        ->assertOk()
        ->assertSee('Cliente visible Norte')
        ->assertDontSee('Cliente reservado Sur')
        ->assertSee('Cobra Operador Norte');

    $this->withMiddleware()->actingAs($usuarioNorte)->post(route('ventas.deudas.abonos', $deudaSur), [
        'monto' => 5,
        'metodo_pago' => 'EFECTIVO',
    ])->assertRedirect()->assertSessionHas('error', 'La cuenta por cobrar no pertenece a la sede operativa seleccionada.');

    expect($deudaNorte->refresh()->saldo)->toBe('25.00')
        ->and($deudaSur->refresh()->saldo)->toBe('25.00');
    $this->assertDatabaseCount('abonos_deuda', 0);
});

it('liquida una entrega únicamente en la caja de la sede del pedido', function (): void {
    $origen = sedeConsumidorCaja('RUTA-ORIGEN', true);
    $ajena = sedeConsumidorCaja('RUTA-AJENA');
    $repartidor = usuarioConsumidorCaja($origen, '71000006', 'Repartidor Origen');
    $otroCajero = usuarioConsumidorCaja($ajena, '71000007', 'Cajero Ajeno');
    $cajaOrigen = app(CierreCajaService::class)->abrirCaja($origen, $repartidor, 'mañana', 0);
    $cajaAjena = app(CierreCajaService::class)->abrirCaja($ajena, $otroCajero, 'mañana', 0);
    $cliente = clienteConsumidorCaja('70112235');
    $producto = Producto::create([
        'nombreProducto' => 'Agua reparto territorial',
        'estado' => true,
        'unidad_medida' => 'UND',
        'stock_minimo' => 1,
        'stock' => 9,
        'tipoProducto' => 'DESCARTABLE',
        'incluye_envase' => false,
    ]);
    $pedido = Pedido::create([
        'cliente_id' => $cliente->id,
        'codigo_comprobante' => 'PED-CAJA-SEDE',
        'metodo_pago' => 'EFECTIVO',
        'tipo_comprobante' => 'NOTA_VENTA',
        'direccion_envio' => 'Dirección territorial',
        'sede_id' => $origen->id,
        'estado_pago' => 'pendiente',
        'estado_entrega' => 'en_ruta',
        'stock_despachado_at' => now(),
        'total' => 18,
    ]);
    $detalle = $pedido->detalles()->create([
        'producto_id' => $producto->id,
        'cantidad' => 2,
        'precio' => 9,
        'subtotal' => 18,
    ]);
    Delivery::create([
        'pedido_id' => $pedido->id,
        'repartidor_id' => $repartidor->id,
        'numero_intento' => 1,
        'estado' => 'EN_RUTA',
    ]);

    $venta = app(CompletarPedidoAction::class)->execute($pedido, ['monto_cobrado' => 18], $repartidor->id);

    expect($venta->cierre_caja_id)->toBe($cajaOrigen->id)
        ->and($venta->cierre_caja_id)->not->toBe($cajaAjena->id)
        ->and($detalle->refresh()->pedido_id)->toBe($pedido->id);
});

it('impide liquidar un pedido usando un responsable de otra sede', function (): void {
    $origen = sedeConsumidorCaja('RUTA-BLOQUEO', true);
    $ajena = sedeConsumidorCaja('RUTA-INTRUSA');
    $responsableOrigen = usuarioConsumidorCaja($origen, '71000008', 'Responsable Origen');
    $intruso = usuarioConsumidorCaja($ajena, '71000009', 'Responsable Intruso');
    app(CierreCajaService::class)->abrirCaja($origen, $responsableOrigen, 'mañana', 0);
    $cliente = clienteConsumidorCaja('70112236');
    $producto = Producto::create([
        'nombreProducto' => 'Producto bloqueado por sede', 'estado' => true,
        'unidad_medida' => 'UND', 'stock_minimo' => 1, 'stock' => 1,
        'tipoProducto' => 'DESCARTABLE', 'incluye_envase' => false,
    ]);
    $pedido = Pedido::create([
        'cliente_id' => $cliente->id, 'codigo_comprobante' => 'PED-BLOQUEO-SEDE',
        'metodo_pago' => 'EFECTIVO', 'tipo_comprobante' => 'NOTA_VENTA',
        'direccion_envio' => 'Dirección origen', 'sede_id' => $origen->id,
        'estado_pago' => 'pendiente', 'estado_entrega' => 'en_ruta',
        'stock_despachado_at' => now(), 'total' => 9,
    ]);
    $pedido->detalles()->create([
        'producto_id' => $producto->id, 'cantidad' => 1, 'precio' => 9, 'subtotal' => 9,
    ]);

    expect(fn () => app(CompletarPedidoAction::class)->execute($pedido, [], $intruso->id))
        ->toThrow(AuthorizationException::class);

    expect($pedido->refresh()->estado_entrega)->toBe('en_ruta');
    $this->assertDatabaseCount('ventas', 0);
});
