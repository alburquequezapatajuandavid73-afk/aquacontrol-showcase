<?php

declare(strict_types=1);

use App\Models\Empresa;
use App\Models\Sede;
use App\Models\User;
use App\Services\AprovisionamientoEmpresaService;
use App\Services\SedeOperativaService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function datosAdministradorSucursal(): array
{
    $sede = Sede::create([
        'codigo' => 'SEDE-ADMIN-SUCURSAL',
        'nombre' => 'Sede Administrador Sucursal',
        'activo' => true,
        'es_principal' => true,
    ]);

    $rol = AprovisionamientoEmpresaService::rolAdministradorSucursal();
    $rol->update(['estado' => true]);

    $administrador = User::factory()->create([
        'dni' => '75550000',
        'usuario' => 'Administrador Sucursal',
        'sede_id' => $sede->id,
        'estado' => true,
    ]);
    $administrador->assignRole($rol);

    return [$sede, $administrador];
}

function datosAdministradorEmpresa(string $codigo = 'SEDE-ADMIN-EMPRESA'): array
{
    $sede = Sede::create([
        'codigo' => $codigo,
        'nombre' => 'Sede Administrador Empresa',
        'activo' => true,
        'es_principal' => true,
    ]);

    $rol = AprovisionamientoEmpresaService::rolAdministradorEmpresa();
    $rol->update(['estado' => true]);

    $administrador = User::factory()->create([
        'dni' => '75551000',
        'usuario' => 'Administrador Empresa',
        'sede_id' => $sede->id,
        'estado' => true,
    ]);
    $administrador->assignRole($rol);

    return [$sede, $administrador];
}

it('sincroniza el rol administrador de sucursal con alcance y modulos operativos', function (): void {
    $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);

    $rol = Role::findByName(AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_SUCURSAL, 'web');

    expect($rol)->not->toBeNull()
        ->and($rol->hasPermissionTo(SedeOperativaService::PERMISO_ALCANCE_SUCURSAL))->toBeTrue()
        ->and($rol->hasPermissionTo('modulo dashboard'))->toBeTrue()
        ->and($rol->hasPermissionTo('modulo clientes'))->toBeTrue()
        ->and($rol->hasPermissionTo('modulo ventas'))->toBeTrue()
        ->and($rol->hasPermissionTo('modulo delivery'))->toBeTrue()
        ->and($rol->hasPermissionTo('modulo usuarios'))->toBeTrue()
        ->and($rol->hasPermissionTo('registrar cobranzas'))->toBeTrue()
        ->and($rol->hasPermissionTo('modulo roles'))->toBeFalse()
        ->and($rol->hasPermissionTo('modulo administrativo'))->toBeFalse();
});

it('no expone al administrador de sucursal los módulos de alcance empresa', function (): void {
    $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);

    $rol = Role::findByName(AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_SUCURSAL, 'web');

    // Inventario, compras, producción y ajustes no tienen sede_id: otorgarlos
    // mostraría datos de todas las sucursales de la empresa.
    expect($rol->hasPermissionTo('modulo inventario'))->toBeFalse()
        ->and($rol->hasPermissionTo('modulo compras'))->toBeFalse()
        ->and($rol->hasPermissionTo('modulo produccion'))->toBeFalse()
        ->and($rol->hasPermissionTo('ajustar inventario'))->toBeFalse()
        ->and($rol->hasPermissionTo('modulo empresa'))->toBeFalse()
        ->and($rol->hasPermissionTo('modulo roles'))->toBeFalse();
});

it('conserva al administrador de empresa con todos los módulos de su empresa', function (): void {
    $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);

    $rol = Role::findByName(AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_EMPRESA, 'web');

    expect($rol->hasPermissionTo('modulo ventas'))->toBeTrue()
        ->and($rol->hasPermissionTo('modulo inventario'))->toBeTrue()
        ->and($rol->hasPermissionTo('modulo compras'))->toBeTrue()
        ->and($rol->hasPermissionTo('modulo produccion'))->toBeTrue()
        ->and($rol->hasPermissionTo('modulo administrativo'))->toBeTrue()
        ->and($rol->hasPermissionTo('modulo empresa'))->toBeTrue()
        ->and($rol->hasPermissionTo('modulo usuarios'))->toBeTrue()
        ->and($rol->hasPermissionTo('modulo roles'))->toBeFalse()
        ->and($rol->hasPermissionTo(SedeOperativaService::PERMISO_ALCANCE_SUCURSAL))->toBeFalse();
});

it('limita al administrador de sucursal a su sede e impide crear sucursales', function (): void {
    $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);
    [$sede, $administrador] = datosAdministradorSucursal();

    $ajena = Sede::create([
        'codigo' => 'SEDE-ADMIN-SUCURSAL-AJENA-TERRITORIO',
        'nombre' => 'Sede Ajena Territorio',
        'activo' => true,
    ]);

    $listado = $this->actingAs($administrador)->get(route('empresa.sedes.index'))->assertOk();
    expect($listado->viewData('todasLasSedes')->pluck('id')->all())->toBe([$sede->id]);

    $this->actingAs($administrador)->get(route('empresa.sedes.zonas', $ajena))->assertForbidden();

    $this->actingAs($administrador)->post(route('empresa.sedes.store'), [
        'codigo' => 'SEDE-NO-AUTORIZADA',
        'nombre' => 'Sede no autorizada',
        'direccion' => 'Av. Nueva 100',
        'distrito' => 'Nuevo',
        'es_principal' => '0',
    ])->assertForbidden();

    expect(Sede::query()->where('codigo', 'SEDE-NO-AUTORIZADA')->exists())->toBeFalse();
});

it('permite a un administrador de sucursal crear personal operativo en su propia sede', function (): void {
    $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);
    [$sede, $administrador] = datosAdministradorSucursal();
    Role::findOrCreate('Cajero/Vendedor', 'web')->update(['estado' => true]);

    expect($administrador->hasRole(AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_SUCURSAL))->toBeTrue();

    $this->actingAs($administrador)->from(route('usuarios.create'))->post(route('usuarios.store'), [
        'usuario' => 'Cajero Sucursal',
        'email' => 'cajero.sucursal@test.local',
        'dni' => '75550002',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
        'estado' => '1',
        'rol' => 'Cajero/Vendedor',
        'sede_id' => $sede->id,
    ])->assertRedirect(route('usuarios.index'));

    $usuario = User::query()->where('dni', '75550002')->firstOrFail();
    expect($usuario->sede_id)->toBe($sede->id)
        ->and($usuario->hasRole('Cajero/Vendedor'))->toBeTrue();

    $sedeAjena = Sede::create([
        'codigo' => 'SEDE-ADMIN-SUCURSAL-AJENA',
        'nombre' => 'Sede Ajena Administrador',
        'activo' => true,
    ]);

    $this->actingAs($administrador)->post(route('usuarios.store'), [
        'usuario' => 'Cajero Ajeno',
        'email' => 'cajero.ajeno@test.local',
        'dni' => '75550003',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
        'estado' => '1',
        'rol' => 'Cajero/Vendedor',
        'sede_id' => $sedeAjena->id,
    ])->assertForbidden();

    expect(User::query()->where('dni', '75550003')->exists())->toBeFalse();
});

it('bloquea a un administrador de sucursal asignar roles estructurales', function (): void {
    $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);
    [$sede, $administrador] = datosAdministradorSucursal();

    $this->actingAs($administrador)->from(route('usuarios.create'))->post(route('usuarios.store'), [
        'usuario' => 'Administrador Empresa Intentado',
        'email' => 'admin.empresa.intento@test.local',
        'dni' => '75550004',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
        'estado' => '1',
        'rol' => AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_EMPRESA,
        'sede_id' => $sede->id,
    ])->assertForbidden();

    expect(User::query()->where('dni', '75550004')->exists())->toBeFalse();

    $this->actingAs($administrador)->post(route('usuarios.store'), [
        'usuario' => 'Otro Admin Intentado',
        'email' => 'otro.admin.intento@test.local',
        'dni' => '75550005',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
        'estado' => '1',
        'rol' => AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_SUCURSAL,
        'sede_id' => $sede->id,
    ])->assertForbidden();

    expect(User::query()->where('dni', '75550005')->exists())->toBeFalse();
});

it('bloquea a un administrador de sucursal editar con roles estructurales', function (): void {
    $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);
    [$sede, $administrador] = datosAdministradorSucursal();
    Role::findOrCreate('Cajero/Vendedor', 'web')->update(['estado' => true]);
    $cajero = User::factory()->create([
        'dni' => '75550006',
        'usuario' => 'Cajero Sucursal Objetivo',
        'sede_id' => $sede->id,
        'estado' => true,
    ]);
    $cajero->assignRole(Role::findOrCreate('Cajero/Vendedor', 'web'));

    $this->actingAs($administrador)->from(route('usuarios.edit', $cajero))->put(route('usuarios.update', $cajero), [
        'usuario' => $cajero->usuario,
        'email' => $cajero->email,
        'dni' => $cajero->dni,
        'estado' => '1',
        'rol' => AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_EMPRESA,
        'sede_id' => $sede->id,
    ])->assertForbidden();

    expect($cajero->fresh()->hasRole(AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_EMPRESA))->toBeFalse();
});

it('es idempotente al sembrar roles y permisos mas de una vez', function (): void {
    $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);
    $roles = Role::query()->count();
    $permisos = Permission::query()->count();
    $rolSucursal = Role::findByName(AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_SUCURSAL, 'web');

    $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);

    expect(Role::query()->count())->toBe($roles)
        ->and(Permission::query()->count())->toBe($permisos)
        ->and(Role::findByName(AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_SUCURSAL, 'web')->id)->toBe($rolSucursal->id)
        ->and($rolSucursal->fresh()->hasPermissionTo(SedeOperativaService::PERMISO_ALCANCE_SUCURSAL))->toBeTrue();
});

it('permite al administrador de empresa crear un administrador de sucursal de su empresa', function (): void {
    $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);
    [$sede, $administrador] = datosAdministradorEmpresa();

    $this->actingAs($administrador)->post(route('usuarios.store'), [
        'usuario' => 'Administrador Sucursal Nuevo',
        'email' => 'admin.sucursal.nuevo@test.local',
        'dni' => '75551001',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
        'estado' => '1',
        'rol' => AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_SUCURSAL,
        'sede_id' => $sede->id,
    ])->assertRedirect(route('usuarios.index'));

    $nuevo = User::query()->where('dni', '75551001')->firstOrFail();
    expect($nuevo->sede_id)->toBe($sede->id)
        ->and($nuevo->hasRole(AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_SUCURSAL))->toBeTrue();
});

it('bloquea al administrador de empresa crear otro administrador de empresa', function (): void {
    $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);
    [$sede, $administrador] = datosAdministradorEmpresa();

    $this->actingAs($administrador)->post(route('usuarios.store'), [
        'usuario' => 'Segundo Administrador Empresa',
        'email' => 'segundo.admin.empresa@test.local',
        'dni' => '75551002',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
        'estado' => '1',
        'rol' => AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_EMPRESA,
        'sede_id' => $sede->id,
    ])->assertForbidden();

    expect(User::query()->where('dni', '75551002')->exists())->toBeFalse();
});

it('permite al administrador de empresa cambiar entre las sedes de su empresa', function (): void {
    $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);
    [$sede, $administrador] = datosAdministradorEmpresa('SEDE-CONTEXTO-EMPRESA');
    $alternativa = Sede::create([
        'codigo' => 'SEDE-CONTEXTO-ALTERNA',
        'nombre' => 'Sede Alterna Empresa',
        'activo' => true,
    ]);

    $this->actingAs($administrador)->from(route('profile.edit'))->patch(route('contexto.sede.update'), [
        'sede_id' => $alternativa->id,
    ])->assertRedirect(route('profile.edit'))
        ->assertSessionHas(SedeOperativaService::SESSION_KEY, $alternativa->id);

    $this->assertDatabaseHas('actividades', [
        'titulo' => 'Sede operativa seleccionada',
        'sede_id' => $alternativa->id,
        'user_id' => $administrador->id,
    ]);
});

it('bloquea al administrador de empresa seleccionar una sede de otra empresa', function (): void {
    $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);
    [$sede, $administrador] = datosAdministradorEmpresa('SEDE-PROPIA-EMPRESA');

    $otraEmpresa = Empresa::create([
        'codigo' => 'EMPRESA-AJENA',
        'razon_social' => 'Empresa Ajena S.A.C.',
        'nombre_comercial' => 'Empresa Ajena',
        'ruc' => '20999999991',
        'direccion' => 'Av. Ajena 100',
        'activo' => true,
    ]);
    $sedeAjena = new Sede([
        'codigo' => 'SEDE-OTRA-EMPRESA',
        'nombre' => 'Sede de Otra Empresa',
        'activo' => true,
    ]);
    $sedeAjena->empresa_id = $otraEmpresa->id;
    $sedeAjena->save();
    $administrador->forceFill(['empresa_id' => $sede->empresa_id])->save();

    $this->actingAs($administrador)->patch(route('contexto.sede.update'), [
        'sede_id' => $sedeAjena->id,
    ])->assertForbidden();

    $this->assertDatabaseMissing('actividades', [
        'titulo' => 'Sede operativa seleccionada',
        'sede_id' => $sedeAjena->id,
    ]);
});

it('bloquea al administrador de sucursal cambiar de sede', function (): void {
    $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);
    [$sede, $administrador] = datosAdministradorSucursal();
    $alternativa = Sede::create([
        'codigo' => 'SEDE-ADMIN-SUCURSAL-ALTERNA',
        'nombre' => 'Sede Alterna Sucursal',
        'activo' => true,
    ]);

    $this->actingAs($administrador)->patch(route('contexto.sede.update'), [
        'sede_id' => $alternativa->id,
    ])->assertForbidden();
});
