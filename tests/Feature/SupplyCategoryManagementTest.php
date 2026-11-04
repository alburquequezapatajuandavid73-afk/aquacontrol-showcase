<?php

declare(strict_types=1);

use App\Models\CategoriaInsumo;
use App\Models\Inventario;
use App\Models\TipoEnvase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('incluye agua y tratamiento como categoría estructural para el agua cruda', function (): void {
    $usuario = User::factory()->create(['estado' => true]);

    $this->withoutMiddleware()->actingAs($usuario)
        ->get(route('produccion.materiaprima'))
        ->assertOk()
        ->assertSee('Agua y tratamiento')
        ->assertSee('Categorías')
        ->assertSee('Puede recuperarse y reutilizarse en producción');

    $categoria = CategoriaInsumo::where('codigo', 'AGUA_TRATAMIENTO')->firstOrFail();
    expect($categoria->permite_receta)->toBeTrue()
        ->and($categoria->activo)->toBeTrue();
});

it('permite crear categorías personalizadas con código interno estable', function (): void {
    $usuario = User::factory()->create(['estado' => true]);

    $this->withoutMiddleware()->actingAs($usuario)
        ->post(route('inventarios.categoriasInsumo.store'), [
            'nombre' => 'Reactivos de laboratorio',
            'descripcion' => 'Material para análisis de calidad.',
            'permite_receta' => false,
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('categorias_insumo', [
        'codigo' => 'REACTIVOS_DE_LABORATORIO',
        'nombre' => 'Reactivos de laboratorio',
        'permite_receta' => false,
        'activo' => true,
    ]);
});

it('protege categorías estructurales y evita recetas desde clasificaciones internas', function (): void {
    $usuario = User::factory()->create(['estado' => true]);
    $categoriaLimpieza = CategoriaInsumo::where('codigo', 'LIMPIEZA')->firstOrFail();

    $this->withoutMiddleware()->actingAs($usuario)
        ->patch(route('inventarios.categoriasInsumo.estado', $categoriaLimpieza))
        ->assertRedirect();

    expect($categoriaLimpieza->refresh()->activo)->toBeTrue();

    $this->withoutMiddleware()->actingAs($usuario)
        ->post(route('inventarios.storeInsumo'), [
            'nombre_insumo' => 'Detergente de prueba',
            'unidad_medida' => 'LTS',
            'stock_minimo_alerta' => 1,
            'stock_actual' => 0,
            'es_reutilizable' => true,
            'categoria_insumo_id' => $categoriaLimpieza->id,
            'naturaleza' => 'LIMPIEZA',
            'controla_stock' => true,
            'permite_receta' => true,
            'requiere_lote' => true,
            'requiere_vencimiento' => false,
            'ubicacion' => 'Almacén de limpieza',
        ])
        ->assertRedirect();

    $detergente = Inventario::where('nombre_insumo', 'Detergente de prueba')->firstOrFail();
    expect($detergente->permite_receta)->toBeFalse()
        ->and($detergente->es_reutilizable)->toBeFalse();
});

it('elimina el tipo de envase cuando un artículo cambia de naturaleza', function (): void {
    $usuario = User::factory()->create(['estado' => true]);
    $categoriaEnvase = CategoriaInsumo::where('codigo', 'ENVASE')->firstOrFail();
    $categoriaEmpaque = CategoriaInsumo::where('codigo', 'EMPAQUE')->firstOrFail();
    $tipoEnvase = TipoEnvase::create([
        'codigo' => 'BIDON_PRUEBA_18L',
        'nombre' => 'Bidón de prueba 18 L',
        'capacidad_litros' => 18,
        'retornable' => true,
        'activo' => true,
    ]);
    $articulo = Inventario::create([
        'categoria_insumo_id' => $categoriaEnvase->id,
        'tipo_envase_id' => $tipoEnvase->id,
        'nombre_insumo' => 'Artículo inicialmente envase',
        'slug' => 'articulo_inicialmente_envase',
        'naturaleza' => 'ENVASE_NUEVO',
        'unidad_medida' => 'UND',
        'stock_actual' => 0,
        'stock_minimo_alerta' => 1,
        'precio_unitario' => 0,
        'es_reutilizable' => true,
        'controla_stock' => true,
        'permite_receta' => true,
        'requiere_lote' => true,
        'requiere_vencimiento' => false,
        'activo' => true,
    ]);

    $this->withoutMiddleware()->actingAs($usuario)
        ->put(route('inventarios.updateInsumo', $articulo), [
            'nombre_insumo' => 'Precinto reclasificado',
            'categoria_insumo_id' => $categoriaEmpaque->id,
            'naturaleza' => 'EMPAQUE',
            'unidad_medida' => 'UND',
            'stock_minimo_alerta' => 1,
            'tipo_envase_id' => $tipoEnvase->id,
            'ubicacion' => 'Estante 02',
            'es_reutilizable' => true,
            'controla_stock' => true,
            'permite_receta' => true,
            'requiere_lote' => true,
            'requiere_vencimiento' => false,
        ])
        ->assertRedirect();

    $articulo->refresh();
    expect($articulo->naturaleza)->toBe('EMPAQUE')
        ->and($articulo->tipo_envase_id)->toBeNull()
        ->and($articulo->permite_receta)->toBeTrue()
        ->and($articulo->es_reutilizable)->toBeTrue();
});

it('permite editar tipos de envase sin alterar su identidad histórica', function (): void {
    $usuario = User::factory()->create(['estado' => true]);
    $tipoEnvase = TipoEnvase::create([
        'codigo' => 'BIDON_EDITABLE_15L',
        'nombre' => 'Bidón editable',
        'capacidad_litros' => 15,
        'material' => 'PET',
        'retornable' => true,
        'activo' => true,
    ]);

    $this->withoutMiddleware()->actingAs($usuario)
        ->put(route('inventarios.tiposEnvase.update', $tipoEnvase), [
            'nombre' => 'Bidón retornable 15 L',
            'capacidad_litros' => 15.5,
            'material' => 'Policarbonato',
            'retornable' => true,
        ])
        ->assertRedirect();

    $tipoEnvase->refresh();
    expect($tipoEnvase->codigo)->toBe('BIDON_EDITABLE_15L')
        ->and((float) $tipoEnvase->capacidad_litros)->toBe(15.5)
        ->and($tipoEnvase->material)->toBe('Policarbonato');

    $categoriaEnvase = CategoriaInsumo::where('codigo', 'ENVASE')->firstOrFail();
    Inventario::create([
        'categoria_insumo_id' => $categoriaEnvase->id,
        'tipo_envase_id' => $tipoEnvase->id,
        'nombre_insumo' => 'Envase vinculado de prueba',
        'slug' => 'envase_vinculado_de_prueba',
        'naturaleza' => 'ENVASE_NUEVO',
        'unidad_medida' => 'UND',
        'stock_actual' => 0,
        'stock_minimo_alerta' => 1,
        'precio_unitario' => 0,
        'es_reutilizable' => true,
        'controla_stock' => true,
        'permite_receta' => true,
        'requiere_lote' => true,
        'requiere_vencimiento' => false,
        'activo' => true,
    ]);

    $this->withoutMiddleware()->actingAs($usuario)
        ->put(route('inventarios.tiposEnvase.update', $tipoEnvase), [
            'nombre' => 'Nombre corregido del bidón',
            'capacidad_litros' => 20,
            'material' => 'Policarbonato',
            'retornable' => true,
        ])
        ->assertRedirect();

    expect((float) $tipoEnvase->refresh()->capacidad_litros)->toBe(15.5)
        ->and($tipoEnvase->codigo)->toBe('BIDON_EDITABLE_15L')
        ->and($tipoEnvase->nombre)->toBe('Bidón retornable 15 L');
});
