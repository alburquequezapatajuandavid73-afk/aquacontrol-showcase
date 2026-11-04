<?php

declare(strict_types=1);

use App\Models\Categoria;
use App\Models\Producto;
use App\Models\TipoEnvase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function productoCatalogo(Categoria $categoria, string $nombre, int $stock, int $minimo, bool $estado = true): Producto
{
    return Producto::create([
        'nombreProducto' => $nombre,
        'descripcion' => 'Presentación de prueba',
        'estado' => $estado,
        'unidad_medida' => 'Unidades',
        'stock' => $stock,
        'stock_minimo' => $minimo,
        'stock_maximo' => 100,
        'tipoProducto' => 'bidon_retornable',
        'modalidad_envase' => 'SIN_ENVASE',
        'cantidad_envases' => 0,
        'categoria_id' => $categoria->id,
    ]);
}

it('separa categorías del catálogo y permite administrar también las inactivas', function (): void {
    $usuario = User::factory()->create(['estado' => true]);
    $activa = Categoria::create(['nombre' => 'Bidones', 'estado' => true]);
    $inactiva = Categoria::create(['nombre' => 'Accesorios antiguos', 'estado' => false]);
    productoCatalogo($activa, 'Bidón 20 L', 10, 2);

    $this->withoutMiddleware()->actingAs($usuario)
        ->get(route('produccion.categorias.index'))
        ->assertOk()
        ->assertSee('Bidones')
        ->assertSee('Accesorios antiguos')
        ->assertSee('Buscar por nombre');

    $this->withoutMiddleware()->actingAs($usuario)
        ->patch(route('produccion.categorias.estado', $inactiva))
        ->assertRedirect();

    expect($inactiva->refresh()->estado)->toBeTrue();
});

it('filtra el catálogo por categoría y conserva el formulario guiado', function (): void {
    $usuario = User::factory()->create(['estado' => true]);
    $bidones = Categoria::create(['nombre' => 'Bidones', 'estado' => true]);
    $equipos = Categoria::create(['nombre' => 'Equipos', 'estado' => true]);
    productoCatalogo($bidones, 'Bidón familiar', 12, 3);
    productoCatalogo($equipos, 'Dispensador eléctrico', 4, 1);

    $this->withoutMiddleware()->actingAs($usuario)
        ->get(route('produccion.recetas.index', ['categoria' => $bidones->id]))
        ->assertOk()
        ->assertSee('Bidón familiar')
        ->assertDontSee('Dispensador eléctrico')
        ->assertSee('Paso')
        ->assertSee('Seleccionar imagen');
});

it('prioriza productos terminados críticos y permite filtrarlos', function (): void {
    $usuario = User::factory()->create(['estado' => true]);
    $categoria = Categoria::create(['nombre' => 'Agua', 'estado' => true]);
    productoCatalogo($categoria, 'Producto disponible', 80, 10);
    productoCatalogo($categoria, 'Producto crítico', 2, 5);

    $respuesta = $this->withoutMiddleware()->actingAs($usuario)
        ->get(route('inventarios.index', ['nivel' => 'critico']))
        ->assertOk()
        ->assertSee('Producto crítico')
        ->assertDontSee('Producto disponible')
        ->assertSee('Requiere producción');

    expect(strpos($respuesta->getContent(), 'Producto crítico'))->toBeGreaterThan(0);
});

it('guarda la cantidad de envases como un entero en la base de datos', function (): void {
    expect(Schema::getColumnType('productos', 'cantidad_envases'))->toBe('integer');
});

it('normaliza cantidades enteras heredadas al editar un producto', function (string $cantidadHeredada): void {
    $usuario = User::factory()->create(['estado' => true]);
    Permission::findOrCreate('modulo produccion', 'web');
    $usuario->givePermissionTo('modulo produccion');
    $categoria = Categoria::create(['nombre' => 'Bidones retornables', 'estado' => true]);
    $tipoEnvase = TipoEnvase::create([
        'codigo' => 'BIDON_TEST_20L',
        'nombre' => 'Bidón de prueba 20 L',
        'capacidad_litros' => 20,
        'retornable' => true,
        'activo' => true,
    ]);
    $producto = Producto::create([
        'nombreProducto' => 'Bidón de intercambio',
        'descripcion' => 'Producto editable',
        'estado' => true,
        'unidad_medida' => 'Unidades',
        'stock' => 10,
        'stock_minimo' => 2,
        'stock_maximo' => 100,
        'tipoProducto' => 'bidon_retornable',
        'modalidad_envase' => 'RECARGA_CAMBIO',
        'tipo_envase_id' => $tipoEnvase->id,
        'cantidad_envases' => 1,
        'categoria_id' => $categoria->id,
    ]);

    $this->actingAs($usuario)
        ->put(route('produccion.recetas.update', $producto), [
            'nombreProducto' => $producto->nombreProducto,
            'tipoProducto' => $producto->tipoProducto,
            'unidad_medida' => $producto->unidad_medida,
            'stock_minimo' => 2,
            'stock_maximo' => 100,
            'categoria_id' => $categoria->id,
            'modalidad_envase' => 'RECARGA_CAMBIO',
            'tipo_envase_id' => $tipoEnvase->id,
            'cantidad_envases' => $cantidadHeredada,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('produccion.recetas.index'));

    expect($producto->refresh()->cantidad_envases)->toBe(1);
    $this->assertDatabaseHas('productos', [
        'id' => $producto->id,
        'cantidad_envases' => 1,
    ]);
})->with(['decimal con punto' => '1.000', 'decimal localizado con coma' => '1,000']);

it('rechaza fracciones reales de envases sin redondearlas', function (string $cantidadFraccionaria): void {
    $usuario = User::factory()->create(['estado' => true]);
    Permission::findOrCreate('modulo produccion', 'web');
    $usuario->givePermissionTo('modulo produccion');
    $categoria = Categoria::create(['nombre' => 'Envases completos', 'estado' => true]);
    $tipoEnvase = TipoEnvase::create([
        'codigo' => 'ENVASE_ENTERO_TEST',
        'nombre' => 'Envase entero de prueba',
        'retornable' => true,
        'activo' => true,
    ]);
    $producto = Producto::create([
        'nombreProducto' => 'Producto sin fracciones',
        'estado' => true,
        'unidad_medida' => 'Unidades',
        'stock' => 0,
        'stock_minimo' => 0,
        'stock_maximo' => 10,
        'tipoProducto' => 'bidon_retornable',
        'modalidad_envase' => 'ENVASE_NUEVO',
        'tipo_envase_id' => $tipoEnvase->id,
        'cantidad_envases' => 1,
        'categoria_id' => $categoria->id,
    ]);

    $this->actingAs($usuario)
        ->from(route('produccion.recetas.edit', $producto))
        ->put(route('produccion.recetas.update', $producto), [
            'nombreProducto' => $producto->nombreProducto,
            'tipoProducto' => $producto->tipoProducto,
            'unidad_medida' => $producto->unidad_medida,
            'stock_minimo' => 0,
            'stock_maximo' => 10,
            'categoria_id' => $categoria->id,
            'modalidad_envase' => 'ENVASE_NUEVO',
            'tipo_envase_id' => $tipoEnvase->id,
            'cantidad_envases' => $cantidadFraccionaria,
        ])
        ->assertSessionHasErrors('cantidad_envases')
        ->assertRedirect(route('produccion.recetas.edit', $producto));

    expect($producto->refresh()->cantidad_envases)->toBe(1);
})->with(['fracción con punto' => '1.5', 'fracción con coma' => '1,5']);

it('muestra como entero la cantidad de envases en el formulario de edición', function (): void {
    $usuario = User::factory()->create(['estado' => true]);
    Permission::findOrCreate('modulo produccion', 'web');
    $usuario->givePermissionTo('modulo produccion');
    $categoria = Categoria::create(['nombre' => 'Presentaciones', 'estado' => true]);
    $producto = productoCatalogo($categoria, 'Producto visual', 1, 0);
    $producto->update(['cantidad_envases' => 1]);

    $this->actingAs($usuario)
        ->get(route('produccion.recetas.edit', $producto))
        ->assertOk()
        ->assertDontSee('value="1.000"', false)
        ->assertSee('name="cantidad_envases" value="1"', false);
});
