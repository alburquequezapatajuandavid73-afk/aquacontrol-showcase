<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Support\SystemRoles;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        // El catálogo de SystemRoles es la única fuente de verdad: aquí nacen
        // todos los roles que el sistema consume por nombre, incluido el
        // Administrador de empresa que usan los equipos de soporte y el cliente.
        foreach (SystemRoles::names() as $nombre) {
            Role::firstOrCreate([
                'name' => $nombre,
                'guard_name' => 'web',
            ]);
        }
    }
}
