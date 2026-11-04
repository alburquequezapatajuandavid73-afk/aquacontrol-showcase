<?php

use App\Models\ConfiguracionPlataforma;
use App\Models\Empresa;
use App\Models\Sede;
use App\Models\User;
use App\Services\AparienciaService;
use App\Support\EmpresaActual;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    $this->empresa = empresaPrueba(['codigo' => 'agua-norte', 'razon_social' => 'Agua Norte S.A.C.', 'ruc' => '20123456789', 'direccion' => 'Planta Norte']);
    $this->principal = Sede::create(['codigo' => 'NORTE-01', 'nombre' => 'Planta Norte', 'activo' => true, 'es_principal' => true]);
    $this->secundaria = Sede::create(['codigo' => 'NORTE-02', 'nombre' => 'Sucursal Playa', 'activo' => true]);
});

function operadorConPermisos(Sede $sede, array $permisos, string $dni = '71230001'): User
{
    $usuario = User::factory()->create(['dni' => $dni, 'sede_id' => $sede->id, 'estado' => true]);
    $usuario->givePermissionTo(collect($permisos)->map(fn (string $permiso) => Permission::findOrCreate($permiso, 'web')));

    return $usuario;
}

it('hereda la apariencia de la plataforma a la empresa y de la empresa a la sucursal', function (): void {
    ConfiguracionPlataforma::actual()->update(['apariencia' => ['color_menu' => '#111111', 'bordes' => 'recto']]);
    $this->empresa->update(['apariencia' => ['color_primario' => '#7c3aed', 'modo' => 'oscuro']]);
    $this->secundaria->update(['apariencia' => ['color_primario' => '#16a34a', 'tipografia' => 'Inter']]);
    $servicio = app(AparienciaService::class);

    expect($servicio->resolver($this->empresa))->toMatchArray([
        'color_primario' => '#7c3aed', 'color_menu' => '#111111', 'bordes' => 'recto',
        'modo' => 'oscuro', 'tipografia' => 'Figtree', 'color_acento' => '#22d3ee',
    ])->and($servicio->resolver($this->empresa, $this->secundaria))->toMatchArray([
        'color_primario' => '#16a34a', 'tipografia' => 'Inter', 'modo' => 'oscuro', 'color_menu' => '#111111',
    ]);

    $ajena = Empresa::create(['codigo' => 'otra', 'razon_social' => 'Otra S.A.C.', 'ruc' => '20999888777', 'direccion' => 'Sur']);
    expect($servicio->resolver($ajena, $this->secundaria)['color_primario'])->toBe(AparienciaService::PREDETERMINADA['color_primario']);
});

it('conserva la paleta original cuando no hay personalización', function (): void {
    $servicio = app(AparienciaService::class);
    $css = $servicio->variablesCss(AparienciaService::PREDETERMINADA);

    expect($css)->not->toContain('--ac-primario')
        ->and($css)->toContain('--ac-menu: 16 40 63;')
        ->and($servicio->variablesCss([...AparienciaService::PREDETERMINADA, 'color_primario' => '#7c3aed']))
        ->toContain('--ac-primario-700: 124 58 237;');
});

it('permite a la empresa personalizar solo lo que necesita y lo aplica en el panel', function (): void {
    $administrador = operadorConPermisos($this->principal, ['modulo empresa', 'modulo dashboard']);

    $this->actingAs($administrador)->put(route('apariencia.update'), [
        'apariencia' => ['color_primario' => '#7C3AED', 'color_acento' => '#f59e0b', 'color_menu' => '#000000', 'modo' => '', 'tipografia' => 'Poppins', 'bordes' => 'suave'],
        'heredar' => ['color_primario' => '0', 'color_acento' => '0', 'color_menu' => '1'],
    ])->assertRedirect(route('apariencia.edit'));

    expect($this->empresa->refresh()->apariencia)->toBe([
        'color_primario' => '#7c3aed', 'color_acento' => '#f59e0b', 'tipografia' => 'Poppins', 'bordes' => 'suave',
    ]);

    $this->actingAs($administrador)->get(route('apariencia.edit'))
        ->assertOk()
        ->assertSee('--ac-primario-700: 124 58 237;', false)
        ->assertSee('family=Poppins', false)
        ->assertSee('"suave"', false);
});

it('aplica la apariencia de la sucursal a quien opera en ella y permite volver al formato de la empresa', function (): void {
    $administrador = operadorConPermisos($this->principal, ['modulo empresa']);
    $cajeroPlaya = operadorConPermisos($this->secundaria, ['modulo empresa'], '71230002');

    $this->actingAs($administrador)->put(route('apariencia.sucursal.update', $this->secundaria), [
        'apariencia' => ['color_primario' => '#16a34a', 'modo' => 'oscuro'],
        'heredar' => ['color_primario' => '0', 'color_acento' => '1', 'color_menu' => '1'],
    ])->assertRedirect(route('apariencia.edit'));

    $this->actingAs($cajeroPlaya)->get(route('apariencia.edit'))->assertSee('--ac-primario-700: 22 163 74;', false)->assertSee('"oscuro"', false);
    $this->actingAs($administrador)->get(route('apariencia.edit'))->assertDontSee('--ac-primario-700: 22 163 74;', false);

    $this->actingAs($administrador)->delete(route('apariencia.sucursal.destroy', $this->secundaria))->assertRedirect();
    expect($this->secundaria->refresh()->apariencia)->toBeNull();
});

it('rechaza colores inválidos y sucursales de otra empresa', function (): void {
    $administrador = operadorConPermisos($this->principal, ['modulo empresa']);
    $ajena = Empresa::create(['codigo' => 'otra', 'razon_social' => 'Otra S.A.C.', 'ruc' => '20999888777', 'direccion' => 'Sur']);
    $sedeAjena = app(EmpresaActual::class)->ejecutarComo($ajena->id, fn () => Sede::create(['codigo' => 'OTRA-01', 'nombre' => 'Otra planta', 'activo' => true]));

    $this->actingAs($administrador)->put(route('apariencia.update'), ['apariencia' => ['color_primario' => 'rojo']])
        ->assertSessionHasErrors('apariencia.color_primario');
    $this->actingAs($administrador)->get(route('apariencia.sucursal.edit', $sedeAjena))->assertNotFound();
});

it('reserva la marca de la plataforma al soporte y la muestra en el acceso cuando hay varias empresas', function (): void {
    $administrador = operadorConPermisos($this->principal, ['modulo empresa']);
    $soporte = User::factory()->create(['dni' => '71230003', 'estado' => true]);
    $soporte->assignRole(Role::findOrCreate(User::ROL_PLATAFORMA, 'web'));

    $this->actingAs($administrador)->get(route('plataforma.apariencia.edit'))->assertForbidden();
    $this->actingAs($soporte)->put(route('plataforma.apariencia.update'), [
        'nombre' => 'AguaNet', 'apariencia' => ['color_menu' => '#1e1b4b'], 'heredar' => ['color_menu' => '0'],
    ])->assertRedirect(route('plataforma.apariencia.edit'));
    auth()->logout();

    $this->empresa->update(['nombre_comercial' => 'Agua Norte']);
    $this->get(route('login'))->assertSee('Agua Norte')->assertDontSee('AguaNet');
    Empresa::create(['codigo' => 'otra', 'razon_social' => 'Otra S.A.C.', 'ruc' => '20999888777', 'direccion' => 'Sur']);
    $this->get(route('login'))->assertSee('AguaNet')->assertSee('--ac-menu: 30 27 75;', false);
});
