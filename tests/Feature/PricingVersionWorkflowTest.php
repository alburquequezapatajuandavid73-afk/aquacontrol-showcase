<?php

declare(strict_types=1);

use App\Models\Categoria;
use App\Models\ConfiguracionPrecio;
use App\Models\Producto;
use App\Models\TarifaProducto;
use App\Models\User;
use App\Services\PrecioService;
use App\Exceptions\PrecioNoConfiguradoException;
use App\Exceptions\TarifaVencidaException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function productoTarifable(string $nombre): Producto
{
    $categoria = Categoria::firstOrCreate(['nombre' => 'Productos tarifables'], ['estado' => true]);

    return Producto::create([
        'nombreProducto' => $nombre, 'estado' => true, 'unidad_medida' => 'UND',
        'stock' => 100, 'stock_minimo' => 1, 'stock_maximo' => 200,
        'tipoProducto' => 'bidon_retornable', 'categoria_id' => $categoria->id,
    ]);
}

function detalleTarifa(ConfiguracionPrecio $version, Producto $producto, float $base): TarifaProducto
{
    return TarifaProducto::create([
        'configuracion_precio_id' => $version->id,
        'producto_id' => $producto->id,
        'producto_nombre' => $producto->nombreProducto,
        'precio_planta' => $base,
        'precio_delivery' => $base + 2,
        'precio_mayor_planta' => $base - 1,
        'precio_mayor_delivery' => $base + 1,
    ]);
}

it('clona precios vigentes y agrega productos nuevos como pendientes', function (): void {
    $usuario = User::factory()->create(['estado' => true]);
    $existente = productoTarifable('Bidón existente');
    $nuevo = productoTarifable('Bidón nuevo');
    $activa = ConfiguracionPrecio::create([
        'nombre_version' => 'Tarifa vigente', 'limite_unidades' => 10,
        'activo' => true, 'estado' => ConfiguracionPrecio::ACTIVA,
    ]);
    detalleTarifa($activa, $existente, 10);

    $borrador = app(PrecioService::class)->crearBorrador([
        'nombre_version' => 'Tarifa ampliada',
    ], $usuario->id);

    expect($borrador->estado)->toBe(ConfiguracionPrecio::BORRADOR)
        ->and($borrador->detalles)->toHaveCount(2)
        ->and((float) $borrador->detalles->firstWhere('producto_id', $existente->id)->precio_delivery)->toBe(12.0)
        ->and($borrador->detalles->firstWhere('producto_id', $nuevo->id)->precio_delivery)->toBeNull();
});

it('impide publicar incompletos y publica atómicamente una versión completa', function (): void {
    $usuario = User::factory()->create(['estado' => true]);
    $existente = productoTarifable('Producto A');
    $nuevo = productoTarifable('Producto B');
    $activa = ConfiguracionPrecio::create([
        'nombre_version' => 'Base', 'limite_unidades' => 10,
        'activo' => true, 'estado' => ConfiguracionPrecio::ACTIVA,
    ]);
    detalleTarifa($activa, $existente, 10);
    $servicio = app(PrecioService::class);
    $borrador = $servicio->crearBorrador(['nombre_version' => 'Completa'], $usuario->id);

    expect(fn () => $servicio->publicar($borrador, $usuario->id))
        ->toThrow(ValidationException::class);
    expect($activa->refresh()->activo)->toBeTrue();

    $lineas = $borrador->detalles->map(fn (TarifaProducto $detalle): array => [
        'producto_id' => $detalle->producto_id,
        'precio_planta' => $detalle->producto_id === $nuevo->id ? 20 : $detalle->precio_planta,
        'precio_delivery' => $detalle->producto_id === $nuevo->id ? 22 : $detalle->precio_delivery,
        'precio_mayor_planta' => $detalle->producto_id === $nuevo->id ? 19 : $detalle->precio_mayor_planta,
        'precio_mayor_delivery' => $detalle->producto_id === $nuevo->id ? 21 : $detalle->precio_mayor_delivery,
    ])->all();
    $servicio->guardarBorrador($borrador, [
        'nombre_version' => 'Completa', 'limite_unidades' => 10,
        'fecha_inicio' => null, 'fecha_fin' => null, 'motivo' => 'Producto nuevo',
        'precios' => $lineas,
    ], $usuario->id);
    $publicada = $servicio->publicar($borrador, $usuario->id);

    expect($publicada->estado)->toBe(ConfiguracionPrecio::ACTIVA)
        ->and($publicada->activo)->toBeTrue()
        ->and($activa->refresh()->estado)->toBe(ConfiguracionPrecio::HISTORICA)
        ->and($servicio->resolverPrecio($nuevo->id, 10, 'delivery'))->toBe(22.0)
        ->and($servicio->resolverPrecio($nuevo->id, 11, 'delivery'))->toBe(21.0);

    $this->getJson('/api/catalogo')
        ->assertOk()
        ->assertJsonPath('meta.tarifa_version_id', $publicada->id)
        ->assertJsonPath('meta.mayorista_desde', 11)
        ->assertJsonFragment(['nombreProducto' => 'Producto B']);
});

it('crea el borrador nuevo desde la ultima tarifa historica cuando la vigente vencio', function (): void {
    $this->travelTo(now()->startOfDay());
    $usuario = User::factory()->create(['estado' => true]);
    $producto = productoTarifable('Producto post-vencimiento');
    $historica = ConfiguracionPrecio::create([
        'nombre_version' => 'Tarifa anterior vencida', 'limite_unidades' => 10,
        'activo' => false, 'estado' => ConfiguracionPrecio::HISTORICA,
        'fecha_fin' => today()->subDay(),
    ]);
    detalleTarifa($historica, $producto, 12);

    $borrador = app(PrecioService::class)->crearBorrador(['nombre_version' => 'Nueva tarifa post-vencimiento'], $usuario->id);

    expect($borrador->estado)->toBe(ConfiguracionPrecio::BORRADOR)
        ->and($borrador->detalles)->toHaveCount(1)
        ->and((float) $borrador->detalles->first()->precio_delivery)->toBe(14.0);
});

it('programa una tarifa futura sin interrumpir la vigente', function (): void {
    $this->travelTo(now()->startOfDay());
    $usuario = User::factory()->create(['estado' => true]);
    $producto = productoTarifable('Producto programado');
    $activa = ConfiguracionPrecio::create([
        'nombre_version' => 'Hoy', 'limite_unidades' => 5, 'activo' => true,
        'estado' => ConfiguracionPrecio::ACTIVA, 'fecha_fin' => today()->addDays(10),
    ]);
    detalleTarifa($activa, $producto, 10);
    $servicio = app(PrecioService::class);
    $borrador = $servicio->crearBorrador([
        'nombre_version' => 'Mañana', 'fecha_inicio' => today()->addDay()->toDateString(),
    ], $usuario->id);
    $programada = $servicio->publicar($borrador, $usuario->id);

    expect($programada->estado)->toBe(ConfiguracionPrecio::PROGRAMADA)
        ->and($activa->refresh()->activo)->toBeTrue();

    $this->travel(1)->days();
    expect($servicio->configuracionVigente()?->id)->toBe($programada->id)
        ->and($activa->refresh()->estado)->toBe(ConfiguracionPrecio::HISTORICA);
});

it('presenta una interfaz de borrador y activación segura por POST', function (): void {
    Permission::findOrCreate('modulo administrativo', 'web');
    $usuario = User::factory()->create(['estado' => true]);
    $usuario->givePermissionTo('modulo administrativo');
    $producto = productoTarifable('Producto UI');
    $activa = ConfiguracionPrecio::create([
        'nombre_version' => 'Tarifa visible', 'limite_unidades' => 10,
        'activo' => true, 'estado' => ConfiguracionPrecio::ACTIVA,
    ]);
    detalleTarifa($activa, $producto, 10);

    $this->actingAs($usuario)->get(route('precios.index'))
        ->assertOk()
        ->assertSee('Tarifas de productos')
        ->assertSee('Nueva versión')
        ->assertSee('Crear versión de precios')
        ->assertSee('Ver precios')
        ->assertSee('x-show="modalDetalle"', false)
        ->assertSee('id="historial-tarifas"', false)
        ->assertDontSee('Productos configurados')
        ->assertDontSee('Borrador actual')
        ->assertDontSee('historialVisible', false);

    $this->actingAs($usuario)->post(route('precios.borradores.store'), [
        'nombre_version' => 'Borrador desde modal',
    ])->assertRedirect(route('precios.index'))->assertSessionHas('abrir_borrador', true);

    $this->get(route('precios.index'))
        ->assertOk()
        ->assertSee('Abrir editor de precios')
        ->assertSee('x-show="modalBorrador"', false)
        ->assertSee('Configurar matriz de precios')
        ->assertSee('Revisar cambios')
        ->assertSee('Descartar');

    expect(collect(app('router')->getRoutes())->first(fn ($route) => $route->getName() === 'precios.activar')->methods())
        ->toContain('POST')->not->toContain('GET');
});

it('guarda los valores visibles y programa la tarifa en una sola confirmación', function (): void {
    $this->travelTo(now()->startOfDay());
    Permission::findOrCreate('modulo administrativo', 'web');
    $usuario = User::factory()->create(['estado' => true]);
    $usuario->givePermissionTo('modulo administrativo');
    $producto = productoTarifable('Producto con fecha');
    $activa = ConfiguracionPrecio::create([
        'nombre_version' => 'Vigente', 'limite_unidades' => 10,
        'activo' => true, 'estado' => ConfiguracionPrecio::ACTIVA,
    ]);
    detalleTarifa($activa, $producto, 10);
    $borrador = app(PrecioService::class)->crearBorrador(['nombre_version' => 'Programada'], $usuario->id);

    $this->actingAs($usuario)->put(route('precios.borradores.update', $borrador), [
        'accion' => 'publicar',
        'nombre_version' => 'Programada y guardada',
        'limite_unidades' => 15,
        'fecha_inicio' => today()->addDays(3)->toDateString(),
        'fecha_fin' => today()->addMonth()->toDateString(),
        'motivo' => 'Prueba de guardado conjunto',
        'precios' => [[
            'producto_id' => $producto->id,
            'precio_planta' => 15,
            'precio_delivery' => 17,
            'precio_mayor_planta' => 14,
            'precio_mayor_delivery' => 16,
        ]],
    ])->assertRedirect(route('precios.index'));

    expect($borrador->refresh()->estado)->toBe(ConfiguracionPrecio::PROGRAMADA)
        ->and($borrador->nombre_version)->toBe('Programada y guardada')
        ->and($borrador->limite_unidades)->toBe(15)
        ->and($borrador->fecha_inicio?->toDateString())->toBe(today()->addDays(3)->toDateString())
        ->and($borrador->fecha_fin?->toDateString())->toBe(today()->addMonth()->toDateString())
        ->and((float) $borrador->detalles()->first()->precio_delivery)->toBe(17.0)
        ->and($activa->refresh()->estado)->toBe(ConfiguracionPrecio::ACTIVA);
});

it('mantiene un solo borrador operativo y permite descartarlo sin afectar la vigente', function (): void {
    $usuario = User::factory()->create(['estado' => true]);
    $producto = productoTarifable('Producto único borrador');
    $activa = ConfiguracionPrecio::create([
        'nombre_version' => 'Vigente protegida', 'limite_unidades' => 10,
        'activo' => true, 'estado' => ConfiguracionPrecio::ACTIVA,
    ]);
    detalleTarifa($activa, $producto, 10);
    $servicio = app(PrecioService::class);
    $primero = $servicio->crearBorrador(['nombre_version' => 'Primero'], $usuario->id);

    expect(fn () => $servicio->crearBorrador(['nombre_version' => 'Segundo'], $usuario->id))
        ->toThrow(ValidationException::class);

    $servicio->descartarBorrador($primero, $usuario->id);
    $segundo = $servicio->crearBorrador(['nombre_version' => 'Segundo'], $usuario->id);

    expect($primero->refresh()->estado)->toBe(ConfiguracionPrecio::DESCARTADA)
        ->and($segundo->estado)->toBe(ConfiguracionPrecio::BORRADOR)
        ->and($activa->refresh()->estado)->toBe(ConfiguracionPrecio::ACTIVA)
        ->and($activa->activo)->toBeTrue();
});

it('rechaza vigencias programadas que se superponen', function (): void {
    $this->travelTo(now()->startOfDay());
    $usuario = User::factory()->create(['estado' => true]);
    $producto = productoTarifable('Producto programaciones');
    $activa = ConfiguracionPrecio::create([
        'nombre_version' => 'Base activa', 'limite_unidades' => 10,
        'activo' => true, 'estado' => ConfiguracionPrecio::ACTIVA,
    ]);
    detalleTarifa($activa, $producto, 10);
    $servicio = app(PrecioService::class);
    $primera = $servicio->crearBorrador([
        'nombre_version' => 'Programada uno',
        'fecha_inicio' => today()->addDays(3)->toDateString(),
        'fecha_fin' => today()->addDays(10)->toDateString(),
    ], $usuario->id);
    $servicio->publicar($primera, $usuario->id);
    $segunda = $servicio->crearBorrador([
        'nombre_version' => 'Programada dos',
        'fecha_inicio' => today()->addDays(5)->toDateString(),
        'fecha_fin' => today()->addDays(12)->toDateString(),
    ], $usuario->id);

    expect(fn () => $servicio->publicar($segunda, $usuario->id))
        ->toThrow(ValidationException::class);
    expect($primera->refresh()->estado)->toBe(ConfiguracionPrecio::PROGRAMADA)
        ->and($segunda->refresh()->estado)->toBe(ConfiguracionPrecio::BORRADOR);
});

it('rechaza la resolución de precios cuando la tarifa vigente ya no existe', function (): void {
    $this->travelTo(now()->startOfDay());
    $producto = productoTarifable('Producto sin tarifa vigente');

    expect(fn () => app(PrecioService::class)->resolverPrecio($producto->id, 1, 'delivery'))
        ->toThrow(TarifaVencidaException::class);

    expect(fn () => app(PrecioService::class)->resolverPrecioConDesglose($producto->id, 1, 'delivery'))
        ->toThrow(TarifaVencidaException::class);
});

it('rechaza la resolución cuando el producto no tiene una tarifa comercial completa', function (): void {
    $this->travelTo(now()->startOfDay());
    $usuario = User::factory()->create(['estado' => true]);
    $activa = ConfiguracionPrecio::create([
        'nombre_version' => 'Tarifa incompleta', 'limite_unidades' => 10,
        'activo' => true, 'estado' => ConfiguracionPrecio::ACTIVA,
    ]);
    $producto = productoTarifable('Producto incompleto');
    expect($activa->detalles)->toHaveCount(0);

    expect(fn () => app(PrecioService::class)->resolverPrecio($producto->id, 1, 'planta'))
        ->toThrow(PrecioNoConfiguradoException::class);

    expect(fn () => app(PrecioService::class)->resolverPrecioConDesglose($producto->id, 1, 'planta'))
        ->toThrow(PrecioNoConfiguradoException::class);
});

it('retorna el desglose comercial con descuento por volumen al superar el límite', function (): void {
    $this->travelTo(now()->startOfDay());
    $usuario = User::factory()->create(['estado' => true]);
    $producto = productoTarifable('Producto con desglose');
    $activa = ConfiguracionPrecio::create([
        'nombre_version' => 'Tarifa desglose', 'limite_unidades' => 10,
        'activo' => true, 'estado' => ConfiguracionPrecio::ACTIVA,
    ]);
    detalleTarifa($activa, $producto, 10);
    $servicio = app(PrecioService::class);

    $regular = $servicio->resolverPrecioConDesglose($producto->id, 10, 'delivery');
    expect($regular)->toBeArray()
        ->and($regular['mayorista'])->toBeFalse()
        ->and($regular['precio_unitario'])->toBe(12.0)
        ->and($regular['descuento_volumen'])->toBe(0.0);

    $mayorista = $servicio->resolverPrecioConDesglose($producto->id, 11, 'delivery');
    expect($mayorista['mayorista'])->toBeTrue()
        ->and($mayorista['precio_unitario'])->toBe(11.0)
        ->and($mayorista['descuento_volumen'])->toBe(1.0);

    expect($servicio->resolverPrecio($producto->id, 10, 'delivery'))->toBe(12.0);
});

it('protege el historial tarifario aunque se intente eliminar el producto', function (): void {
    $producto = productoTarifable('Producto con historial');
    $version = ConfiguracionPrecio::create([
        'nombre_version' => 'Histórica protegida', 'limite_unidades' => 10,
        'activo' => false, 'estado' => ConfiguracionPrecio::HISTORICA,
    ]);
    detalleTarifa($version, $producto, 10);

    expect(fn () => $producto->delete())->toThrow(QueryException::class);
    expect(TarifaProducto::query()->where('producto_nombre', 'Producto con historial')->exists())->toBeTrue();
});
