<?php

use App\Exceptions\IdempotenciaOperacionException;
use App\Models\CierreCaja;
use App\Models\Cliente;
use App\Models\ConfiguracionPrecio;
use App\Models\OperacionIdempotente;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\ReservaStockPedido;
use App\Models\Sede;
use App\Models\TarifaProducto;
use App\Models\User;
use App\Models\Venta;
use App\Services\IdempotenciaOperacionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/** @return array{User, Cliente, Producto, Sede} */
function prepararSeguridadConcurrentePos(int $stock = 5): array
{
    $sede = Sede::create([
        'codigo' => 'SEDE-CONCURRENCIA',
        'nombre' => 'Sede Concurrencia',
        'activo' => true,
        'es_principal' => true,
    ]);
    $operador = User::factory()->create([
        'sede_id' => $sede->id,
        'dni' => '81818181',
        'usuario' => 'operador-concurrencia',
        'estado' => true,
    ]);
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente Concurrencia',
        'documento' => '82828282',
        'telefono' => '988776655',
        'password' => 'secret123',
        'estado' => true,
    ]);
    $producto = Producto::create([
        'nombreProducto' => 'Bidón control concurrente',
        'estado' => true,
        'unidad_medida' => 'UND',
        'stock_minimo' => 1,
        'stock' => $stock,
        'tipoProducto' => 'DESCARTABLE',
    ]);
    $tarifa = ConfiguracionPrecio::create([
        'nombre_version' => 'Tarifa concurrencia POS',
        'limite_unidades' => 10,
        'activo' => true,
    ]);
    TarifaProducto::create([
        'configuracion_precio_id' => $tarifa->id,
        'producto_id' => $producto->id,
        'precio_planta' => 8,
        'precio_delivery' => 10,
        'precio_mayor_planta' => 7,
        'precio_mayor_delivery' => 9,
    ]);
    CierreCaja::create([
        'fecha_cierre' => today(),
        'turno' => now()->hour < 14 ? 'mañana' : 'tarde',
        'monto_inicial' => 0,
        'estado' => 'ABIERTO',
        'abierto_at' => now(),
        'total_sistema' => 0,
        'total_real_entregado' => 0,
        'descuadrado' => 0,
        'user_id' => $operador->id,
        'sede_id' => $sede->id,
    ]);

    return [$operador, $cliente, $producto, $sede];
}

it('rechaza un segundo reclamo mientras la primera solicitud sigue procesándose', function (): void {
    [$operador] = prepararSeguridadConcurrentePos();
    $servicio = app(IdempotenciaOperacionService::class);
    $clave = (string) Str::uuid();
    $payload = ['canal' => 'planta', 'producto_id' => 1, 'cantidad' => 2];

    $primero = $servicio->reclamar($operador, $clave, $payload);
    $capturada = null;

    try {
        $servicio->reclamar($operador, $clave, $payload);
    } catch (IdempotenciaOperacionException $exception) {
        $capturada = $exception;
    }

    expect($primero['respuesta'])->toBeNull()
        ->and($capturada)->toBeInstanceOf(IdempotenciaOperacionException::class)
        ->and($capturada?->codigo)->toBe('IDEMPOTENCY_IN_PROGRESS')
        ->and(OperacionIdempotente::query()->where('clave', $clave)->count())->toBe(1)
        ->and(OperacionIdempotente::query()->where('clave', $clave)->value('estado'))->toBe(OperacionIdempotente::PROCESANDO);
});

it('impide que pedidos competidores reserven más unidades que el stock físico', function (): void {
    [$operador, $cliente, $producto] = prepararSeguridadConcurrentePos(5);
    $base = [
        'cliente_id' => $cliente->id,
        'is_express' => false,
        'tipo_entrega' => 'delivery',
        'tipo_comprobante' => 'NOTA_VENTA',
        'metodoPago' => 'EFECTIVO',
        'direccion_alias' => 'Casa',
        'direccion_envio' => 'Av. Concurrencia 100',
        'zona_sugerida' => 'Sector concurrencia',
    ];

    $primero = $this->withoutMiddleware()->actingAs($operador)->postJson(route('ventas.store'), [
        ...$base,
        'operation_uuid' => (string) Str::uuid(),
        'productos' => [['id' => $producto->id, 'cantidad' => 4]],
    ])->assertCreated();

    $this->withoutMiddleware()->actingAs($operador)->postJson(route('ventas.store'), [
        ...$base,
        'operation_uuid' => (string) Str::uuid(),
        'direccion_alias' => 'Negocio',
        'direccion_envio' => 'Av. Concurrencia 200',
        'productos' => [['id' => $producto->id, 'cantidad' => 2]],
    ])->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', "Stock disponible insuficiente para '{$producto->nombreProducto}'. Disponible para vender: 1; reservado para reparto: 4.");

    expect(Pedido::query()->count())->toBe(1)
        ->and(Pedido::query()->firstOrFail()->getKey())->toBe($primero->json('pedido_id'))
        ->and((int) ReservaStockPedido::query()->where('estado', ReservaStockPedido::RESERVADA)->sum('cantidad'))->toBe(4)
        ->and((int) $producto->refresh()->stock)->toBe(5)
        ->and($cliente->direcciones()->count())->toBe(1);
});

it('serializa ventas con claves distintas y evita vender dos veces el mismo saldo', function (): void {
    [$operador, $cliente, $producto] = prepararSeguridadConcurrentePos(5);
    $base = [
        'cliente_id' => $cliente->id,
        'is_express' => false,
        'tipo_entrega' => 'planta',
        'tipo_comprobante' => 'NOTA_VENTA',
        'metodoPago' => 'EFECTIVO',
    ];

    $this->withoutMiddleware()->actingAs($operador)->postJson(route('ventas.store'), [
        ...$base,
        'operation_uuid' => (string) Str::uuid(),
        'productos' => [['id' => $producto->id, 'cantidad' => 4]],
    ])->assertCreated();

    $this->withoutMiddleware()->actingAs($operador)->postJson(route('ventas.store'), [
        ...$base,
        'operation_uuid' => (string) Str::uuid(),
        'productos' => [['id' => $producto->id, 'cantidad' => 2]],
    ])->assertUnprocessable()
        ->assertJsonPath('success', false);

    expect(Venta::query()->count())->toBe(1)
        ->and((int) Venta::query()->withSum('detalles', 'cantidad')->firstOrFail()->detalles_sum_cantidad)->toBe(4)
        ->and((int) $producto->refresh()->stock)->toBe(1);
});

it('reproduce un doble envío por cabecera sin duplicar venta stock ni correlativo', function (): void {
    [$operador, $cliente, $producto] = prepararSeguridadConcurrentePos(8);
    $clave = (string) Str::uuid();
    $payload = [
        'cliente_id' => $cliente->id,
        'is_express' => false,
        'tipo_entrega' => 'planta',
        'tipo_comprobante' => 'NOTA_VENTA',
        'metodoPago' => 'EFECTIVO',
        'productos' => [['id' => $producto->id, 'cantidad' => 3]],
    ];

    $primera = $this->withoutMiddleware()->actingAs($operador)
        ->withHeader('Idempotency-Key', $clave)
        ->postJson(route('ventas.store'), $payload)
        ->assertCreated()
        ->assertHeader('Idempotency-Key', $clave);
    $segunda = $this->withoutMiddleware()->actingAs($operador)
        ->withHeader('Idempotency-Key', $clave)
        ->postJson(route('ventas.store'), $payload)
        ->assertCreated()
        ->assertHeader('Idempotency-Key', $clave)
        ->assertHeader('Idempotency-Replayed', 'true')
        ->assertJsonPath('idempotency_replayed', true);

    $venta = Venta::query()->firstOrFail();
    expect($segunda->json('venta_id'))->toBe($primera->json('venta_id'))
        ->and(Venta::query()->count())->toBe(1)
        ->and($venta->operacion_uuid)->toBe($clave)
        ->and((int) $venta->correlativo)->toBe(1)
        ->and((int) $producto->refresh()->stock)->toBe(5)
        ->and(OperacionIdempotente::query()->where('clave', $clave)->value('estado'))->toBe(OperacionIdempotente::COMPLETADA);
});
