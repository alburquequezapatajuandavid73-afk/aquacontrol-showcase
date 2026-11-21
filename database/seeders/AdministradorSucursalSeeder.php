<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Sede;
use App\Services\AprovisionamientoEmpresaService;
use App\Support\EmpresaActual;
use Database\Seeders\Concerns\CreaUsuariosDeEmpresa;
use Illuminate\Database\Seeder;

/**
 * Administrador de la sucursal principal: opera solo su sede, sin crear otras
 * sucursales ni administrar roles.
 */
final class AdministradorSucursalSeeder extends Seeder
{
    use CreaUsuariosDeEmpresa;

    public const EMAIL = 'admin.sucursal@aquacontrol.local';

    public function run(): void
    {
        $empresaId = SedeSeeder::EMPRESA_DEMO;

        app(EmpresaActual::class)->ejecutarComo($empresaId, function () use ($empresaId): void {
            $sede = Sede::query()->principal()->firstOrFail();

            $administrador = $this->usuarioDeEmpresa([
                'usuario' => 'Administrador Sucursal',
                'email' => self::EMAIL,
                'dni' => '70000011',
                'password' => (string) env('SEED_ADMIN_SUCURSAL_PASSWORD', 'Sucursal2026!'),
                'estado' => true,
            ], $empresaId, $sede->getKey());

            $this->asignarRolDeSistema($administrador, AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_SUCURSAL);
        });
    }
}
