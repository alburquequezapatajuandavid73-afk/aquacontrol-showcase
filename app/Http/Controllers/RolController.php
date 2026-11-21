<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Actividad;
use App\Services\SedeOperativaService;
use App\Support\SystemPermissionCatalog;
use App\Support\SystemRoles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Catálogo compartido de roles de la plataforma.
 *
 * Solo el SuperAdmin entra aquí. Los roles del sistema (SuperAdmin, los dos
 * administradores y los perfiles operativos) son de solo lectura: se crean y
 * sincronizan desde los seeders y el aprovisionamiento de empresas. El módulo
 * administra únicamente roles personalizados y deja auditoría de cada cambio.
 */
class RolController extends Controller
{
    public function index()
    {
        // El conteo de usuarios solo suma cuentas activas para dimensionar el impacto real.
        $roles = Role::query()
            ->with('permissions')
            ->withCount(['users' => function ($query) {
                $query->where('estado', 1);
            }])
            ->oldest()
            ->get();
        $permissionCatalog = SystemPermissionCatalog::class;
        $systemRoles = SystemRoles::all();

        return view('roles.index', compact('roles', 'permissionCatalog', 'systemRoles'));
    }

    public function create()
    {
        $permissionGroups = SystemPermissionCatalog::selectableGroups();
        $systemRoles = SystemRoles::all();

        return view('roles.create', compact('permissionGroups', 'systemRoles'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules());
        $permisos = $data['permisos'] ?? [];
        $advertencias = $this->validarCombinaciones($permisos);

        $role = DB::transaction(function () use ($data, $permisos): Role {
            $role = Role::create([
                'name' => $data['name'],
                'nombre_visible' => $this->nombreVisible($data['nombre_visible'] ?? null),
                'guard_name' => 'web',
            ]);

            $this->sincronizarPermisos($role, $permisos);

            return $role;
        });
        $role->refresh()->load('permissions');

        Actividad::registrar(
            'Rol',
            'Rol creado',
            "Se creó el rol '{$role->name}' con ".count($permisos).' permiso(s).',
            sujetoType: Role::class,
            sujetoId: $role->getKey(),
            nuevos: $this->estadoDelRol($role),
        );

        return redirect()->route('roles.index')
            ->with('success', 'Rol creado correctamente con sus permisos.')
            ->with('warning', $this->mensajeAdvertencias($advertencias));
    }

    public function show(Role $role)
    {
        $role->load('permissions')->loadCount('users');
        $usuarios = $role->users()
            ->with(['sede:id,nombre', 'empresa:id,razon_social'])
            ->where('estado', true)
            ->orderBy('usuario')
            ->get();
        $permissionCatalog = SystemPermissionCatalog::class;
        $systemRole = SystemRoles::find($role->name);

        return view('roles.show', compact('role', 'permissionCatalog', 'systemRole', 'usuarios'));
    }

    public function edit(Role $role)
    {
        $this->asegurarRolActualizable($role);

        $role->load('permissions');
        $permissionGroups = SystemPermissionCatalog::selectableGroups();
        $esSistema = SystemRoles::isSystem($role->name);

        return view('roles.edit', compact('role', 'permissionGroups', 'esSistema'));
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $this->asegurarRolActualizable($role);

        $data = $request->validate($this->rules($role));
        $permisosVisibles = $data['permisos'] ?? [];
        $esSistema = SystemRoles::isSystem($role->name);

        if ($esSistema && $data['name'] !== $role->name) {
            throw ValidationException::withMessages([
                'name' => 'El nombre de un rol del sistema no se puede cambiar. Si necesitas otro nombre, crea un rol personalizado.',
            ]);
        }

        if ($esSistema) {
            $this->validarInvariantes($role->name, $permisosVisibles);
        }

        $advertencias = $this->validarCombinaciones($permisosVisibles);

        $anteriores = $this->estadoDelRol($role);

        DB::transaction(function () use ($role, $data, $permisosVisibles, $esSistema): void {
            $cambios = ['nombre_visible' => $this->nombreVisible($data['nombre_visible'] ?? null)];

            if (! $esSistema) {
                $cambios['name'] = $data['name'];
            }

            $role->update($cambios);

            // Los permisos históricos ocultos se conservan: la interfaz solo
            // administra el catálogo vigente y no debe borrar compatibilidad.
            $permisosConservados = $role->permissions
                ->pluck('name')
                ->diff(SystemPermissionCatalog::selectableNames())
                ->all();

            $this->sincronizarPermisos($role, [...$permisosVisibles, ...$permisosConservados]);
        });

        $role->refresh()->load('permissions');
        $nuevos = $this->estadoDelRol($role);
        [$cambiosAnteriores, $cambiosNuevos] = $this->diferencias($anteriores, $nuevos);

        if ($cambiosAnteriores !== []) {
            Actividad::registrar(
                'Rol',
                'Rol y permisos actualizados',
                "Se actualizó el rol '{$role->name}'.",
                sujetoType: Role::class,
                sujetoId: $role->getKey(),
                anteriores: $cambiosAnteriores,
                nuevos: $cambiosNuevos,
            );
        }

        return redirect()->route('roles.index')
            ->with('success', $cambiosAnteriores === []
                ? 'El rol no tenía cambios pendientes.'
                : 'Rol actualizado correctamente.')
            ->with('warning', $this->mensajeAdvertencias($advertencias));
    }

    /**
     * Alterna el estado operativo del rol.
     *
     * Deshabilitar solo impide asignarlo a nuevas cuentas: las sesiones que ya
     * lo tienen conservan sus permisos. Por eso se bloquea mientras existan
     * usuarios activos; primero deben reasignarse.
     */
    public function destroy(Role $role): RedirectResponse
    {
        $this->asegurarRolNoSistema($role);

        $usuariosActivos = $role->users()->where('estado', true)->count();
        if ($usuariosActivos > 0) {
            return redirect()->route('roles.index')->with(
                'error',
                "No se puede cambiar el estado de «{$role->name}»: tiene {$usuariosActivos} usuario(s) activo(s). Reasígnalos a otro rol primero."
            );
        }

        $anteriores = $this->estadoDelRol($role);
        $role->estado = $role->estado ? 0 : 1;
        $role->save();
        $nuevos = $this->estadoDelRol($role);

        Actividad::registrar(
            'Rol',
            $role->estado ? 'Rol habilitado' : 'Rol deshabilitado',
            "Se ".($role->estado ? 'habilitó' : 'deshabilitó')." el rol '{$role->name}'.",
            sujetoType: Role::class,
            sujetoId: $role->getKey(),
            anteriores: $anteriores,
            nuevos: $nuevos,
        );

        return redirect()->route('roles.index')->with(
            'success',
            $role->estado ? 'Rol habilitado correctamente.' : 'Rol deshabilitado del sistema.'
        );
    }

    /** @return array<string, mixed> */
    private function rules(?Role $role = null): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::notIn(array_values(array_diff(SystemRoles::names(), [$role?->name]))),
                Rule::unique('roles', 'name')
                    ->where('guard_name', 'web')
                    ->ignore($role?->id),
            ],
            'nombre_visible' => ['nullable', 'string', 'max:255'],
            'permisos' => ['nullable', 'array'],
            'permisos.*' => ['string', 'distinct', Rule::in(SystemPermissionCatalog::selectableNames())],
        ];
    }

    /**
     * El rol raíz no se toca desde la interfaz: quitarte permisos a ti mismo
     * podría dejar el módulo sin administración. Los demás roles del sistema
     * permiten ajustar permisos, pero nunca nombre ni estado.
     */
    private function asegurarRolActualizable(Role $role): void
    {
        abort_if(
            $role->name === SystemRoles::PLATAFORMA,
            403,
            'El rol SuperAdmin es la raíz del sistema y solo se administra desde el código.'
        );
    }

    private function asegurarRolNoSistema(Role $role): void
    {
        abort_if(
            SystemRoles::isSystem($role->name),
            403,
            'Los roles del sistema no se pueden deshabilitar desde este módulo.'
        );
    }

    /**
     * Reglas que no deben romperse al ajustar permisos de un rol del sistema.
     *
     * @param  list<string>  $permisos
     */
    private function validarInvariantes(string $roleName, array $permisos): void
    {
        if ($roleName === SystemRoles::ADMINISTRADOR_SUCURSAL
            && ! in_array(SedeOperativaService::PERMISO_ALCANCE_SUCURSAL, $permisos, true)) {
            throw ValidationException::withMessages([
                'permisos' => 'El Administrador de sucursal debe conservar «Operar solo en su sucursal»; sin ese permiso vería datos de toda la empresa.',
            ]);
        }

        if ($roleName === SystemRoles::ADMINISTRADOR_EMPRESA
            && in_array(SedeOperativaService::PERMISO_ALCANCE_SUCURSAL, $permisos, true)) {
            throw ValidationException::withMessages([
                'permisos' => 'El Administrador de empresa debe conservar la visión consolidada; no puede recibir «Operar solo en su sucursal».',
            ]);
        }

        if ($roleName === SystemRoles::REPARTIDOR
            && ! in_array('modulo delivery', $permisos, true)) {
            throw ValidationException::withMessages([
                'permisos' => 'El Repartidor debe conservar el módulo «Reparto» para operar desde la app móvil.',
            ]);
        }
    }

    /** @param list<string> $permisos */
    private function sincronizarPermisos(Role $role, array $permisos): void
    {
        $permisos = array_values(array_unique($permisos));

        foreach ($permisos as $permiso) {
            Permission::findOrCreate($permiso, 'web');
        }

        $role->syncPermissions($permisos);
    }

    /**
     * @param  list<string>  $permisos
     * @return list<string>
     */
    private function validarCombinaciones(array $permisos): array
    {
        if (in_array('modulo roles', $permisos, true)) {
            throw ValidationException::withMessages([
                'permisos' => 'El permiso «Roles y permisos» solo lo puede tener el rol SuperAdmin; en un rol personalizado no otorga acceso al panel.',
            ]);
        }

        $advertencias = [];

        if (in_array('alcance sucursal', $permisos, true)) {
            $operativos = array_intersect($permisos, ['modulo ventas', 'modulo clientes', 'modulo delivery', 'modulo usuarios']);

            if ($operativos === []) {
                $advertencias[] = 'El alcance por sucursal sin módulos operativos deja al usuario sin datos visibles.';
            }

            if (in_array('modulo empresa', $permisos, true)) {
                $advertencias[] = 'El alcance por sucursal junto con «Empresa» limita la configuración institucional a una sola sede; revisa si es lo que necesitas.';
            }

            $advertencias[] = 'El alcance por sucursal solo funciona si cada usuario tiene una sede asignada y activa.';
        }

        return array_values(array_unique($advertencias));
    }

    /**
     * @param  list<string>  $advertencias
     */
    private function mensajeAdvertencias(array $advertencias): ?string
    {
        return $advertencias === [] ? null : implode(' ', $advertencias);
    }

    private function nombreVisible(?string $nombre): ?string
    {
        $nombre = trim((string) $nombre);

        return $nombre === '' ? null : $nombre;
    }

    /** @return array{nombre: string, nombre_visible: string|null, estado: int, permisos: list<string>} */
    private function estadoDelRol(Role $role): array
    {
        $permisos = $role->permissions->pluck('name')->sort()->values()->all();

        return [
            'nombre' => $role->name,
            'nombre_visible' => $role->nombre_visible,
            'estado' => (int) $role->estado,
            'permisos' => $permisos,
        ];
    }

    /**
     * @param  array{nombre: string, estado: int, permisos: list<string>}  $anteriores
     * @param  array{nombre: string, estado: int, permisos: list<string>}  $nuevos
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function diferencias(array $anteriores, array $nuevos): array
    {
        $cambiosAnteriores = [];
        $cambiosNuevos = [];

        foreach ($anteriores as $campo => $valor) {
            if ($valor !== $nuevos[$campo]) {
                $cambiosAnteriores[$campo] = $valor;
                $cambiosNuevos[$campo] = $nuevos[$campo];
            }
        }

        return [$cambiosAnteriores, $cambiosNuevos];
    }
}
