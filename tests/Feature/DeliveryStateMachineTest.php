<?php

use App\Models\CierreCaja;
use App\Models\Cliente;
use App\Models\IncidenciaReparto;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\RepartoLote;
use App\Models\ReservaStockPedido;
use App\Models\Sede;
use App\Models\User;
use App\Models\Venta;
use App\Services\DeliveryService;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

function usuarioDelivery(string $rol = 'Repartidor', string $dni = '44556677'): User
{
    Role::findOrCreate($rol, 'web');
    $sede = Sede::firstOrCreate(
        ['codigo' => 'SEDE-DELIVERY-TEST'],
        ['nombre' => 'Sede Delivery Test', 'activo' => true, 'es_principal' => true],
    );
    $usuario = User::create([
        'usuario' => $rol.' '.$dni,
        'email' => $dni.'@delivery.example.test',
        'dni' => $dni,
        'password' => 'secret123',
        'estado' => true,
        'sede_id' => $sede->id,
    ]);
    $usuario->assignRole($rol);

    return $usuario;
}

function clienteDelivery(): Cliente
{
    return Cliente::create([
        'email' => 'delivery@example.test', 'password' => 'secret123', 'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente Delivery', 'documento' => '77889911', 'direccion' => 'Ruta de pruebas 100',
        'condicion_pago' => 'Contado', 'comprobante_predeterminado' => 'Boleta', 'estado' => true,
    ]);
}

function productoDelivery(int $stock = 30): Producto
{
    return Producto::create([
        'nombreProducto' => 'Bidón Delivery 20L', 'estado' => true, 'unidad_medida' => 'UND',
        'stock_minimo' => 2, 'stock' => $stock, 'tipoProducto' => 'DESCARTABLE', 'incluye_envase' => false,
    ]);
}

function pedidoDelivery(Cliente $cliente, Producto $producto, int $numero, int $cantidad = 2): Pedido
{
    $sede = Sede::query()->where('codigo', 'SEDE-DELIVERY-TEST')->firstOrFail();
    $pedido = Pedido::create([
        'cliente_id' => $cliente->id, 'codigo_comprobante' => 'PED-TEST-'.str_pad((string) $numero, 3, '0', STR_PAD_LEFT),
        'metodo_pago' => 'efectivo', 'tipo_comprobante' => 'NOTA_VENTA', 'direccion_envio' => 'Ruta de pruebas 100',
        'estado_pago' => 'pendiente', 'estado_entrega' => 'pendiente', 'total' => $cantidad * 12,
        'sede_id' => $sede->id,
    ]);
    $pedido->detalles()->create(['producto_id' => $producto->id, 'cantidad' => $cantidad, 'precio' => 12, 'subtotal' => $cantidad * 12]);

    return $pedido;
}

function cajaDelivery(User $usuario): CierreCaja
{
    return CierreCaja::create([
        'fecha_cierre' => today(), 'turno' => now()->hour < 14 ? 'mañana' : 'tarde', 'monto_inicial' => 20,
        'estado' => 'ABIERTO', 'abierto_at' => now(), 'total_sistema' => 0, 'total_real_entregado' => 0,
        'descuadrado' => 0, 'user_id' => $usuario->id,
    ]);
}

it('impide saltar de pendiente a en ruta sin asignación', function (): void {
    $admin = usuarioDelivery('SuperAdmin', '44556670');
    $pedido = pedidoDelivery(clienteDelivery(), productoDelivery(), 1);

    expect(fn () => app(DeliveryService::class)->avanzar($pedido->id, DeliveryService::EN_RUTA, $admin->id))
        ->toThrow(ValidationException::class);
    expect($pedido->refresh()->estado_entrega)->toBe('pendiente');
});

it('asigna atómicamente pedidos pendientes a un lote y repartidor activo', function (): void {
    $admin = usuarioDelivery('SuperAdmin', '44556671');
    $repartidor = usuarioDelivery('Repartidor', '44556672');
    $cliente = clienteDelivery();
    $producto = productoDelivery();
    $pedidos = [pedidoDelivery($cliente, $producto, 1), pedidoDelivery($cliente, $producto, 2)];

    $lote = app(DeliveryService::class)->asignarLote(collect($pedidos)->pluck('id')->all(), $repartidor->id, $admin->id, 'ABC-123');

    expect($lote->estado)->toBe(RepartoLote::ASIGNADO)
        ->and($lote->entregas)->toHaveCount(2)
        ->and(Pedido::whereIn('id', collect($pedidos)->pluck('id'))->where('estado_entrega', 'asignado')->count())->toBe(2);
    $this->assertDatabaseHas('deliveries', ['reparto_lote_id' => $lote->id, 'repartidor_id' => $repartidor->id, 'estado' => 'ASIGNADO']);
});

it('inicia el lote completo una sola vez y descuenta stock al salir', function (): void {
    $admin = usuarioDelivery('SuperAdmin', '44556673');
    $repartidor = usuarioDelivery('Repartidor', '44556674');
    $cliente = clienteDelivery();
    $producto = productoDelivery(20);
    $primero = pedidoDelivery($cliente, $producto, 1);
    $segundo = pedidoDelivery($cliente, $producto, 2);
    $lote = app(DeliveryService::class)->asignarLote([$primero->id, $segundo->id], $repartidor->id, $admin->id);

    app(DeliveryService::class)->iniciarLote($lote->id, $repartidor->id);

    expect($lote->refresh()->estado)->toBe(RepartoLote::EN_RUTA)
        ->and($primero->refresh()->estado_entrega)->toBe('en_ruta')
        ->and($segundo->refresh()->estado_entrega)->toBe('en_ruta')
        ->and((int) $producto->refresh()->stock)->toBe(16);
    expect(fn () => app(DeliveryService::class)->iniciarLote($lote->id, $repartidor->id))->toThrow(ValidationException::class);
});

it('revierte la confirmación de entrega cuando no existe una caja abierta', function (): void {
    $admin = usuarioDelivery('SuperAdmin', '44556685');
    $repartidor = usuarioDelivery('Repartidor', '44556686');
    $producto = productoDelivery(30);
    $pedido = pedidoDelivery(clienteDelivery(), $producto, 1);
    $lote = app(DeliveryService::class)->asignarLote([$pedido->id], $repartidor->id, $admin->id);
    app(DeliveryService::class)->iniciarLote($lote->id, $repartidor->id);

    expect(fn () => app(DeliveryService::class)->avanzar(
        $pedido->id,
        DeliveryService::ENTREGADO,
        $repartidor->id,
    ))->toThrow(RuntimeException::class, 'Debe abrir la caja');

    expect($pedido->refresh()->estado_entrega)->toBe(DeliveryService::EN_RUTA)
        ->and($pedido->delivery->estado)->toBe('EN_RUTA')
        ->and($lote->refresh()->estado)->toBe(RepartoLote::EN_RUTA)
        ->and((int) $producto->refresh()->stock)->toBe(28);
    $this->assertDatabaseCount('ventas', 0);

    Sanctum::actingAs($repartidor, ['role:repartidor']);
    $this->patchJson("/api/repartidor/pedidos/{$pedido->id}/estado", [
        'estado_entrega' => DeliveryService::ENTREGADO,
    ])->assertConflict()
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Debe abrir la caja de Sede Delivery Test antes de registrar o completar operaciones cobradas.')
        ->assertJsonPath('data.estado', DeliveryService::EN_RUTA);

    expect($pedido->refresh()->estado_entrega)->toBe(DeliveryService::EN_RUTA);
    $this->assertDatabaseCount('ventas', 0);
});

it('impide iniciar o reportar sobre el lote de otro repartidor', function (): void {
    $admin = usuarioDelivery('SuperAdmin', '44556682');
    $asignado = usuarioDelivery('Repartidor', '44556683');
    $intruso = usuarioDelivery('Repartidor', '44556684');
    $pedido = pedidoDelivery(clienteDelivery(), productoDelivery(), 1);
    $lote = app(DeliveryService::class)->asignarLote([$pedido->id], $asignado->id, $admin->id);

    expect(fn () => app(DeliveryService::class)->iniciarLote($lote->id, $intruso->id))
        ->toThrow(ValidationException::class);
    app(DeliveryService::class)->iniciarLote($lote->id, $asignado->id);
    expect(fn () => app(DeliveryService::class)->registrarIncidencia($pedido->id, $intruso->id, [
        'tipo' => IncidenciaReparto::CLIENTE_AUSENTE,
    ]))->toThrow(ValidationException::class);
});

it('registra una pérdida en campo sin descontar dos veces y devuelve unidades no afectadas', function (): void {
    $admin = usuarioDelivery('SuperAdmin', '44556675');
    $repartidor = usuarioDelivery('Repartidor', '44556676');
    $producto = productoDelivery(10);
    $pedido = pedidoDelivery(clienteDelivery(), $producto, 1, 3);
    $lote = app(DeliveryService::class)->asignarLote([$pedido->id], $repartidor->id, $admin->id);
    app(DeliveryService::class)->iniciarLote($lote->id, $repartidor->id);
    $detalle = $pedido->detalles()->firstOrFail();

    app(DeliveryService::class)->registrarIncidencia($pedido->id, $repartidor->id, [
        'tipo' => IncidenciaReparto::BIDON_ROTO,
        'pedido_detalle_id' => $detalle->id,
        'cantidad' => 1,
        'observacion' => 'Rotura durante el traslado',
    ]);

    expect((int) $producto->refresh()->stock)->toBe(9)
        ->and($pedido->refresh()->estado_entrega)->toBe('reprogramacion_pendiente')
        ->and($lote->refresh()->estado)->toBe(RepartoLote::COMPLETADO);
    $this->assertDatabaseHas('incidencias_reparto', ['tipo' => 'bidon_roto', 'cantidad' => 1, 'afecta_inventario' => true]);
    $this->assertDatabaseHas('mermas', [
        'producto_id' => $producto->id, 'pedido_id' => $pedido->id,
        'cantidad' => 1, 'etapa_proceso' => 'Reparto en campo',
    ]);
    $this->assertDatabaseHas('historial_inventarios', [
        'tipo_entidad' => 'producto', 'entidad_id' => $producto->id,
        'categoria_movimiento' => 'MERMA', 'cantidad' => 1,
        'stock_anterior' => 7, 'stock_posterior' => 7,
    ]);
    $this->assertDatabaseHas('tracking_eventos', [
        'pedido_id' => $pedido->id,
        'estado' => 'REPROGRAMACION_PENDIENTE',
        'incidencia_tipo' => 'bidon_roto',
        'incidencia_cantidad' => 1,
        'incidencia_producto' => 'Bidón Delivery 20L',
    ]);

    $reintento = app(DeliveryService::class)->asignarLote([$pedido->id], $repartidor->id, $admin->id);
    expect($pedido->refresh()->estado_entrega)->toBe('asignado')
        ->and($pedido->deliveries()->count())->toBe(2)
        ->and($pedido->delivery->numero_intento)->toBe(2);
    app(DeliveryService::class)->iniciarLote($reintento->id, $repartidor->id);
    expect((int) $producto->refresh()->stock)->toBe(6)
        ->and($pedido->refresh()->estado_entrega)->toBe('en_ruta');
    cajaDelivery($repartidor);
    app(DeliveryService::class)->avanzar($pedido->id, DeliveryService::ENTREGADO, $repartidor->id);
    expect($pedido->refresh()->estado_entrega)->toBe('entregado')
        ->and($pedido->deliveries()->where('numero_intento', 1)->value('estado'))->toBe('CON_INCIDENCIA')
        ->and($pedido->deliveries()->where('numero_intento', 2)->value('estado'))->toBe('ENTREGADO');
    $this->assertDatabaseCount('ventas', 1);
});

it('devuelve todo el pedido cuando el cliente está ausente', function (): void {
    $admin = usuarioDelivery('SuperAdmin', '44556678');
    $repartidor = usuarioDelivery('Repartidor', '44556679');
    $producto = productoDelivery(10);
    $pedido = pedidoDelivery(clienteDelivery(), $producto, 1, 3);
    $lote = app(DeliveryService::class)->asignarLote([$pedido->id], $repartidor->id, $admin->id);
    app(DeliveryService::class)->iniciarLote($lote->id, $repartidor->id);

    app(DeliveryService::class)->registrarIncidencia($pedido->id, $repartidor->id, [
        'tipo' => IncidenciaReparto::CLIENTE_AUSENTE, 'cantidad' => 0,
    ]);

    expect((int) $producto->refresh()->stock)->toBe(10)
        ->and($pedido->refresh()->estado_entrega)->toBe('reprogramacion_pendiente');
    $this->assertDatabaseHas('incidencias_reparto', ['tipo' => 'cliente_ausente', 'afecta_inventario' => false]);
    $this->assertDatabaseCount('mermas', 0);
});

it('completa el lote cuando todas sus entregas alcanzan un estado terminal', function (): void {
    $admin = usuarioDelivery('SuperAdmin', '44556680');
    $repartidor = usuarioDelivery('Repartidor', '44556681');
    $cliente = clienteDelivery();
    $producto = productoDelivery(10);
    $entregado = pedidoDelivery($cliente, $producto, 1);
    $incidencia = pedidoDelivery($cliente, $producto, 2);
    $lote = app(DeliveryService::class)->asignarLote([$entregado->id, $incidencia->id], $repartidor->id, $admin->id);
    app(DeliveryService::class)->iniciarLote($lote->id, $repartidor->id);
    cajaDelivery($repartidor);

    app(DeliveryService::class)->avanzar($entregado->id, DeliveryService::ENTREGADO, $repartidor->id);
    expect($lote->refresh()->estado)->toBe(RepartoLote::EN_RUTA);
    app(DeliveryService::class)->registrarIncidencia($incidencia->id, $repartidor->id, ['tipo' => IncidenciaReparto::CLIENTE_AUSENTE]);

    expect($lote->refresh()->estado)->toBe(RepartoLote::COMPLETADO)
        ->and($lote->completado_at)->not->toBeNull();
});

it('afecta solo la línea reportada en un pedido con varios productos', function (): void {
    $admin = usuarioDelivery('SuperAdmin', '44556689');
    $repartidor = usuarioDelivery('Repartidor', '44556690');
    $productoA = productoDelivery(10);
    $productoA->update(['nombreProducto' => 'Bidón Sano 20L']);
    $productoB = productoDelivery(10);
    $productoB->update(['nombreProducto' => 'Bidón Dañado 20L']);
    $sede = Sede::query()->where('codigo', 'SEDE-DELIVERY-TEST')->firstOrFail();

    $pedido = Pedido::create([
        'cliente_id' => clienteDelivery()->id, 'codigo_comprobante' => 'PED-TEST-MULTI',
        'metodo_pago' => 'efectivo', 'tipo_comprobante' => 'NOTA_VENTA', 'direccion_envio' => 'Ruta de pruebas 100',
        'estado_pago' => 'pendiente', 'estado_entrega' => 'pendiente', 'total' => 60, 'sede_id' => $sede->id,
    ]);
    $lineaA = $pedido->detalles()->create(['producto_id' => $productoA->id, 'cantidad' => 2, 'precio' => 12, 'subtotal' => 24]);
    $lineaB = $pedido->detalles()->create(['producto_id' => $productoB->id, 'cantidad' => 3, 'precio' => 12, 'subtotal' => 36]);

    $lote = app(DeliveryService::class)->asignarLote([$pedido->id], $repartidor->id, $admin->id);
    app(DeliveryService::class)->iniciarLote($lote->id, $repartidor->id);

    expect((int) $productoA->refresh()->stock)->toBe(8)
        ->and((int) $productoB->refresh()->stock)->toBe(7);

    app(DeliveryService::class)->registrarIncidencia($pedido->id, $repartidor->id, [
        'tipo' => IncidenciaReparto::BIDON_ROTO,
        'pedido_detalle_id' => $lineaB->id,
        'cantidad' => 1,
        'observacion' => 'Se rompió al bajarlo del vehículo',
    ]);

    // La línea sana regresa completa; la línea afectada solo pierde la unidad dañada.
    expect((int) $productoA->refresh()->stock)->toBe(10)
        ->and((int) $productoB->refresh()->stock)->toBe(9)
        ->and($pedido->refresh()->estado_entrega)->toBe('reprogramacion_pendiente')
        ->and($lote->refresh()->estado)->toBe(RepartoLote::COMPLETADO);

    $this->assertDatabaseCount('mermas', 1);
    $this->assertDatabaseHas('mermas', [
        'producto_id' => $productoB->id, 'pedido_id' => $pedido->id, 'cantidad' => 1,
    ]);
    $this->assertDatabaseMissing('mermas', ['producto_id' => $productoA->id]);
    $this->assertDatabaseHas('incidencias_reparto', [
        'pedido_detalle_id' => $lineaB->id, 'tipo' => 'bidon_roto', 'cantidad' => 1,
    ]);
    $this->assertDatabaseMissing('historial_inventarios', [
        'tipo_entidad' => 'producto', 'entidad_id' => $productoA->id, 'categoria_movimiento' => 'MERMA',
    ]);
    $this->assertDatabaseHas('historial_inventarios', [
        'tipo_entidad' => 'producto', 'entidad_id' => $productoA->id,
        'tipo_movimiento' => 'ingreso', 'categoria_movimiento' => 'ENTREGA', 'cantidad' => 2,
    ]);
    $this->assertDatabaseHas('historial_inventarios', [
        'tipo_entidad' => 'producto', 'entidad_id' => $productoB->id,
        'categoria_movimiento' => 'MERMA', 'cantidad' => 1,
    ]);
    $this->assertDatabaseCount('ventas', 0);

    $reintento = app(DeliveryService::class)->asignarLote([$pedido->id], $repartidor->id, $admin->id);
    app(DeliveryService::class)->iniciarLote($reintento->id, $repartidor->id);

    expect((int) $productoA->refresh()->stock)->toBe(8)
        ->and((int) $productoB->refresh()->stock)->toBe(6);

    cajaDelivery($repartidor);
    app(DeliveryService::class)->avanzar($pedido->id, DeliveryService::ENTREGADO, $repartidor->id);

    // El re-intento no vuelve a mermar: solo repone y entrega las unidades vigentes.
    expect((int) $productoA->refresh()->stock)->toBe(8)
        ->and((int) $productoB->refresh()->stock)->toBe(6)
        ->and($pedido->refresh()->estado_entrega)->toBe(DeliveryService::ENTREGADO)
        ->and($pedido->deliveries()->where('numero_intento', 1)->value('estado'))->toBe('CON_INCIDENCIA')
        ->and($pedido->deliveries()->where('numero_intento', 2)->value('estado'))->toBe('ENTREGADO');
    $this->assertDatabaseCount('mermas', 1);

    $venta = Venta::query()->where('pedido_id', $pedido->id)->sole();
    expect($venta->detalles()->where('producto_id', $productoA->id)->value('cantidad'))->toBe(2)
        ->and($venta->detalles()->where('producto_id', $productoB->id)->value('cantidad'))->toBe(3);
});

it('devuelve todo el pedido cuando el cliente rechaza la entrega', function (): void {
    $admin = usuarioDelivery('SuperAdmin', '44556691');
    $repartidor = usuarioDelivery('Repartidor', '44556692');
    $producto = productoDelivery(10);
    $pedido = pedidoDelivery(clienteDelivery(), $producto, 1, 3);
    $pedido->reservasStock()->create([
        'producto_id' => $producto->id,
        'cantidad' => 3,
        'estado' => ReservaStockPedido::RESERVADA,
    ]);
    $lote = app(DeliveryService::class)->asignarLote([$pedido->id], $repartidor->id, $admin->id);
    app(DeliveryService::class)->iniciarLote($lote->id, $repartidor->id);

    app(DeliveryService::class)->registrarIncidencia($pedido->id, $repartidor->id, [
        'tipo' => IncidenciaReparto::CLIENTE_REFUSO,
        'observacion' => 'El cliente ya compró agua en otro establecimiento',
    ]);

    expect((int) $producto->refresh()->stock)->toBe(10)
        ->and($pedido->refresh()->estado_entrega)->toBe(DeliveryService::CON_INCIDENCIA)
        ->and($pedido->reservasStock()->where('estado', ReservaStockPedido::RESERVADA)->count())->toBe(0)
        ->and($pedido->reservasStock()->where('estado', ReservaStockPedido::LIBERADA)->count())->toBe(1);
    $this->assertDatabaseHas('incidencias_reparto', [
        'tipo' => 'cliente_refuso', 'afecta_inventario' => false, 'cantidad' => 0,
    ]);
    $this->assertDatabaseCount('mermas', 0);
    $this->assertDatabaseHas('tracking_eventos', [
        'pedido_id' => $pedido->id,
        'estado' => 'CON_INCIDENCIA',
        'incidencia_tipo' => 'cliente_refuso',
    ]);
});

it('exige describir la incidencia cuando el motivo es otra', function (): void {
    $admin = usuarioDelivery('SuperAdmin', '44556693');
    $repartidor = usuarioDelivery('Repartidor', '44556694');
    $producto = productoDelivery(10);
    $pedido = pedidoDelivery(clienteDelivery(), $producto, 1, 2);
    $lote = app(DeliveryService::class)->asignarLote([$pedido->id], $repartidor->id, $admin->id);
    app(DeliveryService::class)->iniciarLote($lote->id, $repartidor->id);
    $detalle = $pedido->detalles()->firstOrFail();

    expect(fn () => app(DeliveryService::class)->registrarIncidencia($pedido->id, $repartidor->id, [
        'tipo' => IncidenciaReparto::OTRA,
        'pedido_detalle_id' => $detalle->id,
        'cantidad' => 1,
    ]))->toThrow(ValidationException::class);

    app(DeliveryService::class)->registrarIncidencia($pedido->id, $repartidor->id, [
        'tipo' => IncidenciaReparto::OTRA,
        'pedido_detalle_id' => $detalle->id,
        'cantidad' => 1,
        'observacion' => 'El precinto llegó violentado desde planta',
    ]);

    expect((int) $producto->refresh()->stock)->toBe(9)
        ->and($pedido->refresh()->estado_entrega)->toBe('reprogramacion_pendiente');
    $this->assertDatabaseHas('incidencias_reparto', [
        'tipo' => 'otra', 'cantidad' => 1,
        'observacion' => 'El precinto llegó violentado desde planta',
    ]);
    $this->assertDatabaseHas('mermas', [
        'producto_id' => $producto->id, 'cantidad' => 1,
        'motivo' => 'Otra incidencia registrada durante el reparto',
    ]);
});

it('rechaza tipos de incidencia fuera del catálogo desde la API', function (): void {
    $admin = usuarioDelivery('SuperAdmin', '44556695');
    $repartidor = usuarioDelivery('Repartidor', '44556696');
    $pedido = pedidoDelivery(clienteDelivery(), productoDelivery(), 1, 2);
    $lote = app(DeliveryService::class)->asignarLote([$pedido->id], $repartidor->id, $admin->id);
    app(DeliveryService::class)->iniciarLote($lote->id, $repartidor->id);

    Sanctum::actingAs($repartidor, ['role:repartidor']);
    $this->postJson("/api/repartidor/pedidos/{$pedido->id}/incidencias", [
        'tipo' => 'desconocida',
    ])->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonStructure(['data' => ['errors' => ['tipo']]]);

    $this->postJson("/api/repartidor/pedidos/{$pedido->id}/incidencias", [
        'tipo' => IncidenciaReparto::OTRA,
        'pedido_detalle_id' => $pedido->detalles()->value('id'),
        'cantidad' => 1,
        'observacion' => '',
    ])->assertUnprocessable()
        ->assertJsonStructure(['data' => ['errors' => ['observacion']]]);

    expect($pedido->refresh()->estado_entrega)->toBe(DeliveryService::EN_RUTA);
});

it('convierte una entrega en venta y movimiento de caja una sola vez', function (): void {
    $admin = usuarioDelivery('SuperAdmin', '44556687');
    $repartidor = usuarioDelivery('Repartidor', '44556688');
    $producto = productoDelivery(10);
    $pedido = pedidoDelivery(clienteDelivery(), $producto, 1, 2);
    $lote = app(DeliveryService::class)->asignarLote([$pedido->id], $repartidor->id, $admin->id);
    app(DeliveryService::class)->iniciarLote($lote->id, $repartidor->id);
    $caja = cajaDelivery($repartidor);

    app(DeliveryService::class)->avanzar($pedido->id, DeliveryService::ENTREGADO, $repartidor->id);

    $venta = Venta::query()->where('pedido_id', $pedido->id)->sole();
    $stockFinal = (int) $producto->refresh()->stock;

    expect(fn () => app(DeliveryService::class)->avanzar(
        $pedido->id,
        DeliveryService::ENTREGADO,
        $repartidor->id,
    ))->toThrow(ValidationException::class);

    expect(Venta::query()->where('pedido_id', $pedido->id)->count())->toBe(1)
        ->and($venta->detalles()->count())->toBe(1)
        ->and($caja->ventas()->whereKey($venta->id)->count())->toBe(1)
        ->and((int) $producto->refresh()->stock)->toBe($stockFinal)
        ->and($pedido->refresh()->estado_entrega)->toBe(DeliveryService::ENTREGADO);
});
