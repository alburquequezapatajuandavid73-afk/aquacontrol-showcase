<?php

declare(strict_types=1);

use App\Models\CierreCaja;
use App\Models\Cliente;
use App\Models\ConfiguracionPrecio;
use App\Models\LoteProducto;
use App\Models\Producto;
use App\Models\Sede;
use App\Models\TarifaProducto;
use App\Models\User;
use App\Models\Venta;
use App\Services\CierreCajaService;
use App\Services\KardexService;
use App\Services\ProductoLoteService;

/*
 * Fase 3 (P1-3): los lotes de producto se consumen FEFO para trazabilidad, pero
 * nunca bloquean una venta. `productos.stock` sigue siendo la autoridad y el
 * remanente sin lote se registra igual en el Kardex.
 */

function productoConLotes(float $stock, float $costoPromedio = 3): Producto
{
    return Producto::create([
        'nombreProducto' => 'Bidón lote FEFO',
        'estado' => true,
        'unidad_medida' => 'UND',
        'stock_minimo' => 0,
        'stock' => $stock,
        'costo_promedio' => $costoPromedio,
        'tipoProducto' => 'DESCARTABLE',
        'incluye_envase' => false,
    ]);
}

function loteProducto(Producto $producto, string $codigo, float $saldo, float $costo, ?string $vence): LoteProducto
{
    return LoteProducto::create([
        'producto_id' => $producto->id,
        'codigo_lote' => $codigo,
        'origen' => LoteProducto::ORIGEN_PRODUCCION,
        'fecha_produccion' => today(),
        'fecha_vencimiento' => $vence,
        'cantidad_inicial' => $saldo,
        'saldo_actual' => $saldo,
        'costo_unitario' => $costo,
        'estado' => LoteProducto::ESTADO_DISPONIBLE,
    ]);
}

it('consume lotes FEFO, deja remanente sin lote y reintegra al lote de origen', function (): void {
    empresaPrueba(['razon_social' => 'Planta FEFO SAC', 'ruc' => '20222222222', 'direccion' => 'Planta 1']);
    $usuario = User::create([
        'usuario' => 'operador-fefo', 'email' => 'operador-fefo@example.test', 'dni' => '70000011',
        'password' => 'secret123', 'estado' => true,
    ]);
    $producto = productoConLotes(10);
    $proximo = loteProducto($producto, 'FEFO-A', 4, 2, today()->addDays(2)->toDateString());
    $lejano = loteProducto($producto, 'FEFO-B', 6, 4, today()->addDays(20)->toDateString());
    $servicio = app(ProductoLoteService::class);

    $resultado = $servicio->consumir($producto, 7, 'Consumo FEFO de prueba', $usuario->id, 'PRUEBA', 99);

    expect($resultado['lote_producto_id'])->toBe($proximo->id)
        ->and($resultado['costo_total'])->toBe(20.0)
        ->and($resultado['costo_unitario'])->toBe(2.8571)
        ->and(count($resultado['lotes']))->toBe(2)
        ->and((float) $producto->refresh()->stock)->toBe(3.0)
        ->and((float) $proximo->refresh()->saldo_actual)->toBe(0.0)
        ->and($proximo->refresh()->estado)->toBe(LoteProducto::ESTADO_AGOTADO)
        ->and((float) $lejano->refresh()->saldo_actual)->toBe(3.0)
        ->and($lejano->refresh()->estado)->toBe(LoteProducto::ESTADO_DISPONIBLE);

    $this->assertDatabaseHas('historial_inventarios', [
        'entidad_id' => $producto->id, 'tipo_movimiento' => 'egreso',
        'lote_producto_id' => $proximo->id, 'referencia_tipo' => 'PRUEBA', 'referencia_id' => 99,
    ]);
    $this->assertDatabaseHas('historial_inventarios', [
        'entidad_id' => $producto->id, 'tipo_movimiento' => 'egreso',
        'lote_producto_id' => $lejano->id, 'referencia_tipo' => 'PRUEBA', 'referencia_id' => 99,
    ]);

    $servicio->reintegrar($producto, 2, $proximo->id, 'Devolución de prueba', $usuario->id, 'PRUEBA', 99, 2);

    expect((float) $producto->refresh()->stock)->toBe(5.0)
        ->and((float) $proximo->refresh()->saldo_actual)->toBe(2.0)
        ->and($proximo->refresh()->estado)->toBe(LoteProducto::ESTADO_DISPONIBLE);
    $this->assertDatabaseHas('historial_inventarios', [
        'entidad_id' => $producto->id, 'tipo_movimiento' => 'ingreso',
        'lote_producto_id' => $proximo->id, 'referencia_tipo' => 'PRUEBA', 'referencia_id' => 99,
    ]);
    expect(app(KardexService::class)->verificarIntegridad()['valido'])->toBeTrue();
});

it('registra el remanente sin lote sin bloquear la venta cuando falta stock historico', function (): void {
    empresaPrueba(['razon_social' => 'Planta Sin Lotes SAC', 'ruc' => '20333333333', 'direccion' => 'Planta 1']);
    $usuario = User::create([
        'usuario' => 'operador-sin-lote', 'email' => 'operador-sin-lote@example.test', 'dni' => '70000012',
        'password' => 'secret123', 'estado' => true,
    ]);
    $producto = productoConLotes(5, 1.5);

    $resultado = app(ProductoLoteService::class)
        ->consumir($producto, 2, 'Venta con stock heredado', $usuario->id, 'VENTA', 10);

    expect($resultado['lote_producto_id'])->toBeNull()
        ->and($resultado['lotes'])->toBe([])
        ->and((float) $producto->refresh()->stock)->toBe(3.0);
    $this->assertDatabaseHas('historial_inventarios', [
        'entidad_id' => $producto->id, 'tipo_movimiento' => 'egreso',
        'cantidad' => 2, 'lote_producto_id' => null, 'referencia_tipo' => 'VENTA', 'referencia_id' => 10,
    ]);
});

it('enlaza el lote FEFO al detalle de una venta de mostrador', function (): void {
    empresaPrueba(['razon_social' => 'Planta POS SAC', 'ruc' => '20444444444', 'direccion' => 'Planta 1']);
    $sede = Sede::create(['codigo' => 'POS-LOTES', 'nombre' => 'Sede POS Lotes', 'activo' => true, 'es_principal' => true]);
    $usuario = User::create([
        'usuario' => 'cajero-lotes', 'email' => 'cajero-lotes@example.test', 'dni' => '70000013',
        'password' => 'secret123', 'estado' => true, 'sede_id' => $sede->id,
    ]);
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => 'Cliente POS Lotes', 'documento' => '70000014',
        'email' => 'cliente-pos-lotes@example.test', 'telefono' => '999888777', 'password' => 'secret123',
        'condicion_pago' => 'Contado', 'comprobante_predeterminado' => 'Boleta', 'estado' => true,
    ]);
    $producto = productoConLotes(10);
    $proximo = loteProducto($producto, 'POS-A', 4, 2, today()->addDays(2)->toDateString());
    $lejano = loteProducto($producto, 'POS-B', 6, 3, today()->addDays(20)->toDateString());

    $config = ConfiguracionPrecio::create(['nombre_version' => 'POS Lotes', 'limite_unidades' => 10, 'activo' => true]);
    TarifaProducto::create([
        'configuracion_precio_id' => $config->id, 'producto_id' => $producto->id,
        'precio_planta' => 10, 'precio_delivery' => 12, 'precio_mayor_planta' => 9, 'precio_mayor_delivery' => 11,
    ]);
    app(CierreCajaService::class)->abrirCaja($sede, $usuario, 'mañana', 50);

    $this->withoutMiddleware()->actingAs($usuario)->postJson(route('ventas.store'), [
        'cliente_id' => $cliente->id,
        'tipo_entrega' => 'planta',
        'metodoPago' => 'EFECTIVO',
        'productos' => [['producto_id' => $producto->id, 'cantidad' => 5]],
    ])->assertCreated();

    $venta = Venta::query()->latest('id')->firstOrFail();
    $detalle = $venta->detalles()->firstOrFail();

    expect($detalle->lote_producto_id)->toBe($proximo->id)
        ->and((float) $producto->refresh()->stock)->toBe(5.0)
        ->and((float) $proximo->refresh()->saldo_actual)->toBe(0.0)
        ->and((float) $lejano->refresh()->saldo_actual)->toBe(5.0);
    $this->assertDatabaseHas('historial_inventarios', [
        'entidad_id' => $producto->id, 'tipo_movimiento' => 'egreso',
        'lote_producto_id' => $proximo->id, 'referencia_tipo' => 'VENTA', 'referencia_id' => $venta->id,
    ]);
    $this->assertDatabaseHas('historial_inventarios', [
        'entidad_id' => $producto->id, 'tipo_movimiento' => 'egreso',
        'lote_producto_id' => $lejano->id, 'referencia_tipo' => 'VENTA', 'referencia_id' => $venta->id,
    ]);
});
