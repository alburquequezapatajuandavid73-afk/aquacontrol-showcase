<?php

declare(strict_types=1);

use App\Contracts\FirebaseAccessTokenProvider;
use App\Jobs\NotificarEstadoPedido;
use App\Jobs\PublicarTrackingPedido;
use App\Models\Cliente;
use App\Models\Pedido;
use App\Models\TrackingEvento;
use App\Services\FirebaseCustomTokenService;
use App\Services\FirebasePushService;
use App\Services\FirestoreTrackingPublisher;
use App\Services\TrackingOutboxService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function clienteTracking(): Cliente
{
    return Cliente::create([
        'email' => 'tracking@example.test',
        'password' => 'secret123',
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente Tracking',
        'documento' => '76543210',
        'condicion_pago' => 'Contado',
        'comprobante_predeterminado' => 'Boleta',
        'estado' => true,
    ]);
}

function pedidoTracking(Cliente $cliente): Pedido
{
    return Pedido::create([
        'cliente_id' => $cliente->id,
        'codigo_comprobante' => 'PED-TRACK-001',
        'metodo_pago' => 'efectivo',
        'tipo_comprobante' => 'NOTA_VENTA',
        'direccion_alias' => 'Casa',
        'direccion_envio' => 'Av. Principal 100',
        'referencia_entrega' => 'Portón azul',
        'sede_nombre_entrega' => 'Planta principal',
        'zona_nombre_entrega' => 'Zona centro',
        'distrito_entrega' => 'Ignacio Escudero',
        'latitud_entrega' => -4.846,
        'longitud_entrega' => -80.871,
        'estado_pago' => 'pendiente',
        'estado_entrega' => 'pendiente',
        'total' => 20,
    ]);
}

it('registra el tracking en la misma transacción y lo encola después del commit', function () {
    config(['firebase_tracking.enabled' => true]);
    Queue::fake();
    $pedido = pedidoTracking(clienteTracking());

    DB::transaction(fn () => app(TrackingOutboxService::class)->registrar($pedido, 'pendiente'));

    $evento = TrackingEvento::firstOrFail();
    expect($pedido->refresh()->tracking_version)->toBe(1)
        ->and($evento->estado)->toBe('PENDIENTE')
        ->and($evento->paso_activo)->toBe(1)
        ->and($evento->mensaje)->toContain('pedido fue recibido')
        ->and($evento->estado_publicacion)->toBe(TrackingEvento::ENCOLADO);
    Queue::assertPushed(PublicarTrackingPedido::class, fn ($job): bool => $job->eventoId === $evento->id);
});

it('revierte el evento y la versión si falla la operación principal', function () {
    config(['firebase_tracking.enabled' => true]);
    config(['queue.default' => 'database']);
    $pedido = pedidoTracking(clienteTracking());

    try {
        DB::transaction(function () use ($pedido): void {
            app(TrackingOutboxService::class)->registrar($pedido, 'pendiente');
            throw new RuntimeException('Rollback intencional');
        });
    } catch (RuntimeException) {
        // La excepción simula el fallo de la operación principal.
    }

    expect($pedido->refresh()->tracking_version)->toBe(0);
    $this->assertDatabaseCount('tracking_eventos', 0);
    $this->assertDatabaseCount('jobs', 0);
});

it('no vuelve a encolar eventos que ya esperan ser procesados', function () {
    config([
        'firebase_tracking.enabled' => true,
        'firebase_tracking.push_enabled' => true,
    ]);
    Queue::fake();
    $pedido = pedidoTracking(clienteTracking());

    DB::transaction(fn () => app(TrackingOutboxService::class)->registrar($pedido, 'pendiente'));
    Queue::fake();

    $this->artisan('tracking:publicar-pendientes')->assertSuccessful();

    Queue::assertNothingPushed();
    expect(TrackingEvento::firstOrFail()->estado_publicacion)->toBe(TrackingEvento::ENCOLADO)
        ->and(TrackingEvento::firstOrFail()->push_estado)->toBe(TrackingEvento::ENCOLADO);
});

it('omite una notificación atrasada cuando el pedido ya tiene una versión posterior', function () {
    config(['firebase_tracking.push_enabled' => true]);
    Queue::fake();
    $pedido = pedidoTracking(clienteTracking());

    $eventoAnterior = DB::transaction(
        fn () => app(TrackingOutboxService::class)->registrar($pedido, 'pendiente')
    );
    DB::transaction(
        fn () => app(TrackingOutboxService::class)->registrar($pedido->refresh(), 'asignado')
    );

    (new NotificarEstadoPedido($eventoAnterior->id))->handle(app(FirebasePushService::class));

    expect($eventoAnterior->refresh()->push_estado)->toBe(TrackingEvento::OMITIDO)
        ->and($eventoAnterior->push_error)->toContain('versión posterior');
});

it('publica únicamente campos seguros en el documento Firestore del pedido', function () {
    config([
        'firebase_tracking.project_id' => 'ptap-aquacontrol',
        'firebase_tracking.collection' => 'pedido_tracking',
    ]);
    app()->instance(FirebaseAccessTokenProvider::class, new class implements FirebaseAccessTokenProvider
    {
        public function obtener(): string
        {
            return 'token-prueba';
        }
    });
    Http::fake(['firestore.googleapis.com/*' => Http::response(['name' => 'documento'], 200)]);

    $pedido = pedidoTracking(clienteTracking());
    $evento = DB::transaction(fn () => app(TrackingOutboxService::class)->registrar($pedido, 'pendiente'));
    app(FirestoreTrackingPublisher::class)->publicar($evento);

    Http::assertSent(function ($request) use ($pedido): bool {
        $campos = $request->data()['fields'] ?? [];

        return $request->method() === 'PATCH'
            && str_ends_with($request->url(), '/pedido_tracking/'.$pedido->id)
            && ($request->header('Authorization')[0] ?? '') === 'Bearer token-prueba'
            && isset($campos['pedido_id'], $campos['cliente_id'], $campos['tracking_identity'], $campos['estado'], $campos['mensaje'], $campos['version'])
            && ($campos['tracking_identity']['stringValue'] ?? null) === $pedido->trackingIdentity()
            && ($campos['destino']['mapValue']['fields']['direccion']['stringValue'] ?? null) === 'Av. Principal 100'
            && ($campos['destino']['mapValue']['fields']['latitud']['doubleValue'] ?? null) === -4.846
            && ($campos['destino']['mapValue']['fields']['longitud']['doubleValue'] ?? null) === -80.871
            && ! isset($campos['total'], $campos['stock'], $campos['metodo_pago']);
    });
});

it('emite un token Firebase limitado al cliente autenticado', function () {
    $ruta = base_path('app/firebase/service-account.json');
    if (! is_file($ruta)) {
        $this->markTestSkipped('La credencial local de Firebase no está instalada.');
    }
    config(['firebase_tracking.credentials' => $ruta]);

    $cliente = clienteTracking();
    $token = app(FirebaseCustomTokenService::class)->crearPara($cliente);
    $segmentos = explode('.', $token);
    $payloadCodificado = strtr($segmentos[1], '-_', '+/');
    $payloadCodificado .= str_repeat('=', (4 - strlen($payloadCodificado) % 4) % 4);
    $payload = json_decode(base64_decode($payloadCodificado), true, flags: JSON_THROW_ON_ERROR);

    expect($segmentos)->toHaveCount(3)
        ->and($payload['uid'])->toBe('cliente_'.$cliente->id)
        ->and($payload['claims']['cliente_id'])->toBe($cliente->id);
});

it('devuelve en el respaldo Laravel la misma proyección visible que Firestore', function () {
    $cliente = clienteTracking();
    $pedido = pedidoTracking($cliente);
    Sanctum::actingAs($cliente, ['role:cliente']);

    $this->getJson("/api/pedidos/{$pedido->id}/tracking")
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.cliente_id', $cliente->id)
        ->assertJsonPath('data.tracking_identity', $pedido->trackingIdentity())
        ->assertJsonPath('data.estado', 'pendiente')
        ->assertJsonPath('data.mensaje', 'Su pedido fue recibido. El despacho está en proceso.')
        ->assertJsonPath('data.paso_activo', 1)
        ->assertJsonPath('data.version', 0)
        ->assertJsonPath('data.canal', 'DELIVERY')
        ->assertJsonPath('data.destino.alias', 'Casa')
        ->assertJsonPath('data.destino.direccion', 'Av. Principal 100')
        ->assertJsonPath('data.destino.latitud', -4.846)
        ->assertJsonPath('data.destino.longitud', -80.871)
        ->assertJsonStructure(['data' => ['tracking_identity', 'destino', 'actualizado_en']]);
});
