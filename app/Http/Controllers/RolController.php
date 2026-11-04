<?php

namespace App\Http\Controllers;

use App\Models\Actividad;
use App\Support\SystemPermissionCatalog;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolController extends Controller
{
    public function index()
    {
        // Cargamos los roles, pero filtramos el conteo de usuarios para que solo sume a los ACTIVOS
        $roles = Role::query()
            ->with('permissions')
            ->withCount(['users' => function ($query) {
                $query->where('estado', 1);
            }])
            ->oldest()
            ->get();
        $permissionCatalog = SystemPermissionCatalog::class;

        return view('roles.index', compact('roles', 'permissionCatalog'));
    }

    public function create()
    {
        $permissionGroups = SystemPermissionCatalog::selectableGroups();

        return view('roles.create', compact('permissionGroups'));
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());

        // 1. Crear el Rol
        $role = Role::create([
            'name' => $data['name'],
            'guard_name' => 'web',
        ]);

        // 2. Asignar los permisos seleccionados en los checkboxes si existen
        if (! empty($data['permisos'])) {
            foreach ($data['permisos'] as $permisoName) {
                Permission::firstOrCreate(['name' => $permisoName, 'guard_name' => 'web']);
            }
            $role->syncPermissions($data['permisos']);
        }
        // 🚀 3. REGISTRO DE ACTIVIDAD (Con conteo de permisos asignados)
        $cantidadPermisos = count($data['permisos'] ?? []);

        Actividad::registrar(
            'Rol',
            'Nuevo rol creado',
            "Se creó el rol '{$role->name}' con {$cantidadPermisos} permiso(s) asignado(s)"
        );

        return redirect()->route('roles.index')
            ->with('success', 'Rol creado correctamente con sus permisos.');
    }

    // NUEVO: Agregamos el método Show para la acción "Ver"
    public function show(Role $role)
    {
        // Cargamos los usuarios asignados para mostrarlos si es necesario
        $role->load('permissions')->loadCount('users');
        $permissionCatalog = SystemPermissionCatalog::class;

        return view('roles.show', compact('role', 'permissionCatalog'));
    }

    public function edit(Role $role)
    {
        $role->load('permissions');
        $permissionGroups = SystemPermissionCatalog::selectableGroups();

        return view('roles.edit', compact('role', 'permissionGroups'));
    }

    public function update(Request $request, Role $role)
    {
        $data = $request->validate($this->rules($role));

        // Actualizamos usando 'name' que es el estándar de Spatie
        $role->update([
            'name' => $data['name'],
        ]);

        // Sincronizar los nuevos permisos del formulario (agrega los nuevos, quita los desmarcados)
        $permisosVisibles = $data['permisos'] ?? [];
        $permisosConservados = $role->permissions
            ->pluck('name')
            ->diff(SystemPermissionCatalog::selectableNames())
            ->all();
        $permisosFinales = array_values(array_unique([...$permisosVisibles, ...$permisosConservados]));

        if ($permisosFinales !== []) {
            foreach ($permisosFinales as $permisoName) {
                Permission::firstOrCreate(['name' => $permisoName, 'guard_name' => 'web']);
            }
            $role->syncPermissions($permisosFinales);
        } else {
            // Si desmarcó todos, le quitamos todos los permisos al rol
            $role->syncPermissions([]);
        }

        Actividad::registrar(
            'Rol',
            'Rol y permisos actualizados',
            "Se actualizó el rol '{$role->name}' con ".count($permisosVisibles).' permiso(s) visible(s).'
        );

        return redirect()->route('roles.index')->with('success', 'Rol actualizado correctamente.');
    }

    public function destroy(Role $role)
    {
        // Alterna el estado entre 1 (activo) y 0 (inactivo) de forma automática
        $role->estado = $role->estado ? 0 : 1;
        $role->save();

        // Generamos un mensaje dinámico según el nuevo estado
        $mensaje = $role->estado ? 'Rol habilitado correctamente.' : 'Rol deshabilitado del sistema.';

        return redirect()->route('roles.index')->with('success', $mensaje);
    }

    /** @return array<string, mixed> */
    private function rules(?Role $role = null): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('roles', 'name')
                    ->where('guard_name', 'web')
                    ->ignore($role?->id),
            ],
            'permisos' => ['nullable', 'array'],
            'permisos.*' => ['string', 'distinct', Rule::in(SystemPermissionCatalog::selectableNames())],
        ];
    }
}
