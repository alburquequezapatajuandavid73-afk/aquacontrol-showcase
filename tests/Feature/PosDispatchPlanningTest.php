<?php

use App\Models\CierreCaja;
use App\Models\Cliente;
use App\Models\ConfiguracionPrecio;
use App\Models\Delivery;
use App\Models\OperacionIdempotente;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\RepartoLote;
use App\Models\ReservaStockPedido;
use App\Models\Sede;
use App\Models\TarifaProducto;
use App\Models\User;
use App\Models\Venta;
use App\Notifications\ClienteActivationLink;
use App\Services\ClasificacionTerritorialService;
use App\Services\DeliveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function prepararCatalogoPos(): array
{
    $sede = Sede::firstOrCreate(
        ['codigo' => 'SEDE-POS-TEST'],
        ['nombre' => 'Sede POS Test', 'activo' => true, 'es_principal' => true],
    );
    $operador = User::create([
        'usuario' => 'operador-pos',
        'email' => 'operador-pos@example.test',
        'dni' => '10101010',
        'password' => 'secret123',
        'estado' => true,
        'sede_id' => $sede->id,
    ]);
    $producto = Producto::create([
        'nombreProducto' => 'Bidón para POS',
        'estado' => true,
        'unidad_medida' => 'UND',
        'stock_minimo' => 1,
        'stock' => 20,
        'tipoProducto' => 'DESCARTABLE',
    ]);
    $tarifa = ConfiguracionPrecio::create([
        'nombre_version' => 'Tarifa POS direcciones',
        'limite_unidades' => 10,
        'activo' => true,
    ]);
    TarifaProducto::create([
        'configuracion_precio_id' => $tarifa->id,
        'producto_id' => $producto->id,
        'precio_planta' => 8,
        'precio_delivery' => 10,
        'precio_mayor_planta' => 7,
        'precio_mayor_delivery' => 9,
    ]);

    return [$operador, $producto];
}

it('muestra los tres documentos y deja solo la nota de venta disponible en el POS', function () {
    [$operador] = prepararCatalogoPos();

    $this->withoutMiddleware()->actingAs($operador)
        ->get(route('ventas.create'))
        ->assertOk()
        ->assertSee('Tipo de comprobante')
        ->assertSee('Nota de venta interna')
        ->assertSee('Boleta')
        ->assertSee('Factura')
        ->assertSee('Formato de salida')
        ->assertSee('Ticket térmico 80 mm')
        ->assertSee('Documento PDF A4')
        ->assertSee('Etapas del punto de venta')
        ->assertSee('pasoActual: 1', false)
        ->assertSee('avanzarPaso()', false)
        ->assertSee('Resumen de la operación')
        ->assertSee('Próximamente');
});

it('mantiene los controles del paso cuatro fuera del resumen lateral', function () {
    [$operador] = prepararCatalogoPos();

    $respuesta = $this->withoutMiddleware()->actingAs($operador)
        ->get(route('ventas.create'))
        ->assertOk();
    $html = $respuesta->getContent();

    expect(strpos($html, 'Paso 4 · Pago y confirmación'))
        ->toBeLessThan(strpos($html, 'Resumen de la operación'))
        ->and(substr_count($html, 'name="tipo_comprobante"'))->toBe(1)
        ->and(substr_count($html, 'name="formato_comprobante"'))->toBe(1)
        ->and(substr_count($html, 'name="metodoPago"'))->toBe(1)
        ->and($html)->toContain('Confirma que toda la información sea correcta.');
});

it('rechaza comprobantes todavía no habilitados sin crear efectos comerciales', function (string $tipoComprobante) {
    [$operador, $producto] = prepararCatalogoPos();
    $cliente = Cliente::create([
        'tipo_cliente' => 'Empresa',
        'nombre' => 'Cliente comprobante futuro',
        'documento' => '20123456789',
        'telefono' => '955444333',
        'password' => 'secret123',
        'estado' => true,
    ]);

    $this->withoutMiddleware()->actingAs($operador)->postJson(route('ventas.store'), [
        'cliente_id' => $cliente->id,
        'is_express' => false,
        'tipo_entrega' => 'delivery',
        'tipo_comprobante' => $tipoComprobante,
        'metodoPago' => 'EFECTIVO',
        'direccion_alias' => 'Negocio',
        'direccion_envio' => 'Av. Comprobantes 100',
        'zona_sugerida' => 'Sector comercial',
        'productos' => [['id' => $producto->id, 'cantidad' => 2]],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('tipo_comprobante');

    expect(Venta::query()->count())->toBe(0)
        ->and(Pedido::query()->count())->toBe(0)
        ->and(ReservaStockPedido::query()->count())->toBe(0)
        ->and((int) $producto->refresh()->stock)->toBe(20);
})->with(['BOLETA', 'FACTURA']);

it('rechaza formatos de salida todavía no habilitados sin efectos comerciales', function () {
    [$operador, $producto] = prepararCatalogoPos();
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente formato futuro',
        'documento' => '20445566',
        'telefono' => '944333222',
        'password' => 'secret123',
        'estado' => true,
    ]);

    $this->withoutMiddleware()->actingAs($operador)->postJson(route('ventas.store'), [
        'cliente_id' => $cliente->id,
        'is_express' => false,
        'tipo_entrega' => 'delivery',
        'tipo_comprobante' => 'NOTA_VENTA',
        'formato_comprobante' => 'PDF_A4',
        'metodoPago' => 'EFECTIVO',
        'direccion_alias' => 'Casa',
        'direccion_envio' => 'Av. Formatos 200',
        'zona_sugerida' => 'Sector formatos',
        'productos' => [['id' => $producto->id, 'cantidad' => 1]],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('formato_comprobante');

    expect(Venta::query()->count())->toBe(0)
        ->and(Pedido::query()->count())->toBe(0)
        ->and(ReservaStockPedido::query()->count())->toBe(0)
        ->and((int) $producto->refresh()->stock)->toBe(20);
});

it('registra un cliente Express de recojo sin exigir ni crear una dirección', function () {
    [$operador, $producto] = prepararCatalogoPos();
    CierreCaja::create([
        'fecha_cierre' => today(),
        'turno' => now()->hour < 14 ? 'mañana' : 'tarde',
        'monto_inicial' => 0,
        'estado' => 'ABIERTO',
        'abierto_at' => now(),
        'total_sistema' => 0,
        'total_real_entregado' => 0,
        'descuadrado' => 0,
        'user_id' => $operador->id,
    ]);

    $respuesta = $this->withoutMiddleware()->actingAs($operador)->postJson(route('ventas.store'), [
        'cliente_id' => 'NUEVO_CON_DNI_70707070',
        'is_express' => true,
        'express_tipo_cliente' => 'Persona',
        'express_nombre' => 'Cliente Express Planta',
        'express_dni' => '70707070',
        'express_telefono' => null,
        'tipo_entrega' => 'planta',
        'tipo_comprobante' => 'NOTA_VENTA',
        'metodoPago' => 'EFECTIVO',
        'productos' => [['id' => $producto->id, 'cantidad' => 1]],
    ])->assertCreated()->assertJsonPath('success', true);

    $cliente = Cliente::query()->where('documento', '70707070')->firstOrFail();
    $venta = Venta::query()->findOrFail($respuesta->json('venta_id'));
    expect($cliente->direcciones()->count())->toBe(0)
        ->and($venta->cliente_id)->toBe($cliente->id)
        ->and($venta->tipo_comprobante)->toBe('NOTA_VENTA')
        ->and($venta->formato_comprobante)->toBe('TICKET_80MM')
        ->and($respuesta->json('comprobante_url'))->toBe(route('ventas.ticket', $venta))
        ->and(Pedido::query()->count())->toBe(0);
});

it('crea cliente dirección reutilizable y pedido pendiente para un Express con reparto', function () {
    Notification::fake();
    [$operador, $producto] = prepararCatalogoPos();

    $respuesta = $this->withoutMiddleware()->actingAs($operador)->postJson(route('ventas.store'), [
        'cliente_id' => 'NUEVO_CON_DNI_71717171',
        'is_express' => true,
        'express_tipo_cliente' => 'Persona',
        'express_nombre' => 'Cliente Express Reparto',
        'express_dni' => '71717171',
        'express_telefono' => '987654321',
        'express_email' => 'express-reparto@example.test',
        'tipo_entrega' => 'delivery',
        'tipo_comprobante' => 'NOTA_VENTA',
        'metodoPago' => 'EFECTIVO',
        'direccion_alias' => 'Casa',
        'direccion_envio' => 'Av. Las Palmeras 321',
        'referencia_entrega' => 'Portón azul',
        'zona_sugerida' => 'Urbanización Las Palmeras',
        'productos' => [['id' => $producto->id, 'cantidad' => 2]],
    ])->assertCreated()
        ->assertJsonPath('estado_entrega', DeliveryService::PENDIENTE)
        ->assertJsonPath('lote_id', null)
        ->assertJsonPath('venta_id', null);

    $cliente = Cliente::query()->where('documento', '71717171')->firstOrFail();
    $direccion = $cliente->direcciones()->firstOrFail();
    $pedido = Pedido::query()->findOrFail($respuesta->json('pedido_id'));

    expect($direccion->alias)->toBe('Casa')
        ->and($direccion->estado_clasificacion)->toBe('SIN_CLASIFICAR')
        ->and($direccion->sector)->toBe('Urbanización Las Palmeras')
        ->and($pedido->cliente_id)->toBe($cliente->id)
        ->and($pedido->cliente_direccion_id)->toBe($direccion->id)
        ->and($pedido->direccion_envio)->toBe('Av. Las Palmeras 321')
        ->and($pedido->estado_entrega)->toBe(DeliveryService::PENDIENTE)
        ->and($pedido->tipo_comprobante)->toBe('NOTA_VENTA')
        ->and($pedido->formato_comprobante)->toBe('TICKET_80MM')
        ->and($cliente->acceso_app_estado)->toBe(Cliente::ACCESO_PENDIENTE)
        ->and(Hash::check($cliente->documento, $cliente->password))->toBeFalse()
        ->and(DB::table('cliente_activation_tokens')->where('cliente_id', $cliente->id)->count())->toBe(1)
        ->and(Venta::query()->count())->toBe(0)
        ->and(RepartoLote::query()->count())->toBe(0)
        ->and(Delivery::query()->count())->toBe(0);
    Notification::assertSentOnDemand(ClienteActivationLink::class);
});

it('usa una dirección guardada del cliente registrado sin reescribir su fotografía', function () {
    [$operador, $producto] = prepararCatalogoPos();
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente con domicilio',
        'documento' => '72727272',
        'telefono' => '999888777',
        'password' => 'secret123',
        'estado' => true,
    ]);
    $direccion = app(ClasificacionTerritorialService::class)->crearDireccion($cliente, [
        'alias' => 'Negocio',
        'direccion' => 'Jr. Comercio 456',
        'referencia' => 'Segundo piso',
        'zona_sugerida' => 'Mercado central',
        'es_predeterminada' => true,
    ], $operador->id);

    $respuesta = $this->withoutMiddleware()->actingAs($operador)->postJson(route('ventas.store'), [
        'cliente_id' => $cliente->id,
        'is_express' => false,
        'tipo_entrega' => 'delivery',
        'tipo_comprobante' => 'NOTA_VENTA',
        'metodoPago' => 'EFECTIVO',
        'cliente_direccion_id' => $direccion->id,
        'direccion_envio' => 'Dirección manipulada',
        'productos' => [['id' => $producto->id, 'cantidad' => 1]],
    ])->assertCreated();

    $pedido = Pedido::query()->findOrFail($respuesta->json('pedido_id'));
    expect($pedido->cliente_direccion_id)->toBe($direccion->id)
        ->and($pedido->direccion_alias)->toBe('Negocio')
        ->and($pedido->direccion_envio)->toBe('Jr. Comercio 456')
        ->and($pedido->referencia_entrega)->toBe('Segundo piso');
});

it('crea una nueva dirección para un cliente registrado dentro de la operación POS', function () {
    [$operador, $producto] = prepararCatalogoPos();
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente nueva dirección',
        'documento' => '73737373',
        'telefono' => '988777666',
        'password' => 'secret123',
        'estado' => true,
    ]);

    $respuesta = $this->withoutMiddleware()->actingAs($operador)->postJson(route('ventas.store'), [
        'cliente_id' => $cliente->id,
        'is_express' => false,
        'tipo_entrega' => 'delivery',
        'tipo_comprobante' => 'NOTA_VENTA',
        'metodoPago' => 'EFECTIVO',
        'direccion_alias' => 'Trabajo',
        'direccion_envio' => 'Parque Industrial Mz. A',
        'referencia_entrega' => 'Almacén 4',
        'zona_sugerida' => 'Parque industrial',
        'direccion_predeterminada' => true,
        'productos' => [['id' => $producto->id, 'cantidad' => 1]],
    ])->assertCreated();

    $direccion = $cliente->direcciones()->firstOrFail();
    $pedido = Pedido::query()->findOrFail($respuesta->json('pedido_id'));
    expect($direccion->alias)->toBe('Trabajo')
        ->and($direccion->es_predeterminada)->toBeTrue()
        ->and($pedido->cliente_direccion_id)->toBe($direccion->id)
        ->and($pedido->estado_entrega)->toBe(DeliveryService::PENDIENTE);
});

it('presenta el POS sin controles de repartidor ni sede manual', function () {
    [$operador] = prepararCatalogoPos();

    $this->withoutMiddleware()->actingAs($operador)->get(route('ventas.create'))
        ->assertOk()
        ->assertSee('Paso 1 · Tipo de operación')
        ->assertSee('Paso 2 · Cliente y destino')
        ->assertSee('Paso 3 · Productos')
        ->assertSee('Resumen de la operación')
        ->assertSee('Venta inmediata')
        ->assertSee('Pedido para reparto')
        ->assertSee('Buscar producto')
        ->assertSee('Todas las categorías')
        ->assertSee('Se generará la venta, la salida de stock, el movimiento de caja y la Nota de venta interna.')
        ->assertSee('Se creará un pedido pendiente y se reservará el stock.')
        ->assertSee('cantidad: 0', false)
        ->assertSee('Cerrar aviso')
        ->assertSee('Operación no completada')
        ->assertSee('El formulario conserva la información.')
        ->assertSee('aria-live="polite"', false)
        ->assertDontSee('alert(', false)
        ->assertDontSee('confirm(', false)
        ->assertSee('Destino para planificación')
        ->assertSee('Enviar pedido a planificación')
        ->assertSee('No encuentro mi zona')
        ->assertSee('Nuevo cliente Express')
        ->assertSee('01 · Identificación')
        ->assertSee('02 · Primera dirección')
        ->assertDontSee('name="repartidor_id"', false)
        ->assertDontSee('name="sede_id"', false)
        ->assertDontSee('name="vehiculo_placa"', false);
});

it('protege las reservas de reparto frente a ventas inmediatas y muestra la disponibilidad real', function () {
    [$operador, $producto] = prepararCatalogoPos();
    $sede = Sede::query()->where('codigo', 'SEDE-POS-TEST')->firstOrFail();
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente con stock reservado',
        'documento' => '74747474',
        'telefono' => '977666555',
        'password' => 'secret123',
        'estado' => true,
    ]);

    $pedido = $this->withoutMiddleware()->actingAs($operador)->postJson(route('ventas.store'), [
        'cliente_id' => $cliente->id,
        'is_express' => false,
        'tipo_entrega' => 'delivery',
        'tipo_comprobante' => 'NOTA_VENTA',
        'metodoPago' => 'EFECTIVO',
        'direccion_alias' => 'Casa',
        'direccion_envio' => 'Av. Reserva 123',
        'zona_sugerida' => 'Sector de prueba',
        'productos' => [['id' => $producto->id, 'cantidad' => 18]],
    ])->assertCreated();

    $this->assertDatabaseHas('reservas_stock_pedidos', [
        'pedido_id' => $pedido->json('pedido_id'),
        'producto_id' => $producto->id,
        'cantidad' => 18,
        'estado' => ReservaStockPedido::RESERVADA,
    ]);

    $this->withoutMiddleware()->actingAs($operador)->get(route('ventas.create'))
        ->assertOk()
        ->assertSee("stock_fisico: parseInt('20.000')", false)
        ->assertSee("stock_reservado: parseInt('18')", false)
        ->assertSee("stock_disponible: parseInt('2')", false)
        ->assertSee('Reservadas:');

    CierreCaja::create([
        'fecha_cierre' => today(),
        'turno' => now()->hour < 14 ? 'mañana' : 'tarde',
        'monto_inicial' => 0,
        'estado' => 'ABIERTO',
        'abierto_at' => now(),
        'total_sistema' => 0,
        'total_real_entregado' => 0,
        'descuadrado' => 0,
        'user_id' => $operador->id,
        'sede_id' => $sede->id,
    ]);

    $ventaBase = [
        'cliente_id' => $cliente->id,
        'is_express' => false,
        'tipo_entrega' => 'planta',
        'tipo_comprobante' => 'NOTA_VENTA',
        'metodoPago' => 'EFECTIVO',
    ];

    $this->withoutMiddleware()->actingAs($operador)->postJson(route('ventas.store'), [
        ...$ventaBase,
        'productos' => [['id' => $producto->id, 'cantidad' => 3]],
    ])->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', "Error al procesar el pedido: Stock disponible insuficiente para 'Bidón para POS'. Disponible para vender: 2; reservado para reparto: 18.");

    expect((int) $producto->refresh()->stock)->toBe(20)
        ->and(Venta::query()->count())->toBe(0)
        ->and(ReservaStockPedido::query()->where('estado', ReservaStockPedido::RESERVADA)->sum('cantidad'))->toBe(18);

    $this->withoutMiddleware()->actingAs($operador)->postJson(route('ventas.store'), [
        ...$ventaBase,
        'productos' => [['id' => $producto->id, 'cantidad' => 2]],
    ])->assertCreated()->assertJsonPath('success', true);

    expect((int) $producto->refresh()->stock)->toBe(18)
        ->and(Venta::query()->count())->toBe(1)
        ->and(ReservaStockPedido::query()->where('estado', ReservaStockPedido::RESERVADA)->sum('cantidad'))->toBe(18);
});

it('revierte cliente stock caja y venta cuando falla cualquier etapa de la venta inmediata', function () {
    [$operador] = prepararCatalogoPos();
    $sede = Sede::query()->where('codigo', 'SEDE-POS-TEST')->firstOrFail();
    $productoSinTarifa = Producto::create([
        'nombreProducto' => 'Producto sin tarifa transaccional',
        'estado' => true,
        'unidad_medida' => 'UND',
        'stock_minimo' => 1,
        'stock' => 9,
        'tipoProducto' => 'DESCARTABLE',
    ]);
    CierreCaja::create([
        'fecha_cierre' => today(),
        'turno' => now()->hour < 14 ? 'mañana' : 'tarde',
        'monto_inicial' => 0,
        'estado' => 'ABIERTO',
        'abierto_at' => now(),
        'total_sistema' => 0,
        'total_real_entregado' => 0,
        'descuadrado' => 0,
        'user_id' => $operador->id,
        'sede_id' => $sede->id,
    ]);

    $this->withoutMiddleware()->actingAs($operador)->postJson(route('ventas.store'), [
        'cliente_id' => 'NUEVO_CON_DNI_79797979',
        'is_express' => true,
        'express_tipo_cliente' => 'Persona',
        'express_nombre' => 'Cliente que debe revertirse',
        'express_dni' => '79797979',
        'tipo_entrega' => 'planta',
        'tipo_comprobante' => 'NOTA_VENTA',
        'metodoPago' => 'EFECTIVO',
        'productos' => [['id' => $productoSinTarifa->id, 'cantidad' => 2]],
    ])->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', "Error al procesar el pedido: El producto {$productoSinTarifa->id} ({$productoSinTarifa->nombreProducto}) no tiene una tarifa comercial completa.");

    expect((int) $productoSinTarifa->refresh()->stock)->toBe(9)
        ->and(Cliente::query()->where('documento', '79797979')->exists())->toBeFalse()
        ->and(Venta::query()->count())->toBe(0)
        ->and(DB::table('detalle_ventas')->count())->toBe(0)
        ->and(DB::table('historial_inventarios')->where('referencia_tipo', 'venta')->count())->toBe(0);
});

it('repite una venta inmediata con la misma clave sin duplicar efectos comerciales', function () {
    [$operador, $producto] = prepararCatalogoPos();
    $sede = Sede::query()->where('codigo', 'SEDE-POS-TEST')->firstOrFail();
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => 'Cliente idempotente', 'documento' => '75757575',
        'telefono' => '966555444', 'password' => 'secret123', 'estado' => true,
    ]);
    CierreCaja::create([
        'fecha_cierre' => today(), 'turno' => now()->hour < 14 ? 'mañana' : 'tarde',
        'monto_inicial' => 0, 'estado' => 'ABIERTO', 'abierto_at' => now(),
        'total_sistema' => 0, 'total_real_entregado' => 0, 'descuadrado' => 0,
        'user_id' => $operador->id, 'sede_id' => $sede->id,
    ]);
    $clave = (string) Str::uuid();
    $payload = [
        'operation_uuid' => $clave,
        'cliente_id' => $cliente->id,
        'is_express' => false,
        'tipo_entrega' => 'planta',
        'tipo_comprobante' => 'NOTA_VENTA',
        'metodoPago' => 'EFECTIVO',
        'productos' => [['id' => $producto->id, 'cantidad' => 3]],
    ];

    $primera = $this->withoutMiddleware()->actingAs($operador)
        ->postJson(route('ventas.store'), $payload)
        ->assertCreated()
        ->assertHeader('Idempotency-Key', $clave);
    $segunda = $this->withoutMiddleware()->actingAs($operador)
        ->postJson(route('ventas.store'), $payload)
        ->assertCreated()
        ->assertHeader('Idempotency-Replayed', 'true')
        ->assertJsonPath('idempotency_replayed', true);

    expect($segunda->json('venta_id'))->toBe($primera->json('venta_id'))
        ->and(Venta::query()->count())->toBe(1)
        ->and((int) $producto->refresh()->stock)->toBe(17)
        ->and(OperacionIdempotente::query()->where('clave', $clave)->value('estado'))->toBe(OperacionIdempotente::COMPLETADA);
});

it('repite un pedido Express sin duplicar cliente dirección pedido ni reserva', function () {
    [$operador, $producto] = prepararCatalogoPos();
    $clave = (string) Str::uuid();
    $payload = [
        'operation_uuid' => $clave,
        'cliente_id' => 'NUEVO_CON_DNI_76767676',
        'is_express' => true,
        'express_tipo_cliente' => 'Persona',
        'express_nombre' => 'Cliente Express Idempotente',
        'express_dni' => '76767676',
        'express_telefono' => '955444333',
        'express_email' => 'express-idempotente@example.test',
        'tipo_entrega' => 'delivery',
        'tipo_comprobante' => 'NOTA_VENTA',
        'metodoPago' => 'EFECTIVO',
        'direccion_alias' => 'Casa',
        'direccion_envio' => 'Av. Idempotencia 456',
        'zona_sugerida' => 'Sector idempotente',
        'productos' => [['id' => $producto->id, 'cantidad' => 4]],
    ];

    $primera = $this->withoutMiddleware()->actingAs($operador)
        ->postJson(route('ventas.store'), $payload)
        ->assertCreated();
    $segunda = $this->withoutMiddleware()->actingAs($operador)
        ->postJson(route('ventas.store'), $payload)
        ->assertCreated()
        ->assertHeader('Idempotency-Replayed', 'true');

    expect($segunda->json('pedido_id'))->toBe($primera->json('pedido_id'))
        ->and(Cliente::query()->where('documento', '76767676')->count())->toBe(1)
        ->and(Cliente::query()->where('documento', '76767676')->firstOrFail()->direcciones()->count())->toBe(1)
        ->and(Pedido::query()->count())->toBe(1)
        ->and(ReservaStockPedido::query()->count())->toBe(1)
        ->and((int) $producto->refresh()->stock)->toBe(20);
});

it('rechaza reutilizar una clave con datos diferentes', function () {
    [$operador, $producto] = prepararCatalogoPos();
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => 'Cliente conflicto', 'documento' => '77777777',
        'telefono' => '944333222', 'password' => 'secret123', 'estado' => true,
    ]);
    $clave = (string) Str::uuid();
    $base = [
        'operation_uuid' => $clave,
        'cliente_id' => $cliente->id,
        'is_express' => false,
        'tipo_entrega' => 'delivery',
        'tipo_comprobante' => 'NOTA_VENTA',
        'metodoPago' => 'EFECTIVO',
        'direccion_alias' => 'Casa',
        'direccion_envio' => 'Calle Conflicto 100',
        'zona_sugerida' => 'Sector conflicto',
    ];

    $this->withoutMiddleware()->actingAs($operador)->postJson(route('ventas.store'), [
        ...$base,
        'productos' => [['id' => $producto->id, 'cantidad' => 1]],
    ])->assertCreated();

    $this->withoutMiddleware()->actingAs($operador)->postJson(route('ventas.store'), [
        ...$base,
        'productos' => [['id' => $producto->id, 'cantidad' => 2]],
    ])->assertConflict()
        ->assertJsonPath('code', 'IDEMPOTENCY_PAYLOAD_CONFLICT');

    expect(Pedido::query()->count())->toBe(1)
        ->and(ReservaStockPedido::query()->sum('cantidad'))->toBe(1);
});

it('reconcilia una respuesta perdida cuando la venta ya quedó confirmada', function () {
    [$operador, $producto] = prepararCatalogoPos();
    $sede = Sede::query()->where('codigo', 'SEDE-POS-TEST')->firstOrFail();
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => 'Cliente reconciliación', 'documento' => '78787878',
        'telefono' => '933222111', 'password' => 'secret123', 'estado' => true,
    ]);
    CierreCaja::create([
        'fecha_cierre' => today(), 'turno' => now()->hour < 14 ? 'mañana' : 'tarde',
        'monto_inicial' => 0, 'estado' => 'ABIERTO', 'abierto_at' => now(),
        'total_sistema' => 0, 'total_real_entregado' => 0, 'descuadrado' => 0,
        'user_id' => $operador->id, 'sede_id' => $sede->id,
    ]);
    $clave = (string) Str::uuid();
    $payload = [
        'operation_uuid' => $clave, 'cliente_id' => $cliente->id, 'is_express' => false,
        'tipo_entrega' => 'planta', 'tipo_comprobante' => 'NOTA_VENTA', 'metodoPago' => 'EFECTIVO',
        'productos' => [['id' => $producto->id, 'cantidad' => 2]],
    ];

    $primera = $this->withoutMiddleware()->actingAs($operador)
        ->postJson(route('ventas.store'), $payload)->assertCreated();
    OperacionIdempotente::query()->where('clave', $clave)->update([
        'estado' => OperacionIdempotente::PROCESANDO,
        'respuesta' => null,
        'codigo_http' => null,
        'completado_at' => null,
        'bloqueado_at' => now(),
    ]);

    $reconciliada = $this->withoutMiddleware()->actingAs($operador)
        ->postJson(route('ventas.store'), $payload)
        ->assertCreated()
        ->assertHeader('Idempotency-Replayed', 'true');

    expect($reconciliada->json('venta_id'))->toBe($primera->json('venta_id'))
        ->and(Venta::query()->count())->toBe(1)
        ->and((int) $producto->refresh()->stock)->toBe(18)
        ->and(OperacionIdempotente::query()->where('clave', $clave)->value('estado'))->toBe(OperacionIdempotente::COMPLETADA);
});

it('permite reintentar la misma operación después de un fallo sin efectos parciales', function () {
    [$operador, $producto] = prepararCatalogoPos();
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => 'Cliente reintento', 'documento' => '79797979',
        'telefono' => '922111000', 'password' => 'secret123', 'estado' => true,
    ]);
    $clave = (string) Str::uuid();
    $payload = [
        'operation_uuid' => $clave, 'cliente_id' => $cliente->id, 'is_express' => false,
        'tipo_entrega' => 'delivery', 'tipo_comprobante' => 'NOTA_VENTA', 'metodoPago' => 'EFECTIVO',
        'direccion_alias' => 'Casa', 'direccion_envio' => 'Av. Reintento 500', 'zona_sugerida' => 'Sector reintento',
        'productos' => [['id' => $producto->id, 'cantidad' => 21]],
    ];

    $this->withoutMiddleware()->actingAs($operador)
        ->postJson(route('ventas.store'), $payload)
        ->assertUnprocessable();

    expect(Pedido::query()->count())->toBe(0)
        ->and(Cliente::query()->whereKey($cliente->id)->firstOrFail()->direcciones()->count())->toBe(0)
        ->and(OperacionIdempotente::query()->where('clave', $clave)->value('estado'))->toBe(OperacionIdempotente::FALLIDA);

    $producto->update(['stock' => 25]);

    $this->withoutMiddleware()->actingAs($operador)
        ->postJson(route('ventas.store'), $payload)
        ->assertCreated()
        ->assertJsonPath('estado_entrega', DeliveryService::PENDIENTE);

    expect(Pedido::query()->count())->toBe(1)
        ->and(ReservaStockPedido::query()->sum('cantidad'))->toBe(21)
        ->and(OperacionIdempotente::query()->where('clave', $clave)->value('estado'))->toBe(OperacionIdempotente::COMPLETADA);
});
