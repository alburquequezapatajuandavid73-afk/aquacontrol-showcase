<?php

declare(strict_types=1);

use App\Models\Inventario;
use App\Models\LoteInventario;
use App\Models\LoteProducto;
use App\Models\Produccion;
use App\Models\Producto;
use App\Models\User;
use App\Services\KardexService;

/*
 * Fase 2 (P1-3): al completar una producción se registra el lote de producto
 * terminado, se vincula a la orden y el ingreso de Kardex queda referenciado.
 * `productos.stock` sigue siendo la autoridad de disponibilidad.
 */

it('registra el lote de producto terminado con costo, vínculo de producción y referencia de kardex', function (): void {
    empresaPrueba(['razon_social' => 'Planta Lotes SAC', 'ruc' => '20111111111', 'direccion' => 'Planta 1']);

    $usuario = User::create([
        'usuario' => 'operador-lotes', 'email' => 'operador-lotes@example.test', 'dni' => '70000001',
        'password' => 'secret123', 'estado' => true,
    ]);

    $insumo = Inventario::create([
        'nombre_insumo' => 'Agua purificada',
        'slug' => 'agua-purificada-lotes',
        'unidad_medida' => 'LTS',
        'stock_actual' => 10,
        'precio_unitario' => 2,
        'stock_minimo_alerta' => 0,
    ]);
    LoteInventario::create([
        'inventario_id' => $insumo->id,
        'codigo_lote' => 'AGUA-L1',
        'fecha_ingreso' => today(),
        'cantidad_inicial' => 10,
        'saldo_actual' => 10,
        'costo_unitario' => 2,
        'estado' => 'DISPONIBLE',
    ]);

    $producto = Producto::create([
        'nombreProducto' => 'Bidón 20L lote',
        'estado' => true,
        'unidad_medida' => 'UND',
        'stock_minimo' => 0,
        'stock' => 0,
        'tipoProducto' => 'RETORNABLE',
        'vida_util_dias' => 30,
    ]);
    $producto->insumos()->attach($insumo->id, ['cantidad_consumida' => 1]);

    $this->withoutMiddleware()->actingAs($usuario)
        ->post(route('inventarios.abastecer'), [
            'productos' => [$producto->id => [
                'producto_id' => $producto->id,
                'cantidad' => 4,
            ]],
        ])->assertRedirect();

    $produccion = Produccion::query()->where('producto_id', $producto->id)->firstOrFail();
    $lote = LoteProducto::query()->where('produccion_id', $produccion->id)->firstOrFail();

    expect((float) $producto->refresh()->stock)->toBe(4.0)
        ->and((float) $lote->cantidad_inicial)->toBe(4.0)
        ->and((float) $lote->saldo_actual)->toBe(4.0)
        ->and((float) $lote->costo_unitario)->toBe(2.0)
        ->and($lote->origen)->toBe(LoteProducto::ORIGEN_PRODUCCION)
        ->and($lote->estado)->toBe(LoteProducto::ESTADO_DISPONIBLE)
        ->and($lote->fecha_vencimiento?->toDateString())->toBe(today()->addDays(30)->toDateString())
        ->and($lote->fecha_produccion?->toDateString())->toBe(today()->toDateString())
        ->and($lote->codigo_lote)->toStartWith('LOTE-')
        ->and($produccion->lote_producto_id)->toBe($lote->id);

    $this->assertDatabaseHas('historial_inventarios', [
        'tipo_entidad' => 'producto',
        'entidad_id' => $producto->id,
        'tipo_movimiento' => 'ingreso',
        'categoria_movimiento' => 'ENTREGA',
        'referencia_tipo' => 'PRODUCCION',
        'referencia_id' => $produccion->id,
        'lote_producto_id' => $lote->id,
        'lote_codigo' => $lote->codigo_lote,
        'cantidad' => 4,
    ]);

    // El nuevo asiento no altera la cadena de integridad del Kardex.
    expect(app(KardexService::class)->verificarIntegridad()['valido'])->toBeTrue();
});

it('deja el lote sin vencimiento cuando el producto no tiene vida util configurada', function (): void {
    empresaPrueba(['razon_social' => 'Planta Sin Vida Util SAC', 'ruc' => '20111111112', 'direccion' => 'Planta 1']);

    $usuario = User::create([
        'usuario' => 'operador-sin-vida', 'email' => 'operador-sin-vida@example.test', 'dni' => '70000002',
        'password' => 'secret123', 'estado' => true,
    ]);

    $insumo = Inventario::create([
        'nombre_insumo' => 'Agua sin vida útil',
        'slug' => 'agua-sin-vida-util',
        'unidad_medida' => 'LTS',
        'stock_actual' => 10,
        'precio_unitario' => 2,
        'stock_minimo_alerta' => 0,
    ]);
    LoteInventario::create([
        'inventario_id' => $insumo->id,
        'codigo_lote' => 'AGUA-SV-1',
        'fecha_ingreso' => today(),
        'cantidad_inicial' => 10,
        'saldo_actual' => 10,
        'costo_unitario' => 2,
        'estado' => 'DISPONIBLE',
    ]);

    $producto = Producto::create([
        'nombreProducto' => 'Repuesto sin vencimiento',
        'estado' => true,
        'unidad_medida' => 'UND',
        'stock_minimo' => 0,
        'stock' => 0,
        'tipoProducto' => 'RETORNABLE',
        'vida_util_dias' => null,
    ]);
    $producto->insumos()->attach($insumo->id, ['cantidad_consumida' => 1]);

    $this->withoutMiddleware()->actingAs($usuario)
        ->post(route('inventarios.abastecer'), [
            'productos' => [$producto->id => [
                'producto_id' => $producto->id,
                'cantidad' => 2,
            ]],
        ])->assertRedirect();

    $produccion = Produccion::query()->where('producto_id', $producto->id)->firstOrFail();
    $lote = LoteProducto::query()->where('produccion_id', $produccion->id)->firstOrFail();

    expect($lote->fecha_vencimiento)->toBeNull()
        ->and($lote->fecha_produccion?->toDateString())->toBe(today()->toDateString());
});
