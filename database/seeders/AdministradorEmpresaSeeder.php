<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Sede;
use App\Services\AprovisionamientoEmpresaService;
use App\Support\EmpresaActual;
use Database\Seeders\Concerns\CreaUsuariosDeEmpresa;
use Illuminate\Database\Seeder;

/**
 * Administrador de la empresa de demostración: ve todos los módulos de su
 * empresa, pero no el panel de plataforma ni la gestión de roles.
 */
final class AdministradorEmpresaSeeder extends Seeder
{
    use CreaUsuariosDeEmpresa;

    public const EMAIL = 'admin.empresa@aquacontrol.local';

    public function run(): void
    {
        $empresaId = SedeSeeder::EMPRESA_DEMO;

        app(EmpresaActual::class)->ejecutarComo($empresaId, function () use ($empresaId): void {
            $sede = Sede::query()->principal()->firstOrFail();

            $administrador = $this->usuarioDeEmpresa([
                'usuario' => 'Administrador Empresa',
                'email' => self::EMAIL,
                'dni' => '70000010',
                'password' => (string) env('SEED_ADMIN_EMPRESA_PASSWORD', 'Empresa2026!'),
                'estado' => true,
            ], $empresaId, $sede->getKey());

            $this->asignarRolDeSistema($administrador, AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_EMPRESA);
        });
    }
}
