<?php

use App\Models\Cliente;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\ReservaStockPedido;
use App\Models\TrackingEvento;
use App\Models\User;
use App\Services\DeliveryService;
use App\Services\PedidoService;
use App\Services\StockDisponibleService;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

function pedidoReservadoParaCancelar(string $estado = DeliveryService::PENDIENTE): array
{
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => 'Cliente cancelación',
        'documento' => fake()->unique()->numerify('76######'),
        'password' => 'secret123', 'estado' => true,
    ]);
    $producto = Producto::create([
        'nombreProducto' => 'Bidón reservado cancelable', 'estado' => true,
        'unidad_medida' => 'UND', 'stock_minimo' => 1, 'stock' => 12,
        'tipoProducto' => 'DESCARTABLE',
    ]);
    $pedido = Pedido::create([
        'cliente_id' => $cliente->id, 'codigo_comprobante' => 'PED-CANCEL-'.fake()->unique()->numerify('###'),
        'origen' => Pedido::ORIGEN_APP_MOVIL, 'tipo_comprobante' => 'NOTA_VENTA',
        'metodo_pago' => 'EFECTIVO', 'direccion_envio' => 'Destino observado',
        'estado_pago' => 'pendiente', 'estado_entrega' => $estado, 'total' => 40,
    ]);
    $pedido->detalles()->create([
        'producto_id' => $producto->id, 'cantidad' => 4, 'precio' => 10, 'subtotal' => 40,
    ]);
    $reserva = $pedido->reservasStock()->create([
        'producto_id' => $producto->id, 'cantidad' => 4,
        'estado' => ReservaStockPedido::RESERVADA,
    ]);
    $actor = User::factory()->create(['estado' => true]);

    return [$pedido, $producto, $reserva, $actor];
}

it('cancela un pedido pendiente de forma auditable y libera su reserva sin tocar el stock físico', function (): void {
    [$pedido, $producto, $reserva, $actor] = pedidoReservadoParaCancelar();
    $disponibilidad = app(StockDisponibleService::class);
    expect($disponibilidad->disponible($producto))->toBe(8.0);

    app(PedidoService::class)->cancelar(
        $pedido,
        $actor->id,
        'Dirección no válida confirmada con el cliente',
    );

    expect($pedido->refresh()->estado_entrega)->toBe(DeliveryService::CANCELADO)
        ->and($pedido->cancelado_at)->not->toBeNull()
        ->and($pedido->motivo_cancelacion)->toBe('Dirección no válida confirmada con el cliente')
        ->and((float) $producto->refresh()->stock)->toBe(12.0)
        ->and($reserva->refresh()->estado)->toBe(ReservaStockPedido::LIBERADA)
        ->and($reserva->liberada_at)->not->toBeNull()
        ->and($disponibilidad->disponible($producto))->toBe(12.0);

    $evento = TrackingEvento::query()->where('pedido_id', $pedido->id)->latest('id')->firstOrFail();
    expect($evento->estado)->toBe('CANCELADO')
        ->and($evento->mensaje)->toContain('Dirección no válida');
    $this->assertDatabaseHas('actividades', [
        'tipo' => 'pedido', 'titulo' => 'Pedido de reparto cancelado', 'user_id' => $actor->id,
    ]);
});

it('rechaza cancelar desde planificación un pedido que ya no está pendiente', function (): void {
    [$pedido, $producto, $reserva, $actor] = pedidoReservadoParaCancelar(DeliveryService::ASIGNADO);

    expect(fn () => app(PedidoService::class)->cancelar($pedido, $actor->id, 'Intento inválido de cancelación'))
        ->toThrow(ValidationException::class, 'Solo se puede cancelar');

    expect($pedido->refresh()->estado_entrega)->toBe(DeliveryService::ASIGNADO)
        ->and($reserva->refresh()->estado)->toBe(ReservaStockPedido::RESERVADA)
        ->and(app(StockDisponibleService::class)->disponible($producto))->toBe(8.0);
});

it('presenta una cancelación interna con motivo obligatorio en la bandeja pendiente', function (): void {
    [$pedido, , , $actor] = pedidoReservadoParaCancelar();
    Role::findOrCreate('Repartidor', 'web');

    $respuesta = $this->withViewErrors([])->withoutMiddleware()->actingAs($actor)
        ->get(route('pedidos.index', ['estado' => DeliveryService::PENDIENTE]))
        ->assertOk()
        ->assertSee('Descartar')
        ->assertSee('Cancelar pedido')
        ->assertSee('Motivo obligatorio');

    expect($respuesta->getContent())->toContain('Se liberará su reserva de stock');
});
