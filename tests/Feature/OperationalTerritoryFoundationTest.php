<?php

use App\Models\Sede;
use App\Models\User;
use App\Services\TerritorioRepartoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function usuarioDeSede(string $dni, Sede $sede, string $rol): User
{
    $usuario = User::factory()->create(['dni' => $dni, 'sede_id' => $sede->id]);
    $usuario->assignRole(Role::findOrCreate($rol, 'web'));

    return $usuario;
}

it('expone una única sede principal activa como fuente territorial', function (): void {
    Sede::create(['codigo' => 'SEDE-ANTERIOR', 'nombre' => 'Anterior', 'activo' => false, 'es_principal' => false]);
    $principal = Sede::create(['codigo' => 'SEDE-PRINCIPAL', 'nombre' => 'Principal', 'activo' => true, 'es_principal' => true]);

    expect(Sede::principalActiva()?->is($principal))->toBeTrue()
        ->and(Sede::query()->activas()->count())->toBe(1)
        ->and(Sede::query()->principal()->count())->toBe(1);
});

it('distingue todos los usuarios de sede de sus repartidores reales', function (): void {
    $sede = Sede::create(['codigo' => 'SEDE-OPERATIVA', 'nombre' => 'Operativa', 'activo' => true, 'es_principal' => true]);
    $vendedor = usuarioDeSede('73330001', $sede, 'Cajero/Vendedor');
    $repartidor = usuarioDeSede('73330002', $sede, 'Repartidor');

    expect($sede->usuarios()->pluck('users.id')->all())->toContain($vendedor->id, $repartidor->id)
        ->and($sede->repartidores()->pluck('users.id')->all())->toBe([$repartidor->id]);
});

it('clasifica usuarios por sede sin confundir alcance global con falta de sede', function (): void {
    $sede = Sede::create(['codigo' => 'SEDE-CENTRO', 'nombre' => 'Centro', 'activo' => true, 'es_principal' => true]);
    $administrador = usuarioDeSede('73330003', $sede, 'SuperAdmin');
    $operador = usuarioDeSede('73330004', $sede, 'Almacenero');
    $sinSede = User::factory()->create(['dni' => '73330005', 'sede_id' => null]);

    expect(User::query()->deSede($sede)->pluck('id')->all())->toContain($administrador->id, $operador->id)
        ->and(User::query()->sinSede()->pluck('id')->all())->toBe([$sinSede->id])
        ->and(User::query()->globales()->pluck('users.id')->all())->toBe([$administrador->id])
        ->and($administrador->tieneAlcanceGlobal())->toBeTrue()
        ->and($administrador->tieneSedeOperativa())->toBeTrue()
        ->and($sinSede->tieneSedeOperativa())->toBeFalse();
});

it('impide desactivar una sede con cualquier usuario interno activo', function (): void {
    $sede = Sede::create(['codigo' => 'SEDE-USUARIOS', 'nombre' => 'Usuarios', 'activo' => true, 'es_principal' => false]);
    usuarioDeSede('73330006', $sede, 'Cajero/Vendedor');

    expect(fn () => app(TerritorioRepartoService::class)->cambiarEstadoSede($sede))
        ->toThrow(ValidationException::class, 'tiene usuarios activos asignados');
});
