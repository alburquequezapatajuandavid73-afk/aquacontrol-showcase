<?php

declare(strict_types=1);

use App\Contracts\FirebaseAccessTokenProvider;
use App\Jobs\NotificarEstadoPedido;
use App\Models\Cliente;
use App\Models\ClienteDispositivo;
use App\Models\Pedido;
use App\Models\TrackingEvento;
use App\Services\FirebasePushService;
use App\Services\TrackingOutboxService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function clientePush(): Cliente
{
    return Cliente::create([
        'email' => 'push@example.test',
        'password' => 'secret123',
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente Push',
        'documento' => '71234567',
        'condicion_pago' => 'Contado',
        'comprobante_predeterminado' => 'Boleta',
        'estado' => true,
    ]);
}

function pedidoPush(Cliente $cliente): Pedido
{
    return Pedido::create([
        'cliente_id' => $cliente->id,
        'codigo_comprobante' => 'PED-PUSH-001',
        'metodo_pago' => 'efectivo',
        'tipo_comprobante' => 'NOTA_VENTA',
        'direccion_envio' => 'Av. Notificaciones 100',
        'estado_pago' => 'pendiente',
        'estado_entrega' => 'pendiente',
        'total' => 20,
    ]);
}

it('registra y desactiva el token FCM solamente para el cliente autenticado', function () {
    $cliente = clientePush();
    Sanctum::actingAs($cliente, ['role:cliente']);

    $this->postJson('/api/dispositivos/token', [
        'token' => 'token-fcm-instalacion-1',
        'plataforma' => 'android',
        'nombre_dispositivo' => 'Emulador Android',
    ])->assertOk()->assertJsonPath('success', true);

    $this->assertDatabaseHas('cliente_dispositivos', [
        'cliente_id' => $cliente->id,
        'token_hash' => hash('sha256', 'token-fcm-instalacion-1'),
        'activo' => true,
    ]);

    $this->deleteJson('/api/dispositivos/token', ['token' => 'token-fcm-instalacion-1'])
        ->assertOk()
        ->assertJsonPath('success', true);

    $this->assertDatabaseHas('cliente_dispositivos', [
        'token_hash' => hash('sha256', 'token-fcm-instalacion-1'),
        'activo' => false,
    ]);
});

it('encola la notificación push después de confirmar la transacción', function () {
    config(['firebase_tracking.push_enabled' => true]);
    Queue::fake();
    $pedido = pedidoPush(clientePush());

    $evento = DB::transaction(fn () => app(TrackingOutboxService::class)->registrar($pedido, 'pendiente'));

    Queue::assertPushed(NotificarEstadoPedido::class, fn (NotificarEstadoPedido $job): bool => $job->eventoId === $evento->id);
});

it('registra como omitido el aviso cuando el cliente no tiene un dispositivo activo', function () {
    config(['firebase_tracking.push_enabled' => true]);
    Queue::fake();
    $pedido = pedidoPush(clientePush());
    $evento = DB::transaction(fn () => app(TrackingOutboxService::class)->registrar($pedido, 'pendiente'));

    (new NotificarEstadoPedido($evento->id))->handle(app(FirebasePushService::class));

    expect($evento->refresh()->push_estado)->toBe(TrackingEvento::OMITIDO)
        ->and($evento->push_publicado_at)->toBeNull()
        ->and($evento->push_error)->toContain('no tiene un dispositivo activo');
});

it('envía por FCM únicamente datos visuales seguros del pedido', function () {
    config(['firebase_tracking.project_id' => 'ptap-aquacontrol']);
    app()->instance(FirebaseAccessTokenProvider::class, new class implements FirebaseAccessTokenProvider
    {
        public function obtener(): string
        {
            return 'oauth-prueba';
        }
    });
    Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'mensaje-prueba'], 200)]);

    $cliente = clientePush();
    ClienteDispositivo::create([
        'cliente_id' => $cliente->id,
        'token_hash' => hash('sha256', 'token-destino'),
        'token_fcm' => 'token-destino',
        'plataforma' => 'android',
        'activo' => true,
    ]);
    $pedido = pedidoPush($cliente);
    $evento = DB::transaction(fn () => app(TrackingOutboxService::class)->registrar($pedido, 'pendiente'));

    expect(app(FirebasePushService::class)->enviarEstadoPedido($evento))->toBe(1);

    Http::assertSent(function ($request) use ($pedido): bool {
        $mensaje = $request->data()['message'] ?? [];

        return $request->method() === 'POST'
            && str_ends_with($request->url(), '/projects/ptap-aquacontrol/messages:send')
            && ($request->header('Authorization')[0] ?? '') === 'Bearer oauth-prueba'
            && data_get($mensaje, 'data.pedido_id') === (string) $pedido->id
            && data_get($mensaje, 'data.estado') === 'PENDIENTE'
            && data_get($mensaje, 'notification.body') === 'Tu pedido fue recibido.'
            && ! isset($mensaje['total'], $mensaje['stock'], $mensaje['metodo_pago']);
    });
});

it('notifica brevemente la incidencia y aclara que el mismo pedido será reprogramado', function () {
    config(['firebase_tracking.project_id' => 'ptap-aquacontrol']);
    app()->instance(FirebaseAccessTokenProvider::class, new class implements FirebaseAccessTokenProvider
    {
        public function obtener(): string
        {
            return 'oauth-incidencia';
        }
    });
    Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'mensaje-incidencia'], 200)]);
    $cliente = clientePush();
    ClienteDispositivo::create([
        'cliente_id' => $cliente->id, 'token_hash' => hash('sha256', 'token-incidencia'),
        'token_fcm' => 'token-incidencia', 'plataforma' => 'android', 'activo' => true,
    ]);
    $pedido = pedidoPush($cliente);
    $mensaje = 'Se reportó la rotura de 3 unidades. Prepararemos la reposición del pedido completo sin costo adicional.';
    $evento = DB::transaction(fn () => app(TrackingOutboxService::class)->registrar(
        $pedido,
        'reprogramacion_pendiente',
        $mensaje,
    ));

    app(FirebasePushService::class)->enviarEstadoPedido($evento);

    Http::assertSent(fn ($request): bool => data_get($request->data(), 'message.notification.title') === 'Pedido por reprogramar'
        && data_get($request->data(), 'message.notification.body') === $mensaje
        && data_get($request->data(), 'message.data.estado') === 'REPROGRAMACION_PENDIENTE');
});
