<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Sede;
use App\Models\User;
use App\Models\ZonaReparto;
use App\Support\EmpresaActual;
use Illuminate\Database\Seeder;

/**
 * Zona de cobertura inicial de la sucursal principal, asignada al repartidor
 * sembrado como su zona PRINCIPAL (solo puede tener una).
 */
final class ZonaRepartoSeeder extends Seeder
{
    public const CODIGO = 'ZONA-PTAP-01';

    public function run(): void
    {
        $empresaId = SedeSeeder::EMPRESA_DEMO;

        app(EmpresaActual::class)->ejecutarComo($empresaId, function (): void {
            $sede = Sede::query()->principal()->firstOrFail();

            $zona = ZonaReparto::updateOrCreate(
                ['codigo' => self::CODIGO],
                [
                    'sede_id' => $sede->getKey(),
                    'nombre' => 'Zona Central PTAP',
                    'distrito' => 'Ate',
                    'sector' => 'Centro',
                    'prioridad_operativa' => 'NORMAL',
                    'latitud' => -12.0266,
                    'longitud' => -76.9286,
                    'radio_cobertura_km' => 8,
                    'activo' => true,
                ],
            );

            $repartidor = User::query()->where('email', OperadoresPlantaSeeder::EMAIL_REPARTIDOR)->first();
            if (! $repartidor) {
                return;
            }

            $repartidor->zonasReparto()->syncWithoutDetaching([
                $zona->getKey() => ['prioridad' => 'PRINCIPAL'],
            ]);
        });
    }
}
