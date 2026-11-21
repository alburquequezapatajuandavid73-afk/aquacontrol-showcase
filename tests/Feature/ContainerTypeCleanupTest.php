<?php

declare(strict_types=1);

use App\Models\TipoEnvase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/** La instalación limpia la presentación 13 L sembrada por defecto. */
function tipoEnvase13L(): TipoEnvase
{
    return TipoEnvase::query()->create([
        'codigo' => 'BIDON_13L',
        'nombre' => 'Bidón retornable 13 L',
        'capacidad_litros' => 13,
        'material' => 'Policarbonato / PET',
        'retornable' => true,
        'activo' => true,
    ]);
}

it('retira la presentación de 13 L y conserva el bidón estándar de 20 L', function (): void {
    $tipo13 = tipoEnvase13L();
    $tipo20 = TipoEnvase::query()->where('codigo', 'BIDON_20L')->firstOrFail();

    $migracion = require database_path('migrations/2026_11_18_090000_retirar_presentacion_envase_13l.php');
    $migracion->up();

    expect(TipoEnvase::query()->whereKey($tipo13->id)->exists())->toBeFalse()
        ->and(TipoEnvase::query()->whereKey($tipo20->id)->exists())->toBeTrue();
});

it('conserva la presentación de 13 L cuando ya tiene inventario asociado', function (): void {
    $tipo13 = tipoEnvase13L();

    DB::table('inventarios')->insert([
        'nombre_insumo' => 'Envase 13 L en uso',
        'slug' => 'envase_13l_en_uso',
        'unidad_medida' => 'UND',
        'es_reutilizable' => true,
        'stock_actual' => 0,
        'tipo_envase_id' => $tipo13->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $migracion = require database_path('migrations/2026_11_18_090000_retirar_presentacion_envase_13l.php');
    $migracion->up();

    expect(TipoEnvase::query()->whereKey($tipo13->id)->exists())->toBeTrue();
});
