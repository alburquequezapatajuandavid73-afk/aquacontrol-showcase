<?php

declare(strict_types=1);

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
        $guard = 'web';

        $permisosDisponibles = Permission::query()
            ->where('guard_name', $guard)
            ->whereIn('name', SystemPermissionCatalog::selectableNames())
            ->pluck('name')
            ->all();

        Role::findOrCreate('SuperAdmin', $guard)->syncPermissions($permisosDisponibles);

        $this->sincronizarInicial('Jefe de Planta', [
            'modulo dashboard',
            'modulo produccion',
            'modulo inventario',
            'modulo compras',
            'ajustar inventario',
        ]);

        $this->sincronizarInicial('Almacenero', [
            'modulo dashboard',
            'modulo inventario',
            'modulo compras',
            'ajustar inventario',
        ]);

        $this->sincronizarInicial('Cajero/Vendedor', [
            'modulo dashboard',
            'modulo clientes',
            'modulo ventas',
            'registrar cobranzas',
        ]);

        $this->sincronizarInicial('Repartidor', [
            'modulo dashboard',
            'modulo delivery',
        ]);

        // Estos métodos deben crear/actualizar cada rol con syncPermissions,
        // incluyendo el permiso "alcance sucursal" para el Administrador de sucursal.
        AprovisionamientoEmpresaService::rolAdministradorSucursal();
        AprovisionamientoEmpresaService::rolAdministradorEmpresa();
    }

    /**
     * Siembra los permisos canónicos solo la primera vez que el rol existe.
     * Después, el SuperAdmin puede ajustarlos desde el módulo de roles sin que
     * una nueva ejecución del seeder los sobrescriba.
     *
     * @param  list<string>  $permisos
     */
    private function sincronizarInicial(string $nombre, array $permisos): void
    {
        $role = Role::findOrCreate($nombre, 'web');

        if ($role->permissions()->doesntExist()) {
            $role->syncPermissions($permisos);
        }
    }
}
