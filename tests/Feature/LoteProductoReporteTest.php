<?php

declare(strict_types=1);

use App\Models\Cliente;
use App\Models\DetalleProduccion;
use App\Models\DetalleVenta;
use App\Models\HistorialInventario;
use App\Models\Inventario;
use App\Models\LoteInventario;
use App\Models\LoteProducto;
use App\Models\Merma;
use App\Models\Pedido;
use App\Models\PedidoDetalle;
use App\Models\Produccion;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;

/*
 * Fase 4 (P1-3): reporte de lotes de producto con conciliación, vencimientos y
 * trazabilidad lote → producción → pedido/venta/merma. Es solo consulta: no
 * altera `productos.stock` ni la disponibilidad.
 */

function productoReporte(array $atributos = []): Producto
{
    return Producto::create(array_merge([
        'nombreProducto' => 'Bidón reporte 20L',
        'estado' => true,
        'unidad_medida' => 'UND',
        'stock_minimo' => 0,
        'stock_maximo' => 100,
        'stock' => 10,
        'costo_promedio' => 3,
        'tipoProducto' => 'RETORNABLE',
        'incluye_envase' => false,
    ], $atributos));
}

function loteReporte(Producto $producto, array $atributos = []): LoteProducto
{
    return LoteProducto::create(array_merge([
        'producto_id' => $producto->id,
        'codigo_lote' => 'REP-'.uniqid(),
        'origen' => LoteProducto::ORIGEN_PRODUCCION,
        'fecha_produccion' => today()->subDay(),
        'fecha_vencimiento' => today()->addDays(30),
        'cantidad_inicial' => 6,
        'saldo_actual' => 6,
        'costo_unitario' => 2.5,
        'estado' => LoteProducto::ESTADO_DISPONIBLE,
    ], $atributos));
}

function clienteReporte(string $documento = '71000001'): Cliente
{
    return Cliente::create([
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente Reporte',
        'documento' => $documento,
        'email' => $documento.'@example.test',
        'telefono' => '999000111',
        'password' => 'secret123',
        'condicion_pago' => 'Contado',
        'comprobante_predeterminado' => 'Boleta',
        'estado' => true,
    ]);
}

it('muestra lotes, conciliación con stock y filtra vencidos', function (): void {
    empresaPrueba(['razon_social' => 'Planta Reporte SAC', 'ruc' => '20555555555', 'direccion' => 'Planta 1']);
    $usuario = User::factory()->create();
    $producto = productoReporte(['stock' => 10]);
    $vigente = loteReporte($producto, [
        'codigo_lote' => 'LOTE-VIGENTE-1',
        'fecha_vencimiento' => today()->addDays(5),
        'saldo_actual' => 6,
    ]);
    $vencido = loteReporte($producto, [
        'codigo_lote' => 'LOTE-VENCIDO-1',
        'fecha_vencimiento' => today()->subDay(),
        'saldo_actual' => 2,
    ]);

    $this->withoutMiddleware()->actingAs($usuario)
        ->get(route('produccion.lotesProducto.index'))
        ->assertOk()
        ->assertSee('Lotes de producto terminado')
        ->assertSee('LOTE-VIGENTE-1')
        ->assertSee('LOTE-VENCIDO-1')
        ->assertSee('Conciliación stock vs. lotes')
        ->assertSee('2.000')
        ->assertSee('Por vencer');

    $this->withoutMiddleware()->actingAs($usuario)
        ->get(route('produccion.lotesProducto.index', ['vencimiento' => 'vencidos']))
        ->assertOk()
        ->assertSee('LOTE-VENCIDO-1')
        ->assertDontSee('LOTE-VIGENTE-1');

    $this->withoutMiddleware()->actingAs($usuario)
        ->get(route('produccion.lotesProducto.index', ['estado' => 'VENCIDO']))
        ->assertOk()
        ->assertSee('LOTE-VENCIDO-1');

    expect($vencido->producto->id)->toBe($producto->id)
        ->and($vigente->saldo_actual)->not->toBeNull();
});

it('muestra la trazabilidad del lote hacia producción, pedido, venta, merma y kardex', function (): void {
    empresaPrueba(['razon_social' => 'Planta Traza SAC', 'ruc' => '20666666666', 'direccion' => 'Planta 1']);
    $usuario = User::factory()->create();
    $cliente = clienteReporte();
    $producto = productoReporte(['stock' => 4]);
    $insumo = Inventario::create([
        'nombre_insumo' => 'Agua trazable', 'slug' => 'agua-trazable', 'unidad_medida' => 'LTS',
        'stock_actual' => 20, 'precio_unitario' => 1.5, 'stock_minimo_alerta' => 0,
    ]);
    $produccion = Produccion::create([
        'lote_codigo' => 'CORRIDA-TRAZA-1', 'producto_id' => $producto->id,
        'cantidad_programada' => 6, 'cantidad_producida' => 6, 'estado' => 'completado',
        'user_id' => $usuario->id, 'costo_total' => 15,
    ]);
    DetalleProduccion::create([
        'produccion_id' => $produccion->id, 'inventario_id' => $insumo->id,
        'cantidad_requerida' => 6, 'cantidad_consumida' => 6,
        'costo_unitario' => 1.5, 'costo_total' => 9,
    ]);
    $lote = loteReporte($producto, [
        'codigo_lote' => 'LOTE-TRAZA-1',
        'produccion_id' => $produccion->id,
        'saldo_actual' => 4,
        'cantidad_inicial' => 6,
    ]);
    $produccion->update(['lote_producto_id' => $lote->id]);

    $pedido = Pedido::create([
        'cliente_id' => $cliente->id, 'codigo_comprobante' => 'PED-TRAZA-1',
        'estado_entrega' => 'entregado', 'total' => 20, 'estado_pago' => 'pagado',
    ]);
    PedidoDetalle::create([
        'pedido_id' => $pedido->id, 'producto_id' => $producto->id,
        'cantidad' => 1, 'precio' => 20, 'subtotal' => 20, 'lote_producto_id' => $lote->id,
    ]);

    $venta = Venta::create([
        'cliente_id' => $cliente->id, 'total' => 20, 'estadoVenta' => Venta::ESTADO_COMPLETADA,
        'tipo_comprobante' => 'Boleta', 'tipo_entrega' => 'planta', 'user_id' => $usuario->id,
        'fechaVenta' => now(), 'serie' => 'B001', 'correlativo' => 1, 'metodoPago' => 'EFECTIVO',
    ]);
    DetalleVenta::create([
        'venta_id' => $venta->id, 'producto_id' => $producto->id,
        'cantidad' => 1, 'precio' => 20, 'subtotal' => 20, 'lote_producto_id' => $lote->id,
    ]);

    Merma::create([
        'user_id' => $usuario->id, 'producto_id' => $producto->id, 'cantidad' => 1,
        'categoria' => 'calidad', 'motivo' => 'Envase dañado en trazabilidad',
        'costo_unitario' => 2.5, 'costo_total' => 2.5, 'lote_producto_id' => $lote->id,
    ]);

    HistorialInventario::create([
        'lote_codigo' => $lote->codigo_lote, 'tipo_entidad' => 'producto', 'entidad_id' => $producto->id,
        'nombre_elemento' => $producto->nombreProducto, 'tipo_movimiento' => 'egreso',
        'categoria_movimiento' => 'SALIDA', 'cantidad' => 1, 'precio_total' => 2.5,
        'precio_unitario' => 2.5, 'stock_anterior' => 5, 'stock_posterior' => 4,
        'concepto' => 'Venta de prueba trazable', 'user_id' => $usuario->id,
        'referencia_tipo' => 'VENTA', 'referencia_id' => $venta->id, 'lote_producto_id' => $lote->id,
    ]);

    $this->withoutMiddleware()->actingAs($usuario)
        ->get(route('produccion.lotesProducto.show', $lote))
        ->assertOk()
        ->assertSee('LOTE-TRAZA-1')
        ->assertSee('CORRIDA-TRAZA-1')
        ->assertSee('Agua trazable')
        ->assertSee('PED-TRAZA-1')
        ->assertSee('Envase dañado en trazabilidad')
        ->assertSee('Venta de prueba trazable')
        ->assertDontSee('No disponible')
        ->assertSee('4.000');
});

it('marca vencidos los lotes de producto y respeta el modo simulación', function (): void {
    empresaPrueba(['razon_social' => 'Planta Vencidos SAC', 'ruc' => '20777777777', 'direccion' => 'Planta 1']);
    $producto = productoReporte();
    $vencido = loteReporte($producto, [
        'codigo_lote' => 'PROD-VENCIDO-1',
        'fecha_vencimiento' => today()->subDay(),
        'saldo_actual' => 3,
    ]);
    $vigente = loteReporte($producto, [
        'codigo_lote' => 'PROD-VIGENTE-1',
        'fecha_vencimiento' => today()->addDays(10),
        'saldo_actual' => 3,
    ]);

    $insumo = Inventario::create([
        'nombre_insumo' => 'Insumo vencido', 'slug' => 'insumo-vencido-comando', 'unidad_medida' => 'KG',
        'stock_actual' => 2, 'precio_unitario' => 1, 'stock_minimo_alerta' => 0,
    ]);
    $loteInsumo = LoteInventario::create([
        'inventario_id' => $insumo->id, 'codigo_lote' => 'INS-VENCIDO-1',
        'fecha_ingreso' => today()->subDays(20), 'fecha_vencimiento' => today()->subDay(),
        'cantidad_inicial' => 2, 'saldo_actual' => 2, 'costo_unitario' => 1, 'estado' => 'DISPONIBLE',
    ]);

    $this->artisan('inventario:marcar-vencidos', ['--dry-run' => true])
        ->expectsOutputToContain('Simulación: 1 lote(s) de insumos y 1 lote(s) de producto')
        ->assertSuccessful();

    expect($vencido->refresh()->estado)->toBe(LoteProducto::ESTADO_DISPONIBLE)
        ->and($loteInsumo->refresh()->estado)->toBe('DISPONIBLE');

    $this->artisan('inventario:marcar-vencidos')->assertSuccessful();

    expect($vencido->refresh()->estado)->toBe(LoteProducto::ESTADO_VENCIDO)
        ->and($vigente->refresh()->estado)->toBe(LoteProducto::ESTADO_DISPONIBLE)
        ->and($loteInsumo->refresh()->estado)->toBe('VENCIDO');

    // Idempotente: una segunda ejecución no cambia nada.
    $this->artisan('inventario:marcar-vencidos')
        ->expectsOutputToContain('Lotes de producto marcados como VENCIDO: 0.')
        ->assertSuccessful();
});
