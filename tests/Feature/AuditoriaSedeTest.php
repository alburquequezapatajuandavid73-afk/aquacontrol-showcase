<?php

declare(strict_types=1);

use App\Models\Actividad;
use App\Models\Empresa;
use App\Models\Sede;
use App\Models\User;
use App\Services\AprovisionamientoEmpresaService;
use App\Services\SedeOperativaService;
use App\Services\TerritorioRepartoService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function sedeAuditoria(string $codigo, bool $principal = false): Sede
{
    return Sede::create([
        'codigo' => $codigo,
        'nombre' => "Sucursal {$codigo}",
        'direccion' => "Av. {$codigo} 100",
        'distrito' => 'Centro',
        'activo' => true,
        'es_principal' => $principal,
    ]);
}

function usuarioAuditoriaSucursal(string $dni, Sede $sede): User
{
    $rol = Role::findOrCreate(AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_SUCURSAL, 'web');
    $rol->update(['estado' => true]);
    $rol->syncPermissions([
        'modulo dashboard',
        'modulo usuarios',
        SedeOperativaService::PERMISO_ALCANCE_SUCURSAL,
    ]);

    $usuario = User::factory()->create([
        'dni' => $dni,
        'usuario' => "Administrador {$dni}",
        'sede_id' => $sede->id,
        'estado' => true,
    ]);
    $usuario->assignRole($rol);

    return $usuario;
}

function usuarioAuditoriaEmpresa(string $dni, Sede $sede): User
{
    $rol = AprovisionamientoEmpresaService::rolAdministradorEmpresa();
    $rol->update(['estado' => true]);

    $usuario = User::factory()->create([
        'dni' => $dni,
        'usuario' => "Administrador empresa {$dni}",
        'sede_id' => $sede->id,
        'estado' => true,
    ]);
    $usuario->assignRole($rol);

    return $usuario;
}

it('limita al administrador de sucursal a la auditoria de su propia sede', function (): void {
    $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);
    $propia = sedeAuditoria('AUD-PROPIA', true);
    $ajena = sedeAuditoria('AUD-AJENA');
    $administrador = usuarioAuditoriaSucursal('76660001', $propia);

    Actividad::create(['tipo' => 'Usuario', 'titulo' => 'Cambio en sede propia', 'descripcion' => 'visible', 'sede_id' => $propia->id]);
    Actividad::create(['tipo' => 'Usuario', 'titulo' => 'Cambio en sede ajena', 'descripcion' => 'oculto', 'sede_id' => $ajena->id]);
    Actividad::create(['tipo' => 'Usuario', 'titulo' => 'Evento sin sede', 'descripcion' => 'oculto', 'sede_id' => null]);

    $this->actingAs($administrador)->get(route('actividades.index'))
        ->assertOk()
        ->assertSee('Cambio en sede propia')
        ->assertDontSee('Cambio en sede ajena')
        ->assertDontSee('Evento sin sede');

    // Manipular el filtro no amplía el alcance.
    $this->actingAs($administrador)->get(route('actividades.index', ['sede_id' => $ajena->id]))
        ->assertOk()
        ->assertSee('Cambio en sede propia')
        ->assertDontSee('Cambio en sede ajena');
});

it('permite al administrador de empresa consultar todas las sedes de su empresa y filtrar una', function (): void {
    $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);
    $principal = sedeAuditoria('AUD-EMPRESA-A', true);
    $segunda = sedeAuditoria('AUD-EMPRESA-B');
    $administrador = usuarioAuditoriaEmpresa('76660002', $principal);

    Actividad::create(['tipo' => 'Usuario', 'titulo' => 'Evento empresa A', 'descripcion' => 'a', 'sede_id' => $principal->id]);
    Actividad::create(['tipo' => 'Usuario', 'titulo' => 'Evento empresa B', 'descripcion' => 'b', 'sede_id' => $segunda->id]);

    $this->actingAs($administrador)->get(route('actividades.index'))
        ->assertOk()
        ->assertSee('Evento empresa A')
        ->assertSee('Evento empresa B');

    $this->actingAs($administrador)->get(route('actividades.index', ['sede_id' => $segunda->id]))
        ->assertOk()
        ->assertSee('Evento empresa B')
        ->assertDontSee('Evento empresa A');

    $this->actingAs($administrador)->get(route('actividades.index', ['tipo' => 'NoExiste']))
        ->assertOk()
        ->assertSee('No hay actividad para los filtros seleccionados.');
});

it('no expone auditoria de otra empresa al administrador de empresa', function (): void {
    $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);
    $principal = sedeAuditoria('AUD-EMPRESA-PROPIA', true);
    $administrador = usuarioAuditoriaEmpresa('76660003', $principal);

    $otraEmpresa = Empresa::create([
        'codigo' => 'AUD-OTRA-EMPRESA',
        'razon_social' => 'Auditoría Ajena S.A.C.',
        'nombre_comercial' => 'Auditoría Ajena',
        'ruc' => '20999999992',
        'direccion' => 'Av. Ajena 200',
        'activo' => true,
    ]);
    $ajena = new Actividad(['tipo' => 'Usuario', 'titulo' => 'Evento de otra empresa', 'descripcion' => 'privado']);
    $ajena->empresa_id = $otraEmpresa->id;
    $ajena->save();

    Actividad::create(['tipo' => 'Usuario', 'titulo' => 'Evento de mi empresa', 'descripcion' => 'visible', 'sede_id' => $principal->id]);

    $this->actingAs($administrador)->get(route('actividades.index'))
        ->assertOk()
        ->assertSee('Evento de mi empresa')
        ->assertDontSee('Evento de otra empresa');
});

it('registra actor sede y valores anteriores y nuevos al actualizar un usuario', function (): void {
    $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);
    $sede = sedeAuditoria('AUD-USUARIO', true);
    $administrador = usuarioAuditoriaEmpresa('76660004', $sede);
    $cajero = User::factory()->create([
        'dni' => '76660005',
        'usuario' => 'Cajero Auditado',
        'sede_id' => $sede->id,
        'estado' => true,
    ]);
    $cajero->assignRole(Role::findOrCreate('Cajero/Vendedor', 'web'));

    $this->actingAs($administrador)->put(route('usuarios.update', $cajero), [
        'usuario' => $cajero->usuario,
        'email' => $cajero->email,
        'dni' => $cajero->dni,
        'estado' => '1',
        'rol' => 'Almacenero',
        'sede_id' => $sede->id,
    ])->assertRedirect(route('usuarios.index'));

    $actividad = Actividad::query()
        ->where('sujeto_type', User::class)
        ->where('sujeto_id', $cajero->id)
        ->where('titulo', 'Usuario actualizado')
        ->latest('id')
        ->firstOrFail();

    expect($actividad->user_id)->toBe($administrador->id)
        ->and($actividad->sede_id)->toBe($sede->id)
        ->and($actividad->datos_anteriores['rol'])->toBe('Cajero/Vendedor')
        ->and($actividad->datos_nuevos['rol'])->toBe('Almacenero')
        ->and($actividad->datos_anteriores['sede_id'])->toBe($sede->id)
        ->and($actividad->datos_nuevos['sede_id'])->toBe($sede->id);
});

it('registra la sede y los cambios al editar una sucursal', function (): void {
    $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);
    $sede = sedeAuditoria('AUD-SEDE', true);
    $administrador = usuarioAuditoriaEmpresa('76660006', $sede);

    $this->actingAs($administrador);

    app(TerritorioRepartoService::class)->actualizarSede($sede, [
        'codigo' => $sede->codigo,
        'nombre' => 'Sucursal Renombrada',
        'direccion' => 'Av. Nueva 500',
        'distrito' => 'Norte',
        'es_principal' => false,
    ]);

    $actividad = Actividad::query()
        ->where('titulo', 'Sede actualizada')
        ->where('sujeto_type', Sede::class)
        ->where('sujeto_id', $sede->id)
        ->latest('id')
        ->firstOrFail();

    expect($actividad->sede_id)->toBe($sede->id)
        ->and($actividad->user_id)->toBe($administrador->id)
        ->and($actividad->datos_anteriores['nombre'])->toBe('Sucursal AUD-SEDE')
        ->and($actividad->datos_nuevos['nombre'])->toBe('Sucursal Renombrada');
});
