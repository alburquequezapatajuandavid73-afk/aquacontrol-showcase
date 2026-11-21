<?php

use App\Models\User;
use App\Support\SystemPermissionCatalog;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Los roles son un catálogo compartido entre empresas: solo la plataforma los administra. */
function administradorDeRoles(): User
{
    $permission = Permission::findOrCreate('modulo roles', 'web');
    $user = User::factory()->create();
    $user->givePermissionTo($permission);
    $user->assignRole(Role::findOrCreate(User::ROL_PLATAFORMA, 'web'));

    return $user;
}

it('impide que un administrador de empresa modifique el catálogo compartido de roles', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('modulo roles', 'web'));

    $this->actingAs($user)->get(route('roles.index'))->assertForbidden();
    $this->actingAs($user)->post(route('roles.store'), ['name' => 'Rol paralelo'])->assertForbidden();
});

it('mantiene un catálogo único con los nombres visibles del sidebar actual', function (): void {
    $names = SystemPermissionCatalog::names();

    expect($names)->toHaveCount(count(array_unique($names)))
        ->and(SystemPermissionCatalog::selectableNames())->not->toContain('modulo asistencia', 'modulo fichaje', 'modulo reportes', 'modulo mantenimiento', 'modulo kardex')
        ->and(SystemPermissionCatalog::label('modulo dashboard'))->toBe('Resumen')
        ->and(SystemPermissionCatalog::label('modulo ventas'))->toBe('Ventas y caja · Punto de venta · Cobranzas')
        ->and(SystemPermissionCatalog::label('modulo compras'))->toBe('Abastecimiento · Proveedores · Insumos y suministros')
        ->and(SystemPermissionCatalog::label('modulo inventario'))->toBe('Productos terminados · Control y Kardex')
        ->and(SystemPermissionCatalog::label('modulo administrativo'))->toBe('Tarifas')
        ->and(SystemPermissionCatalog::label('modulo delivery'))->toBe('Reparto');
});

it('sincroniza el seeder con el catálogo central sin borrar permisos existentes', function (): void {
    Permission::findOrCreate('permiso externo conservado', 'web');
    $this->seed(PermissionSeeder::class);

    foreach (SystemPermissionCatalog::selectableNames() as $permission) {
        $this->assertDatabaseHas('permissions', [
            'name' => $permission,
            'guard_name' => 'web',
        ]);
    }
    $this->assertDatabaseHas('permissions', ['name' => 'permiso externo conservado']);
    $this->assertDatabaseMissing('permissions', ['name' => 'modulo asistencia']);
});

it('no concede funciones incompletas en una instalación nueva', function (): void {
    $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);

    $superAdmin = Role::findByName('SuperAdmin', 'web');
    $repartidor = Role::findByName('Repartidor', 'web');

    expect($superAdmin->permissions->pluck('name')->all())
        ->not->toContain('modulo asistencia', 'modulo fichaje', 'modulo reportes', 'modulo mantenimiento', 'modulo kardex')
        ->and($repartidor->permissions->pluck('name')->all())
        ->toHaveCount(2)
        ->toContain('modulo dashboard', 'modulo delivery');
});

it('muestra permisos agrupados con nombres actuales y no con etiquetas antiguas', function (): void {
    $user = administradorDeRoles();
    $role = Role::create(['name' => 'Supervisor de prueba', 'guard_name' => 'web']);
    $role->givePermissionTo(Permission::findOrCreate('modulo ventas', 'web'));

    $this->actingAs($user)->get(route('roles.create'))
        ->assertOk()
        ->assertSee('Resumen')
        ->assertSee('Ventas y caja · Punto de venta · Cobranzas')
        ->assertSee('Productos terminados · Control y Kardex')
        ->assertSee('Roles y permisos')
        ->assertDontSee('Funciones reservadas')
        ->assertDontSee('Asistencias')
        ->assertDontSee('Mi fichaje')
        ->assertDontSee('Perfil Empresarial');

    $this->actingAs($user)->get(route('roles.index'))
        ->assertOk()
        ->assertSee('Ventas y caja · Punto de venta · Cobranzas')
        ->assertDontSee('modulo ventas');

    $this->actingAs($user)->get(route('roles.show', $role))
        ->assertOk()
        ->assertSee('Ventas y caja · Punto de venta · Cobranzas')
        ->assertSee('Habilita las tres opciones comerciales mostradas en el menú.');
});

it('oculta funciones incompletas y conserva asignaciones históricas al editar', function (): void {
    $user = administradorDeRoles();
    $role = Role::create(['name' => 'Rol con compatibilidad', 'guard_name' => 'web']);
    foreach (['modulo dashboard', 'modulo asistencia'] as $permission) {
        $role->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }

    $this->actingAs($user)->get(route('roles.edit', $role))
        ->assertOk()
        ->assertSee('Resumen')
        ->assertDontSee('Asistencias')
        ->assertDontSee('modulo asistencia');

    $this->actingAs($user)->put(route('roles.update', $role), [
        'name' => 'Rol con compatibilidad',
        'permisos' => ['modulo dashboard'],
    ])->assertRedirect(route('roles.index'));

    expect($role->fresh()->hasAllPermissions(['modulo dashboard', 'modulo asistencia']))->toBeTrue();
});

it('rechaza permisos inventados y sincroniza solamente identificadores autorizados', function (): void {
    $user = administradorDeRoles();

    $this->actingAs($user)->post(route('roles.store'), [
        'name' => 'Rol Manipulado',
        'permisos' => ['permiso inventado'],
    ])->assertSessionHasErrors('permisos.0');
    $this->assertDatabaseMissing('roles', ['name' => 'Rol Manipulado']);
    $this->assertDatabaseMissing('permissions', ['name' => 'permiso inventado']);

    foreach (['modulo dashboard', 'modulo delivery'] as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    $this->actingAs($user)->post(route('roles.store'), [
        'name' => 'Coordinador de reparto',
        'permisos' => ['modulo dashboard', 'modulo delivery'],
    ])->assertRedirect(route('roles.index'));

    $role = Role::findByName('Coordinador de reparto', 'web');
    expect($role->hasAllPermissions(['modulo dashboard', 'modulo delivery']))->toBeTrue()
        ->and($role->permissions)->toHaveCount(2);
});

it('mantiene las rutas operativas críticas protegidas por el permiso de su módulo', function (): void {
    $rutas = [
        'ventas.index' => 'permission:modulo ventas',
        'ventas.store' => 'permission:modulo ventas',
        'cobranzas.index' => 'permission:modulo ventas',
        'pedidos.index' => 'permission:modulo delivery',
        'reparto.configuracion' => 'permission:modulo delivery',
        'empresa.sedes.index' => 'permission:modulo empresa|modulo delivery',
        'usuarios.index' => 'permission:modulo usuarios',
        'roles.index' => 'permission:modulo roles',
    ];

    foreach ($rutas as $nombre => $permiso) {
        $ruta = app('router')->getRoutes()->getByName($nombre);

        expect($ruta)->not->toBeNull()
            ->and($ruta->gatherMiddleware())->toContain('auth', 'check.estado', $permiso);
    }
});
