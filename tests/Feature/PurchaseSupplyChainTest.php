<?php

declare(strict_types=1);

use App\Models\Compra;
use App\Models\ConsumoLote;
use App\Models\Inventario;
use App\Models\LoteInventario;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\User;
use App\Services\CompraService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function usuarioAbastecimiento(): User
{
    return User::factory()->create();
}

function proveedorAbastecimiento(array $datos = []): Proveedor
{
    return Proveedor::create([
        'ruc_dni' => fake()->unique()->numerify('20#########'),
        'razon_social' => 'Proveedor PTAP '.fake()->unique()->numerify('###'),
        'categoria_insumo' => 'químicos',
        'estado' => true,
        ...$datos,
    ]);
}

function datosCompra(Proveedor $proveedor, array $detalles, string $estado = Compra::RECIBIDA): array
{
    return [
        'proveedor_id' => $proveedor->id,
        'tipo_comprobante' => 'FACTURA',
        'serie_numero' => 'F001-'.fake()->unique()->numerify('######'),
        'fecha_compra' => now()->toDateString(),
        'estado_pago' => 'PAGADO',
        'estado_compra' => $estado,
        'igv' => 0,
        'detalles' => $detalles,
    ];
}

it('guarda borradores sin stock y recepciona una sola vez con lotes costo promedio y envases sin duplicar', function (): void {
    $usuario = usuarioAbastecimiento();
    $proveedor = proveedorAbastecimiento(['categoria_insumo' => 'botellones']);
    $tapas = Inventario::create([
        'nombre_insumo' => 'Tapas compra', 'slug' => 'tapas-compra', 'unidad_medida' => 'UND',
        'stock_actual' => 100, 'precio_unitario' => 1, 'stock_minimo_alerta' => 10,
    ]);
    $envasesNuevos = Inventario::create([
        'nombre_insumo' => 'Envase nuevo 20L', 'slug' => 'envase_nuevo_20l', 'unidad_medida' => 'UND',
        'stock_actual' => 0, 'precio_unitario' => 0, 'stock_minimo_alerta' => 10,
    ]);

    $respuesta = $this->withoutMiddleware()->actingAs($usuario)->post(route('compras.store'), datosCompra($proveedor, [
        ['inventario_id' => $tapas->id, 'cantidad' => 100, 'costo_unitario' => 3, 'codigo_lote' => 'TAP-2026', 'fecha_fabricacion' => '2026-09-01', 'fecha_vencimiento' => '2027-09-01'],
        ['inventario_id' => $envasesNuevos->id, 'cantidad' => 50, 'costo_unitario' => 8, 'codigo_lote' => 'ENV-2026'],
    ], Compra::BORRADOR));

    $respuesta->assertRedirect(route('compras.index'));
    $compra = Compra::firstOrFail();
    expect($compra->estado_compra)->toBe(Compra::BORRADOR)
        ->and((float) $tapas->refresh()->stock_actual)->toBe(100.0)
        ->and(LoteInventario::count())->toBe(0);

    $this->post(route('compras.recepcionar', $compra))->assertRedirect();

    expect($compra->refresh()->estado_compra)->toBe(Compra::RECIBIDA)
        ->and((float) $tapas->refresh()->stock_actual)->toBe(200.0)
        ->and((float) $tapas->precio_unitario)->toBe(2.0)
        ->and((float) $envasesNuevos->refresh()->stock_actual)->toBe(50.0)
        ->and((float) Inventario::where('slug', 'envases_planta')->value('stock_actual'))->toBe(50.0);
    $this->assertDatabaseHas('lotes_inventario', ['codigo_lote' => 'ENV-2026', 'inventario_id' => $envasesNuevos->id, 'saldo_actual' => 50]);
    $this->assertDatabaseHas('lotes_inventario', ['codigo_lote' => 'TAP-2026', 'inventario_id' => $tapas->id, 'saldo_actual' => 100]);
    $this->assertDatabaseHas('lotes_inventario', [
        'codigo_lote' => 'FISICO-ENV-2026',
        'inventario_id' => Inventario::where('slug', 'envases_planta')->value('id'),
        'saldo_actual' => 50,
        'fecha_vencimiento' => null,
    ]);
    $this->assertDatabaseHas('movimientos_envases', ['compra_id' => $compra->id, 'tipo_movimiento' => 'COMPRA_NUEVO', 'cantidad' => 50]);
    $this->assertDatabaseHas('proveedor_inventario', ['proveedor_id' => $proveedor->id, 'inventario_id' => $tapas->id]);
    $this->assertDatabaseHas('historial_inventarios', ['entidad_id' => $tapas->id, 'lote_codigo' => 'TAP-2026', 'user_id' => $usuario->id]);

    $this->get(route('produccion.materiaprima'))
        ->assertOk()
        ->assertSee('50.000')
        ->assertSee('Insumo de compra')
        ->assertSee('incorporado a Envases en Planta')
        ->assertSee('S/ 8.0000')
        ->assertSee('Total físico: vacíos y llenos dentro de planta');

    expect(fn () => app(CompraService::class)->recepcionar($compra, $usuario->id))
        ->toThrow(ValidationException::class);

    app(CompraService::class)->anular($compra, 'Comprobante emitido por error operativo.', $usuario->id);
    expect($compra->refresh()->estado_compra)->toBe(Compra::ANULADA)
        ->and((float) $tapas->refresh()->stock_actual)->toBe(100.0)
        ->and((float) $tapas->precio_unitario)->toBe(1.0)
        ->and((float) $envasesNuevos->refresh()->stock_actual)->toBe(0.0)
        ->and((float) Inventario::where('slug', 'envases_planta')->value('stock_actual'))->toBe(0.0);
    $this->assertDatabaseHas('movimientos_envases', ['compra_id' => $compra->id, 'tipo_movimiento' => 'REVERSO_COMPRA', 'cantidad' => 50]);
});

it('captura el importe total exacto y deriva el costo unitario para los módulos de inventario', function (): void {
    $usuario = usuarioAbastecimiento();
    $proveedor = proveedorAbastecimiento();
    $insumo = Inventario::create([
        'nombre_insumo' => 'Insumo con costo total', 'slug' => 'insumo-costo-total', 'unidad_medida' => 'UND',
        'stock_actual' => 0, 'precio_unitario' => 0, 'stock_minimo_alerta' => 1,
    ]);

    $this->withoutMiddleware()->actingAs($usuario)
        ->get(route('compras.create'))
        ->assertOk()
        ->assertSee('Costo total sin IGV')
        ->assertSee('Costo por unidad');

    $this->post(route('compras.store'), datosCompra($proveedor, [[
        'inventario_id' => $insumo->id,
        'cantidad' => 3,
        'costo_total' => 10,
        'codigo_lote' => 'TOTAL-EXACTO',
    ]]))->assertRedirect(route('compras.index'));

    $compra = Compra::with('detalles.lote')->firstOrFail();
    $detalle = $compra->detalles->firstOrFail();

    expect((float) $compra->subtotal)->toBe(10.0)
        ->and((float) $compra->total)->toBe(10.0)
        ->and((float) $detalle->subtotal)->toBe(10.0)
        ->and((float) $detalle->costo_unitario)->toBe(3.3333)
        ->and((float) $detalle->lote->costo_unitario)->toBe(3.3333)
        ->and((float) $insumo->refresh()->precio_unitario)->toBe(3.3333);

    $this->get(route('compras.edit', $compra))
        ->assertStatus(409);
});

it('consume lotes por FEFO y conserva la relación exacta con producción', function (): void {
    $usuario = usuarioAbastecimiento();
    $proveedor = proveedorAbastecimiento();
    $insumo = Inventario::create([
        'nombre_insumo' => 'Reactivo FEFO', 'slug' => 'reactivo-fefo', 'unidad_medida' => 'LTS',
        'stock_actual' => 0, 'precio_unitario' => 0, 'stock_minimo_alerta' => 1,
    ]);
    $this->withoutMiddleware()->actingAs($usuario);

    $this->post(route('compras.store'), datosCompra($proveedor, [[
        'inventario_id' => $insumo->id, 'cantidad' => 5, 'costo_unitario' => 2,
        'codigo_lote' => 'LOTE-TARDIO', 'fecha_vencimiento' => now()->addMonths(6)->toDateString(),
    ]]))->assertRedirect();
    $this->post(route('compras.store'), datosCompra($proveedor, [[
        'inventario_id' => $insumo->id, 'cantidad' => 5, 'costo_unitario' => 4,
        'codigo_lote' => 'LOTE-TEMPRANO', 'fecha_vencimiento' => now()->addMonth()->toDateString(),
    ]]))->assertRedirect();

    $producto = Producto::create([
        'nombreProducto' => 'Producto FEFO', 'unidad_medida' => 'UND', 'stock_minimo' => 0,
        'stock' => 0, 'tipoProducto' => 'NO_RETORNABLE', 'estado' => true,
    ]);
    $producto->insumos()->attach($insumo->id, ['cantidad_consumida' => 6]);

    $this->post(route('inventarios.abastecer'), [
        'productos' => [$producto->id => ['producto_id' => $producto->id, 'cantidad' => 1]],
    ])->assertRedirect();

    expect((float) LoteInventario::where('codigo_lote', 'LOTE-TEMPRANO')->value('saldo_actual'))->toBe(0.0)
        ->and((float) LoteInventario::where('codigo_lote', 'LOTE-TARDIO')->value('saldo_actual'))->toBe(4.0)
        ->and((float) $insumo->refresh()->stock_actual)->toBe(4.0);
    $this->assertDatabaseHas('consumos_lotes', ['lote_inventario_id' => LoteInventario::where('codigo_lote', 'LOTE-TEMPRANO')->value('id'), 'cantidad' => 5, 'tipo' => 'CONSUMO']);
    expect(ConsumoLote::whereNotNull('produccion_id')->count())->toBe(2);
    $this->get(route('inventarios.lotes', $insumo))
        ->assertOk()
        ->assertSee('LOTE-TEMPRANO')
        ->assertSee('LOTE-TARDIO');

    $compraConsumida = LoteInventario::where('codigo_lote', 'LOTE-TEMPRANO')->firstOrFail()->detalleCompra->compra;
    expect(fn () => app(CompraService::class)->anular($compraConsumida, 'Intento de anulación con consumo.', $usuario->id))
        ->toThrow(ValidationException::class);
});

it('deshabilita el ingreso valorizado legado y muestra proveedores con métricas y ficha', function (): void {
    $usuario = usuarioAbastecimiento();
    $proveedor = proveedorAbastecimiento([
        'razon_social' => 'Químicos del Norte SAC', 'telefono' => '999888777', 'email' => 'ventas@quimicos.test',
    ]);
    $insumo = Inventario::create([
        'nombre_insumo' => 'Cloro', 'slug' => 'cloro-test', 'unidad_medida' => 'LTS',
        'stock_actual' => 10, 'precio_unitario' => 2, 'stock_minimo_alerta' => 1,
    ]);

    $this->withoutMiddleware()->actingAs($usuario)
        ->post(route('inventarios.comprar'), ['insumos' => [$insumo->id => ['cantidad' => 5, 'precio_total' => 20]]])
        ->assertRedirect(route('compras.create'));
    $this->post(route('inventarios.ingresarLote'), ['insumo_id' => $insumo->id, 'cantidad' => 5])
        ->assertRedirect(route('compras.create'));
    expect((float) $insumo->refresh()->stock_actual)->toBe(10.0);

    $this->get(route('proveedores.index', ['search' => 'Químicos del Norte']))
        ->assertOk()
        ->assertSee('Químicos del Norte SAC')
        ->assertSee('999888777');
    Compra::create([
        'proveedor_id' => $proveedor->id, 'user_id' => $usuario->id,
        'tipo_comprobante' => 'FACTURA', 'serie_numero' => 'F001-000001',
        'fecha_compra' => now(), 'subtotal' => 10, 'igv' => 0, 'total' => 10,
        'estado_pago' => 'PAGADO', 'estado_compra' => Compra::RECIBIDA,
        'recibido_at' => now(), 'recibido_por_user_id' => $usuario->id,
    ]);

    $this->get(route('compras.index'))
        ->assertOk()
        ->assertSee('Registró: '.$usuario->usuario)
        ->assertSee('Recibió: '.$usuario->usuario)
        ->assertDontSee('Usuario no disponible');

    $this->get(route('proveedores.show', $proveedor))
        ->assertOk()
        ->assertSee('ventas@quimicos.test')
        ->assertSee('Historial de compras')
        ->assertSee('Registró: '.$usuario->usuario)
        ->assertSee('Recibió: '.$usuario->usuario);
});

it('rechaza insumos no autorizados para el proveedor y lotes vencidos', function (): void {
    $usuario = usuarioAbastecimiento();
    $proveedor = proveedorAbastecimiento();
    $permitido = Inventario::create([
        'nombre_insumo' => 'Permitido', 'slug' => 'permitido', 'unidad_medida' => 'UND',
        'stock_actual' => 0, 'precio_unitario' => 0, 'stock_minimo_alerta' => 1,
    ]);
    $noPermitido = Inventario::create([
        'nombre_insumo' => 'No permitido', 'slug' => 'no-permitido', 'unidad_medida' => 'UND',
        'stock_actual' => 0, 'precio_unitario' => 0, 'stock_minimo_alerta' => 1,
    ]);
    $proveedor->insumos()->attach($permitido);
    $this->withoutMiddleware()->actingAs($usuario);

    expect(fn () => app(CompraService::class)->crear(datosCompra($proveedor, [[
        'inventario_id' => $noPermitido->id, 'cantidad' => 10, 'costo_unitario' => 1,
    ]]), $usuario->id))->toThrow(ValidationException::class);
    expect((float) $noPermitido->refresh()->stock_actual)->toBe(0.0)
        ->and(Compra::count())->toBe(0);

    expect(fn () => app(CompraService::class)->crear(datosCompra($proveedor, [[
        'inventario_id' => $permitido->id, 'cantidad' => 10, 'costo_unitario' => 1,
        'fecha_vencimiento' => now()->subDay()->toDateString(),
    ]]), $usuario->id))->toThrow(ValidationException::class);
    expect((float) $permitido->refresh()->stock_actual)->toBe(0.0);

    $borrador = app(CompraService::class)->crear(datosCompra($proveedor, [[
        'inventario_id' => $permitido->id, 'cantidad' => 10, 'costo_unitario' => 1,
        'fecha_vencimiento' => now()->addDay()->toDateString(),
    ]], Compra::BORRADOR), $usuario->id);
    $borrador->detalles()->update(['fecha_vencimiento' => now()->subDay()->toDateString()]);
    expect(fn () => app(CompraService::class)->recepcionar($borrador, $usuario->id))
        ->toThrow(ValidationException::class);
    expect((float) $permitido->refresh()->stock_actual)->toBe(0.0);
});
