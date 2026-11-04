<?php

use App\Http\Middleware\EnsureSedeOperativa;
use App\Models\Sede;
use App\Models\User;
use App\Services\SedeOperativaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function usuarioContextoSede(string $dni, string $rol, ?Sede $sede): User
{
    $usuario = User::factory()->create(['dni' => $dni, 'sede_id' => $sede?->id]);
    $usuario->assignRole(Role::findOrCreate($rol, 'web'));

    return $usuario;
}

function requestContextoSede(User $usuario, array $sesion = []): Request
{
    $request = Request::create('/contexto-prueba', 'GET');
    $store = new Store('contexto-prueba', new ArraySessionHandler(120));
    $store->start();
    $store->put($sesion);
    $request->setLaravelSession($store);
    $request->setUserResolver(fn (): User => $usuario);

    return $request;
}

it('resuelve la sede base activa para usuarios internos y repartidores', function (): void {
    $sede = Sede::create(['codigo' => 'SEDE-CONTEXTO', 'nombre' => 'Contexto', 'activo' => true, 'es_principal' => true]);
    $vendedor = usuarioContextoSede('75550001', 'Cajero/Vendedor', $sede);
    $repartidor = usuarioContextoSede('75550002', 'Repartidor', $sede);
    $servicio = app(SedeOperativaService::class);

    expect($servicio->resolver($vendedor)?->is($sede))->toBeTrue()
        ->and($servicio->resolver($repartidor)?->is($sede))->toBeTrue();
});

it('ignora y elimina una sede de sesion manipulada por un usuario ordinario', function (): void {
    $propia = Sede::create(['codigo' => 'SEDE-PROPIA', 'nombre' => 'Propia', 'activo' => true, 'es_principal' => true]);
    $ajena = Sede::create(['codigo' => 'SEDE-AJENA', 'nombre' => 'Ajena', 'activo' => true]);
    $usuario = usuarioContextoSede('75550003', 'Almacenero', $propia);
    $request = requestContextoSede($usuario, [SedeOperativaService::SESSION_KEY => $ajena->id]);

    $resuelta = app(SedeOperativaService::class)->resolverDesdeRequest($request);

    expect($resuelta?->is($propia))->toBeTrue()
        ->and($request->session()->has(SedeOperativaService::SESSION_KEY))->toBeFalse()
        ->and($request->attributes->get(SedeOperativaService::REQUEST_ATTRIBUTE)?->is($propia))->toBeTrue();
});

it('permite al superadmin seleccionar y restablecer una sede activa', function (): void {
    $habitual = Sede::create(['codigo' => 'SEDE-HABITUAL', 'nombre' => 'Habitual', 'activo' => true, 'es_principal' => true]);
    $alternativa = Sede::create(['codigo' => 'SEDE-ALTERNA', 'nombre' => 'Alternativa', 'activo' => true]);
    $admin = usuarioContextoSede('75550004', 'SuperAdmin', $habitual);

    $this->actingAs($admin)->from(route('profile.edit'))->patch(route('contexto.sede.update'), [
        'sede_id' => $alternativa->id,
    ])->assertRedirect(route('profile.edit'))
        ->assertSessionHas(SedeOperativaService::SESSION_KEY, $alternativa->id);

    $this->assertDatabaseHas('actividades', ['titulo' => 'Sede operativa seleccionada', 'user_id' => $admin->id]);

    $this->actingAs($admin)->from(route('profile.edit'))->delete(route('contexto.sede.destroy'))
        ->assertRedirect(route('profile.edit'))
        ->assertSessionMissing(SedeOperativaService::SESSION_KEY);

    $this->assertDatabaseHas('actividades', ['titulo' => 'Sede operativa restablecida', 'user_id' => $admin->id]);
});

it('impide cambiar el contexto a usuarios ordinarios o sedes inactivas', function (): void {
    $activa = Sede::create(['codigo' => 'SEDE-ACTIVA-CONT', 'nombre' => 'Activa', 'activo' => true, 'es_principal' => true]);
    $inactiva = Sede::create(['codigo' => 'SEDE-INACTIVA-CONT', 'nombre' => 'Inactiva', 'activo' => false]);
    $usuario = usuarioContextoSede('75550005', 'Cajero/Vendedor', $activa);
    $admin = usuarioContextoSede('75550006', 'SuperAdmin', $activa);

    $this->actingAs($usuario)->patch(route('contexto.sede.update'), ['sede_id' => $activa->id])->assertForbidden();
    $this->actingAs($admin)->from(route('profile.edit'))->patch(route('contexto.sede.update'), ['sede_id' => $inactiva->id])
        ->assertRedirect(route('profile.edit'))->assertSessionHasErrors('sede_id');
});

it('distingue contexto informativo de la exigencia para operar', function (): void {
    $sinSede = usuarioContextoSede('75550007', 'Almacenero', null);
    $request = requestContextoSede($sinSede);
    $servicio = app(SedeOperativaService::class);

    expect($servicio->resolverDesdeRequest($request))->toBeNull();
    expect(fn () => app(EnsureSedeOperativa::class)->handle($request, fn () => response('ok')))
        ->toThrow(ValidationException::class, 'no tiene una sede operativa activa');
});

it('autoriza exclusivamente la sede propia salvo para superadmin', function (): void {
    $principal = Sede::create(['codigo' => 'SEDE-AUTORIZADA', 'nombre' => 'Autorizada', 'activo' => true, 'es_principal' => true]);
    $otra = Sede::create(['codigo' => 'SEDE-OTRA-CONT', 'nombre' => 'Otra', 'activo' => true]);
    $inactiva = Sede::create(['codigo' => 'SEDE-CERRADA-CONT', 'nombre' => 'Cerrada', 'activo' => false]);
    $usuario = usuarioContextoSede('75550008', 'Jefe de Planta', $principal);
    $admin = usuarioContextoSede('75550009', 'SuperAdmin', $principal);
    $servicio = app(SedeOperativaService::class);

    expect($servicio->puedeOperarEn($usuario, $principal))->toBeTrue()
        ->and($servicio->puedeOperarEn($usuario, $otra))->toBeFalse()
        ->and($servicio->puedeOperarEn($admin, $principal))->toBeTrue()
        ->and($servicio->puedeOperarEn($admin, $otra))->toBeTrue()
        ->and($servicio->puedeOperarEn($admin, $inactiva))->toBeFalse();
});
