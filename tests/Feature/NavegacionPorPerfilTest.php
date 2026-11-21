<?php

declare(strict_types=1);

use App\Models\Sede;
use App\Models\User;
use App\Services\AprovisionamientoEmpresaService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('muestra el territorio al administrador de sucursal y lo limita a su sede', function (): void {
    $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);

    $propia = Sede::create([
        'codigo' => 'NAV-PROPIA',
        'nombre' => 'Sucursal Propia Navegación',
        'activo' => true,
        'es_principal' => true,
    ]);
    $ajena = Sede::create([
        'codigo' => 'NAV-AJENA',
        'nombre' => 'Sucursal Ajena Navegación',
        'activo' => true,
    ]);

    $rol = Role::findOrCreate(AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_SUCURSAL, 'web');
    $rol->update(['estado' => true]);

    $administrador = User::factory()->create([
        'dni' => '77770001',
        'usuario' => 'Administrador Navegación',
        'sede_id' => $propia->id,
        'estado' => true,
    ]);
    $administrador->assignRole($rol);

    $this->actingAs($administrador)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Sucursales y zonas')
        ->assertDontSee(route('empresa.edit'), false)
        ->assertDontSee(route('apariencia.edit'), false);

    $this->actingAs($administrador)->get(route('empresa.sedes.index'))
        ->assertOk()
        ->assertSee($propia->nombre)
        ->assertDontSee($ajena->nombre)
        ->assertDontSee(route('empresa.edit'), false)
        ->assertDontSee(route('empresa.medios-cobro.edit'), false);

    $this->actingAs($administrador)->get(route('empresa.sedes.zonas', $propia))->assertOk();
    $this->actingAs($administrador)->get(route('empresa.sedes.zonas', $ajena))->assertForbidden();
});

it('oculta y bloquea la administración del territorio al repartidor operativo', function (): void {
    $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);

    $sede = Sede::create([
        'codigo' => 'NAV-REPARTO',
        'nombre' => 'Sucursal Reparto Navegación',
        'activo' => true,
        'es_principal' => true,
    ]);

    $rol = Role::findOrCreate(User::ROL_REPARTIDOR, 'web');
    $rol->update(['estado' => true]);

    $repartidor = User::factory()->create([
        'dni' => '77770002',
        'usuario' => 'Repartidor Navegación',
        'sede_id' => $sede->id,
        'estado' => true,
    ]);
    $repartidor->assignRole($rol);

    $this->actingAs($repartidor)->get(route('pedidos.index'))
        ->assertOk()
        ->assertDontSee('Sucursales y zonas');

    $this->actingAs($repartidor)->get(route('empresa.sedes.index'))->assertForbidden();
    $this->actingAs($repartidor)->get(route('empresa.sedes.zonas', $sede))->assertForbidden();
    $this->actingAs($repartidor)->patch(route('empresa.sedes.estado', $sede))->assertForbidden();
});
