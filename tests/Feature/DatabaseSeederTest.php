<?php

declare(strict_types=1);

use App\Models\CategoriaInsumo;
use App\Models\Inventario;
use App\Models\Sede;
use App\Models\TipoEnvase;
use App\Models\User;
use App\Models\ZonaReparto;
use App\Services\AprovisionamientoEmpresaService;
use App\Support\SystemRoles;
use Database\Seeders\AdministradorEmpresaSeeder;
use Database\Seeders\AdministradorSucursalSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\OperadoresPlantaSeeder;
use Database\Seeders\SedeSeeder;
use Database\Seeders\ZonaRepartoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('siembra las dos cuentas de plataforma sin empresa ni sede', function (): void {
    $superadmins = User::entreEmpresas()->role(SystemRoles::PLATAFORMA)->get();

    expect($superadmins)->toHaveCount(2)
        ->and($superadmins->pluck('email')->all())
        ->toContain('Superadmin@admin.com', 'superadmin2@aquacontrol.local')
        ->and($superadmins->every(
            fn (User $usuario): bool => $usuario->empresa_id === null && $usuario->sede_id === null,
        ))->toBeTrue();
});

it('deja la empresa operable con sede principal, catálogo base y zona de cobertura', function (): void {
    $sede = Sede::query()->where('codigo', SedeSeeder::CODIGO)->first();

    expect($sede)->not->toBeNull()
        ->and($sede->empresa_id)->toBe(SedeSeeder::EMPRESA_DEMO)
        ->and($sede->activo)->toBeTrue()
        ->and($sede->es_principal)->toBeTrue()
        ->and(CategoriaInsumo::query()->count())->toBeGreaterThan(0)
        // La instalación arranca solo con la presentación estándar de 20 L;
        // otras medidas se agregan desde Almacén cuando la operación lo pida.
        ->and(TipoEnvase::query()->pluck('codigo')->sort()->values()->all())->toBe(['BIDON_20L'])
        // El catálogo llega sin inventario fabricado: el stock nace con la
        // primera operación real, no con el sembrado.
        ->and(Inventario::query()->count())->toBe(0);

    $zona = ZonaReparto::query()->where('codigo', ZonaRepartoSeeder::CODIGO)->first();
    $repartidor = User::entreEmpresas()->where('email', OperadoresPlantaSeeder::EMAIL_REPARTIDOR)->first();

    expect($zona)->not->toBeNull()
        ->and($zona->sede_id)->toBe($sede->id)
        ->and($repartidor)->not->toBeNull()
        ->and($repartidor->zonasReparto()->wherePivot('prioridad', 'PRINCIPAL')->pluck('zonas_reparto.id')->all())
        ->toBe([$zona->id]);
});

it('crea administradores y personal operativo en la sede principal', function (): void {
    $sede = Sede::query()->where('codigo', SedeSeeder::CODIGO)->firstOrFail();

    $esperados = [
        AdministradorEmpresaSeeder::EMAIL => AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_EMPRESA,
        AdministradorSucursalSeeder::EMAIL => AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_SUCURSAL,
        'jefe.planta@aquacontrol.local' => 'Jefe de Planta',
        'almacen@aquacontrol.local' => 'Almacenero',
        'caja@aquacontrol.local' => 'Cajero/Vendedor',
        OperadoresPlantaSeeder::EMAIL_REPARTIDOR => 'Repartidor',
    ];

    foreach ($esperados as $email => $rol) {
        $usuario = User::entreEmpresas()->where('email', $email)->first();

        expect($usuario)->not->toBeNull()
            ->and($usuario->empresa_id)->toBe(SedeSeeder::EMPRESA_DEMO)
            ->and($usuario->sede_id)->toBe($sede->id)
            ->and($usuario->hasRole($rol))->toBeTrue();
    }
});

it('es idempotente y no reinicia contraseñas', function (): void {
    $hash = User::entreEmpresas()->where('email', AdministradorEmpresaSeeder::EMAIL)->value('password');
    $conteos = [
        'usuarios' => User::entreEmpresas()->count(),
        'roles' => Role::query()->count(),
        'sedes' => Sede::query()->count(),
        'zonas' => ZonaReparto::query()->count(),
    ];

    $this->seed(DatabaseSeeder::class);

    expect(User::entreEmpresas()->count())->toBe($conteos['usuarios'])
        ->and(Role::query()->count())->toBe($conteos['roles'])
        ->and(Sede::query()->count())->toBe($conteos['sedes'])
        ->and(ZonaReparto::query()->count())->toBe($conteos['zonas'])
        ->and(User::entreEmpresas()->where('email', AdministradorEmpresaSeeder::EMAIL)->value('password'))
        ->toBe($hash);
});
