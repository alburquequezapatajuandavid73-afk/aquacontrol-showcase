<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        // Búsqueda robusta: si la cuenta ya existe (por correo o usuario) se
        // reutiliza sin reiniciar su contraseña.
        $admin = User::entreEmpresas()
            ->where(fn ($query) => $query->where('email', 'Superadmin@admin.com')->orWhere('usuario', 'SuperAdministrador'))
            ->first() ?? new User();

        $admin->fill([
            'usuario' => 'SuperAdministrador',
            'email' => 'Superadmin@admin.com',
            'dni' => '12345678',
            'estado' => true,
        ]);

        if (! $admin->exists) {
            $admin->password = Hash::make((string) env('SEED_ADMIN_PASSWORD', '12345678'));
        }

        // El SuperAdmin es personal de plataforma: no pertenece a ninguna empresa ni sede.
        $admin->forceFill(['empresa_id' => null, 'sede_id' => null])->saveQuietly();

        $rolAdmin = Role::findOrCreate('SuperAdmin', 'web');

        if (! $admin->hasRole($rolAdmin)) {
            $admin->assignRole($rolAdmin);
        }
    }
}
