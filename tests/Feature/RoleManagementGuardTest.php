<?php

declare(strict_types=1);

use App\Models\Actividad;
use App\Models\User;
use App\Services\AprovisionamientoEmpresaService;
use App\Services\SedeOperativaService;
use App\Support\SystemRoles;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/** Actor con el doble candado del módulo: permiso de roles + rol de plataforma. */
function actorDeRoles(): User
{
    $user = User::factory()->create(['estado' => true]);
    $user->givePermissionTo(Permission::findOrCreate('modulo roles', 'web'));
    $user->assignRole(Role::findOrCreate(User::ROL_PLATAFORMA, 'web'));

    return $user;
}

function rolDePrueba(string $name, array $permissions = []): Role
{
    $role = Role::findOrCreate($name, 'web');
    $role->update(['estado' => true]);
    $permisos = collect($permissions)
        ->map(fn (string $permiso) => Permission::findOrCreate($permiso, 'web'))
        ->all();
    $role->syncPermissions($permisos);

    return $role;
}

it('mantiene el catálogo de roles del sistema sincronizado con las constantes del dominio', function (): void {
    expect(SystemRoles::names())
        ->toContain(
            User::ROL_PLATAFORMA,
            AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_EMPRESA,
            AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_SUCURSAL,
            User::ROL_REPARTIDOR,
        )
        ->and(SystemRoles::isSystem('Coordinador de reparto'))->toBeFalse();
});

it('protege el rol raíz y bloquea nombre y estado de los demás roles del sistema', function (): void {
    $actor = actorDeRoles();

    foreach (SystemRoles::names() as $name) {
        $permisosIniciales = match ($name) {
            SystemRoles::ADMINISTRADOR_SUCURSAL => ['modulo dashboard', SedeOperativaService::PERMISO_ALCANCE_SUCURSAL],
            SystemRoles::REPARTIDOR => ['modulo dashboard', 'modulo delivery'],
            default => ['modulo dashboard'],
        };
        $role = rolDePrueba($name, $permisosIniciales);

        // El rol raíz no se puede editar ni deshabilitar.
        if ($name === SystemRoles::PLATAFORMA) {
            $this->actingAs($actor)->get(route('roles.edit', $role))->assertForbidden();
            $this->actingAs($actor)->put(route('roles.update', $role), [
                'name' => $name,
                'permisos' => $permisosIniciales,
            ])->assertForbidden();
        } else {
            // Los demás roles del sistema permiten ajustar permisos, pero no el nombre.
            $this->actingAs($actor)->get(route('roles.edit', $role))->assertOk();

            $this->actingAs($actor)->put(route('roles.update', $role), [
                'name' => "{$name} renombrado",
                'permisos' => $permisosIniciales,
            ])->assertSessionHasErrors('name');

            $this->actingAs($actor)->put(route('roles.update', $role), [
                'name' => $name,
                'permisos' => $permisosIniciales,
            ])->assertRedirect(route('roles.index'));
        }

        // Ningún rol del sistema se puede deshabilitar.
        $this->actingAs($actor)->delete(route('roles.destroy', $role))->assertForbidden();

        $this->assertDatabaseHas('roles', [
            'id' => $role->id,
            'name' => $name,
            'estado' => 1,
        ]);
    }
});

it('permite cambiar el nombre visible de un rol del sistema sin tocar la clave interna', function (): void {
    $actor = actorDeRoles();
    $role = rolDePrueba(SystemRoles::JEFE_PLANTA, ['modulo dashboard']);

    $this->actingAs($actor)->put(route('roles.update', $role), [
        'name' => $role->name,
        'nombre_visible' => 'Supervisor de Planta',
        'permisos' => ['modulo dashboard'],
    ])->assertRedirect(route('roles.index'));

    expect($role->fresh()->name)->toBe(SystemRoles::JEFE_PLANTA)
        ->and($role->fresh()->nombre_visible)->toBe('Supervisor de Planta');

    $this->actingAs($actor)->get(route('roles.index'))
        ->assertOk()
        ->assertSee('Supervisor de Planta')
        ->assertSee(SystemRoles::JEFE_PLANTA);

    $actividad = Actividad::query()->where('tipo', 'Rol')->latest('id')->firstOrFail();

    expect($actividad->datos_anteriores['nombre_visible'])->toBeNull()
        ->and($actividad->datos_nuevos['nombre_visible'])->toBe('Supervisor de Planta')
        ->and($actividad->datos_nuevos)->not->toHaveKey('nombre');
});

it('conserva los permisos que el superadmin ajusta en un rol del sistema al volver a sembrar', function (): void {
    $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);
    $actor = actorDeRoles();
    $jefe = Role::findByName(SystemRoles::JEFE_PLANTA, 'web');
    $permisos = $jefe->permissions->pluck('name')->reject(fn (string $permiso): bool => $permiso === 'modulo compras')->values()->all();

    $this->actingAs($actor)->put(route('roles.update', $jefe), [
        'name' => $jefe->name,
        'permisos' => $permisos,
    ])->assertRedirect(route('roles.index'));

    $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);

    expect($jefe->fresh()->hasPermissionTo('modulo compras'))->toBeFalse()
        ->and($jefe->fresh()->hasPermissionTo('modulo inventario'))->toBeTrue();
});

it('impide romper las reglas de alcance de los administradores', function (): void {
    $actor = actorDeRoles();

    $sucursal = rolDePrueba(SystemRoles::ADMINISTRADOR_SUCURSAL, [
        'modulo dashboard',
        SedeOperativaService::PERMISO_ALCANCE_SUCURSAL,
    ]);
    $empresa = rolDePrueba(SystemRoles::ADMINISTRADOR_EMPRESA, ['modulo dashboard']);

    $this->actingAs($actor)->put(route('roles.update', $sucursal), [
        'name' => $sucursal->name,
        'permisos' => ['modulo dashboard'],
    ])->assertSessionHasErrors('permisos');

    $this->actingAs($actor)->put(route('roles.update', $empresa), [
        'name' => $empresa->name,
        'permisos' => ['modulo dashboard', SedeOperativaService::PERMISO_ALCANCE_SUCURSAL],
    ])->assertSessionHasErrors('permisos');

    expect($sucursal->fresh()->hasPermissionTo(SedeOperativaService::PERMISO_ALCANCE_SUCURSAL))->toBeTrue()
        ->and($empresa->fresh()->hasPermissionTo(SedeOperativaService::PERMISO_ALCANCE_SUCURSAL))->toBeFalse();
});

it('impide crear roles con nombres reservados del sistema', function (): void {
    $actor = actorDeRoles();
    rolDePrueba(User::ROL_REPARTIDOR);

    $this->actingAs($actor)->post(route('roles.store'), [
        'name' => User::ROL_REPARTIDOR,
        'permisos' => ['modulo dashboard'],
    ])->assertSessionHasErrors('name');

    expect(Role::query()->where('name', User::ROL_REPARTIDOR)->count())->toBe(1);
});

it('rechaza el permiso de roles en un rol personalizado', function (): void {
    $actor = actorDeRoles();

    $this->actingAs($actor)->post(route('roles.store'), [
        'name' => 'Auditor externo',
        'permisos' => ['modulo dashboard', 'modulo roles'],
    ])->assertSessionHasErrors('permisos');

    $this->assertDatabaseMissing('roles', ['name' => 'Auditor externo']);
});

it('audita la edición de un rol con valores anteriores y nuevos', function (): void {
    $actor = actorDeRoles();
    $role = rolDePrueba('Supervisor temporal', ['modulo dashboard', 'modulo delivery']);

    $this->actingAs($actor)->put(route('roles.update', $role), [
        'name' => 'Supervisor de reparto',
        'permisos' => ['modulo dashboard', 'modulo ventas'],
    ])->assertRedirect(route('roles.index'));

    $actividad = Actividad::query()->where('tipo', 'Rol')->latest('id')->firstOrFail();

    expect((int) $actividad->sujeto_id)->toBe((int) $role->id)
        ->and($actividad->sujeto_type)->toBe(Role::class)
        ->and($actividad->datos_anteriores['nombre'])->toBe('Supervisor temporal')
        ->and($actividad->datos_anteriores['permisos'])->toContain('modulo delivery')
        ->and($actividad->datos_nuevos['nombre'])->toBe('Supervisor de reparto')
        ->and($actividad->datos_nuevos['permisos'])->toContain('modulo ventas')
        ->and($actividad->datos_nuevos['permisos'])->not->toContain('modulo delivery');
});

it('bloquea deshabilitar un rol con usuarios activos y audita cuando queda libre', function (): void {
    $actor = actorDeRoles();
    $role = rolDePrueba('Rol con personal');
    $usuario = User::factory()->create(['estado' => true]);
    $usuario->assignRole($role);

    $this->actingAs($actor)->delete(route('roles.destroy', $role))
        ->assertRedirect(route('roles.index'))
        ->assertSessionHas('error');

    expect((int) $role->fresh()->estado)->toBe(1);

    $usuario->removeRole($role);

    $this->actingAs($actor)->delete(route('roles.destroy', $role))
        ->assertRedirect(route('roles.index'))
        ->assertSessionHas('success');

    expect((int) $role->fresh()->estado)->toBe(0);

    $actividad = Actividad::query()->where('tipo', 'Rol')->latest('id')->firstOrFail();

    expect($actividad->titulo)->toBe('Rol deshabilitado')
        ->and($actividad->datos_anteriores['estado'])->toBe(1)
        ->and($actividad->datos_nuevos['estado'])->toBe(0);
});

it('muestra usuarios del rol y oculta la edición de los roles del sistema', function (): void {
    $actor = actorDeRoles();
    $sistema = rolDePrueba(SystemRoles::PLATAFORMA, ['modulo roles']);
    $personalizado = rolDePrueba('Supervisor mostrador', ['modulo dashboard']);
    $usuario = User::factory()->create([
        'estado' => true,
        'usuario' => 'Operador Visible Rol',
        'dni' => '79990011',
    ]);
    $usuario->assignRole($personalizado);

    $this->actingAs($actor)->get(route('roles.index'))
        ->assertOk()
        ->assertSee('El SuperAdmin administra los permisos')
        ->assertDontSee(route('roles.edit', $sistema), false)
        ->assertSee(route('roles.edit', $personalizado), false);

    $this->actingAs($actor)->get(route('roles.show', $personalizado))
        ->assertOk()
        ->assertSee('Usuarios activos con este rol')
        ->assertSee('Operador Visible Rol')
        ->assertSee('79990011');

    $this->actingAs($actor)->get(route('roles.show', $sistema))
        ->assertOk()
        ->assertSee('Rol del sistema')
        ->assertDontSee(route('roles.edit', $sistema), false);
});
