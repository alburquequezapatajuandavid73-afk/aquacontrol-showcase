<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Sede;
use App\Support\EmpresaActual;
use Database\Seeders\Concerns\CreaUsuariosDeEmpresa;
use Illuminate\Database\Seeder;

/**
 * Personal operativo de la sucursal principal de la empresa de demostración.
 *
 * Cubre los perfiles que atienden la planta: jefatura, almacén, caja y reparto.
 */
final class OperadoresPlantaSeeder extends Seeder
{
    use CreaUsuariosDeEmpresa;

    public const EMAIL_REPARTIDOR = 'reparto@aquacontrol.local';

    public function run(): void
    {
        $empresaId = SedeSeeder::EMPRESA_DEMO;
        $password = (string) env('SEED_PLANTA_PASSWORD', 'Planta2026!');

        $operadores = [
            ['usuario' => 'Jefe de Planta', 'email' => 'jefe.planta@aquacontrol.local', 'dni' => '70000001', 'rol' => 'Jefe de Planta'],
            ['usuario' => 'Almacenero PTAP', 'email' => 'almacen@aquacontrol.local', 'dni' => '70000002', 'rol' => 'Almacenero'],
            ['usuario' => 'Cajero PTAP', 'email' => 'caja@aquacontrol.local', 'dni' => '70000003', 'rol' => 'Cajero/Vendedor'],
            ['usuario' => 'Repartidor PTAP', 'email' => self::EMAIL_REPARTIDOR, 'dni' => '70000004', 'rol' => 'Repartidor'],
        ];

        app(EmpresaActual::class)->ejecutarComo($empresaId, function () use ($empresaId, $operadores, $password): void {
            $sede = Sede::query()->principal()->firstOrFail();

            foreach ($operadores as $datos) {
                $rol = $datos['rol'];
                unset($datos['rol']);

                $usuario = $this->usuarioDeEmpresa(
                    [...$datos, 'password' => $password, 'estado' => true],
                    $empresaId,
                    $sede->getKey(),
                );

                $this->asignarRolDeSistema($usuario, $rol);
            }
        });
    }
}
