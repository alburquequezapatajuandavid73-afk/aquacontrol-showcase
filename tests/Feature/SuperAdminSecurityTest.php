<?php

declare(strict_types=1);

use App\Models\Actividad;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;

beforeEach(function (): void {
    $this->soporteEntraAEmpresa = false;
    $this->seed([RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class]);

    $this->soporte = User::factory()->create([
        'usuario' => 'soporte.seguridad',
        'dni' => '70990001',
        'estado' => true,
        'password' => 'ClaveSegura123',
    ]);
    $this->soporte->assignRole(User::ROL_PLATAFORMA);
    $this->soporte->forceFill(['empresa_id' => null, 'sede_id' => null])->saveQuietly();
});

function datosNuevoSuperAdmin(): array
{
    return [
        'usuario' => 'soporte.nuevo',
        'email' => 'soporte.nuevo@plataforma.test',
        'dni' => '70990002',
        'password' => 'ClaveSegura123',
        'password_confirmation' => 'ClaveSegura123',
    ];
}

it('exige la contraseña actual para crear otra cuenta de plataforma', function (): void {
    $this->actingAs($this->soporte)
        ->post(route('plataforma.equipo.store'), datosNuevoSuperAdmin())
        ->assertSessionHasErrors('current_password');

    expect(User::entreEmpresas()->where('usuario', 'soporte.nuevo')->exists())->toBeFalse()
        ->and(Actividad::entreEmpresas()->count())->toBe(0);
});

it('rechaza una contraseña actual incorrecta sin crear la cuenta', function (): void {
    $this->actingAs($this->soporte)
        ->post(route('plataforma.equipo.store'), [
            ...datosNuevoSuperAdmin(),
            'current_password' => 'ClaveEquivocada123',
        ])
        ->assertSessionHasErrors('current_password');

    expect(User::entreEmpresas()->where('usuario', 'soporte.nuevo')->exists())->toBeFalse();
});

it('crea la cuenta con la contraseña correcta y registra la auditoría de plataforma', function (): void {
    $this->actingAs($this->soporte)
        ->post(route('plataforma.equipo.store'), [
            ...datosNuevoSuperAdmin(),
            'current_password' => 'ClaveSegura123',
        ])
        ->assertSessionHas('success');

    $nuevo = User::entreEmpresas()->where('usuario', 'soporte.nuevo')->firstOrFail();

    expect($nuevo->empresa_id)->toBeNull()
        ->and($nuevo->sede_id)->toBeNull()
        ->and($nuevo->tieneAlcanceGlobal())->toBeTrue();

    $auditoria = Actividad::entreEmpresas()
        ->where('tipo', 'plataforma')
        ->where('titulo', 'Cuenta de SuperAdmin creada')
        ->latest('id')
        ->first();

    expect($auditoria)->not->toBeNull()
        ->and($auditoria->empresa_id)->toBeNull()
        ->and($auditoria->sede_id)->toBeNull()
        ->and($auditoria->user_id)->toBe($this->soporte->id)
        ->and($auditoria->sujeto_type)->toBe(User::class)
        ->and($auditoria->sujeto_id)->toBe($nuevo->id)
        ->and($auditoria->datos_nuevos['email'])->toBe('soporte.nuevo@plataforma.test');
});

it('audita la desactivación de otra cuenta de plataforma', function (): void {
    $otro = User::factory()->create([
        'usuario' => 'soporte.otro',
        'dni' => '70990003',
        'estado' => true,
    ]);
    $otro->assignRole(User::ROL_PLATAFORMA);
    $otro->forceFill(['empresa_id' => null, 'sede_id' => null])->saveQuietly();

    $this->actingAs($this->soporte)
        ->patch(route('plataforma.equipo.estado', $otro->id))
        ->assertSessionHas('success');

    $auditoria = Actividad::entreEmpresas()
        ->where('titulo', 'Cuenta de SuperAdmin desactivada')
        ->latest('id')
        ->first();

    expect($otro->refresh()->estado)->toBeFalse()
        ->and($auditoria)->not->toBeNull()
        ->and($auditoria->empresa_id)->toBeNull()
        ->and($auditoria->sujeto_id)->toBe($otro->id)
        ->and($auditoria->datos_anteriores['estado'])->toBeTrue()
        ->and($auditoria->datos_nuevos['estado'])->toBeFalse();
});

it('muestra el campo de contraseña actual en el alta de plataforma', function (): void {
    $this->actingAs($this->soporte)
        ->get(route('plataforma.equipo.index'))
        ->assertOk()
        ->assertSee('Tu contraseña actual')
        ->assertSee('name="current_password"', false);
});
