<?php

use App\Models\RepartoLote;
use App\Models\CierreCaja;
use App\Models\Sede;
use App\Models\User;
use App\Models\ZonaReparto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function administradorUsuariosPasoDos(): User
{
    $rol = Role::findOrCreate('SuperAdmin', 'web');
    $rol->update(['estado' => true]);
    $permiso = Permission::findOrCreate('modulo usuarios', 'web');
    $rol->givePermissionTo($permiso);
    $admin = User::factory()->create(['dni' => '74440001']);
    $admin->assignRole($rol);

    return $admin;
}

it('muestra la sede operativa para cualquier rol y reserva la logistica al repartidor', function (): void {
    $sede = Sede::create(['codigo' => 'SEDE-P2', 'nombre' => 'Sede Paso 2', 'activo' => true, 'es_principal' => true]);

    $this->actingAs(administradorUsuariosPasoDos())->get(route('usuarios.create'))
        ->assertOk()
        ->assertSee('Asignación operativa')
        ->assertSee('Sede operativa')
        ->assertSee($sede->nombre)
        ->assertSee('x-show="rol === \'Repartidor\'"', false)
        ->assertSee('Configuración logística del repartidor');
});

it('crea un vendedor con sede y descarta datos logisticos manipulados', function (): void {
    $sede = Sede::create(['codigo' => 'SEDE-VENTAS', 'nombre' => 'Sede Ventas', 'activo' => true, 'es_principal' => true]);
    Role::findOrCreate('Cajero/Vendedor', 'web')->update(['estado' => true]);

    $this->actingAs(administradorUsuariosPasoDos())->post(route('usuarios.store'), [
        'usuario' => 'Vendedor Norte',
        'email' => 'vendedor.norte@test.local',
        'dni' => '74440002',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
        'estado' => '1',
        'rol' => 'Cajero/Vendedor',
        'sede_id' => $sede->id,
        'vehiculo_placa_predeterminada' => 'ABC-123',
        'capacidad_vehiculo_unidades' => 80,
        'disponible_reparto' => '1',
    ])->assertRedirect(route('usuarios.index'));

    $usuario = User::query()->where('dni', '74440002')->firstOrFail();
    expect($usuario->sede_id)->toBe($sede->id)
        ->and($usuario->vehiculo_placa_predeterminada)->toBeNull()
        ->and($usuario->capacidad_vehiculo_unidades)->toBeNull()
        ->and($usuario->disponible_reparto)->toBeFalse()
        ->and($usuario->zonasReparto()->count())->toBe(0);
});

it('exige una sede activa al crear cualquier usuario interno', function (): void {
    $inactiva = Sede::create(['codigo' => 'SEDE-INACTIVA-P2', 'nombre' => 'Inactiva', 'activo' => false]);
    Role::findOrCreate('Almacenero', 'web')->update(['estado' => true]);
    $admin = administradorUsuariosPasoDos();
    $datos = [
        'usuario' => 'Almacenero Nuevo',
        'email' => 'almacen.nuevo@test.local',
        'dni' => '74440003',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
        'estado' => '1',
        'rol' => 'Almacenero',
    ];

    $this->actingAs($admin)->from(route('usuarios.create'))->post(route('usuarios.store'), $datos)
        ->assertRedirect(route('usuarios.create'))->assertSessionHasErrors('sede_id');

    $this->actingAs($admin)->from(route('usuarios.create'))->post(route('usuarios.store'), [...$datos, 'sede_id' => $inactiva->id])
        ->assertRedirect(route('usuarios.create'))->assertSessionHasErrors('sede_id');

    $this->assertDatabaseMissing('users', ['dni' => '74440003']);
});

it('bloquea quitar el rol o deshabilitar a un repartidor con ruta abierta', function (): void {
    $sede = Sede::create(['codigo' => 'SEDE-RUTA-P2', 'nombre' => 'Sede Ruta', 'activo' => true, 'es_principal' => true]);
    $admin = administradorUsuariosPasoDos();
    $repartidor = User::factory()->create(['dni' => '74440004', 'sede_id' => $sede->id, 'estado' => true]);
    $repartidor->assignRole(Role::findOrCreate('Repartidor', 'web'));
    Role::findOrCreate('Cajero/Vendedor', 'web')->update(['estado' => true]);
    RepartoLote::create([
        'repartidor_id' => $repartidor->id,
        'asignado_por_id' => $admin->id,
        'estado' => RepartoLote::ASIGNADO,
        'asignado_at' => now(),
    ]);

    $this->actingAs($admin)->from(route('usuarios.edit', $repartidor))->put(route('usuarios.update', $repartidor), [
        'usuario' => $repartidor->usuario,
        'email' => $repartidor->email,
        'dni' => $repartidor->dni,
        'estado' => '1',
        'rol' => 'Cajero/Vendedor',
        'sede_id' => $sede->id,
    ])->assertRedirect(route('usuarios.edit', $repartidor))->assertSessionHasErrors('rol');

    $this->actingAs($admin)->from(route('usuarios.index'))->delete(route('usuarios.destroy', $repartidor))
        ->assertRedirect(route('usuarios.index'))->assertSessionHasErrors('estado');

    expect($repartidor->refresh()->hasRole('Repartidor'))->toBeTrue()
        ->and($repartidor->estado)->toBeTrue();
});

it('permite trasladar un repartidor de sede solamente cuando termina su ruta', function (): void {
    $origen = Sede::create(['codigo' => 'SEDE-ORIGEN-P2', 'nombre' => 'Origen', 'activo' => true, 'es_principal' => true]);
    $destino = Sede::create(['codigo' => 'SEDE-DESTINO-P2', 'nombre' => 'Destino', 'activo' => true]);
    $zonaDestino = ZonaReparto::create(['sede_id' => $destino->id, 'codigo' => 'ZONA-DESTINO-P2', 'nombre' => 'Destino', 'activo' => true]);
    $admin = administradorUsuariosPasoDos();
    $repartidor = User::factory()->create(['dni' => '74440005', 'sede_id' => $origen->id, 'estado' => true]);
    $repartidor->assignRole(Role::findOrCreate('Repartidor', 'web'));
    $lote = RepartoLote::create([
        'repartidor_id' => $repartidor->id,
        'asignado_por_id' => $admin->id,
        'estado' => RepartoLote::EN_RUTA,
        'asignado_at' => now(),
        'iniciado_at' => now(),
    ]);
    $datos = [
        'usuario' => $repartidor->usuario,
        'email' => $repartidor->email,
        'dni' => $repartidor->dni,
        'estado' => '1',
        'rol' => 'Repartidor',
        'sede_id' => $destino->id,
        'zonas_reparto' => [$zonaDestino->id],
        'zona_principal_id' => $zonaDestino->id,
        'disponible_reparto' => '1',
    ];

    $this->actingAs($admin)->from(route('usuarios.edit', $repartidor))->put(route('usuarios.update', $repartidor), $datos)
        ->assertRedirect(route('usuarios.edit', $repartidor))->assertSessionHasErrors('sede_id');
    expect($repartidor->refresh()->sede_id)->toBe($origen->id);

    $lote->update(['estado' => RepartoLote::COMPLETADO, 'completado_at' => now()]);
    $this->actingAs($admin)->put(route('usuarios.update', $repartidor), $datos)
        ->assertRedirect(route('usuarios.index'));

    expect($repartidor->refresh()->sede_id)->toBe($destino->id)
        ->and($repartidor->zonasReparto()->wherePivot('prioridad', 'PRINCIPAL')->value('zonas_reparto.id'))->toBe($zonaDestino->id);
});

it('permite trasladar al responsable de caja solamente después de cerrarla', function (): void {
    $origen = Sede::create(['codigo' => 'SEDE-CAJA-USUARIO', 'nombre' => 'Origen Caja', 'activo' => true, 'es_principal' => true]);
    $destino = Sede::create(['codigo' => 'SEDE-CAJA-DESTINO', 'nombre' => 'Destino Caja', 'activo' => true]);
    $admin = administradorUsuariosPasoDos();
    $rol = Role::findOrCreate('Cajero/Vendedor', 'web');
    $rol->update(['estado' => true]);
    $cajero = User::factory()->create(['dni' => '74440006', 'sede_id' => $origen->id, 'estado' => true]);
    $cajero->assignRole($rol);
    $caja = CierreCaja::create([
        'fecha_cierre' => today(), 'turno' => 'mañana', 'monto_inicial' => 0,
        'estado' => 'ABIERTO', 'abierto_at' => now(), 'total_sistema' => 0,
        'total_real_entregado' => 0, 'descuadrado' => 0,
        'user_id' => $cajero->id, 'sede_id' => $origen->id,
    ]);
    $datos = [
        'usuario' => $cajero->usuario,
        'email' => $cajero->email,
        'dni' => $cajero->dni,
        'estado' => '1',
        'rol' => 'Cajero/Vendedor',
        'sede_id' => $destino->id,
    ];

    $this->actingAs($admin)->from(route('usuarios.edit', $cajero))->put(route('usuarios.update', $cajero), $datos)
        ->assertRedirect(route('usuarios.edit', $cajero))
        ->assertSessionHasErrors('sede_id');
    expect($cajero->refresh()->sede_id)->toBe($origen->id);

    $caja->update(['estado' => 'CERRADO', 'cerrado_at' => now(), 'cerrado_por_user_id' => $admin->id]);
    $this->actingAs($admin)->put(route('usuarios.update', $cajero), $datos)
        ->assertRedirect(route('usuarios.index'));

    expect($cajero->refresh()->sede_id)->toBe($destino->id);
});

it('organiza el listado global por sede y conserva una vista conjunta opcional', function (): void {
    $norte = Sede::create(['codigo' => 'SEDE-USUARIOS-NORTE', 'nombre' => 'Usuarios Norte', 'activo' => true, 'es_principal' => true]);
    $sur = Sede::create(['codigo' => 'SEDE-USUARIOS-SUR', 'nombre' => 'Usuarios Sur', 'activo' => true]);
    $admin = administradorUsuariosPasoDos();
    User::factory()->create(['dni' => '74440010', 'usuario' => 'Operador Norte Único', 'sede_id' => $norte->id]);
    User::factory()->create(['dni' => '74440011', 'usuario' => 'Operador Sur Único', 'sede_id' => $sur->id]);

    $this->actingAs($admin)->get(route('usuarios.index', ['sede_id' => $norte->id]))
        ->assertOk()
        ->assertSee('Usuarios')
        ->assertSee('Operador Norte Único')
        ->assertDontSee('Operador Sur Único')
        ->assertSee('Sede operativa')
        ->assertSee('Último acceso')
        ->assertSee('Repartidores');

    $this->actingAs($admin)->get(route('usuarios.index', ['sede_id' => 'todas']))
        ->assertOk()
        ->assertSee('Todas las sedes activas')
        ->assertSee('Operador Norte Único')
        ->assertSee('Operador Sur Único');
});

it('limita a un administrador ordinario a los usuarios de su propia sede', function (): void {
    $propia = Sede::create(['codigo' => 'SEDE-USUARIOS-PROPIA', 'nombre' => 'Sede Propia', 'activo' => true, 'es_principal' => true]);
    $ajena = Sede::create(['codigo' => 'SEDE-USUARIOS-AJENA', 'nombre' => 'Sede Ajena', 'activo' => true]);
    $rol = Role::findOrCreate('Administrador de sede', 'web');
    $rol->update(['estado' => true]);
    $rol->givePermissionTo(Permission::findOrCreate('modulo usuarios', 'web'));
    $administrador = User::factory()->create(['dni' => '74440012', 'usuario' => 'Administrador Local', 'sede_id' => $propia->id]);
    $administrador->assignRole($rol);
    $companero = User::factory()->create(['dni' => '74440013', 'usuario' => 'Compañero Local', 'sede_id' => $propia->id]);
    $externo = User::factory()->create(['dni' => '74440014', 'usuario' => 'Usuario de Otra Sede', 'sede_id' => $ajena->id]);

    $this->actingAs($administrador)->get(route('usuarios.index'))
        ->assertOk()
        ->assertSee($companero->usuario)
        ->assertDontSee($externo->usuario)
        ->assertDontSee('Todas las sedes');

    $this->actingAs($administrador)->get(route('usuarios.edit', $externo))->assertForbidden();
    $this->actingAs($administrador)->get(route('usuarios.create', ['sede_id' => $ajena->id]))
        ->assertOk()
        ->assertSee($propia->nombre)
        ->assertDontSee($ajena->nombre);
});

it('muestra vistas de sin sede y globales sin publicar sedes inactivas', function (): void {
    $activa = Sede::create(['codigo' => 'SEDE-VISTA-ACTIVA', 'nombre' => 'Sede Visible', 'activo' => true, 'es_principal' => true]);
    $inactiva = Sede::create(['codigo' => 'SEDE-VISTA-INACTIVA', 'nombre' => 'Sede No Debe Aparecer', 'activo' => false]);
    $admin = administradorUsuariosPasoDos();
    $admin->update(['sede_id' => $activa->id]);
    User::factory()->create(['dni' => '74440015', 'usuario' => 'Pendiente Territorial', 'sede_id' => null]);
    User::factory()->create(['dni' => '74440016', 'usuario' => 'Usuario Sede Inactiva', 'sede_id' => $inactiva->id]);

    $this->actingAs($admin)->get(route('usuarios.index', ['vista' => 'sin_sede']))
        ->assertOk()
        ->assertSee('Pendiente Territorial')
        ->assertDontSee('Usuario Sede Inactiva')
        ->assertDontSee('Sede No Debe Aparecer');

    $this->actingAs($admin)->get(route('usuarios.index', ['vista' => 'globales']))
        ->assertOk()
        ->assertSee($admin->usuario)
        ->assertSee('Globales');

    $this->actingAs($admin)->get(route('usuarios.index', ['vista' => 'todas']))
        ->assertOk()
        ->assertSee('Sede Visible')
        ->assertDontSee('Sede No Debe Aparecer')
        ->assertDontSee('Usuario Sede Inactiva');
});
