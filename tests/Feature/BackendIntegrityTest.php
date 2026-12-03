<?php

declare(strict_types=1);

use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\ConfiguracionPrecio;
use App\Models\Inventario;
use App\Models\LoteInventario;
use App\Models\Producto;
use App\Models\ReservaStockPedido;
use App\Models\TarifaProducto;
use App\Models\User;
use App\Services\DeliveryService;
use App\Services\LoteInventarioService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function operadorIntegridad(): User
{
    return User::factory()->create(['estado' => true]);
}

it('mantiene stock lote y kardex sincronizados al registrar una merma independiente', function (): void {
    $usuario = operadorIntegridad();
    $insumo = Inventario::create([
        'nombre_insumo' => 'Tapas para merma',
        'slug' => 'tapas-merma-integridad',
        'unidad_medida' => 'UND',
        'stock_actual' => 0,
        'stock_minimo_alerta' => 1,
        'precio_unitario' => 0.5,
    ]);
    app(LoteInventarioService::class)->registrarIngresoConLote(
        $insumo,
        10,
        'Apertura de prueba',
        'LOTE-MERMA-01',
        $usuario->id,
        0.5,
    );

    $this->withoutMiddleware()->actingAs($usuario)->post(route('produccion.mermas.store'), [
        'inventario_id' => $insumo->id,
        'cantidad' => 2.5,
        'categoria' => 'insumo',
        'motivo' => 'Tapas deterioradas durante el almacenamiento',
    ])->assertRedirect(route('produccion.mermas'));

    expect((float) $insumo->refresh()->stock_actual)->toBe(7.5)
        ->and((float) LoteInventario::where('codigo_lote', 'LOTE-MERMA-01')->value('saldo_actual'))->toBe(7.5);
    $this->assertDatabaseHas('consumos_lotes', ['inventario_id' => $insumo->id, 'tipo' => 'MERMA', 'cantidad' => 2.5]);
    $this->assertDatabaseHas('historial_inventarios', [
        'entidad_id' => $insumo->id,
        'categoria_movimiento' => 'MERMA',
        'stock_posterior' => 7.5,
    ]);
});

it('explica por qué el catálogo está vacío cuando falta configurar tarifas', function (): void {
    $categoria = Categoria::create(['nombre' => 'Catálogo sin tarifa', 'estado' => true]);
    Producto::create([
        'nombreProducto' => 'Producto todavía sin precio',
        'estado' => true,
        'unidad_medida' => 'UND',
        'stock' => 10,
        'stock_minimo' => 1,
        'tipoProducto' => 'bidon_retornable',
        'categoria_id' => $categoria->id,
    ]);

    $this->getJson('/api/catalogo')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data', [])
        ->assertJsonPath('meta.motivo_vacio', 'TARIFA_NO_CONFIGURADA')
        ->assertJsonPath('meta.productos_activos', 1)
        ->assertJsonPath('meta.productos_publicados', 0);
});

it('crea stock inicial de producto únicamente mediante kardex', function (): void {
    $usuario = operadorIntegridad();
    $categoria = Categoria::create(['nombre' => 'Bidones', 'estado' => true]);

    $this->withoutMiddleware()->actingAs($usuario)->post(route('produccion.recetas.store'), [
        'nombreProducto' => 'Bidón de apertura',
        'tipoProducto' => 'bidon_retornable',
        'unidad_medida' => 'Unidades',
        'stock_minimo' => 2,
        'stock' => 8,
        'categoria_id' => $categoria->id,
    ])->assertRedirect(route('produccion.recetas.index'));

    $producto = Producto::where('nombreProducto', 'Bidón de apertura')->firstOrFail();
    expect((int) $producto->stock)->toBe(8)
        ->and($producto->incluye_envase)->toBeFalse();
    $this->assertDatabaseHas('historial_inventarios', [
        'tipo_entidad' => 'producto',
        'entidad_id' => $producto->id,
        'categoria_movimiento' => 'APERTURA',
        'stock_anterior' => 0,
        'stock_posterior' => 8,
        'user_id' => $usuario->id,
    ]);
});

it('publica solamente productos activos con precio delivery vigente', function (): void {
    $categoria = Categoria::create(['nombre' => 'Catálogo seguro', 'estado' => true]);
    $publicable = Producto::create([
        'nombreProducto' => 'Producto publicable', 'estado' => true, 'unidad_medida' => 'UND',
        'stock' => 5, 'stock_minimo' => 1, 'tipoProducto' => 'botella_descartable', 'categoria_id' => $categoria->id,
    ]);
    $inactivo = Producto::create([
        'nombreProducto' => 'Producto oculto', 'estado' => false, 'unidad_medida' => 'UND',
        'stock' => 5, 'stock_minimo' => 1, 'tipoProducto' => 'botella_descartable', 'categoria_id' => $categoria->id,
    ]);
    $sinPrecio = Producto::create([
        'nombreProducto' => 'Producto sin tarifa', 'estado' => true, 'unidad_medida' => 'UND',
        'stock' => 5, 'stock_minimo' => 1, 'tipoProducto' => 'botella_descartable', 'categoria_id' => $categoria->id,
    ]);
    $configuracion = ConfiguracionPrecio::create([
        'nombre_version' => 'Tarifa vigente', 'limite_unidades' => 10, 'activo' => true,
        'fecha_inicio' => today()->subDay(), 'fecha_fin' => today()->addDay(),
    ]);
    foreach ([$publicable, $inactivo] as $producto) {
        TarifaProducto::create([
            'configuracion_precio_id' => $configuracion->id,
            'producto_id' => $producto->id,
            'precio_planta' => 8,
            'precio_delivery' => 10,
            'precio_mayor_planta' => 7,
            'precio_mayor_delivery' => 9,
        ]);
    }

    $respuesta = $this->getJson('/api/catalogo')->assertOk();
    $nombres = collect($respuesta->json('data'))->pluck('productos')->flatten(1)->pluck('nombreProducto');

    expect($nombres->all())->toBe(['Producto publicable'])
        ->and($nombres->contains($inactivo->nombreProducto))->toBeFalse()
        ->and($nombres->contains($sinPrecio->nombreProducto))->toBeFalse();
});

it('reserva stock al crear el pedido y evita la sobreventa antes de salir a ruta', function (): void {
    $operador = operadorIntegridad();
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => 'Cliente reserva', 'documento' => '44556677',
        'email' => 'reserva@example.test', 'password' => 'secret123', 'telefono' => '999999999',
        'direccion' => 'Av. Reserva 123', 'condicion_pago' => 'Contado',
        'comprobante_predeterminado' => 'Boleta', 'estado' => true,
    ]);
    $categoria = Categoria::create(['nombre' => 'Reservas', 'estado' => true]);
    $producto = Producto::create([
        'nombreProducto' => 'Bidón reservado', 'estado' => true, 'unidad_medida' => 'UND',
        'stock' => 5, 'stock_minimo' => 1, 'tipoProducto' => 'bidon_retornable',
        'incluye_envase' => false, 'categoria_id' => $categoria->id,
    ]);
    $configuracion = ConfiguracionPrecio::create([
        'nombre_version' => 'Reserva vigente', 'limite_unidades' => 10, 'activo' => true,
        'fecha_inicio' => today()->subDay(), 'fecha_fin' => today()->addDay(),
    ]);
    TarifaProducto::create([
        'configuracion_precio_id' => $configuracion->id, 'producto_id' => $producto->id,
        'precio_planta' => 8, 'precio_delivery' => 10,
        'precio_mayor_planta' => 7, 'precio_mayor_delivery' => 9,
    ]);
    $token = $cliente->createToken('flutter_app')->plainTextToken;
    $pedido = $this->withToken($token)->postJson('/api/pedidos/crear', [
        'metodo_pago' => 'efectivo', 'tipo_comprobante' => 'NOTA_VENTA',
        'direccion_envio' => 'Av. Reserva 123',
        'productos' => [['producto_id' => $producto->id, 'cantidad' => 4]],
    ])->assertCreated()->json('data');

    expect((int) $producto->refresh()->stock)->toBe(5);
    $this->assertDatabaseHas('reservas_stock_pedidos', [
        'pedido_id' => $pedido['id'], 'producto_id' => $producto->id,
        'cantidad' => 4, 'estado' => ReservaStockPedido::RESERVADA,
    ]);

    $this->getJson('/api/catalogo')
        ->assertOk()
        ->assertJsonPath('data.0.productos.0.id', $producto->id)
        ->assertJsonPath('data.0.productos.0.stock_fisico', 5)
        ->assertJsonPath('data.0.productos.0.stock_reservado', 4)
        ->assertJsonPath('data.0.productos.0.stock', 1)
        ->assertJsonPath('data.0.productos.0.stock_minimo', 1);

    $this->withToken($token)->postJson('/api/pedidos/crear', [
        'metodo_pago' => 'efectivo', 'tipo_comprobante' => 'NOTA_VENTA',
        'direccion_envio' => 'Av. Reserva 123',
        'productos' => [['producto_id' => $producto->id, 'cantidad' => 2]],
    ])->assertUnprocessable()
        ->assertJsonPath('code', 'STOCK_INSUFICIENTE')
        ->assertJsonPath('stock.producto_id', $producto->id)
        ->assertJsonPath('stock.disponible', 1)
        ->assertJsonPath('stock.reservado', 4)
        ->assertJsonPath('data', null);

    Role::findOrCreate('Repartidor', 'web');
    $operador->assignRole('Repartidor');
    $lote = app(DeliveryService::class)->asignarLote([$pedido['id']], $operador->id, $operador->id);
    app(DeliveryService::class)->iniciarLote($lote->id, $operador->id);
    expect((int) $producto->refresh()->stock)->toBe(1);
    $this->assertDatabaseHas('reservas_stock_pedidos', [
        'pedido_id' => $pedido['id'], 'estado' => ReservaStockPedido::CONSUMIDA,
    ]);
});
