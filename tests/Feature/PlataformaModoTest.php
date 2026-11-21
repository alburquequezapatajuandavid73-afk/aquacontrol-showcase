<?php

use App\Models\ConfiguracionPlataforma;
use App\Models\Empresa;
use App\Models\Sede;
use App\Models\User;
use App\Support\EmpresaActual;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;

beforeEach(function (): void {
    $this->soporteEntraAEmpresa = false;
    $this->seed([RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class]);
    $this->empresa = empresaPrueba([
        'codigo' => 'agua-norte', 'razon_social' => 'Agua Norte S.A.C.', 'nombre_comercial' => 'Agua Norte',
        'ruc' => '20123456789', 'direccion' => 'Planta Norte',
    ]);
    Sede::create(['codigo' => 'NORTE-01', 'nombre' => 'Planta Norte', 'activo' => true, 'es_principal' => true]);
    $this->soporte = User::factory()->create(['usuario' => 'soporte.uno', 'dni' => '70880001', 'estado' => true]);
    $this->soporte->assignRole(User::ROL_PLATAFORMA);
    $this->soporte->forceFill(['empresa_id' => null])->saveQuietly();
});

it('inicia la sesión del soporte en el panel de plataforma', function (): void {
    $this->soporte->forceFill(['password' => 'ClaveSegura123'])->save();

    $this->post(route('login'), ['email' => $this->soporte->email, 'password' => 'ClaveSegura123'])
        ->assertRedirect(route('plataforma.dashboard', absolute: false));
});

it('abre los módulos de la empresa por defecto cuando el soporte no elige empresa', function (): void {
    $this->actingAs($this->soporte)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Modo soporte')
        ->assertSee('Agua Norte')
        ->assertSee('Punto de venta');

    $this->actingAs($this->soporte)->get(route('plataforma.dashboard'))
        ->assertOk()
        ->assertSee('Panel de plataforma')
        ->assertSee('Empresas por ventas del mes')
        ->assertSee('Sin empresa elegida')
        ->assertSee('Punto de venta');
});

it('separa los colores de la plataforma de los de la empresa en soporte', function (): void {
    ConfiguracionPlataforma::actual()->update(['apariencia' => ['color_menu' => '#111827']]);
    $this->empresa->update(['apariencia' => ['color_menu' => '#7c2d12']]);

    $this->actingAs($this->soporte)->get(route('plataforma.dashboard'))
        ->assertSee('--ac-menu: 17 24 39;', false);

    $this->actingAs($this->soporte)->post(route('plataforma.empresas.entrar', $this->empresa));

    $this->actingAs($this->soporte)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Modo soporte')
        ->assertSee('--ac-menu: 124 45 18;', false);
    $this->actingAs($this->soporte)->get(route('plataforma.apariencia.edit'))
        ->assertSee('--ac-menu: 17 24 39;', false);
});

it('permite al soporte abrir y crear sucursales sin elegir empresa', function (): void {
    $this->actingAs($this->soporte)->get(route('empresa.sedes.index'))
        ->assertOk()
        ->assertSee('Planta Norte');

    $this->actingAs($this->soporte)->post(route('empresa.sedes.store'), [
        'codigo' => 'NORTE-02',
        'nombre' => 'Sucursal Norte 2',
        'direccion' => 'Av. Norte 200',
        'distrito' => 'Norte',
        'es_principal' => '0',
    ])->assertRedirect();

    expect(Sede::query()->where('codigo', 'NORTE-02')->exists())->toBeTrue();
});

it('gestiona el equipo de soporte sin exponerlo a las empresas', function (): void {
    $this->soporte->forceFill(['password' => 'ClaveSegura123'])->save();

    $this->actingAs($this->soporte)->post(route('plataforma.equipo.store'), [
        'usuario' => 'soporte.dos', 'email' => 'soporte.dos@plataforma.test', 'dni' => '70880002',
        'password' => 'ClaveSegura123', 'password_confirmation' => 'ClaveSegura123',
        'current_password' => 'ClaveSegura123',
    ])->assertSessionHas('success');

    $nuevo = User::entreEmpresas()->where('usuario', 'soporte.dos')->firstOrFail();
    expect($nuevo->empresa_id)->toBeNull()
        ->and($nuevo->tieneAlcanceGlobal())->toBeTrue();

    $this->actingAs($this->soporte)->patch(route('plataforma.equipo.estado', $this->soporte->id))->assertSessionHas('error');
    $this->actingAs($this->soporte)->patch(route('plataforma.equipo.estado', $nuevo->id))->assertSessionHas('success');
    expect($nuevo->refresh()->estado)->toBeFalse();

    $this->actingAs($this->soporte)->get(route('plataforma.equipo.index'))->assertOk()->assertSee('soporte.dos');
});

it('permite al soporte devolver una empresa al formato de la plataforma', function (): void {
    $this->empresa->update(['apariencia' => ['color_primario' => '#7c3aed']]);

    $this->actingAs($this->soporte)->get(route('plataforma.apariencia.edit'))
        ->assertOk()
        ->assertSee('Personalizó: color principal');
    $this->actingAs($this->soporte)->delete(route('plataforma.apariencia.empresa.restablecer', $this->empresa))
        ->assertSessionHas('success');

    expect($this->empresa->refresh()->apariencia)->toBeNull();
});

it('impide al personal de una empresa usar el panel de plataforma', function (): void {
    $administrador = User::factory()->create(['dni' => '70880003', 'estado' => true]);
    $administrador->assignRole('Administrador de empresa');

    foreach (['plataforma.dashboard', 'plataforma.equipo.index', 'plataforma.apariencia.edit'] as $ruta) {
        $this->actingAs($administrador)->get(route($ruta))->assertForbidden();
    }
    expect(Empresa::query()->count())->toBe(1);
});

it('permite al soporte personalizar cualquier empresa y sus sucursales desde su panel', function (): void {
    $sur = Empresa::create(['codigo' => 'agua-sur', 'razon_social' => 'Agua Sur S.A.C.', 'ruc' => '20999888777', 'direccion' => 'Sur']);
    $sedeSur = app(EmpresaActual::class)->ejecutarComo($sur->id, fn () => Sede::create(['codigo' => 'SUR-01', 'nombre' => 'Planta Sur', 'activo' => true]));
    $sedeNorte = Sede::entreEmpresas()->where('codigo', 'NORTE-01')->firstOrFail();

    $this->actingAs($this->soporte)->get(route('plataforma.apariencia.empresa.edit', $sur))
        ->assertOk()
        ->assertSee('Apariencia de Agua Sur S.A.C.')
        ->assertSee('Planta Sur');

    $this->actingAs($this->soporte)->put(route('plataforma.apariencia.empresa.update', $sur), [
        'apariencia' => ['color_primario' => '#be123c', 'modo' => 'oscuro'],
        'heredar' => ['color_primario' => '0', 'color_acento' => '1', 'color_menu' => '1'],
    ])->assertRedirect(route('plataforma.apariencia.empresa.edit', $sur));
    $this->actingAs($this->soporte)->put(route('plataforma.apariencia.sucursal.update', [$sur, $sedeSur->id]), [
        'apariencia' => ['color_menu' => '#14532d'],
        'heredar' => ['color_primario' => '1', 'color_acento' => '1', 'color_menu' => '0'],
    ])->assertRedirect();

    expect($sur->refresh()->apariencia)->toBe(['color_primario' => '#be123c', 'modo' => 'oscuro'])
        ->and($sedeSur->refresh()->apariencia)->toBe(['color_menu' => '#14532d'])
        ->and(ConfiguracionPlataforma::actual()->apariencia)->toBeNull();

    // La sucursal debe pertenecer a la empresa indicada en la URL.
    $this->actingAs($this->soporte)->get(route('plataforma.apariencia.sucursal.edit', [$sur, $sedeNorte->id]))->assertNotFound();

    $this->actingAs($this->soporte)->delete(route('plataforma.apariencia.sucursal.restablecer', [$sur, $sedeSur->id]))->assertRedirect();
    expect($sedeSur->refresh()->apariencia)->toBeNull();
});

it('muestra las pantallas de plataforma junto a los módulos de empresa', function (): void {
    $this->actingAs($this->soporte)->post(route('plataforma.empresas.entrar', $this->empresa));

    $this->actingAs($this->soporte)->get(route('plataforma.apariencia.edit'))
        ->assertOk()
        ->assertSee('Empresa abierta en soporte')
        ->assertSee('Módulos de empresa')
        ->assertSee('Punto de venta')
        ->assertDontSee('Seleccionar sede');
});
