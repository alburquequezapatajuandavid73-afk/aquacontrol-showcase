<?php

declare(strict_types=1);

use App\Models\Inventario;
use App\Models\LoteInventario;
use App\Models\Produccion;
use App\Models\Producto;
use App\Models\User;
use App\Services\EnvaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

uses(RefreshDatabase::class);

it('reconciliation reports stock vs lotes differences and is idempotent with --apply', function (): void {
    User::factory()->create(['estado' => true]);
    $insumo = Inventario::create([
        'nombre_insumo' => 'Insumo conciliación C',
        'slug' => 'insumo-conciliacion-c',
        'unidad_medida' => 'UND',
        'stock_actual' => 10,
        'stock_minimo_alerta' => 0,
        'controla_stock' => true,
    ]);
    LoteInventario::create([
        'inventario_id' => $insumo->id,
        'codigo_lote' => 'L-C1',
        'fecha_ingreso' => today(),
        'cantidad_inicial' => 4,
        'saldo_actual' => 4,
        'costo_unitario' => 1,
    ]);

    Artisan::call('inventarios:reconciliar');
    expect(Artisan::output())->toContain('insumo-conciliacion-c');

    Artisan::call('inventarios:reconciliar', ['--apply' => true]);
    expect((float) $insumo->refresh()->stock_actual)->toBe(4.0);

    // Segunda ejecución: sin diferencias.
    Artisan::call('inventarios:reconciliar');
    expect(trim((string) Artisan::output()))->toContain('Simulación: 0 diferencias encontradas.');
});

it('inventory alerts report products without cost, expired lots and stuck reservations', function (): void {
    Producto::create([
        'nombreProducto' => 'Producto alerta C',
        'estado' => true,
        'activo' => true,
        'unidad_medida' => 'UND',
        'stock_minimo' => 0,
        'stock' => 1,
        'costo_promedio' => 0,
        'tipoProducto' => 'DESCARTABLE',
    ]);
    $inventarioAlerta = Inventario::create([
        'nombre_insumo' => 'Insumo alerta C',
        'slug' => 'insumo-alerta-c',
        'unidad_medida' => 'UND',
        'stock_actual' => 2,
        'stock_minimo_alerta' => 0,
    ]);
    LoteInventario::create([
        'codigo_lote' => 'L-VENC',
        'inventario_id' => $inventarioAlerta->id,
        'fecha_ingreso' => today(),
        'cantidad_inicial' => 2,
        'saldo_actual' => 2,
        'costo_unitario' => 0,
        'fecha_vencimiento' => today()->subDay(),
    ]);
    Artisan::call('inventario:alertas');
    $output = Artisan::output();
    expect($output)->toContain('Productos sin costo = 1')
        ->toContain('Producto sin costo: Producto alerta C')
        ->toContain('Lotes vencidos con saldo = 1')
        ->toContain('Reservas RESERVADAS = 0');
});

it('productos stock and producciones cantidad_producida are decimals', function (): void {
    $producto = Producto::create([
        'nombreProducto' => 'Producto decimales C',
        'estado' => true,
        'unidad_medida' => 'UND',
        'stock_minimo' => 0,
        'stock' => 1.234,
        'tipoProducto' => 'DESCARTABLE',
    ]);
    $produccion = Produccion::create([
        'lote_codigo' => 'L-DEC-C',
        'producto_id' => $producto->id,
        'cantidad_programada' => 10.5,
        'cantidad_producida' => 10.5,
        'estado' => 'completado',
        'user_id' => \App\Models\User::factory()->create(['estado' => true])->id,
    ]);

    expect((string) $producto->refresh()->stock)->toBe('1.234')
        ->and((string) $produccion->refresh()->cantidad_producida)->toBe('10.500');
});

it('envaseService returns conservacionTotal with planta and clientes', function (): void {
    $total = app(EnvaseService::class)->conservacionTotal();

    expect(array_keys($total))->toContain('planta', 'clientes')
        ->and((float) $total['planta'])->toBeGreaterThanOrEqual(0)
        ->and((float) $total['clientes'])->toBeGreaterThanOrEqual(0);
});

it('inventario:alertas entrega notificables al frontend de inventarios', function (): void {
    Producto::create([
        'nombreProducto' => 'Producto alerta Notif C',
        'estado' => true,
        'unidad_medida' => 'UND',
        'stock_minimo' => 0,
        'stock' => 1,
        'costo_promedio' => 0,
        'tipoProducto' => 'DESCARTABLE',
    ]);

    $this->withoutMiddleware()->actingAs(User::factory()->create(['estado' => true]))
        ->get(route('inventarios.alertas'))
        ->assertOk()
        ->assertJsonStructure(['items', 'total'])
        ->assertJsonFragment(['tipo' => 'sin_costo']);
});

it('marca lotes vencidos con saldo respetando dry-run e idempotencia', function (): void {
    $insumo = Inventario::create([
        'nombre_insumo' => 'Insumo vencido comando C',
        'slug' => 'insumo-vencido-comando-c',
        'unidad_medida' => 'UND',
        'stock_actual' => 3,
        'stock_minimo_alerta' => 0,
        'controla_stock' => true,
    ]);
    $lote = LoteInventario::create([
        'inventario_id' => $insumo->id,
        'codigo_lote' => 'L-VENC-CMD',
        'fecha_ingreso' => today()->subDays(10),
        'cantidad_inicial' => 3,
        'saldo_actual' => 3,
        'costo_unitario' => 1,
        'fecha_vencimiento' => today()->subDays(2),
        'estado' => 'DISPONIBLE',
    ]);

    Artisan::call('inventario:marcar-vencidos', ['--dry-run' => true]);
    expect($lote->refresh()->estado)->toBe('DISPONIBLE')
        ->and(Artisan::output())->toContain('Simulación: 1 lote(s) de insumos y 0 lote(s) de producto');

    Artisan::call('inventario:marcar-vencidos');
    expect($lote->refresh()->estado)->toBe('VENCIDO')
        ->and(Artisan::output())->toContain('Lotes de insumos marcados como VENCIDO: 1');

    Artisan::call('inventario:marcar-vencidos');
    expect(Artisan::output())->toContain('Lotes de insumos marcados como VENCIDO: 0');
});

it('explica que el unico lote esta vencido al intentar consumir', function (): void {
    $actor = User::factory()->create(['estado' => true]);
    $insumo = Inventario::create([
        'nombre_insumo' => 'Agua vencida C',
        'slug' => 'agua-vencida-c',
        'unidad_medida' => 'LTS',
        'stock_actual' => 5,
        'stock_minimo_alerta' => 0,
        'controla_stock' => true,
        'requiere_lote' => true,
        'requiere_vencimiento' => true,
    ]);
    LoteInventario::create([
        'inventario_id' => $insumo->id,
        'codigo_lote' => 'LOTE-VENC-AGUA',
        'fecha_ingreso' => today()->subDays(10),
        'cantidad_inicial' => 5,
        'saldo_actual' => 5,
        'costo_unitario' => 1,
        'fecha_vencimiento' => today()->subDay(),
        'estado' => 'DISPONIBLE',
    ]);

    expect(fn () => app(\App\Services\LoteInventarioService::class)
        ->consumir($insumo, 1, 'Prueba vencido', null, $actor->id))
        ->toThrow(\RuntimeException::class, 'está vencido');
});

it('reporta lotes proximos a vencer como alerta anticipada', function (): void {
    $insumo = Inventario::create([
        'nombre_insumo' => 'Insumo por vencer C',
        'slug' => 'insumo-por-vencer-c',
        'unidad_medida' => 'UND',
        'stock_actual' => 2,
        'stock_minimo_alerta' => 0,
        'controla_stock' => true,
    ]);
    LoteInventario::create([
        'inventario_id' => $insumo->id,
        'codigo_lote' => 'L-POR-VENCER',
        'fecha_ingreso' => today(),
        'cantidad_inicial' => 2,
        'saldo_actual' => 2,
        'costo_unitario' => 1,
        'fecha_vencimiento' => today()->addDays(3),
        'estado' => 'DISPONIBLE',
    ]);

    Artisan::call('inventario:alertas');
    expect(Artisan::output())
        ->toContain('Lotes por vencer')
        ->toContain('Lote por vencer: Insumo por vencer C');

    $notificables = app(\App\Services\InventarioAlertasService::class)->notificables();
    $porVencer = collect($notificables['items'])->firstWhere('tipo', 'lote_por_vencer');
    expect($porVencer)->not->toBeNull()
        ->and($porVencer['mensaje'])->toContain('Insumo por vencer C');
});

it('ordena y agrupa alertas de lotes por insumo con saldo y pendiente de baja', function (): void {
    $actor = User::factory()->create(['estado' => true]);

    $antiguo = Inventario::create([
        'nombre_insumo' => 'Insumo vencido antiguo C',
        'slug' => 'insumo-vencido-antiguo-c',
        'unidad_medida' => 'LTS',
        'stock_actual' => 15,
        'stock_minimo_alerta' => 0,
        'controla_stock' => true,
    ]);
    $nuevo = Inventario::create([
        'nombre_insumo' => 'Insumo vencido nuevo C',
        'slug' => 'insumo-vencido-nuevo-c',
        'unidad_medida' => 'UND',
        'stock_actual' => 4,
        'stock_minimo_alerta' => 0,
        'controla_stock' => true,
    ]);
    $porVencer = Inventario::create([
        'nombre_insumo' => 'Insumo por vencer orden C',
        'slug' => 'insumo-por-vencer-orden-c',
        'unidad_medida' => 'UND',
        'stock_actual' => 2,
        'stock_minimo_alerta' => 0,
        'controla_stock' => true,
    ]);

    LoteInventario::create([
        'inventario_id' => $antiguo->id, 'codigo_lote' => 'ANT-1',
        'fecha_ingreso' => today()->subDays(20), 'cantidad_inicial' => 10, 'saldo_actual' => 10,
        'costo_unitario' => 1, 'fecha_vencimiento' => today()->subDays(10), 'estado' => 'VENCIDO',
    ]);
    LoteInventario::create([
        'inventario_id' => $antiguo->id, 'codigo_lote' => 'ANT-2',
        'fecha_ingreso' => today()->subDays(15), 'cantidad_inicial' => 5, 'saldo_actual' => 5,
        'costo_unitario' => 1, 'fecha_vencimiento' => today()->subDays(5), 'estado' => 'VENCIDO',
    ]);
    LoteInventario::create([
        'inventario_id' => $nuevo->id, 'codigo_lote' => 'NUE-1',
        'fecha_ingreso' => today()->subDays(5), 'cantidad_inicial' => 4, 'saldo_actual' => 4,
        'costo_unitario' => 1, 'fecha_vencimiento' => today()->subDay(), 'estado' => 'VENCIDO',
    ]);
    LoteInventario::create([
        'inventario_id' => $porVencer->id, 'codigo_lote' => 'PROX-1',
        'fecha_ingreso' => today(), 'cantidad_inicial' => 2, 'saldo_actual' => 2,
        'costo_unitario' => 1, 'fecha_vencimiento' => today()->addDays(2), 'estado' => 'DISPONIBLE',
    ]);

    $items = app(\App\Services\InventarioAlertasService::class)->notificables()['items'];
    $vencidos = collect($items)->where('tipo', 'lote_vencido')->values();

    expect($vencidos)->toHaveCount(2)
        ->and($vencidos[0]['insumo'])->toBe('Insumo vencido antiguo C')
        ->and($vencidos[0]['saldo'])->toBe(15.0)
        ->and($vencidos[0]['lotes_count'])->toBe(2)
        ->and($vencidos[0]['mensaje'])->toContain('pendiente de baja')
        ->and($vencidos[0]['accion_url'])->toContain('estado=VENCIDO')
        ->and($vencidos[1]['insumo'])->toBe('Insumo vencido nuevo C')
        ->and($items[2]['tipo'])->toBe('lote_por_vencer')
        ->and($items[2]['mensaje'])->toContain('vence en 2 día(s)');
});

it('agrega y N mas cuando hay mas insumos vencidos que el limite visible', function (): void {
    User::factory()->create(['estado' => true]);

    foreach (range(1, 7) as $indice) {
        $insumo = Inventario::create([
            'nombre_insumo' => "Insumo vencido masivo {$indice} C",
            'slug' => "insumo-vencido-masivo-{$indice}-c",
            'unidad_medida' => 'UND',
            'stock_actual' => 1,
            'stock_minimo_alerta' => 0,
            'controla_stock' => true,
        ]);
        LoteInventario::create([
            'inventario_id' => $insumo->id,
            'codigo_lote' => "MAS-{$indice}",
            'fecha_ingreso' => today()->subDays(10),
            'cantidad_inicial' => 1,
            'saldo_actual' => 1,
            'costo_unitario' => 1,
            'fecha_vencimiento' => today()->subDays($indice),
            'estado' => 'VENCIDO',
        ]);
    }

    $vencidos = collect(app(\App\Services\InventarioAlertasService::class)->notificables()['items'])
        ->where('tipo', 'lote_vencido')
        ->values();

    expect($vencidos)->toHaveCount(5)
        ->and($vencidos->last()['mensaje'])->toContain('y 2 más');
});

