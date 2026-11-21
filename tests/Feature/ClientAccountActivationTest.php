<?php

use App\Models\Cliente;
use App\Models\User;
use App\Notifications\ClienteActivationLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function tokenActivacionEnviado(): Closure
{
    return function (ClienteActivationLink $notification): bool {
        $property = new ReflectionProperty($notification, 'token');
        test()->tokenActivacionCliente = $property->getValue($notification);

        return true;
    };
}

it('crea clientes internos sin usar el documento como contraseña y envía activación', function (): void {
    Notification::fake();
    $operador = User::factory()->create();

    $this->withoutMiddleware()->actingAs($operador)->post(route('clientes.store'), [
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente Pendiente',
        'documento' => '74440001',
        'telefono' => '987654321',
        'email' => 'pendiente@example.test',
        'condicion_pago' => 'Contado',
        'comprobante_predeterminado' => 'Boleta',
    ])->assertRedirect(route('clientes.index'))
        ->assertSessionHas('success');

    $cliente = Cliente::query()->where('documento', '74440001')->firstOrFail();
    expect($cliente->acceso_app_estado)->toBe(Cliente::ACCESO_PENDIENTE)
        ->and($cliente->creado_como_express)->toBeTrue()
        ->and(Hash::check($cliente->documento, $cliente->password))->toBeFalse()
        ->and(DB::table('cliente_activation_tokens')->where('cliente_id', $cliente->id)->count())->toBe(1);

    Notification::assertSentOnDemand(ClienteActivationLink::class, tokenActivacionEnviado());
    $registro = DB::table('cliente_activation_tokens')->where('cliente_id', $cliente->id)->first();
    expect($registro->token_hash)->toBe(hash('sha256', test()->tokenActivacionCliente))
        ->and($registro->token_hash)->not->toBe(test()->tokenActivacionCliente);
});

it('activa la cuenta con un enlace de un solo uso y permite iniciar sesión', function (): void {
    Notification::fake();
    $operador = User::factory()->create();

    $this->withoutMiddleware()->actingAs($operador)->post(route('clientes.store'), [
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente Activable',
        'documento' => '74440002',
        'telefono' => '987654322',
        'email' => 'activable@example.test',
        'condicion_pago' => 'Contado',
        'comprobante_predeterminado' => 'Boleta',
    ])->assertRedirect();
    Notification::assertSentOnDemand(ClienteActivationLink::class, tokenActivacionEnviado());

    $cliente = Cliente::query()->where('documento', '74440002')->firstOrFail();
    $this->withMiddleware();
    $this->postJson('/api/login', [
        'perfil' => 'cliente',
        'identificador' => $cliente->documento,
        'password' => $cliente->documento,
    ])->assertForbidden()
        ->assertJsonPath('code', 'CLIENT_ACCOUNT_ACTIVATION_REQUIRED');

    $this->get(route('cliente.activacion.show', ['token' => test()->tokenActivacionCliente]))
        ->assertOk()
        ->assertSee('Crea tu contraseña');

    $payload = [
        'token' => test()->tokenActivacionCliente,
        'password' => 'MiClaveSegura123',
        'password_confirmation' => 'MiClaveSegura123',
    ];
    $this->post(route('cliente.activacion.store'), $payload)
        ->assertRedirect()
        ->assertSessionHas('activation_success');

    expect($cliente->refresh()->acceso_app_estado)->toBe(Cliente::ACCESO_ACTIVO)
        ->and($cliente->acceso_app_activado_at)->not->toBeNull()
        ->and($cliente->email_verified_at)->not->toBeNull()
        ->and(Hash::check('MiClaveSegura123', $cliente->password))->toBeTrue()
        ->and(DB::table('cliente_activation_tokens')->where('cliente_id', $cliente->id)->whereNotNull('used_at')->exists())->toBeTrue();

    $this->post(route('cliente.activacion.store'), $payload)
        ->assertSessionHasErrors('token');

    $this->postJson('/api/login', [
        'perfil' => 'cliente',
        'identificador' => $cliente->documento,
        'password' => 'MiClaveSegura123',
    ])->assertOk()
        ->assertJsonPath('data.role', 'cliente');
});

it('mantiene el alta comercial sin correo pero no habilita acceso móvil', function (): void {
    Notification::fake();
    $operador = User::factory()->create();

    $this->withoutMiddleware()->actingAs($operador)->post(route('clientes.store'), [
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente sin correo',
        'documento' => '74440003',
        'telefono' => '987654323',
        'email' => null,
        'condicion_pago' => 'Contado',
        'comprobante_predeterminado' => 'Boleta',
    ])->assertRedirect()
        ->assertSessionHas('success');

    $cliente = Cliente::query()->where('documento', '74440003')->firstOrFail();
    expect($cliente->acceso_app_estado)->toBe(Cliente::ACCESO_PENDIENTE)
        ->and(DB::table('cliente_activation_tokens')->where('cliente_id', $cliente->id)->exists())->toBeFalse();
    Notification::assertNothingSent();
});

it('reenvia el enlace de activación cuando el cliente lo solicita desde la ayuda', function (): void {
    Notification::fake();
    $operador = User::factory()->create();
    $this->withoutMiddleware()->actingAs($operador)->post(route('clientes.store'), [
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente Reactivo',
        'documento' => '74440006',
        'telefono' => '987654326',
        'email' => 'reactivo@example.test',
        'condicion_pago' => 'Contado',
        'comprobante_predeterminado' => 'Boleta',
    ])->assertRedirect();
    Notification::assertSentOnDemand(ClienteActivationLink::class, tokenActivacionEnviado());
    $cliente = Cliente::query()->where('documento', '74440006')->firstOrFail();

    $this->postJson('/api/cliente/activacion/reenviar', [
        'documento' => '123456789',
        'email' => 'reactivo@example.test',
    ])->assertUnprocessable();

    // El correo final es obligatorio para definir el contacto de trabajo.
    $this->postJson('/api/cliente/activacion/reenviar', [
        'documento' => '74440006',
    ])->assertUnprocessable();

    $this->travel(61)->seconds();
    $this->postJson('/api/cliente/activacion/reenviar', [
        'documento' => '74440006',
        'email' => 'reactivo@example.test',
    ])->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonStructure(['data' => ['reenviado']]);

    expect(DB::table('cliente_activation_tokens')->where('cliente_id', $cliente->id)->whereNull('used_at')->count())->toBe(1);
});

it('reenvia el enlace de activacion al correo final indicado cuando el cliente define su email de trabajo', function (): void {
    Notification::fake();
    $operador = User::factory()->create();
    $this->withoutMiddleware()->actingAs($operador)->post(route('clientes.store'), [
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente Email Final',
        'documento' => '74440007',
        'telefono' => '987654327',
        'email' => 'anterior@example.test',
        'condicion_pago' => 'Contado',
        'comprobante_predeterminado' => 'Boleta',
    ])->assertRedirect();
    $cliente = Cliente::query()->where('documento', '74440007')->firstOrFail();

    $this->travel(61)->seconds();
    $this->postJson('/api/cliente/activacion/reenviar', [
        'documento' => '74440007',
        'email' => 'final-work@example.test',
    ])->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonStructure(['data' => ['reenviado']]);

    expect($cliente->fresh()->email)->toBe('final-work@example.test');
    expect(DB::table('cliente_activation_tokens')->where('cliente_id', $cliente->id)->whereNull('used_at')->count())->toBe(1);
});

it('rechaza un correo final que ya pertenece a otra cuenta', function (): void {
    Notification::fake();
    $operador = User::factory()->create();

    $this->withoutMiddleware()->actingAs($operador)->post(route('clientes.store'), [
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente Dueno Correo',
        'documento' => '74440008',
        'telefono' => '987654328',
        'email' => 'dueno@example.test',
        'condicion_pago' => 'Contado',
        'comprobante_predeterminado' => 'Boleta',
    ])->assertRedirect();

    $this->withoutMiddleware()->actingAs($operador)->post(route('clientes.store'), [
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente Otro Correo',
        'documento' => '74440009',
        'telefono' => '987654329',
        'email' => 'otro@example.test',
        'condicion_pago' => 'Contado',
        'comprobante_predeterminado' => 'Boleta',
    ])->assertRedirect();

    $cliente = Cliente::query()->where('documento', '74440009')->firstOrFail();

    $this->travel(61)->seconds();
    $this->postJson('/api/cliente/activacion/reenviar', [
        'documento' => '74440009',
        'email' => 'dueno@example.test',
    ])->assertStatus(422);

    expect($cliente->fresh()->email)->toBe('otro@example.test');
});

it('no cambia el correo final cuando el reenvio aun esta limitado por throttle', function (): void {
    Notification::fake();
    $operador = User::factory()->create();

    $this->withoutMiddleware()->actingAs($operador)->post(route('clientes.store'), [
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente Throttle',
        'documento' => '74440010',
        'telefono' => '987654330',
        'email' => 'base@example.test',
        'condicion_pago' => 'Contado',
        'comprobante_predeterminado' => 'Boleta',
    ])->assertRedirect();

    $cliente = Cliente::query()->where('documento', '74440010')->firstOrFail();

    // Recién creado ya existe un token vigente: el reenvío debe rechazarse y el
    // correo final no debe cambiar sin que se envíe un nuevo enlace.
    $this->postJson('/api/cliente/activacion/reenviar', [
        'documento' => '74440010',
        'email' => 'nuevo@example.test',
    ])->assertStatus(409);

    expect($cliente->fresh()->email)->toBe('base@example.test');
});

it('no permite usar recuperación de contraseña para saltar una activación pendiente', function (): void {
    Notification::fake();
    Cliente::create([
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente sin activar',
        'documento' => '74440004',
        'email' => 'sin-activar@example.test',
        'password' => 'ClaveAleatoriaNoConocida123',
        'estado' => true,
        'acceso_app_estado' => Cliente::ACCESO_PENDIENTE,
        'creado_como_express' => true,
    ]);

    $this->postJson('/api/password/forgot', [
        'perfil' => 'cliente',
        'email' => 'sin-activar@example.test',
    ])->assertOk();

    expect(DB::table('mobile_password_reset_tokens')->count())->toBe(0);
    Notification::assertNothingSent();
});

it('invalida el enlace anterior cuando cambia el correo pendiente', function (): void {
    Notification::fake();
    $operador = User::factory()->create();

    $this->withoutMiddleware()->actingAs($operador)->post(route('clientes.store'), [
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente Cambio Correo',
        'documento' => '74440005',
        'telefono' => '987654325',
        'email' => 'correo-anterior@example.test',
        'condicion_pago' => 'Contado',
        'comprobante_predeterminado' => 'Boleta',
    ]);
    Notification::assertSentOnDemand(ClienteActivationLink::class, tokenActivacionEnviado());
    $tokenAnterior = test()->tokenActivacionCliente;
    $cliente = Cliente::query()->where('documento', '74440005')->firstOrFail();
    $rol = Role::findOrCreate('Gestor de clientes de prueba', 'web');
    $rol->givePermissionTo(Permission::findOrCreate('modulo clientes', 'web'));
    $operador->assignRole($rol);
    $this->withMiddleware();

    $this->put(route('clientes.update', $cliente), [
        'tipo_cliente' => 'Persona',
        'nombre' => $cliente->nombre,
        'documento' => $cliente->documento,
        'telefono' => $cliente->telefono,
        'email' => 'correo-nuevo@example.test',
        'condicion_pago' => 'Contado',
        'comprobante_predeterminado' => 'Boleta',
        'estado' => true,
    ])->assertRedirect();

    expect($cliente->refresh()->email)->toBe('correo-nuevo@example.test')
        ->and(DB::table('cliente_activation_tokens')->where('token_hash', hash('sha256', $tokenAnterior))->value('used_at'))->not->toBeNull()
        ->and(DB::table('cliente_activation_tokens')->where('cliente_id', $cliente->id)->whereNull('used_at')->count())->toBe(1);

    $this->withMiddleware()->get(route('cliente.activacion.show', ['token' => $tokenAnterior]))
        ->assertOk()
        ->assertSee('Enlace no disponible');
});
