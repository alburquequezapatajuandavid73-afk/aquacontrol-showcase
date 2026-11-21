<?php

use App\Models\Sede;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('mantiene reparto limpio y abre sedes y zonas desde una vista dedicada', function (): void {
    $sede = Sede::create([
        'codigo' => 'SEDE-VISUAL',
        'nombre' => 'Sede Visual Activa',
        'direccion' => 'Av. Principal 100',
        'distrito' => 'San Jacinto',
        'activo' => true,
        'es_principal' => true,
    ]);
    $rol = Role::findOrCreate('Coordinador de reparto', 'web');
    Role::findOrCreate('Repartidor', 'web');
    $rol->update(['estado' => true]);
    $rol->givePermissionTo(Permission::findOrCreate('modulo delivery', 'web'));
    $usuario = User::factory()->create([
        'dni' => '71000012',
        'usuario' => 'Coordinador visual',
        'sede_id' => $sede->id,
        'estado' => true,
    ]);
    $usuario->assignRole($rol);

    $this->actingAs($usuario)->get(route('pedidos.index'))
        ->assertOk()
        ->assertSee('Sede operativa:')
        ->assertSee('Sede Visual Activa')
        ->assertSee(route('empresa.sedes.index'), false)
        ->assertSee('Sucursales y zonas')
        ->assertDontSee('Configuración logística');

    $this->actingAs($usuario)->get(route('empresa.sedes.index'))
        ->assertOk()
        ->assertSee('Sucursales y zonas de cobertura')
        ->assertDontSee('Datos de la empresa')
        ->assertDontSee(route('empresa.edit'), false)
        ->assertDontSee('Configuración logística')
        ->assertDontSee('Cobertura de repartidores');
});

it('ofrece al superadmin únicamente sedes activas en el selector global', function (): void {
    $principal = Sede::create(['codigo' => 'SEDE-GLOBAL-A', 'nombre' => 'Principal Global', 'activo' => true, 'es_principal' => true]);
    Sede::create(['codigo' => 'SEDE-GLOBAL-B', 'nombre' => 'Alterna Activa', 'activo' => true]);
    Sede::create(['codigo' => 'SEDE-GLOBAL-X', 'nombre' => 'Alterna Inactiva', 'activo' => false]);
    $rol = Role::findOrCreate('SuperAdmin', 'web');
    $rol->update(['estado' => true]);
    $admin = User::factory()->create([
        'dni' => '71000013',
        'usuario' => 'Administrador global',
        'sede_id' => $principal->id,
        'estado' => true,
    ]);
    $admin->assignRole($rol);

    $this->actingAs($admin)->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('Principal Global')
        ->assertSee('Alterna Activa')
        ->assertDontSee('Alterna Inactiva')
        ->assertSee('Cambiar contexto operativo');
});
