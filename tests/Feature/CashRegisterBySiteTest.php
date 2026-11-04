<?php

use App\Models\CierreCaja;
use App\Models\Sede;
use App\Models\User;
use App\Services\CierreCajaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function usuarioCajaSede(string $dni, Sede $sede, string $nombre): User
{
    $rol = Role::findOrCreate('Cajero/Vendedor', 'web');
    $rol->update(['estado' => true]);
    $rol->givePermissionTo(Permission::findOrCreate('modulo ventas', 'web'));
    $usuario = User::factory()->create([
        'dni' => $dni,
        'usuario' => $nombre,
        'sede_id' => $sede->id,
        'estado' => true,
    ]);
    $usuario->assignRole($rol);

    return $usuario;
}

it('comparte apertura consulta y cierre entre usuarios de una misma sede', function (): void {
    $sede = Sede::create(['codigo' => 'SEDE-CAJA-UNO', 'nombre' => 'Sede Caja Uno', 'activo' => true, 'es_principal' => true]);
    $administrador = usuarioCajaSede('76660001', $sede, 'Administrador de sede');
    $vendedor = usuarioCajaSede('76660002', $sede, 'Vendedor de sede');
    $turno = now('America/Lima')->hour < 14 ? 'mañana' : 'tarde';

    $this->withoutMiddleware()->actingAs($administrador)->post(route('ventas.abrirCaja'), [
        'turno' => $turno,
        'monto_inicial' => 100,
    ])->assertRedirect()->assertSessionHas('success');

    $caja = CierreCaja::query()->abierta()->deSede($sede)->firstOrFail();
    expect($caja->user_id)->toBe($administrador->id)
        ->and($caja->sede_id)->toBe($sede->id);

    $this->withMiddleware()->actingAs($vendedor)->get(route('ventas.index'))
        ->assertOk()
        ->assertSee("Caja abierta · {$sede->nombre}")
        ->assertSee("Abierta por {$administrador->usuario}")
        ->assertSee('Compartida por sede');

    $this->withoutMiddleware()->actingAs($vendedor)->getJson(route('ventas.cajaActiva.resumen'))
        ->assertOk()
        ->assertJsonPath('data.caja_id', $caja->id)
        ->assertJsonPath('data.sede', $sede->nombre)
        ->assertJsonPath('data.abierta_por', $administrador->usuario);

    $this->withoutMiddleware()->actingAs($vendedor)->post(route('ventas.abrirCaja'), [
        'turno' => $turno,
        'monto_inicial' => 50,
    ])->assertRedirect()->assertSessionHas('error');
    expect(CierreCaja::query()->abierta()->deSede($sede)->count())->toBe(1);

    $this->withoutMiddleware()->actingAs($vendedor)->post(route('ventas.cierreCaja'), [
        'caja_id_previsualizada' => $caja->id,
        'efectivo_esperado_previsualizado' => 100,
        'total_real_entregado' => 100,
    ])->assertRedirect()->assertSessionHas('success');

    expect($caja->refresh()->estado)->toBe('CERRADO')
        ->and($caja->cerrado_por_user_id)->toBe($vendedor->id)
        ->and($caja->user_id)->toBe($administrador->id);
});

it('mantiene cajas independientes entre sedes y bloquea el cierre cruzado', function (): void {
    $norte = Sede::create(['codigo' => 'SEDE-CAJA-NORTE', 'nombre' => 'Norte', 'activo' => true, 'es_principal' => true]);
    $sur = Sede::create(['codigo' => 'SEDE-CAJA-SUR', 'nombre' => 'Sur', 'activo' => true]);
    $usuarioNorte = usuarioCajaSede('76660003', $norte, 'Caja Norte');
    $usuarioSur = usuarioCajaSede('76660004', $sur, 'Caja Sur');
    $turno = now('America/Lima')->hour < 14 ? 'mañana' : 'tarde';

    $this->withoutMiddleware()->actingAs($usuarioNorte)->post(route('ventas.abrirCaja'), ['turno' => $turno, 'monto_inicial' => 20])
        ->assertSessionHas('success');
    $cajaNorte = CierreCaja::query()->abierta()->deSede($norte)->firstOrFail();

    $this->withoutMiddleware()->actingAs($usuarioSur)->post(route('ventas.cierreCaja'), [
        'caja_id_previsualizada' => $cajaNorte->id,
        'efectivo_esperado_previsualizado' => 20,
        'total_real_entregado' => 20,
    ])->assertRedirect()->assertSessionHas('error');
    expect($cajaNorte->refresh()->estado)->toBe('ABIERTO');

    $this->withoutMiddleware()->actingAs($usuarioSur)->post(route('ventas.abrirCaja'), ['turno' => $turno, 'monto_inicial' => 30])
        ->assertSessionHas('success');

    expect(CierreCaja::query()->abierta()->count())->toBe(2)
        ->and(CierreCaja::query()->abierta()->deSede($norte)->count())->toBe(1)
        ->and(CierreCaja::query()->abierta()->deSede($sur)->count())->toBe(1);
});

it('impide que un usuario de otra sede utilice una caja ajena', function (): void {
    $norte = Sede::create(['codigo' => 'SEDE-CAJA-AISLADA-NORTE', 'nombre' => 'Norte aislada', 'activo' => true, 'es_principal' => true]);
    $sur = Sede::create(['codigo' => 'SEDE-CAJA-AISLADA-SUR', 'nombre' => 'Sur aislada', 'activo' => true]);
    $usuarioNorte = usuarioCajaSede('76660006', $norte, 'Responsable Norte');
    $usuarioSur = usuarioCajaSede('76660007', $sur, 'Vendedor Sur');
    $servicio = app(CierreCajaService::class);

    $cajaNorte = $servicio->abrirCaja($norte, $usuarioNorte, 'mañana', 40);

    expect(fn () => $servicio->resolverCajaParaOperacion($norte, $usuarioSur))
        ->toThrow(Illuminate\Auth\Access\AuthorizationException::class)
        ->and(fn () => $servicio->resolverCajaParaOperacion($sur, $usuarioSur))
        ->toThrow(RuntimeException::class, 'Debe abrir la caja');

    expect($cajaNorte->refresh()->estado)->toBe('ABIERTO')
        ->and(CierreCaja::query()->abierta()->deSede($sur)->exists())->toBeFalse();
});

it('rechaza apertura cuando el usuario no tiene una sede operativa activa', function (): void {
    $usuario = User::factory()->create(['dni' => '76660005', 'sede_id' => null, 'estado' => true]);

    $this->withoutMiddleware()->actingAs($usuario)->post(route('ventas.abrirCaja'), [
        'turno' => 'mañana',
        'monto_inicial' => 0,
    ])->assertRedirect()->assertSessionHas('error');

    $this->assertDatabaseCount('cierre_cajas', 0);
});
