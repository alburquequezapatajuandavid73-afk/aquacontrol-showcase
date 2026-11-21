<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Sede;
use App\Support\EmpresaActual;
use Illuminate\Database\Seeder;

/**
 * Sucursal principal de la empresa de demostración.
 *
 * Es la sede a la que quedan adscritos el administrador de empresa, el de
 * sucursal y todo el personal operativo. Solo puede haber una principal activa
 * por empresa, por eso se desmarcan las demás.
 */
final class SedeSeeder extends Seeder
{
    public const EMPRESA_DEMO = 1;

    public const CODIGO = 'PTAP-01';

    public function run(): void
    {
        app(EmpresaActual::class)->ejecutarComo(self::EMPRESA_DEMO, function (): void {
            Sede::query()
                ->where('codigo', '!=', self::CODIGO)
                ->update(['es_principal' => false]);

            Sede::updateOrCreate(
                ['codigo' => self::CODIGO],
                [
                    'nombre' => 'Planta Principal PTAP',
                    'direccion' => 'Av. Industrial 123',
                    'distrito' => 'Ate',
                    'latitud' => -12.0266,
                    'longitud' => -76.9286,
                    'activo' => true,
                    'es_principal' => true,
                ],
            );
        });
    }
}
