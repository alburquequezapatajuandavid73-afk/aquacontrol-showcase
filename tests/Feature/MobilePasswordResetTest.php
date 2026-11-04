<?php

use App\Models\Cliente;
use App\Models\User;
use App\Notifications\MobilePasswordResetCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;

function captureMobileResetCode(): Closure
{
    return function (MobilePasswordResetCode $notification) use (&$code): bool {
        $property = new ReflectionProperty($notification, 'code');
        $code = $property->getValue($notification);
        test()->codeRecuperacion = $code;

        return true;
    };
}

it('envía un código móvil sin almacenarlo en texto plano', function (): void {
    Notification::fake();
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente Recuperación',
        'documento' => '71110001',
        'email' => 'recuperacion@example.test',
        'password' => 'ClaveAnterior123',
        'estado' => true,
    ]);

    $response = $this->postJson('/api/password/forgot', [
        'perfil' => 'cliente',
        'email' => strtoupper($cliente->email),
    ]);

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonMissing(['email' => $cliente->email]);
    Notification::assertSentOnDemand(MobilePasswordResetCode::class, captureMobileResetCode());

    $registro = DB::table('mobile_password_reset_tokens')->first();
    expect($registro->token_hash)->not->toBe(test()->codeRecuperacion)
        ->and(Hash::check(test()->codeRecuperacion, $registro->token_hash))->toBeTrue()
        ->and($registro->expires_at)->not->toBeNull();
});

it('responde igual para una cuenta inexistente y no envía correo', function (): void {
    Notification::fake();

    $this->postJson('/api/password/forgot', [
        'perfil' => 'cliente',
        'email' => 'no-existe@example.test',
    ])->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Si los datos corresponden a una cuenta activa, enviaremos un código de recuperación al correo registrado.');

    Notification::assertNothingSent();
    expect(DB::table('mobile_password_reset_tokens')->count())->toBe(0);
});

it('restablece únicamente el perfil solicitado, revoca tokens y no reutiliza el código', function (): void {
    Notification::fake();
    Role::findOrCreate('Repartidor', 'web');
    $email = 'compartido@example.test';
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => 'Cliente Compartido',
        'documento' => '71110002', 'email' => $email,
        'password' => 'ClaveCliente123', 'estado' => true,
    ]);
    $repartidor = User::factory()->create([
        'email' => $email,
        'dni' => '71110003',
        'password' => 'ClaveRepartidor123',
        'estado' => true,
    ]);
    $repartidor->assignRole('Repartidor');
    $token = $cliente->createToken('flutter_app', ['role:cliente']);

    $this->postJson('/api/password/forgot', ['perfil' => 'cliente', 'email' => $email])->assertOk();
    Notification::assertSentOnDemand(MobilePasswordResetCode::class, captureMobileResetCode());

    $payload = [
        'perfil' => 'cliente',
        'email' => $email,
        'code' => test()->codeRecuperacion,
        'password' => 'NuevaClave1234',
        'password_confirmation' => 'NuevaClave1234',
    ];
    $this->postJson('/api/password/reset', $payload)
        ->assertOk()
        ->assertJsonPath('success', true);

    expect(Hash::check('NuevaClave1234', $cliente->fresh()->password))->toBeTrue()
        ->and(Hash::check('ClaveRepartidor123', $repartidor->fresh()->password))->toBeTrue()
        ->and($token->accessToken->fresh())->toBeNull();
    $this->assertDatabaseHas('actividades', [
        'tipo' => 'seguridad',
        'titulo' => 'Contraseña móvil restablecida',
    ]);

    $this->postJson('/api/password/reset', $payload)
        ->assertUnprocessable()
        ->assertJsonPath('success', false);
});

it('limita intentos erróneos y rechaza códigos vencidos', function (): void {
    Notification::fake();
    Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => 'Cliente Protegido',
        'documento' => '71110004', 'email' => 'protegido@example.test',
        'password' => 'ClaveAnterior123', 'estado' => true,
    ]);

    $this->postJson('/api/password/forgot', [
        'perfil' => 'cliente', 'email' => 'protegido@example.test',
    ])->assertOk();

    $invalido = [
        'perfil' => 'cliente', 'email' => 'protegido@example.test',
        'code' => '000000', 'password' => 'NuevaClave1234',
        'password_confirmation' => 'NuevaClave1234',
    ];
    $this->postJson('/api/password/reset', $invalido)->assertUnprocessable();
    expect(DB::table('mobile_password_reset_tokens')->value('intentos'))->toBe(1);

    DB::table('mobile_password_reset_tokens')->update(['expires_at' => now()->subMinute()]);
    Notification::assertSentOnDemand(MobilePasswordResetCode::class, captureMobileResetCode());
    $invalido['code'] = test()->codeRecuperacion;
    $this->postJson('/api/password/reset', $invalido)->assertUnprocessable();
});
