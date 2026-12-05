<?php

declare(strict_types=1);

use App\Models\HistorialInventario;
use App\Models\Cliente;
use App\Models\LoteProducto;
use App\Models\Merma;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\ReservaStockPedido;
use App\Models\User;
use App\Services\KardexService;
use App\Services\StockDisponibleService;
use App\Support\EmpresaActual;
use Illuminate\Support\Facades\Artisan;

function prepararFaseDProductoVencido(array $producto = [], array $lote = []): array
{
    empresaPrueba(['razon_social' => 'Fase D SAC', 'ruc' => '20600000001']);
    app(EmpresaActual::class)->establecer(1);

    $idUnico = uniqid();
    $usuario = User::factory()->create([
        'usuario' => 'operador.fase.d.'.$idUnico,
        'email' => 'operador.fase.d.'.$idUnico.'@example.test',
        'estado' => true,
        'empresa_id' => 1,
    ]);

    $producto = Producto::create(array_merge([
        'nombreProducto' => 'Bidón Fase D',
        'estado' => true,
        'unidad_medida' => 'UND',
        'stock_minimo' => 0,
        'stock_maximo' => 100,
        'stock' => '4.000',
        'costo_promedio' => '2.5000',
        'tipoProducto' => 'RETORNABLE',
        'incluye_envase' => false,
        'vida_util_dias' => 30,
    ], $producto));

    $lote = LoteProducto::create(array_merge([
        'producto_id' => $producto->id,
        'codigo_lote' => 'FD-'.uniqid(),
        'origen' => LoteProducto::ORIGEN_PRODUCCION,
        'fecha_produccion' => today()->subDays(31),
        'fecha_vencimiento' => today()->subDay(),
        'cantidad_inicial' => '4.000',
        'saldo_actual' => '4.000',
        'costo_unitario' => '2.5000',
        'estado' => LoteProducto::ESTADO_DISPONIBLE,
    ], $lote));

    return [$usuario, $producto, $lote];
}

it('registra merma automática transaccional una sola vez sin doble descuento', function (): void {
    [$usuario, $producto, $lote] = prepararFaseDProductoVencido();
    config(['inventario.merma_producto_vencido_automatica' => true, 'inventario.merma_producto_vencido_user_id' => $usuario->id]);

    Artisan::call('inventario:marcar-vencidos');
    Artisan::call('inventario:marcar-vencidos');

    expect((string) $producto->refresh()->stock)->toBe('0.000')
        ->and((string) $lote->refresh()->saldo_actual)->toBe('0.000')
        ->and($lote->refresh()->estado)->toBe(LoteProducto::ESTADO_VENCIDO)
        ->and(Merma::count())->toBe(1)
        ->and(Merma::first()->motivo)->toBe('Producto vencido')
        ->and(Merma::first()->referencia_tipo)->toBe('MERMA_PRODUCTO_VENCIDO')
        ->and((string) Merma::first()->cantidad)->toBe('4.000')
        ->and(HistorialInventario::where('categoria_movimiento', 'MERMA')->count())->toBe(1);

    $kardex = HistorialInventario::where('categoria_movimiento', 'MERMA')->firstOrFail();
    expect((string) $kardex->cantidad)->toBe('4.000')
        ->and((string) $kardex->stock_anterior)->toBe('4.000')
        ->and((string) $kardex->stock_posterior)->toBe('0.000')
        ->and($kardex->responsable_nombre)->toBe($usuario->usuario)
        ->and(app(KardexService::class)->verificarIntegridad()['valido'])->toBeTrue();
});

it('no da baja automática sin vida útil configurada ni sin fecha de vencimiento ni sin operador', function (): void {
    [$usuario, $producto, $lote] = prepararFaseDProductoVencido(['vida_util_dias' => null]);
    config(['inventario.merma_producto_vencido_user_id' => $usuario->id]);

    Artisan::call('inventario:marcar-vencidos');
    expect((string) $producto->refresh()->stock)->toBe('4.000')
        ->and((string) $lote->refresh()->saldo_actual)->toBe('4.000')
        ->and($lote->refresh()->estado)->toBe(LoteProducto::ESTADO_VENCIDO)
        ->and(Merma::count())->toBe(0);

    [$usuario2, $producto2, $lote2] = prepararFaseDProductoVencido(['nombreProducto' => 'Sin fecha'], ['fecha_vencimiento' => null, 'codigo_lote' => 'SIN-FECHA']);
    config(['inventario.merma_producto_vencido_user_id' => $usuario2->id]);
    Artisan::call('inventario:marcar-vencidos');
    expect((string) $producto2->refresh()->stock)->toBe('4.000')
        ->and((string) $lote2->refresh()->saldo_actual)->toBe('4.000')
        ->and(Merma::count())->toBe(0);

    [, $producto3, $lote3] = prepararFaseDProductoVencido(['nombreProducto' => 'Sin operador']);
    config(['inventario.merma_producto_vencido_user_id' => null]);
    Artisan::call('inventario:marcar-vencidos');
    expect((string) $producto3->refresh()->stock)->toBe('4.000')
        ->and((string) $lote3->refresh()->saldo_actual)->toBe('4.000')
        ->and(Merma::count())->toBe(0);
});

it('no da merma automática con reserva activa y no cancela silenciosamente', function (): void {
    [$usuario, $producto, $lote] = prepararFaseDProductoVencido();
    config(['inventario.merma_producto_vencido_user_id' => $usuario->id]);

    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => 'Cliente reserva', 'documento' => '10000001',
        'email' => 'reserva@example.test', 'password' => 'secret123', 'direccion' => 'Av. Reserva 1',
        'condicion_pago' => 'Contado', 'comprobante_predeterminado' => 'Boleta', 'estado' => true,
    ]);
    $pedido = Pedido::create([
        'cliente_id' => $cliente->id, 'codigo_comprobante' => 'PED-FD-RES',
        'metodo_pago' => 'efectivo', 'tipo_comprobante' => 'NOTA_VENTA', 'direccion_envio' => 'Av. Reserva 1',
        'estado_pago' => 'pendiente', 'estado_entrega' => 'pendiente', 'total' => 2,
    ]);
    $reserva = ReservaStockPedido::create([
        'pedido_id' => $pedido->id,
        'producto_id' => $producto->id,
        'cantidad' => 1,
        'estado' => ReservaStockPedido::RESERVADA,
    ]);

    Artisan::call('inventario:marcar-vencidos');

    expect((string) $producto->refresh()->stock)->toBe('4.000')
        ->and((string) $lote->refresh()->saldo_actual)->toBe('4.000')
        ->and(Merma::count())->toBe(0)
        ->and($reserva->refresh()->estado)->toBe(ReservaStockPedido::RESERVADA);
});

it('revierte todo si stock es insuficiente para la cantidad del lote', function (): void {
    [$usuario, $producto, $lote] = prepararFaseDProductoVencido(['stock' => '3.000']);
    config(['inventario.merma_producto_vencido_user_id' => $usuario->id]);

    Artisan::call('inventario:marcar-vencidos');

    expect((string) $producto->refresh()->stock)->toBe('3.000')
        ->and((string) $lote->refresh()->saldo_actual)->toBe('4.000')
        ->and(Merma::count())->toBe(0)
        ->and(HistorialInventario::where('categoria_movimiento', 'MERMA')->count())->toBe(0);
});

it('bloquea reservar o vender más del stock físico menos reservas menos vencido no procesado', function (): void {
    [, $producto, $lote] = prepararFaseDProductoVencido();
    // stock=4, una unidad reservada, tres en lote vencido sin procesar: disponible=0.
    $lote->update(['saldo_actual' => '3.000']);
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => 'Cliente saldo', 'documento' => '10000002',
        'email' => 'saldo@example.test', 'password' => 'secret123', 'direccion' => 'Av. Saldo 1',
        'condicion_pago' => 'Contado', 'comprobante_predeterminado' => 'Boleta', 'estado' => true,
    ]);
    $pedido = Pedido::create([
        'cliente_id' => $cliente->id, 'codigo_comprobante' => 'PED-FD-SALDO',
        'metodo_pago' => 'efectivo', 'tipo_comprobante' => 'NOTA_VENTA', 'direccion_envio' => 'Av. Saldo 1',
        'estado_pago' => 'pendiente', 'estado_entrega' => 'pendiente', 'total' => 2,
    ]);
    ReservaStockPedido::create([
        'pedido_id' => $pedido->id,
        'producto_id' => $producto->id,
        'cantidad' => 1,
        'estado' => ReservaStockPedido::RESERVADA,
    ]);

    expect(app(StockDisponibleService::class)->disponible($producto->refresh()))->toBe(0.0);
    expect(fn () => app(StockDisponibleService::class)->bloquearYValidar($producto->id, 1))
        ->toThrow(App\Exceptions\StockInsuficienteException::class);
});

it('mantiene precisión decimal en stock, lote, merma y kardex', function (): void {
    [$usuario, $producto, $lote] = prepararFaseDProductoVencido(
        ['stock' => '0.001', 'costo_promedio' => '0.0001'],
        ['cantidad_inicial' => '0.001', 'saldo_actual' => '0.001', 'costo_unitario' => '0.0001'],
    );
    config(['inventario.merma_producto_vencido_user_id' => $usuario->id]);

    Artisan::call('inventario:marcar-vencidos');

    expect((string) $producto->refresh()->stock)->toBe('0.000')
        ->and((string) $lote->refresh()->saldo_actual)->toBe('0.000')
        ->and((string) Merma::firstOrFail()->cantidad)->toBe('0.001');
    $kardex = HistorialInventario::where('categoria_movimiento', 'MERMA')->firstOrFail();
    expect((string) $kardex->cantidad)->toBe('0.001')
        ->and((string) $kardex->stock_anterior)->toBe('0.001')
        ->and((string) $kardex->stock_posterior)->toBe('0.000')
        ->and(app(KardexService::class)->verificarIntegridad()['valido'])->toBeTrue();
});
