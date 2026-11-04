<?php

namespace Database\Seeders;

use App\Services\AprovisionamientoEmpresaService;
use App\Support\SystemPermissionCatalog;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $todos = Permission::query()
            ->whereIn('name', SystemPermissionCatalog::selectableNames())
            ->pluck('name')
            ->all();
        Role::findOrCreate('SuperAdmin')->syncPermissions($todos);
        Role::findOrCreate('Jefe de Planta')->syncPermissions([
            'modulo dashboard', 'modulo produccion', 'modulo inventario', 'modulo compras',
            'ajustar inventario',
        ]);
        Role::findOrCreate('Almacenero')->syncPermissions([
            'modulo dashboard', 'modulo inventario', 'modulo compras', 'ajustar inventario',
        ]);
        Role::findOrCreate('Cajero/Vendedor')->syncPermissions([
            'modulo dashboard', 'modulo clientes', 'modulo ventas', 'registrar cobranzas',
        ]);
        Role::findOrCreate('Repartidor')->syncPermissions(['modulo dashboard', 'modulo delivery']);
        AprovisionamientoEmpresaService::rolAdministradorEmpresa();
    }
}
