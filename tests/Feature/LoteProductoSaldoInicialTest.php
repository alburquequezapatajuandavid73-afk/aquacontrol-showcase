<?php

declare(strict_types=1);

use App\Models\HistorialInventario;
use App\Models\LoteProducto;
use App\Models\Producto;
use App\Models\User;
use App\Services\ProductoLoteService;

/*
 * Fase 5 (P1-3, Opción A): el lote virtual SALDO INICIAL regulariza el stock
 * histórico sin modificar `productos.stock` ni escribir asientos de Kardex.
 */

function productoSaldoInicial(array $atributos = []): Producto
{
    return Producto::create(array_merge([
        'nombreProducto' => 'Bidón saldo inicial 20L',
        'estado' => true,
        'unidad_medida' => 'UND',
        'stock_minimo' => 0,
        'stock_maximo' => 100,
        'stock' => 10,
        'costo_promedio' => 2.5,
        'tipoProducto' => 'RETORNABLE',
        'incluye_envase' => false,
    ], $atributos));
}

function loteSaldoInicial(Producto $producto, float $saldo, array $atributos = []): LoteProducto
{
    return LoteProducto::create(array_merge([
        'producto_id' => $producto->id,
        'codigo_lote' => 'REAL-'.uniqid(),
        'origen' => LoteProducto::ORIGEN_PRODUCCION,
        'fecha_produccion' => today(),
        'fecha_vencimiento' => null,
        'cantidad_inicial' => $saldo,
        'saldo_actual' => $saldo,
        'costo_unitario' => 2.5,
        'estado' => LoteProducto::ESTADO_DISPONIBLE,
    ], $atributos));
}

it('simula sin crear lotes y aplica el lote virtual sin alterar el stock ni el kardex', function (): void {
    empresaPrueba(['razon_social' => 'Planta Saldo Inicial SAC', 'ruc' => '20888888888', 'direccion' => 'Planta 1']);
    $producto = productoSaldoInicial(['stock' => 10, 'costo_promedio' => 2.5]);

    $this->artisan('inventario:saldo-inicial-producto')
        ->expectsOutputToContain('crear lote virtual SALDO-INICIAL-P'.$producto->id)
        ->expectsOutputToContain('Simulación: 1 lote(s) virtual(es) creado(s)')
        ->assertSuccessful();

    expect(LoteProducto::query()->where('producto_id', $producto->id)->count())->toBe(0)
        ->and((float) $producto->refresh()->stock)->toBe(10.0);

    $this->artisan('inventario:saldo-inicial-producto', ['--apply' => true])
        ->expectsOutputToContain('Aplicado: 1 lote(s) virtual(es) creado(s)')
        ->assertSuccessful();

    $virtual = LoteProducto::query()
        ->where('producto_id', $producto->id)
        ->where('origen', LoteProducto::ORIGEN_SALDO_INICIAL)
        ->firstOrFail();

    expect($virtual->codigo_lote)->toBe('SALDO-INICIAL-P'.$producto->id)
        ->and((float) $virtual->cantidad_inicial)->toBe(10.0)
        ->and((float) $virtual->saldo_actual)->toBe(10.0)
        ->and((float) $virtual->costo_unitario)->toBe(2.5)
        ->and($virtual->estado)->toBe(LoteProducto::ESTADO_DISPONIBLE)
        ->and($virtual->fecha_produccion)->toBeNull()
        ->and((float) $producto->refresh()->stock)->toBe(10.0)
        ->and(HistorialInventario::query()->count())->toBe(0);

    // Segunda ejecución: idempotente, no duplica ni cambia el saldo.
    $this->artisan('inventario:saldo-inicial-producto', ['--apply' => true])
        ->expectsOutputToContain('0 lote(s) virtual(es) creado(s), 0 actualizado(s), 1 sin cambios')
        ->assertSuccessful();

    expect(LoteProducto::query()->where('producto_id', $producto->id)->count())->toBe(1)
        ->and((float) $virtual->refresh()->saldo_actual)->toBe(10.0);
});

it('descuenta los lotes reales y ajusta el virtual cuando cambia el stock', function (): void {
    empresaPrueba(['razon_social' => 'Planta Saldo Real SAC', 'ruc' => '20999999999', 'direccion' => 'Planta 1']);
    $producto = productoSaldoInicial(['stock' => 10]);
    $real = loteSaldoInicial($producto, 6, ['codigo_lote' => 'REAL-COBERTURA-1']);

    $this->artisan('inventario:saldo-inicial-producto', ['--apply' => true])->assertSuccessful();

    $virtual = LoteProducto::query()
        ->where('producto_id', $producto->id)
        ->where('origen', LoteProducto::ORIGEN_SALDO_INICIAL)
        ->firstOrFail();

    expect((float) $real->refresh()->saldo_actual)->toBe(6.0)
        ->and((float) $virtual->saldo_actual)->toBe(4.0)
        ->and((float) $producto->refresh()->stock)->toBe(10.0);

    // Un ajuste de stock sin lote debe reequilibrar solo el lote virtual.
    $producto->update(['stock' => 7]);
    $this->artisan('inventario:saldo-inicial-producto', ['--apply' => true])
        ->expectsOutputToContain('ajustar lote virtual')
        ->assertSuccessful();

    expect((float) $virtual->refresh()->saldo_actual)->toBe(1.0)
        ->and((float) $real->refresh()->saldo_actual)->toBe(6.0)
        ->and((float) $producto->refresh()->stock)->toBe(7.0);

    // Si no queda stock histórico, el virtual se agota y no se recrea.
    $producto->update(['stock' => 6]);
    $this->artisan('inventario:saldo-inicial-producto', ['--apply' => true])->assertSuccessful();

    expect((float) $virtual->refresh()->saldo_actual)->toBe(0.0)
        ->and($virtual->estado)->toBe(LoteProducto::ESTADO_AGOTADO)
        ->and(LoteProducto::query()->where('producto_id', $producto->id)->where('origen', LoteProducto::ORIGEN_SALDO_INICIAL)->count())->toBe(1);
});

it('no re-infla el lote virtual después de consumirlo y mantiene stock vs lotes conciliado', function (): void {
    empresaPrueba(['razon_social' => 'Planta Consumo Inicial SAC', 'ruc' => '20101010101', 'direccion' => 'Planta 1']);
    $usuario = User::factory()->create();
    $producto = productoSaldoInicial(['stock' => 10]);

    $this->artisan('inventario:saldo-inicial-producto', ['--apply' => true])->assertSuccessful();
    $virtual = LoteProducto::query()
        ->where('producto_id', $producto->id)
        ->where('origen', LoteProducto::ORIGEN_SALDO_INICIAL)
        ->firstOrFail();

    app(ProductoLoteService::class)->consumir(
        $producto,
        3,
        'Consumo de stock inicial',
        $usuario->id,
        'PRUEBA_SALDO_INICIAL',
        1,
    );

    expect((float) $producto->refresh()->stock)->toBe(7.0)
        ->and((float) $virtual->refresh()->saldo_actual)->toBe(7.0);

    $this->artisan('inventario:saldo-inicial-producto', ['--apply' => true])
        ->expectsOutputToContain('0 lote(s) virtual(es) creado(s), 0 actualizado(s), 1 sin cambios')
        ->assertSuccessful();

    expect((float) $virtual->refresh()->saldo_actual)->toBe(7.0)
        ->and((float) $producto->refresh()->stock)->toBe(7.0);
});
