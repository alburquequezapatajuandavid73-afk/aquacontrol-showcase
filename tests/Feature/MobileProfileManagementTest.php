<?php

use App\Models\Cliente;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

function clienteParaPerfil(array $atributos = []): Cliente
{
    return Cliente::create(array_merge([
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente Perfil',
        'documento' => '75550001',
        'telefono' => '999888777',
        'email' => 'cliente.perfil@example.test',
        'password' => 'ClaveActual123',
        'estado' => true,
    ], $atributos));
}

function repartidorParaPerfil(array $atributos = []): User
{
    Role::findOrCreate('Repartidor', 'web');
    $usuario = User::factory()->create(array_merge([
        'usuario' => 'Repartidor Perfil',
        'dni' => '75550002',
        'telefono' => '988777666',
        'email' => 'repartidor.perfil@example.test',
        'password' => 'ClaveActual123',
        'estado' => true,
        'vehiculo_placa_predeterminada' => 'ABC-123',
        'capacidad_vehiculo_unidades' => 80,
        'disponible_reparto' => true,
    ], $atributos));
    $usuario->assignRole('Repartidor');

    return $usuario;
}

it('actualiza datos personales del cliente y no admite alterar su identidad o rol', function (): void {
    $cliente = clienteParaPerfil();
    $token = $cliente->createToken('flutter_app', ['role:cliente'])->plainTextToken;

    $this->withToken($token)->patchJson('/api/perfil', [
        'nombre' => 'Cliente Actualizado',
        'email' => $cliente->email,
        'telefono' => '977666555',
        'documento' => '00000000',
        'role' => 'repartidor',
    ])->assertOk()
        ->assertJsonPath('data.usuario.nombre', 'Cliente Actualizado')
        ->assertJsonPath('data.usuario.telefono', '977666555')
        ->assertJsonPath('data.usuario.documento', '75550001')
        ->assertJsonPath('data.usuario.role', 'cliente');

    expect($cliente->fresh()->documento)->toBe('75550001');
});

it('actualiza el whatsapp del cliente manteniendo el teléfono como respaldo cuando son iguales', function (): void {
    $cliente = clienteParaPerfil();
    $token = $cliente->createToken('flutter_app', ['role:cliente'])->plainTextToken;

    $this->withToken($token)->patchJson('/api/perfil', [
        'nombre' => $cliente->nombre,
        'email' => $cliente->email,
        'telefono' => '977666555',
        'telefono_whatsapp' => '977666555',
    ])->assertOk()
        ->assertJsonPath('data.usuario.telefono_whatsapp', null)
        ->assertJsonPath('data.usuario.whatsapp', '977666555');

    expect($cliente->fresh()->telefono_whatsapp)->toBeNull();

    $this->withToken($token)->patchJson('/api/perfil', [
        'nombre' => $cliente->nombre,
        'email' => $cliente->email,
        'telefono' => '977666555',
        'telefono_whatsapp' => '912345678',
    ])->assertOk()
        ->assertJsonPath('data.usuario.telefono_whatsapp', '912345678');

    expect($cliente->fresh()->telefono_whatsapp)->toBe('912345678');

    // Versiones anteriores de la app no envían el campo y conservan el valor guardado.
    $this->app['auth']->forgetGuards();
    $this->withToken($token)->patchJson('/api/perfil', [
        'nombre' => $cliente->fresh()->nombre,
        'email' => $cliente->fresh()->email,
        'telefono' => '977666555',
    ])->assertOk();

    expect($cliente->fresh()->telefono_whatsapp)->toBe('912345678');
});

it('exige la contraseña actual solo cuando se modifica el correo', function (): void {
    $cliente = clienteParaPerfil();
    $token = $cliente->createToken('flutter_app', ['role:cliente'])->plainTextToken;
    $payload = [
        'nombre' => $cliente->nombre,
        'email' => 'correo.nuevo@example.test',
        'telefono' => $cliente->telefono,
    ];

    $this->withToken($token)->patchJson('/api/perfil', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('current_password', 'data.errors');

    $this->app['auth']->forgetGuards();
    $this->withToken($token)->patchJson('/api/perfil', [
        ...$payload,
        'current_password' => 'ClaveActual123',
    ])->assertOk()->assertJsonPath('data.usuario.email', 'correo.nuevo@example.test');
});

it('permite al repartidor editar contacto sin modificar su configuración operativa', function (): void {
    $repartidor = repartidorParaPerfil();
    $token = $repartidor->createToken('flutter_app', ['role:repartidor'])->plainTextToken;

    $this->withToken($token)->patchJson('/api/perfil', [
        'nombre' => 'Luis Repartidor',
        'email' => $repartidor->email,
        'telefono' => '966555444',
        'vehiculo_placa' => 'FALSA-1',
        'capacidad_vehiculo_unidades' => 9999,
        'disponible_reparto' => false,
    ])->assertOk()
        ->assertJsonPath('data.usuario.nombre', 'Luis Repartidor')
        ->assertJsonPath('data.usuario.vehiculo_placa', 'ABC-123')
        ->assertJsonPath('data.usuario.capacidad_vehiculo_unidades', 80)
        ->assertJsonPath('data.usuario.disponible_reparto', true);

    $actual = $repartidor->fresh();
    expect($actual->telefono)->toBe('966555444')
        ->and($actual->vehiculo_placa_predeterminada)->toBe('ABC-123')
        ->and($actual->capacidad_vehiculo_unidades)->toBe(80)
        ->and($actual->disponible_reparto)->toBeTrue();
});

it('cambia la contraseña, conserva el token actual y revoca las demás sesiones', function (): void {
    $cliente = clienteParaPerfil();
    $actual = $cliente->createToken('celular_actual', ['role:cliente']);
    $otro = $cliente->createToken('otro_celular', ['role:cliente']);

    $this->withToken($actual->plainTextToken)->patchJson('/api/perfil/password', [
        'current_password' => 'ClaveActual123',
        'password' => 'NuevaClaveSegura456',
        'password_confirmation' => 'NuevaClaveSegura456',
    ])->assertOk();

    expect(Hash::check('NuevaClaveSegura456', $cliente->fresh()->password))->toBeTrue()
        ->and($actual->accessToken->fresh())->not->toBeNull()
        ->and($otro->accessToken->fresh())->toBeNull();
    $this->assertDatabaseHas('actividades', [
        'tipo' => 'seguridad',
        'titulo' => 'Contraseña móvil actualizada',
    ]);
});

it('rechaza contraseña actual incorrecta y reutilizar la misma contraseña', function (): void {
    $repartidor = repartidorParaPerfil();
    $token = $repartidor->createToken('flutter_app', ['role:repartidor'])->plainTextToken;

    $this->withToken($token)->patchJson('/api/perfil/password', [
        'current_password' => 'Incorrecta123',
        'password' => 'NuevaClaveSegura456',
        'password_confirmation' => 'NuevaClaveSegura456',
    ])->assertUnprocessable()->assertJsonValidationErrors('current_password', 'data.errors');

    $this->app['auth']->forgetGuards();
    $this->withToken($token)->patchJson('/api/perfil/password', [
        'current_password' => 'ClaveActual123',
        'password' => 'ClaveActual123',
        'password_confirmation' => 'ClaveActual123',
    ])->assertUnprocessable()->assertJsonValidationErrors('password', 'data.errors');
});
