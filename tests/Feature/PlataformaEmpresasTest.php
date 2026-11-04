<?php

use App\Http\Middleware\ResolverEmpresaActual;
use App\Models\CategoriaInsumo;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Inventario;
use App\Models\Sede;
use App\Models\TipoEnvase;
use App\Models\User;
use App\Services\AprovisionamientoEmpresaService;
use App\Support\EmpresaActual;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;

beforeEach(function (): void {
    $this->soporteEntraAEmpresa = false;
    $this->seed([RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class]);
    empresaPrueba(['codigo' => 'agua-norte', 'razon_social' => 'Agua Norte S.A.C.', 'ruc' => '20123456789', 'direccion' => 'Planta Norte']);
});

function personalPlataforma(): User
{
    $usuario = User::factory()->create(['dni' => '70990001', 'estado' => true]);
    $usuario->assignRole(User::ROL_PLATAFORMA);
    $usuario->forceFill(['empresa_id' => null])->saveQuietly();

    return $usuario;
}

function altaEmpresaSur(): array
{
    return [
        'codigo' => 'Agua Sur', 'razon_social' => 'Agua del Sur S.A.C.', 'nombre_comercial' => 'Agua Sur',
        'ruc' => '20999888777', 'direccion' => 'Av. Sur 100',
        'sucursal' => ['codigo' => 'SUR-01', 'nombre' => 'Planta Sur', 'direccion' => 'Av. Sur 100', 'distrito' => 'Chiclayo'],
        'crear_administrador' => '1',
        'administrador' => [
            'usuario' => 'admin.sur', 'email' => 'admin@aguasur.test', 'dni' => '70990002',
            'password' => 'ClaveSegura123', 'password_confirmation' => 'ClaveSegura123',
        ],
    ];
}

it('crea una empresa lista para operar con sucursal, catálogo base y administrador', function (): void {
    $this->actingAs(personalPlataforma())
        ->post(route('plataforma.empresas.store'), altaEmpresaSur())
        ->assertRedirect(route('plataforma.empresas.index'))
        ->assertSessionHas('success');

    $sur = Empresa::query()->where('codigo', 'agua-sur')->firstOrFail();
    $administrador = User::entreEmpresas()->where('email', 'admin@aguasur.test')->firstOrFail();

    app(EmpresaActual::class)->ejecutarComo($sur->id, function () use ($administrador): void {
        expect(Sede::query()->where('es_principal', true)->value('codigo'))->toBe('SUR-01')
            ->and(CategoriaInsumo::query()->count())->toBe(8)
            ->and(TipoEnvase::query()->pluck('codigo')->sort()->values()->all())->toBe(['BIDON_13L', 'BIDON_20L'])
            ->and(Inventario::query()->where('slug', 'envases_planta')->exists())->toBeTrue()
            ->and($administrador->sede?->codigo)->toBe('SUR-01');
    });

    expect($administrador->empresa_id)->toBe($sur->id)
        ->and($administrador->hasRole(AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_EMPRESA))->toBeTrue()
        ->and($administrador->can('modulo usuarios'))->toBeTrue()
        ->and($administrador->can('modulo roles'))->toBeFalse();
});

it('reserva el panel de plataforma al personal de soporte', function (): void {
    app(AprovisionamientoEmpresaService::class)->crear(
        ['codigo' => 'agua-sur', 'razon_social' => 'Agua del Sur S.A.C.', 'ruc' => '20999888777', 'direccion' => 'Av. Sur 100'],
        ['codigo' => 'SUR-01', 'nombre' => 'Planta Sur', 'direccion' => 'Av. Sur 100', 'distrito' => 'Chiclayo'],
        ['usuario' => 'admin.sur', 'email' => 'admin@aguasur.test', 'dni' => '70990002', 'password' => 'ClaveSegura123'],
    );
    $administrador = User::entreEmpresas()->where('email', 'admin@aguasur.test')->firstOrFail();

    $this->actingAs($administrador)->get(route('plataforma.empresas.index'))->assertForbidden();
    $this->actingAs($administrador)->get(route('roles.index'))->assertForbidden();
    $this->actingAs(personalPlataforma())->get(route('plataforma.empresas.index'))
        ->assertOk()
        ->assertSee('Agua del Sur S.A.C.')
        ->assertSee('Agua Norte S.A.C.');
});

it('permite al soporte entrar a una empresa y operar solo con sus datos', function (): void {
    $sur = app(AprovisionamientoEmpresaService::class)->crear(
        ['codigo' => 'agua-sur', 'razon_social' => 'Agua del Sur S.A.C.', 'ruc' => '20999888777', 'direccion' => 'Av. Sur 100'],
        ['codigo' => 'SUR-01', 'nombre' => 'Planta Sur', 'direccion' => 'Av. Sur 100', 'distrito' => 'Chiclayo'],
    );
    Cliente::create(['tipo_cliente' => 'Persona', 'nombre' => 'Cliente Norte', 'documento' => '71110001', 'password' => 'ClaveSegura123', 'estado' => true]);
    app(EmpresaActual::class)->ejecutarComo($sur->id, fn () => Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => 'Cliente Sur', 'documento' => '71110002', 'password' => 'ClaveSegura123', 'estado' => true,
    ]));
    $soporte = personalPlataforma();

    $this->actingAs($soporte)->post(route('plataforma.empresas.entrar', $sur))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas(ResolverEmpresaActual::SESION_EMPRESA, $sur->id);

    $this->actingAs($soporte)->get(route('clientes.index'))
        ->assertOk()
        ->assertSee('Modo soporte')
        ->assertSee('Cliente Sur')
        ->assertDontSee('Cliente Norte');

    $this->actingAs($soporte)->delete(route('plataforma.contexto.salir'))
        ->assertSessionMissing(ResolverEmpresaActual::SESION_EMPRESA);
});

it('oculta y protege al personal de plataforma dentro de cada empresa', function (): void {
    $soporte = personalPlataforma();
    $administrador = User::factory()->create(['dni' => '70990003', 'estado' => true]);
    $administrador->assignRole(AprovisionamientoEmpresaService::rolAdministradorEmpresa());

    $this->actingAs($administrador)->get(route('usuarios.index', ['vista' => 'todas']))
        ->assertOk()
        ->assertDontSee($soporte->email);
    $this->actingAs($administrador)->get(route('usuarios.edit', $soporte->id))->assertForbidden();
    $this->actingAs($administrador)->post(route('usuarios.store'), [
        'usuario' => 'intruso', 'email' => 'intruso@example.test', 'dni' => '70990004',
        'password' => 'ClaveSegura123', 'password_confirmation' => 'ClaveSegura123',
        'rol' => User::ROL_PLATAFORMA, 'sede_id' => 999,
    ])->assertSessionHasErrors('rol');

    // El soporte sigue resolviéndose dentro de la empresa (p. ej. como responsable de un asiento).
    expect(app(EmpresaActual::class)->ejecutarComo(1, fn () => User::query()->find($soporte->id)?->id))->toBe($soporte->id);
});

it('bloquea el ingreso a empresas desactivadas sin dejar la plataforma sin empresas', function (): void {
    $sur = app(AprovisionamientoEmpresaService::class)->crear(
        ['codigo' => 'agua-sur', 'razon_social' => 'Agua del Sur S.A.C.', 'ruc' => '20999888777', 'direccion' => 'Av. Sur 100'],
        ['codigo' => 'SUR-01', 'nombre' => 'Planta Sur', 'direccion' => 'Av. Sur 100', 'distrito' => 'Chiclayo'],
        ['usuario' => 'admin.sur', 'email' => 'admin@aguasur.test', 'dni' => '70990002', 'password' => 'ClaveSegura123'],
    );
    $administradorSur = User::entreEmpresas()->where('email', 'admin@aguasur.test')->firstOrFail();
    $soporte = personalPlataforma();

    $this->actingAs($soporte)->patch(route('plataforma.empresas.estado', $sur))->assertSessionHas('success');
    expect($sur->refresh()->activo)->toBeFalse();
    $this->actingAs($administradorSur)->get(route('dashboard'))->assertForbidden();

    $this->actingAs($soporte)->patch(route('plataforma.empresas.estado', Empresa::query()->findOrFail(1)))
        ->assertSessionHas('error');
    expect(Empresa::query()->findOrFail(1)->activo)->toBeTrue();
});
