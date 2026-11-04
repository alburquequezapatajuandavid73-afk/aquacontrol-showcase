<?php

namespace Database\Seeders;

use App\Support\SystemPermissionCatalog;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        // Los módulos reservados/incompletos permanecen documentados en el
        // catálogo, pero no se habilitan en instalaciones nuevas.
        foreach (SystemPermissionCatalog::selectableNames() as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
    }
}
