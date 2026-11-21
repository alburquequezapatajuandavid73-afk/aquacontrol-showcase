<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use App\Support\SystemRoles;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

/**
 * Segunda cuenta de plataforma para no depender de un único SuperAdmin.
 *
 * Ambas cuentas son personal de plataforma: no pertenecen a ninguna empresa ni
 * sede. Crear nuevas cuentas desde la interfaz exigirá re-autenticación y
 * quedará auditado.
 */
final class SuperAdminSecundarioSeeder extends Seeder
{
    public const EMAIL = 'superadmin2@aquacontrol.local';

    public function run(): void
    {
        $usuario = User::entreEmpresas()
            ->where(fn ($query) => $query->where('email', self::EMAIL)->orWhere('usuario', 'SuperAdmin Secundario'))
            ->first() ?? new User();

        $usuario->fill([
            'usuario' => 'SuperAdmin Secundario',
            'email' => self::EMAIL,
            'dni' => '87654321',
            'estado' => true,
        ]);

        if (! $usuario->exists) {
            $usuario->password = Hash::make((string) env('SEED_SUPERADMIN_PASSWORD', 'SuperAdmin2026!'));
        }

        $usuario->forceFill(['empresa_id' => null, 'sede_id' => null])->saveQuietly();

        $rol = Role::findOrCreate(SystemRoles::PLATAFORMA, 'web');
        if (! $usuario->hasRole($rol)) {
            $usuario->assignRole($rol);
        }
    }
}
