<?php

declare(strict_types=1);

use App\Models\Categoria;
use App\Models\LoteProducto;
use App\Models\Producto;
use App\Models\User;
use App\Services\InventarioAlertasService;

/*
 * Fase D-lite: vida útil configurable por producto terminado.
 *
 * La política vive en el producto; la fecha real se calcula al crear el lote de
 * producción (cubierto en LoteProductoProduccionTest). Aquí se valida la
 * persistencia del campo, las alertas agrupadas y el estado vacío del reporte.
 */

it('crea un producto nuevo con vida útil opcional y la guarda', function (): void {
    empresaPrueba(['razon_social' => 'Planta Alta Vida SAC', 'ruc' => '20155555555', 'direccion' => 'Planta 1']);
    $usuario = User::factory()->create(['estado' => true]);
    $categoria = Categoria::create(['nombre' => 'Bidones de alta', 'estado' => true]);

    $this->withoutMiddleware()->actingAs($usuario)
        ->post(route('produccion.recetas.store'), [
            'nombreProducto' => 'Bidón nuevo con vencimiento',
            'tipoProducto' => 'bidon_retornable',
            'unidad_medida' => 'UND',
            'stock' => 0,
            'stock_minimo' => 0,
            'stock_maximo' => 100,
            'categoria_id' => $categoria->id,
            'modalidad_envase' => 'SIN_ENVASE',
            'vida_util_dias' => 60,
        ])->assertRedirect(route('produccion.recetas.index'));

    $producto = Producto::query()->where('nombreProducto', 'Bidón nuevo con vencimiento')->firstOrFail();

    expect($producto->vida_util_dias)->toBe(60)
        ->and($producto->modalidad_envase)->toBe('SIN_ENVASE');
});

it('muestra el campo de vida útil y el resumen reactivo en el alta', function (): void {
    empresaPrueba(['razon_social' => 'Planta Formulario SAC', 'ruc' => '20166666666', 'direccion' => 'Planta 1']);
    $usuario = User::factory()->create(['estado' => true]);

    $this->withoutMiddleware()->actingAs($usuario)
        ->get(route('produccion.recetas.index'))
        ->assertOk()
        ->assertSee('name="vida_util_dias"', false)
        ->assertSee('Vida útil (días)')
        ->assertSee('nombreProducto || \'Sin nombre\'', false)
        ->assertSee('categoriaTexto()', false)
        ->assertDontSee("valor('nombreProducto')", false);
});

it('guarda y limpia la vida útil desde la ficha del producto', function (): void {
    empresaPrueba(['razon_social' => 'Planta Vida Útil SAC', 'ruc' => '20122222222', 'direccion' => 'Planta 1']);
    $usuario = User::factory()->create(['estado' => true]);
    $categoria = Categoria::create(['nombre' => 'Bidones con vida útil', 'estado' => true]);

    $producto = Producto::create([
        'nombreProducto' => 'Bidón con vida útil',
        'estado' => true,
        'unidad_medida' => 'UND',
        'stock_minimo' => 0,
        'stock_maximo' => 100,
        'stock' => 0,
        'categoria_id' => $categoria->id,
        'tipoProducto' => 'bidon_retornable',
        'modalidad_envase' => 'SIN_ENVASE',
        'vida_util_dias' => null,
    ]);

    $datos = [
        'nombreProducto' => 'Bidón con vida útil',
        'tipoProducto' => 'bidon_retornable',
        'unidad_medida' => 'UND',
        'stock_minimo' => 0,
        'stock_maximo' => 100,
        'categoria_id' => $categoria->id,
        'modalidad_envase' => 'SIN_ENVASE',
    ];

    $this->withoutMiddleware()->actingAs($usuario)
        ->put(route('produccion.recetas.update', $producto), [...$datos, 'vida_util_dias' => 45])
        ->assertRedirect();

    expect($producto->refresh()->vida_util_dias)->toBe(45);

    $this->withoutMiddleware()->actingAs($usuario)
        ->put(route('produccion.recetas.update', $producto), [...$datos, 'vida_util_dias' => ''])
        ->assertRedirect();

    expect($producto->refresh()->vida_util_dias)->toBeNull();
});

it('alerta lotes de producto vencidos y por vencer agrupados por producto', function (): void {
    empresaPrueba(['razon_social' => 'Planta Alerta Producto SAC', 'ruc' => '20133333333', 'direccion' => 'Planta 1']);

    $producto = Producto::create([
        'nombreProducto' => 'Bidón alerta de vencimiento',
        'estado' => true,
        'unidad_medida' => 'UND',
        'stock_minimo' => 0,
        'stock_maximo' => 100,
        'stock' => 7,
        'tipoProducto' => 'bidon_retornable',
        'vida_util_dias' => 30,
    ]);

    LoteProducto::create([
        'producto_id' => $producto->id, 'codigo_lote' => 'PROD-ALERTA-VENC',
        'origen' => LoteProducto::ORIGEN_PRODUCCION,
        'fecha_produccion' => today()->subDays(40),
        'fecha_vencimiento' => today()->subDays(10),
        'cantidad_inicial' => 4, 'saldo_actual' => 4, 'costo_unitario' => 2,
        'estado' => LoteProducto::ESTADO_DISPONIBLE,
    ]);
    LoteProducto::create([
        'producto_id' => $producto->id, 'codigo_lote' => 'PROD-ALERTA-PROX',
        'origen' => LoteProducto::ORIGEN_PRODUCCION,
        'fecha_produccion' => today()->subDays(27),
        'fecha_vencimiento' => today()->addDays(3),
        'cantidad_inicial' => 3, 'saldo_actual' => 3, 'costo_unitario' => 2,
        'estado' => LoteProducto::ESTADO_DISPONIBLE,
    ]);

    $items = collect(app(InventarioAlertasService::class)->notificables()['items']);

    $vencido = $items->firstWhere('tipo', 'producto_lote_vencido');
    $porVencer = $items->firstWhere('tipo', 'producto_lote_por_vencer');

    expect($vencido)->not->toBeNull()
        ->and($vencido['producto'])->toBe('Bidón alerta de vencimiento')
        ->and($vencido['saldo'])->toBe(4.0)
        ->and($vencido['mensaje'])->toContain('Producto vencido')
        ->and($vencido['accion_url'])->toContain('/baja')
        ->and($vencido['url'])->toContain('vencimiento=vencidos')
        ->and($porVencer)->not->toBeNull()
        ->and($porVencer['mensaje'])->toContain('vence en 3 día(s)')
        ->and($porVencer['accion_url'])->toContain('vencimiento=por_vencer');
});

it('explica el cero de vencimientos cuando ningún producto tiene vida útil', function (): void {
    empresaPrueba(['razon_social' => 'Planta Sin Configurar SAC', 'ruc' => '20144444444', 'direccion' => 'Planta 1']);
    $usuario = User::factory()->create(['estado' => true]);

    Producto::create([
        'nombreProducto' => 'Producto sin vida útil',
        'estado' => true,
        'unidad_medida' => 'UND',
        'stock_minimo' => 0,
        'stock_maximo' => 100,
        'stock' => 0,
        'tipoProducto' => 'bidon_retornable',
        'vida_util_dias' => null,
    ]);

    $this->withoutMiddleware()->actingAs($usuario)
        ->get(route('produccion.lotesProducto.index'))
        ->assertOk()
        ->assertSee('Ningún producto tiene vida útil configurada')
        ->assertSee('Sin vencimiento configurado');
});
