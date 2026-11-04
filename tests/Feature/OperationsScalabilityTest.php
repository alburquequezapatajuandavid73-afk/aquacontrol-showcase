<?php

use App\Models\CategoriaInsumo;
use App\Models\Inventario;
use App\Models\TipoEnvase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('permite crear cualquier presentación de envase y vincularla a un artículo operativo', function (): void {
    $usuario = User::factory()->create();

    $this->withoutMiddleware()->actingAs($usuario)->post(route('inventarios.tiposEnvase.store'), [
        'nombre' => 'Botellón retornable 15.5 L',
        'capacidad_litros' => 15.5,
        'material' => 'PET',
        'retornable' => 1,
    ])->assertRedirect();

    $tipo = TipoEnvase::query()->where('nombre', 'Botellón retornable 15.5 L')->firstOrFail();
    $categoria = CategoriaInsumo::query()->where('codigo', 'ENVASE')->firstOrFail();

    $this->withoutMiddleware()->actingAs($usuario)->post(route('inventarios.storeInsumo'), [
        'nombre_insumo' => 'Envase nuevo 15.5 L',
        'categoria_insumo_id' => $categoria->id,
        'naturaleza' => 'ENVASE_NUEVO',
        'tipo_envase_id' => $tipo->id,
        'unidad_medida' => 'UND',
        'stock_minimo_alerta' => 8,
        'stock_actual' => 0,
        'es_reutilizable' => 0,
        'controla_stock' => 1,
        'permite_receta' => 1,
        'requiere_lote' => 1,
        'requiere_vencimiento' => 0,
        'ubicacion' => 'Almacén A',
    ])->assertRedirect();

    $this->assertDatabaseHas('inventarios', [
        'nombre_insumo' => 'Envase nuevo 15.5 L',
        'tipo_envase_id' => $tipo->id,
        'naturaleza' => 'ENVASE_NUEVO',
        'stock_actual' => 0,
    ]);
});

it('no crea materias primas mediante DatabaseSeeder', function (): void {
    $this->seed();

    expect(Inventario::query()->count())->toBe(0);
});

it('consultar el almacén vacío no crea fondos técnicos ni alertas de stock', function (): void {
    $usuario = User::factory()->create();

    $this->withoutMiddleware()->actingAs($usuario)
        ->get(route('produccion.materiaprima'))
        ->assertOk()
        ->assertDontSee('Stock crítico:');

    expect(Inventario::query()->count())->toBe(0);
});
