<?php

declare(strict_types=1);

use App\Actions\CompletarPedidoAction;
use App\Models\Cliente;
use App\Models\Delivery;
use App\Models\HistorialInventario;
use App\Models\IncidenciaReparto;
use App\Models\Inventario;
use App\Models\MovimientoEnvase;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\ReservaStockPedido;
use App\Models\Sede;
use App\Models\TipoEnvase;
use App\Models\User;
use App\Services\CierreCajaService;
use App\Services\DeliveryService;
use App\Services\EnvaseService;
use App\Services\KardexService;
use App\Services\PedidoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function sedeP0(string $codigo): Sede
{
    return Sede::create([
        'codigo' => $codigo,
        'nombre' => "Sede {$codigo}",
        'activo' => true,
        'es_principal' => false,
    ]);
}

function usuarioP0(Sede $sede, string $dni): User
{
    return User::factory()->create([
        'sede_id' => $sede->id,
        'dni' => $dni,
        'usuario' => "Operador P0 {$dni}",
        'estado' => true,
    ]);
}

function clienteP0(string $documento): Cliente
{
    return Cliente::create([
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente P0',
        'documento' => $documento,
        'email' => $documento.'@cliente.test',
        'telefono' => '999777666',
        'password' => 'secret123',
        'condicion_pago' => 'Contado',
        'comprobante_predeterminado' => 'Boleta',
        'estado' => true,
    ]);
}

function productoEnvaseP0(TipoEnvase $tipo, int $envasesPorUnidad = 1, int $stock = 50): Producto
{
    return Producto::create([
        'nombreProducto' => 'Bidón P0 '.uniqid(),
        'estado' => true,
        'unidad_medida' => 'UND',
        'stock_minimo' => 0,
        'stock_maximo' => 100,
        'stock' => $stock,
        'tipoProducto' => 'RETORNABLE',
        'modalidad_envase' => 'ENVASE_NUEVO',
        'tipo_envase_id' => $tipo->id,
        'cantidad_envases' => $envasesPorUnidad,
    ]);
}

function pedidoP0(Cliente $cliente, Producto $producto, Sede $sede, int $cantidad, string $codigo, string $estado, bool $despachado): Pedido
{
    $precio = 10;
    $pedido = Pedido::create([
        'cliente_id' => $cliente->id,
        'codigo_comprobante' => $codigo,
        'origen' => Pedido::ORIGEN_APP_MOVIL,
        'metodo_pago' => 'EFECTIVO',
        'tipo_comprobante' => 'NOTA_VENTA',
        'direccion_envio' => 'Dirección P0',
        'sede_id' => $sede->id,
        'estado_pago' => 'pendiente',
        'estado_entrega' => $estado,
        'stock_despachado_at' => $despachado ? now() : null,
        'total' => $precio * $cantidad,
    ]);
    $pedido->detalles()->create([
        'producto_id' => $producto->id,
        'cantidad' => $cantidad,
        'precio' => $precio,
        'subtotal' => $precio * $cantidad,
    ]);

    return $pedido;
}

it('actualiza el costo promedio del producto con promedio ponderado en los ingresos', function (): void {
    $usuario = User::factory()->create(['estado' => true]);
    $producto = Producto::create([
        'nombreProducto' => 'Producto costo promedio',
        'estado' => true,
        'unidad_medida' => 'UND',
        'stock_minimo' => 0,
        'stock' => 0,
        'tipoProducto' => 'DESCARTABLE',
        'costo_promedio' => 0,
    ]);
    $kardex = app(KardexService::class);

    $kardex->registrarIngreso($producto, 10, 'Producción lote 1', null, 2.0, $usuario->id);
    expect((float) $producto->refresh()->costo_promedio)->toBe(2.0);

    $kardex->registrarIngreso($producto, 10, 'Producción lote 2', null, 4.0, $usuario->id);
    expect((float) $producto->refresh()->costo_promedio)->toBe(3.0);

    $egreso = $kardex->registrarEgreso($producto, 5, 'Salida a reparto', null, null, $usuario->id);

    expect((float) $producto->refresh()->costo_promedio)->toBe(3.0)
        ->and((float) $egreso->precio_unitario)->toBe(3.0)
        ->and((float) $egreso->precio_total)->toBe(15.0);
});

it('conserva cuatro decimales en el costo del agua a lo largo del kardex', function (): void {
    $usuario = User::factory()->create(['estado' => true]);
    $agua = Inventario::create([
        'nombre_insumo' => 'Agua purificada P0',
        'slug' => 'agua-purificada-p0',
        'unidad_medida' => 'L',
        'stock_actual' => 0,
        'stock_minimo_alerta' => 0,
        'precio_unitario' => 0.0017,
    ]);

    $movimiento = app(KardexService::class)->registrarIngreso($agua, 10000, 'Ingreso de agua', null, 0.0017, $usuario->id);

    expect((float) $agua->refresh()->stock_actual)->toBe(10000.0)
        ->and(round((float) $movimiento->precio_unitario, 4))->toBe(0.0017)
        ->and((float) $movimiento->precio_total)->toBe(17.0);
});

it('firma los asientos con hash v2 y detecta la alteración de un costo', function (): void {
    $usuario = User::factory()->create(['estado' => true]);
    $insumo = Inventario::create([
        'nombre_insumo' => 'Insumo hash P0',
        'slug' => 'insumo-hash-p0',
        'unidad_medida' => 'UND',
        'stock_actual' => 0,
        'stock_minimo_alerta' => 0,
        'precio_unitario' => 1.25,
    ]);
    $kardex = app(KardexService::class);

    $ingreso = $kardex->registrarIngreso($insumo, 4, 'Compra hash', null, 1.25, $usuario->id);

    expect($ingreso->hash_version)->toBe(2)
        ->and($kardex->verificarIntegridad()['valido'])->toBeTrue();

    DB::table('historial_inventarios')->where('id', $ingreso->id)->update(['precio_unitario' => 99.99]);

    expect($kardex->verificarIntegridad()['valido'])->toBeFalse()
        ->and($kardex->verificarIntegridad()['asientos_con_error'])->toContain($ingreso->id);
});

it('entrega los envases del detalle vigente sin sumar las salidas de reprogramaciones', function (): void {
    $sede = sedeP0('P0-ENVASES');
    $usuario = usuarioP0($sede, '79000001');
    app(CierreCajaService::class)->abrirCaja($sede, $usuario, 'mañana', 0);
    $cliente = clienteP0('79000001');
    $tipo = app(EnvaseService::class)->tipoPredeterminado();
    $producto = productoEnvaseP0($tipo, 1);
    $pedido = pedidoP0($cliente, $producto, $sede, 3, 'PED-P0-ENVASES', DeliveryService::EN_RUTA, true);
    Delivery::create([
        'pedido_id' => $pedido->id,
        'repartidor_id' => $usuario->id,
        'numero_intento' => 1,
        'estado' => 'EN_RUTA',
    ]);

    // Dos intentos previos dejaron seis SALIDA_RUTA, pero el pedido vigente solo
    // lleva tres unidades: la entrega de envases debe ser tres, no seis.
    foreach ([1, 2] as $intento) {
        MovimientoEnvase::create([
            'tipo_envase_id' => $tipo->id,
            'cliente_id' => $cliente->id,
            'pedido_id' => $pedido->id,
            'user_id' => $usuario->id,
            'tipo_movimiento' => 'SALIDA_RUTA',
            'cantidad' => 3,
            'origen' => 'PLANTA',
            'destino' => 'TRANSITO',
            'observacion' => "Salida intento {$intento}",
        ]);
    }

    app(CompletarPedidoAction::class)->execute($pedido, ['monto_cobrado' => 30], $usuario->id);

    $entregados = MovimientoEnvase::query()
        ->where('pedido_id', $pedido->id)
        ->where('tipo_movimiento', 'ENTREGA_LLENO')
        ->sum('cantidad');

    expect((int) $entregados)->toBe(3)
        ->and((int) $cliente->refresh()->envases_en_poder)->toBe(3);
});

it('permite cancelar un pedido con incidencia no reprogramable y libera su reserva', function (): void {
    $sede = sedeP0('P0-CANCEL');
    $actor = usuarioP0($sede, '79000002');
    $cliente = clienteP0('79000002');
    $producto = Producto::create([
        'nombreProducto' => 'Bidón cancelable P0',
        'estado' => true,
        'unidad_medida' => 'UND',
        'stock_minimo' => 1,
        'stock' => 12,
        'tipoProducto' => 'DESCARTABLE',
    ]);
    $pedido = pedidoP0($cliente, $producto, $sede, 4, 'PED-P0-CANCEL', DeliveryService::CON_INCIDENCIA, false);
    $reserva = $pedido->reservasStock()->create([
        'producto_id' => $producto->id,
        'cantidad' => 4,
        'estado' => ReservaStockPedido::RESERVADA,
    ]);

    app(PedidoService::class)->cancelar($pedido, $actor->id, 'El cliente rechazó el pedido y ya no lo desea');

    expect($pedido->refresh()->estado_entrega)->toBe(DeliveryService::CANCELADO)
        ->and($reserva->refresh()->estado)->toBe(ReservaStockPedido::LIBERADA)
        ->and($reserva->liberada_at)->not->toBeNull()
        ->and((int) $producto->refresh()->stock)->toBe(12);
});

it('libera reservas atascadas de pedidos con rechazo no reprogramable', function (): void {
    $sede = sedeP0('P0-RESERVAS');
    $actor = usuarioP0($sede, '79000003');
    $cliente = clienteP0('79000003');
    $producto = Producto::create([
        'nombreProducto' => 'Bidón reserva P0',
        'estado' => true,
        'unidad_medida' => 'UND',
        'stock_minimo' => 1,
        'stock' => 10,
        'tipoProducto' => 'DESCARTABLE',
    ]);
    $pedido = pedidoP0($cliente, $producto, $sede, 2, 'PED-P0-RESERVAS', DeliveryService::CON_INCIDENCIA, true);
    $reserva = $pedido->reservasStock()->create([
        'producto_id' => $producto->id,
        'cantidad' => 2,
        'estado' => ReservaStockPedido::RESERVADA,
    ]);
    $delivery = Delivery::create([
        'pedido_id' => $pedido->id,
        'repartidor_id' => $actor->id,
        'numero_intento' => 1,
        'estado' => 'CON_INCIDENCIA',
    ]);
    IncidenciaReparto::create([
        'delivery_id' => $delivery->id,
        'reportado_por_id' => $actor->id,
        'tipo' => IncidenciaReparto::CLIENTE_REFUSO,
        'cantidad' => 0,
        'afecta_inventario' => false,
    ]);

    $this->artisan('reservas:reconciliar', ['--apply' => true])->assertSuccessful();

    expect($reserva->refresh()->estado)->toBe(ReservaStockPedido::LIBERADA)
        ->and($reserva->liberada_at)->not->toBeNull();
});

it('corrige la custodia de envases registrada en exceso por una reprogramación', function (): void {
    $sede = sedeP0('P0-RECON-ENV');
    $actor = usuarioP0($sede, '79000004');
    $cliente = clienteP0('79000004');
    $tipo = app(EnvaseService::class)->tipoPredeterminado();
    $producto = productoEnvaseP0($tipo, 1);
    $pedido = pedidoP0($cliente, $producto, $sede, 3, 'PED-P0-RECON', DeliveryService::CON_INCIDENCIA, true);
    MovimientoEnvase::create([
        'tipo_envase_id' => $tipo->id,
        'cliente_id' => $cliente->id,
        'pedido_id' => $pedido->id,
        'user_id' => $actor->id,
        'tipo_movimiento' => 'ENTREGA_LLENO',
        'cantidad' => 6,
        'origen' => 'TRANSITO',
        'destino' => 'CLIENTE',
        'observacion' => 'Entrega duplicada por reprogramación',
    ]);
    app(EnvaseService::class)->ajustarCustodiaCliente($cliente, $tipo->id, 6);
    expect((int) $cliente->refresh()->envases_en_poder)->toBe(6);

    $this->artisan('envases:reconciliar-entregas', [
        '--apply' => true,
        '--pedido' => $pedido->id,
    ])->assertSuccessful();

    // Correr la conciliación otra vez no debe descontar la misma diferencia.
    $this->artisan('envases:reconciliar-entregas', [
        '--apply' => true,
        '--pedido' => $pedido->id,
    ])->assertSuccessful();

    $ajuste = MovimientoEnvase::query()
        ->where('pedido_id', $pedido->id)
        ->where('tipo_movimiento', 'AJUSTE')
        ->firstOrFail();

    expect((int) $cliente->refresh()->envases_en_poder)->toBe(3)
        ->and(MovimientoEnvase::query()
            ->where('pedido_id', $pedido->id)
            ->where('tipo_movimiento', 'AJUSTE')
            ->count())->toBe(1)
        ->and((int) $ajuste->cantidad)->toBe(3)
        ->and($ajuste->origen)->toBe('CLIENTE')
        ->and($ajuste->destino)->toBe('PLANTA');
});

it('revaloriza el costo de un producto heredado usando su receta vigente', function (): void {
    $insumo = Inventario::create([
        'nombre_insumo' => 'Insumo receta P0',
        'slug' => 'insumo-receta-p0',
        'unidad_medida' => 'UND',
        'stock_actual' => 100,
        'stock_minimo_alerta' => 0,
        'precio_unitario' => 0.35,
    ]);
    $producto = Producto::create([
        'nombreProducto' => 'Producto receta P0',
        'estado' => true,
        'unidad_medida' => 'UND',
        'stock_minimo' => 0,
        'stock' => 5,
        'tipoProducto' => 'DESCARTABLE',
        'costo_promedio' => 0,
    ]);
    $producto->insumos()->attach($insumo->id, ['cantidad_consumida' => 1]);

    $this->artisan('inventario:revalorizar', ['--apply' => true])->assertSuccessful();

    expect((float) $producto->refresh()->costo_promedio)->toBe(0.35)
        ->and(HistorialInventario::count())->toBe(0);
});
