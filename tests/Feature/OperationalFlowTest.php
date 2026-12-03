<?php

use App\Http\Controllers\ClienteController;
use App\Models\Categoria;
use App\Models\CierreCaja;
use App\Models\Cliente;
use App\Models\ConfiguracionPrecio;
use App\Models\Delivery;
use App\Models\DeudaCliente;
use App\Models\DetalleVenta;
use App\Models\Empresa;
use App\Models\Inventario;
use App\Models\LoteProducto;
use App\Models\MedioPagoEmpresa;
use App\Models\Pedido;
use App\Models\Produccion;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\RepartoLote;
use App\Models\Sede;
use App\Models\TarifaProducto;
use App\Models\User;
use App\Models\Venta;
use App\Services\CierreCajaService;
use App\Services\DashboardService;
use App\Services\DeliveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function usuarioOperativo(): User
{
    $sede = Sede::firstOrCreate(
        ['codigo' => 'SEDE-PRUEBA-OPERATIVA'],
        ['nombre' => 'Sede Operativa de Pruebas', 'activo' => true, 'es_principal' => true],
    );

    return User::create([
        'usuario' => 'operador', 'email' => 'operador@example.test', 'dni' => '12345678',
        'password' => 'secret123', 'estado' => true, 'sede_id' => $sede->id,
    ]);
}

function clienteMovil(): Cliente
{
    return Cliente::create([
        'email' => 'cliente@example.test', 'password' => 'secret123', 'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente Prueba', 'documento' => '87654321', 'telefono' => '999999999',
        'direccion' => 'Av. Principal 123', 'condicion_pago' => 'Contado',
        'comprobante_predeterminado' => 'Boleta', 'estado' => true,
    ]);
}

it('ejecuta compra producción pedido móvil entrega y kardex sin confiar en precios del cliente', function () {
    $usuario = usuarioOperativo();
    $cliente = clienteMovil();
    empresaPrueba(['razon_social' => 'Agua Test SAC', 'ruc' => '20123456789', 'direccion' => 'Planta 1']);
    $proveedor = Proveedor::create(['ruc_dni' => '20987654321', 'razon_social' => 'Insumos SAC', 'categoria_insumo' => 'botellones']);
    $tapas = Inventario::create(['nombre_insumo' => 'Tapas', 'slug' => 'tapas', 'unidad_medida' => 'UND', 'stock_actual' => 0, 'precio_unitario' => 0, 'stock_minimo_alerta' => 10]);
    $envasesNuevos = Inventario::create(['nombre_insumo' => 'Envase nuevo 20L', 'slug' => 'envase_nuevo_20l', 'unidad_medida' => 'UND', 'stock_actual' => 0, 'precio_unitario' => 0, 'stock_minimo_alerta' => 10]);

    $this->withoutMiddleware()->actingAs($usuario)
        ->post(route('compras.store'), [
            'proveedor_id' => $proveedor->id, 'tipo_comprobante' => 'FACTURA', 'serie_numero' => 'F001-1',
            'fecha_compra' => now()->toDateString(), 'estado_pago' => 'PAGADO', 'igv' => 0,
            'detalles' => [
                ['inventario_id' => $tapas->id, 'cantidad' => 500, 'costo_unitario' => 0.10],
                ['inventario_id' => $envasesNuevos->id, 'cantidad' => 100, 'costo_unitario' => 8.00],
            ],
        ])->assertRedirect(route('compras.index'));

    expect((float) $tapas->refresh()->stock_actual)->toBe(500.0)
        ->and((float) $envasesNuevos->refresh()->stock_actual)->toBe(100.0)
        ->and((float) Inventario::where('slug', 'envases_planta')->value('stock_actual'))->toBe(100.0);
    $this->assertDatabaseHas('movimientos_envases', ['tipo_movimiento' => 'COMPRA_NUEVO', 'cantidad' => 100]);

    $categoria = Categoria::create(['nombre' => 'Bidones', 'descripcion' => '20 litros', 'estado' => true]);
    $producto = Producto::create([
        'nombreProducto' => 'Bidón 20L', 'estado' => true, 'unidad_medida' => 'UND', 'stock_minimo' => 5,
        'stock' => 0, 'tipoProducto' => 'RETORNABLE', 'incluye_envase' => true, 'categoria_id' => $categoria->id,
    ]);
    $envasesPlanta = Inventario::where('slug', 'envases_planta')->firstOrFail();
    $producto->insumos()->attach([
        $tapas->id => ['cantidad_consumida' => 1],
        $envasesNuevos->id => ['cantidad_consumida' => 1],
    ]);

    $this->post(route('inventarios.abastecer'), [
        'productos' => [$producto->id => [
            'producto_id' => $producto->id, 'cantidad' => 80,
            'mermas' => [['inventario_id' => $tapas->id, 'cantidad' => 2, 'categoria' => 'proceso', 'motivo' => 'Tapas rotas']],
        ]],
        'ph_medido' => 7.2, 'ppm_tds' => 45, 'turbidez_ntu' => 0.2,
    ])->assertRedirect();

    expect((float) $tapas->refresh()->stock_actual)->toBe(418.0)
        ->and((float) $envasesNuevos->refresh()->stock_actual)->toBe(20.0)
        ->and((float) $envasesPlanta->refresh()->stock_actual)->toBe(100.0)
        ->and((int) $producto->refresh()->stock)->toBe(80);
    $this->assertDatabaseHas('historial_inventarios', [
        'tipo_entidad' => 'insumo',
        'entidad_id' => $envasesNuevos->id,
        'tipo_movimiento' => 'egreso',
        'cantidad' => 80,
        'referencia_tipo' => 'PRODUCCION',
    ]);
    $this->assertDatabaseHas('mermas', ['inventario_id' => $tapas->id, 'cantidad' => 2]);
    $this->assertDatabaseCount('detalle_produccions', 2);
    $this->get(route('produccion.materiaprima'))
        ->assertOk()
        ->assertSee('100 UND')
        ->assertSee('Total físico: vacíos y llenos dentro de planta')
        ->assertSee('S/ 8.0000');

    $this->from(route('produccion.index'))->post(route('inventarios.abastecer'), [
        'productos' => [$producto->id => ['producto_id' => $producto->id, 'cantidad' => 21]],
    ])->assertRedirect(route('produccion.index'))
        ->assertSessionHasErrors();
    expect((int) $producto->refresh()->stock)->toBe(80)
        ->and((float) $envasesPlanta->refresh()->stock_actual)->toBe(100.0);

    $config = ConfiguracionPrecio::create(['nombre_version' => 'Vigente', 'limite_unidades' => 10, 'activo' => true, 'fecha_inicio' => now()->subDay()]);
    TarifaProducto::create([
        'configuracion_precio_id' => $config->id, 'producto_id' => $producto->id,
        'precio_planta' => 10, 'precio_delivery' => 12, 'precio_mayor_planta' => 9, 'precio_mayor_delivery' => 11,
    ]);

    // La ruta API se prueba con Sanctum real; el precio enviado por el dispositivo se ignora.
    $this->withMiddleware();
    $token = $cliente->createToken('flutter_app', ['role:cliente'])->plainTextToken;
    $this->app['auth']->forgetGuards();
    $respuesta = $this->withToken($token)->postJson('/api/pedidos/crear', [
        'metodo_pago' => 'efectivo', 'tipo_comprobante' => 'NOTA_VENTA', 'direccion_envio' => 'Av. Principal 123',
        'productos' => [['producto_id' => $producto->id, 'cantidad' => 5, 'precio' => 0.01]],
    ])->assertCreated()->assertJsonPath('data.total', '60.00');
    $pedido = Pedido::findOrFail($respuesta->json('data.id'));
    $pedido->update(['sede_id' => $usuario->sede_id]);
    $this->assertDatabaseHas('tracking_eventos', [
        'pedido_id' => $pedido->id,
        'estado' => 'PENDIENTE',
        'version' => 1,
    ]);

    $this->withoutMiddleware();
    $cajaDelivery = CierreCaja::create([
        'fecha_cierre' => today(), 'turno' => now()->hour < 14 ? 'mañana' : 'tarde',
        'monto_inicial' => 20, 'estado' => 'ABIERTO', 'abierto_at' => now(),
        'total_sistema' => 0, 'total_real_entregado' => 0, 'descuadrado' => 0,
        'user_id' => $usuario->id,
    ]);
    Role::findOrCreate('Repartidor', 'web');
    $usuario->assignRole('Repartidor');
    $loteReparto = app(DeliveryService::class)->asignarLote([$pedido->id], $usuario->id, $usuario->id);
    app(DeliveryService::class)->iniciarLote($loteReparto->id, $usuario->id);
    expect((int) $producto->refresh()->stock)->toBe(75);
    expect((float) $envasesPlanta->refresh()->stock_actual)->toBe(95.0);
    $loteProducto = LoteProducto::query()
        ->where('produccion_id', Produccion::query()->where('producto_id', $producto->id)->value('id'))
        ->firstOrFail();
    expect($pedido->detalles()->first()->lote_producto_id)->toBe($loteProducto->id)
        ->and((float) $loteProducto->refresh()->saldo_actual)->toBe(75.0);
    $this->assertDatabaseHas('historial_inventarios', ['tipo_entidad' => 'producto', 'tipo_movimiento' => 'egreso', 'stock_anterior' => 80, 'stock_posterior' => 75]);
    $this->assertDatabaseHas('movimientos_envases', ['pedido_id' => $pedido->id, 'tipo_movimiento' => 'SALIDA_RUTA', 'cantidad' => 5]);
    $this->assertDatabaseHas('tracking_eventos', [
        'pedido_id' => $pedido->id,
        'estado' => 'EN_RUTA',
        'version' => 3,
    ]);

    app(DeliveryService::class)->avanzar($pedido->id, DeliveryService::ENTREGADO, $usuario->id, [
        'envases_recogidos_vacio' => 0, 'monto_cobrado' => 60,
    ]);
    $this->assertDatabaseHas('ventas', ['pedido_id' => $pedido->id, 'total' => 60, 'cierre_caja_id' => $cajaDelivery->id]);
    $ventaDelivery = Venta::query()->where('pedido_id', $pedido->id)->firstOrFail();
    expect(DetalleVenta::query()->where('venta_id', $ventaDelivery->id)->value('lote_producto_id'))
        ->toBe($loteProducto->id);
    $this->assertDatabaseHas('deliveries', ['pedido_id' => $pedido->id, 'estado' => 'ENTREGADO']);
    $this->assertDatabaseHas('tracking_eventos', [
        'pedido_id' => $pedido->id,
        'estado' => 'ENTREGADO',
        'version' => 4,
    ]);
    expect(Venta::where('pedido_id', $pedido->id)->value('comprobante_disponible_at'))->not->toBeNull();
    expect($cliente->refresh()->envases_en_poder)->toBe(5);

    $this->withMiddleware()->withToken($token)->getJson('/api/mis-comprobantes')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.pdf_path', '/api/ventas/pdf/'.Venta::where('pedido_id', $pedido->id)->value('id'))
        ->assertJsonPath('data.0.canal_distribucion', 'Delivery / Reparto en ruta')
        ->assertJsonPath('data.0.procesado_por', $usuario->usuario);
});

it('restringe pagos móviles a efectivo y medios digitales con operación', function () {
    $cliente = clienteMovil();
    $empresa = empresaPrueba(['razon_social' => 'Agua Test SAC', 'ruc' => '20123456789', 'direccion' => 'Planta 1']);
    foreach ([MedioPagoEmpresa::YAPE, MedioPagoEmpresa::PLIN, MedioPagoEmpresa::TRANSFERENCIA_BANCARIA] as $tipo) {
        MedioPagoEmpresa::create([
            'empresa_id' => $empresa->id,
            'alcance_clave' => 'GENERAL',
            'tipo' => $tipo,
            'activo' => true,
            'titular' => 'Agua Test SAC',
        ]);
    }
    $producto = Producto::create([
        'nombreProducto' => 'Bidón móvil', 'estado' => true, 'unidad_medida' => 'UND',
        'stock_minimo' => 1, 'stock' => 10, 'tipoProducto' => 'RETORNABLE',
    ]);
    $config = ConfiguracionPrecio::create(['nombre_version' => 'Móvil', 'limite_unidades' => 10, 'activo' => true]);
    TarifaProducto::create([
        'configuracion_precio_id' => $config->id, 'producto_id' => $producto->id,
        'precio_planta' => 10, 'precio_delivery' => 12, 'precio_mayor_planta' => 9, 'precio_mayor_delivery' => 11,
    ]);
    $token = $cliente->createToken('flutter_app')->plainTextToken;
    $base = [
        'tipo_comprobante' => 'NOTA_VENTA', 'direccion_envio' => 'Av. Principal 123',
        'productos' => [['producto_id' => $producto->id, 'cantidad' => 1]],
    ];

    $this->withToken($token)->postJson('/api/pedidos/crear', [...$base, 'metodo_pago' => 'credito'])
        ->assertUnprocessable()
        ->assertJsonPath('success', false);
    $this->withToken($token)->postJson('/api/pedidos/crear', [...$base, 'metodo_pago' => 'yape'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('nro_operacion', 'data.errors');
    $this->withToken($token)->post('/api/pedidos/crear', [
        ...$base, 'metodo_pago' => 'yape', 'nro_operacion' => ' ya-001 ',
        'comprobante_pago' => UploadedFile::fake()->image('yape.png'),
    ])->assertCreated()
        ->assertJsonPath('data.metodo_pago', 'BILLETERA_DIGITAL')
        ->assertJsonPath('data.pasarela_pago', 'YAPE')
        ->assertJsonPath('data.nro_operacion', 'YA-001');
    $this->withToken($token)->post('/api/pedidos/crear', [
        ...$base, 'metodo_pago' => 'plin', 'nro_operacion' => 'pl-002',
        'comprobante_pago' => UploadedFile::fake()->image('plin.png'),
    ])->assertCreated()
        ->assertJsonPath('data.metodo_pago', 'BILLETERA_DIGITAL')
        ->assertJsonPath('data.pasarela_pago', 'PLIN')
        ->assertJsonPath('data.nro_operacion', 'PL-002');
    $this->withToken($token)->post('/api/pedidos/crear', [
        ...$base, 'metodo_pago' => 'transferencia', 'nro_operacion' => 'OP-784512',
        'comprobante_pago' => UploadedFile::fake()->image('transferencia.png'),
    ])->assertCreated()
        ->assertJsonPath('data.metodo_pago', 'TRANSFERENCIA')
        ->assertJsonPath('data.pasarela_pago', null);
    $this->withToken($token)->postJson('/api/pedidos/crear', [
        ...$base, 'metodo_pago' => 'plin', 'nro_operacion' => 'NO VÁLIDO',
    ])->assertUnprocessable()->assertJsonValidationErrors('nro_operacion', 'data.errors');
});

it('bloquea el POS sin caja y concilia un turno abierto', function () {
    $usuario = usuarioOperativo();
    $cliente = clienteMovil();
    empresaPrueba(['razon_social' => 'Agua Test SAC', 'ruc' => '20123456789', 'direccion' => 'Planta 1']);
    $producto = Producto::create(['nombreProducto' => 'Botella', 'estado' => true, 'unidad_medida' => 'UND', 'stock_minimo' => 1, 'stock' => 10, 'tipoProducto' => 'DESCARTABLE']);
    $config = ConfiguracionPrecio::create(['nombre_version' => 'Vigente', 'limite_unidades' => 10, 'activo' => true]);
    TarifaProducto::create(['configuracion_precio_id' => $config->id, 'producto_id' => $producto->id, 'precio_planta' => 10, 'precio_delivery' => 12, 'precio_mayor_planta' => 9, 'precio_mayor_delivery' => 11]);
    $this->withoutMiddleware()->actingAs($usuario);
    $turnoActual = now()->hour < 14 ? 'mañana' : 'tarde';

    $payload = ['cliente_id' => $cliente->id, 'tipo_entrega' => 'planta', 'metodoPago' => 'EFECTIVO', 'productos' => [['producto_id' => $producto->id, 'cantidad' => 1]]];
    $this->postJson(route('ventas.store'), $payload)->assertStatus(409);
    $this->post(route('ventas.abrirCaja'), ['turno' => $turnoActual, 'monto_inicial' => 100])->assertRedirect();
    $this->postJson(route('ventas.store'), $payload)->assertCreated();
    $this->getJson(route('ventas.cajaActiva.resumen'))
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.monto_inicial', 100)
        ->assertJsonPath('data.efectivo', 10)
        ->assertJsonPath('data.efectivo_esperado', 110);
    $cajaAbierta = CierreCaja::abierta()->where('user_id', $usuario->id)->firstOrFail();
    $this->post(route('ventas.cierreCaja'), [
        'caja_id_previsualizada' => $cajaAbierta->id,
        'efectivo_esperado_previsualizado' => 109,
        'total_real_entregado' => 110,
    ])->assertRedirect()->assertSessionHas('error');
    expect($cajaAbierta->refresh()->estado)->toBe('ABIERTO');
    $this->post(route('ventas.cierreCaja'), [
        // Estos valores manipulados se ignoran: fecha y turno provienen de la caja abierta.
        'fecha_cierre' => now()->subMonth()->toDateString(),
        'turno' => $turnoActual === 'mañana' ? 'tarde' : 'mañana',
        'caja_id_previsualizada' => $cajaAbierta->id,
        'efectivo_esperado_previsualizado' => 110,
        'total_real_entregado' => 110,
    ])->assertRedirect();
    $cierre = CierreCaja::where('user_id', $usuario->id)->latest('id')->firstOrFail();
    expect($cierre->fecha_cierre->toDateString())->toBe(now('America/Lima')->toDateString())
        ->and($cierre->turno)->toBe($turnoActual)
        ->and($cierre->estado)->toBe('CERRADO')
        ->and($cierre->total_efectivo)->toBe('10.00')
        ->and($cierre->descuadrado)->toBe('0.00');
});

it('registra en el POS los cinco medios nuevos con pasarela y referencia coherentes', function () {
    $usuario = usuarioOperativo();
    $cliente = clienteMovil();
    empresaPrueba(['razon_social' => 'Agua Test SAC', 'ruc' => '20123456789', 'direccion' => 'Planta 1']);
    $producto = Producto::create([
        'nombreProducto' => 'Botella POS', 'estado' => true, 'unidad_medida' => 'UND',
        'stock_minimo' => 1, 'stock' => 20, 'tipoProducto' => 'DESCARTABLE',
    ]);
    $config = ConfiguracionPrecio::create(['nombre_version' => 'POS', 'limite_unidades' => 10, 'activo' => true]);
    TarifaProducto::create([
        'configuracion_precio_id' => $config->id, 'producto_id' => $producto->id,
        'precio_planta' => 10, 'precio_delivery' => 12, 'precio_mayor_planta' => 9, 'precio_mayor_delivery' => 11,
    ]);
    $caja = CierreCaja::create([
        'fecha_cierre' => today(), 'turno' => now()->hour < 14 ? 'mañana' : 'tarde',
        'monto_inicial' => 50, 'estado' => 'ABIERTO', 'abierto_at' => now(),
        'total_sistema' => 0, 'total_real_entregado' => 0, 'descuadrado' => 0, 'user_id' => $usuario->id,
    ]);
    $base = [
        'cliente_id' => $cliente->id, 'tipo_entrega' => 'planta',
        'productos' => [['producto_id' => $producto->id, 'cantidad' => 1]],
    ];

    $this->withoutMiddleware()->actingAs($usuario)
        ->postJson(route('ventas.store'), [...$base, 'metodoPago' => 'YAPE'])
        ->assertUnprocessable()->assertJsonValidationErrors('nro_operacion_pago');
    $this->postJson(route('ventas.store'), [
        ...$base, 'metodoPago' => 'PLIN', 'nro_operacion_pago' => 'NO VÁLIDO',
    ])->assertUnprocessable()->assertJsonValidationErrors('nro_operacion_pago');
    $this->postJson(route('ventas.store'), [
        ...$base, 'metodoPago' => 'CREDITO', 'nro_operacion_pago' => 'OP-IMPROPIA',
    ])->assertUnprocessable()->assertJsonValidationErrors('nro_operacion_pago');

    foreach ([
        ['opcion' => 'EFECTIVO', 'metodo' => 'EFECTIVO', 'pasarela' => null, 'referencia' => null],
        ['opcion' => 'YAPE', 'metodo' => 'BILLETERA_DIGITAL', 'pasarela' => 'YAPE', 'referencia' => 'YA-001'],
        ['opcion' => 'PLIN', 'metodo' => 'BILLETERA_DIGITAL', 'pasarela' => 'PLIN', 'referencia' => 'PL-002'],
        ['opcion' => 'TRANSFERENCIA', 'metodo' => 'TRANSFERENCIA', 'pasarela' => null, 'referencia' => 'TR-003'],
        ['opcion' => 'CREDITO', 'metodo' => 'CREDITO', 'pasarela' => null, 'referencia' => null],
    ] as $pago) {
        $this->postJson(route('ventas.store'), [
            ...$base,
            'metodoPago' => $pago['opcion'],
            'nro_operacion_pago' => $pago['referencia'],
        ])->assertCreated();

        $this->assertDatabaseHas('ventas', [
            'cierre_caja_id' => $caja->id,
            'metodoPago' => $pago['metodo'],
            'pasarela_pago' => $pago['pasarela'],
            'nro_operacion_pago' => $pago['referencia'],
        ]);
    }

    $resumen = app(CierreCajaService::class)->calcularTotales($caja);
    expect($resumen['efectivo'])->toBe(10.0)
        ->and($resumen['yape'])->toBe(10.0)
        ->and($resumen['plin'])->toBe(10.0)
        ->and($resumen['transferencia'])->toBe(10.0)
        ->and($resumen['credito'])->toBe(10.0);

    $this->withViewErrors([])
        ->get(route('ventas.index', ['dia_filtro' => today()->toDateString(), 'turno_filtro' => '']))
        ->assertOk()
        ->assertSee('Yape · Op. YA-001')
        ->assertSee('Plin · Op. PL-002')
        ->assertSee('Transferencia · Ref. TR-003');
});

it('crea una ruta pendiente desde el POS y genera venta caja y salida una sola vez al entregar', function () {
    $operador = usuarioOperativo();
    $repartidor = User::create([
        'usuario' => 'repartidor-pos', 'email' => 'repartidor-pos@example.test', 'dni' => '44557788',
        'password' => 'secret123', 'estado' => true, 'sede_id' => $operador->sede_id,
    ]);
    Role::findOrCreate('Repartidor', 'web');
    $repartidor->assignRole('Repartidor');
    $cliente = clienteMovil();
    $producto = Producto::create([
        'nombreProducto' => 'Bidón POS reparto', 'estado' => true, 'unidad_medida' => 'UND',
        'stock_minimo' => 1, 'stock' => 10, 'tipoProducto' => 'DESCARTABLE',
    ]);
    $config = ConfiguracionPrecio::create([
        'nombre_version' => 'POS reparto', 'limite_unidades' => 10, 'activo' => true,
    ]);
    TarifaProducto::create([
        'configuracion_precio_id' => $config->id, 'producto_id' => $producto->id,
        'precio_planta' => 10, 'precio_delivery' => 12,
        'precio_mayor_planta' => 9, 'precio_mayor_delivery' => 11,
    ]);

    $respuesta = $this->withoutMiddleware()->actingAs($operador)
        ->postJson(route('ventas.store'), [
            'cliente_id' => $cliente->id,
            'tipo_entrega' => 'delivery',
            'tipo_comprobante' => 'NOTA_VENTA',
            'metodoPago' => 'EFECTIVO',
            'direccion_envio' => 'Jr. Los Laureles 456',
            'direccion_alias' => 'Casa',
            'zona_sugerida' => 'Los Laureles',
            'referencia_entrega' => 'Frente al parque',
            'nota_adicional' => 'Llamar antes de llegar',
            'productos' => [['id' => $producto->id, 'cantidad' => 2]],
        ])
        ->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('tipo_operacion', 'pedido_reparto')
        ->assertJsonPath('estado_entrega', DeliveryService::PENDIENTE)
        ->assertJsonPath('lote_id', null)
        ->assertJsonPath('venta_id', null);

    $pedido = Pedido::findOrFail($respuesta->json('pedido_id'));
    $pedido->update(['sede_id' => $operador->sede_id]);

    expect($pedido->origen)->toBe(Pedido::ORIGEN_POS)
        ->and($pedido->creado_por_user_id)->toBe($operador->id)
        ->and($pedido->estado_entrega)->toBe(DeliveryService::PENDIENTE)
        ->and($pedido->referencia_entrega)->toBe('Frente al parque')
        ->and($pedido->total)->toBe('24.00')
        ->and((int) $producto->refresh()->stock)->toBe(10)
        ->and(Venta::where('pedido_id', $pedido->id)->count())->toBe(0)
        ->and(RepartoLote::query()->count())->toBe(0)
        ->and(Delivery::query()->count())->toBe(0);

    $this->assertDatabaseHas('reservas_stock_pedidos', [
        'pedido_id' => $pedido->id,
        'producto_id' => $producto->id,
        'cantidad' => 2,
        'estado' => 'RESERVADA',
    ]);
    $lote = app(DeliveryService::class)->asignarLote(
        [$pedido->id],
        $repartidor->id,
        $operador->id,
        'ABC-123',
    );

    $this->assertDatabaseHas('reparto_lotes', [
        'id' => $lote->id,
        'repartidor_id' => $repartidor->id,
        'vehiculo_placa' => 'ABC-123',
        'estado' => 'asignado',
    ]);
    $this->assertDatabaseHas('deliveries', [
        'pedido_id' => $pedido->id,
        'repartidor_id' => $repartidor->id,
        'estado' => 'ASIGNADO',
    ]);

    $caja = CierreCaja::create([
        'fecha_cierre' => today(), 'turno' => now()->hour < 14 ? 'mañana' : 'tarde',
        'monto_inicial' => 50, 'estado' => 'ABIERTO', 'abierto_at' => now(),
        'total_sistema' => 0, 'total_real_entregado' => 0, 'descuadrado' => 0,
        'user_id' => $operador->id,
    ]);

    app(DeliveryService::class)->iniciarLote($lote->id, $repartidor->id);
    expect((int) $producto->refresh()->stock)->toBe(8)
        ->and(Venta::where('pedido_id', $pedido->id)->count())->toBe(0);

    app(DeliveryService::class)->avanzar(
        $pedido->id,
        DeliveryService::ENTREGADO,
        $repartidor->id,
        ['monto_cobrado' => 24, 'envases_recogidos_vacio' => 0],
    );

    expect((int) $producto->refresh()->stock)->toBe(8)
        ->and(Venta::where('pedido_id', $pedido->id)->count())->toBe(1);
    $this->assertDatabaseHas('ventas', [
        'pedido_id' => $pedido->id,
        'cierre_caja_id' => $caja->id,
        'tipo_entrega' => 'delivery',
        'total' => 24,
    ]);
    $this->assertDatabaseHas('reparto_lotes', ['id' => $lote->id, 'estado' => 'completado']);
    $this->assertDatabaseHas('reservas_stock_pedidos', [
        'pedido_id' => $pedido->id,
        'estado' => 'CONSUMIDA',
    ]);
});

it('genera el consolidado diario desde cierres finalizados sin alterar los turnos', function () {
    $usuario = usuarioOperativo();
    empresaPrueba(['razon_social' => 'Agua Test SAC', 'ruc' => '20123456789', 'direccion' => 'Planta 1']);
    $fecha = today('America/Lima');

    $manana = CierreCaja::create([
        'fecha_cierre' => $fecha, 'turno' => 'mañana', 'monto_inicial' => 50,
        'total_efectivo' => 100, 'total_yape_plin' => 20, 'total_transferencia' => 10,
        'total_credito' => 30, 'total_sistema' => 160, 'total_real_entregado' => 150,
        'descuadrado' => 0, 'estado' => 'CERRADO', 'abierto_at' => $fecha->copy()->setTime(6, 0),
        'cerrado_at' => $fecha->copy()->setTime(14, 0), 'user_id' => $usuario->id,
    ]);
    $tarde = CierreCaja::create([
        'fecha_cierre' => $fecha, 'turno' => 'tarde', 'monto_inicial' => 40,
        'total_efectivo' => 80, 'total_yape_plin' => 30, 'total_transferencia' => 20,
        'total_credito' => 10, 'total_sistema' => 140, 'total_real_entregado' => 119,
        'descuadrado' => -1, 'estado' => 'CERRADO', 'abierto_at' => $fecha->copy()->setTime(14, 1),
        'cerrado_at' => $fecha->copy()->setTime(22, 0), 'user_id' => $usuario->id,
    ]);
    CierreCaja::create([
        'fecha_cierre' => $fecha, 'turno' => 'tarde', 'monto_inicial' => 999,
        'total_sistema' => 0, 'total_real_entregado' => 0, 'descuadrado' => 0,
        'estado' => 'ABIERTO', 'abierto_at' => now(), 'user_id' => User::create([
            'usuario' => 'otro', 'email' => 'otro-cajero@example.test', 'dni' => '11223344',
            'password' => 'secret123', 'estado' => true,
        ])->id,
    ]);

    $consolidado = app(CierreCajaService::class)->consolidarDia($fecha);
    expect($consolidado['cierres'])->toHaveCount(2)
        ->and($consolidado['monto_inicial'])->toBe(90.0)
        ->and($consolidado['efectivo'])->toBe(180.0)
        ->and($consolidado['digital'])->toBe(50.0)
        ->and($consolidado['transferencia'])->toBe(30.0)
        ->and($consolidado['credito'])->toBe(40.0)
        ->and($consolidado['total_sistema'])->toBe(300.0)
        ->and($consolidado['efectivo_esperado'])->toBe(270.0)
        ->and($consolidado['efectivo_contado'])->toBe(269.0)
        ->and($consolidado['descuadre'])->toBe(-1.0);

    $this->withoutMiddleware()->actingAs($usuario)
        ->get(route('ventas.cierreDiarioPdf', ['fecha' => $fecha->toDateString()]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    expect($manana->refresh()->estado)->toBe('CERRADO')
        ->and($tarde->refresh()->estado)->toBe('CERRADO');
});

it('liquida en una sola caja las ventas POS y delivery por cada método de pago', function () {
    $cajero = usuarioOperativo();
    $repartidor = User::create([
        'usuario' => 'repartidor', 'email' => 'repartidor@example.test', 'dni' => '44556677',
        'password' => 'secret123', 'estado' => true,
    ]);
    $cliente = clienteMovil();
    $turno = now()->hour < 14 ? 'mañana' : 'tarde';
    $caja = CierreCaja::create([
        'fecha_cierre' => today(), 'turno' => $turno, 'monto_inicial' => 50,
        'estado' => 'ABIERTO', 'abierto_at' => now()->subMinute(),
        'total_sistema' => 0, 'total_real_entregado' => 0, 'descuadrado' => 0,
        'user_id' => $cajero->id,
    ]);

    foreach ([
        ['usuario' => $cajero, 'metodo' => 'EFECTIVO', 'total' => 30, 'canal' => 'planta'],
        ['usuario' => $repartidor, 'metodo' => 'YAPE', 'total' => 40, 'canal' => 'delivery'],
        ['usuario' => $repartidor, 'metodo' => 'TRANSFERENCIA', 'total' => 50, 'canal' => 'delivery'],
        ['usuario' => $cajero, 'metodo' => 'CREDITO', 'total' => 60, 'canal' => 'planta'],
    ] as $indice => $operacion) {
        Venta::create([
            'fechaVenta' => now(), 'tipo_comprobante' => 'NOTA_VENTA', 'serie' => 'NV01',
            'correlativo' => $indice + 1, 'total' => $operacion['total'],
            'metodoPago' => $operacion['metodo'], 'estadoVenta' => $operacion['metodo'] === 'CREDITO' ? 'PENDIENTE' : 'COMPLETADA',
            'tipo_entrega' => $operacion['canal'], 'cliente_id' => $cliente->id,
            'user_id' => $operacion['usuario']->id, 'cierre_caja_id' => $caja->id,
        ]);
    }

    $this->withoutMiddleware()->actingAs($cajero)
        ->post(route('ventas.cierreCaja'), [
            'fecha_cierre' => today()->toDateString(), 'turno' => $turno,
            'caja_id_previsualizada' => $caja->id,
            'efectivo_esperado_previsualizado' => 80,
            'total_real_entregado' => 80,
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($caja->refresh())
        ->total_efectivo->toBe('30.00')
        ->total_yape_plin->toBe('40.00')
        ->total_transferencia->toBe('50.00')
        ->total_credito->toBe('60.00')
        ->total_sistema->toBe('180.00')
        ->descuadrado->toBe('0.00');

    $this->get(route('ventas.cierrePdf', $caja))->assertOk();
});

it('sincroniza deuda venta pedido y perfil al completar una cobranza', function () {
    $usuario = usuarioOperativo();
    $cliente = clienteMovil();
    $caja = CierreCaja::create([
        'fecha_cierre' => today(),
        'turno' => 'mañana',
        'monto_inicial' => 0,
        'estado' => 'ABIERTO',
        'abierto_at' => now(),
        'total_sistema' => 0,
        'total_real_entregado' => 0,
        'descuadrado' => 0,
        'user_id' => $usuario->id,
        'sede_id' => $usuario->sede_id,
    ]);

    $pedido = Pedido::create([
        'cliente_id' => $cliente->id,
        'codigo_comprobante' => 'PED-000001',
        'metodo_pago' => 'credito',
        'tipo_comprobante' => 'NOTA_VENTA',
        'direccion_envio' => 'Av. Principal 123',
        'estado_pago' => 'credito',
        'estado_entrega' => 'entregado',
        'total' => 80,
    ]);
    $venta = Venta::create([
        'fechaVenta' => now(),
        'tipo_comprobante' => 'NOTA_VENTA',
        'serie' => 'NV01',
        'correlativo' => 1,
        'total' => 80,
        'metodoPago' => 'CREDITO',
        'estadoVenta' => Venta::ESTADO_PENDIENTE,
        'tipo_entrega' => 'delivery',
        'cliente_id' => $cliente->id,
        'user_id' => $usuario->id,
        'pedido_id' => $pedido->id,
        'cierre_caja_id' => $caja->id,
    ]);
    $deuda = DeudaCliente::create([
        'cliente_id' => $cliente->id,
        'venta_id' => $venta->id,
        'monto_original' => 80,
        'saldo' => 80,
        'fecha_limite' => today()->addDays(15),
        'estado' => DeudaCliente::ESTADO_PENDIENTE,
    ]);
    $tokenCliente = $cliente->createToken('flutter_app', ['role:cliente'])->plainTextToken;
    $this->app['auth']->forgetGuards();
    $this->withToken($tokenCliente)->getJson('/api/mis-comprobantes')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $this->app['auth']->forgetGuards();
    $this->app['auth']->shouldUse('web');
    $this->withoutMiddleware()->actingAs($usuario, 'web')
        ->get(route('ventas.ticket', $venta))
        ->assertOk()
        ->assertSee('NOTA DE VENTA INTERNA A CRÉDITO')
        ->assertSee('SALDO PENDIENTE: S/ 80.00');

    $this->withoutMiddleware()->actingAs($usuario)
        ->post(route('ventas.deudas.abonos', $deuda), [
            'monto' => 80,
            'metodo_pago' => 'EFECTIVO',
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $this->assertDatabaseHas('deuda_clientes', [
        'id' => $deuda->id,
        'saldo' => 0,
        'estado' => DeudaCliente::ESTADO_PAGADA,
    ]);
    $this->assertDatabaseHas('ventas', [
        'id' => $venta->id,
        'estadoVenta' => Venta::ESTADO_CANCELADO,
        'metodo_pago_origen' => 'CREDITO',
        'metodoPago' => 'EFECTIVO',
        'cobrado_por_user_id' => $usuario->id,
    ]);
    $this->assertDatabaseHas('pedidos', [
        'id' => $pedido->id,
        'estado_pago' => 'CANCELADO',
        'estado_entrega' => 'entregado',
        'metodo_pago' => 'EFECTIVO',
        'cobrado_por_user_id' => $usuario->id,
    ]);
    $this->assertDatabaseHas('abonos_deuda', [
        'deuda_cliente_id' => $deuda->id,
        'monto' => 80,
    ]);

    $this->app['auth']->forgetGuards();
    $this->app['auth']->shouldUse('web');
    $this->actingAs($usuario, 'web')->get(route('ventas.ticket', $venta))
        ->assertOk()
        ->assertSee('NOTA DE VENTA INTERNA')
        ->assertSee('No es comprobante de pago electrónico')
        ->assertDontSee('COMPROBANTE OFICIAL DE PAGO')
        ->assertSee('Reparto')
        ->assertSee($usuario->usuario)
        ->assertDontSee('Sistema');

    $this->app['auth']->forgetGuards();
    $this->withMiddleware()->withToken($tokenCliente)->getJson('/api/mis-comprobantes')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.estado_pago', Venta::ESTADO_CANCELADO)
        ->assertJsonPath('data.0.metodo_pago', 'EFECTIVO')
        ->assertJsonPath('data.0.canal_distribucion', 'Delivery / Reparto en ruta');

    $perfil = app(ClienteController::class)->show($cliente->fresh());
    expect((float) $perfil->getData()['montoMoraCliente'])->toBe(0.0)
        ->and($perfil->render())->toContain('PAGADO');
});

it('filtra cobranzas por nombre o documento del cliente', function () {
    $usuario = usuarioOperativo();
    $clienteBuscado = clienteMovil();
    $caja = CierreCaja::create([
        'fecha_cierre' => today(), 'turno' => 'mañana', 'monto_inicial' => 0,
        'estado' => 'ABIERTO', 'abierto_at' => now(), 'total_sistema' => 0,
        'total_real_entregado' => 0, 'descuadrado' => 0,
        'user_id' => $usuario->id, 'sede_id' => $usuario->sede_id,
    ]);
    $otroCliente = Cliente::create([
        'email' => 'otro@example.test', 'password' => 'secret123', 'tipo_cliente' => 'Empresa',
        'nombre' => 'Comercial Distinta SAC', 'documento' => '20123456789',
        'condicion_pago' => 'Credito', 'comprobante_predeterminado' => 'Factura', 'estado' => true,
    ]);

    foreach ([$clienteBuscado, $otroCliente] as $indice => $cliente) {
        $venta = Venta::create([
            'fechaVenta' => now(), 'tipo_comprobante' => 'NOTA_VENTA', 'serie' => 'NV01',
            'correlativo' => $indice + 1, 'total' => 50, 'metodoPago' => 'CREDITO',
            'estadoVenta' => Venta::ESTADO_PENDIENTE, 'tipo_entrega' => 'planta',
            'cliente_id' => $cliente->id, 'user_id' => $usuario->id, 'cierre_caja_id' => $caja->id,
        ]);
        DeudaCliente::create([
            'cliente_id' => $cliente->id, 'venta_id' => $venta->id,
            'monto_original' => 50, 'saldo' => 50, 'fecha_limite' => today()->addWeek(),
            'estado' => DeudaCliente::ESTADO_PENDIENTE,
        ]);
    }

    $this->withoutMiddleware()->actingAs($usuario)
        ->get(route('cobranzas.index', ['search' => '87654321']))
        ->assertOk()
        ->assertSee('Cliente Prueba')
        ->assertDontSee('Comercial Distinta SAC')
        ->assertSee('Confirmar registro del cobro')
        ->assertSee('Este pago cancelará completamente el saldo del crédito.')
        ->assertDontSee('¿Confirmas el registro de este cobro?');

    $this->get(route('cobranzas.index', ['search' => 'Comercial Distinta']))
        ->assertOk()
        ->assertSee('Comercial Distinta SAC')
        ->assertDontSee('Cliente Prueba');
});

it('consolida KPIs gerenciales por canal cartera y stock crítico', function () {
    $usuario = usuarioOperativo();
    $cliente = clienteMovil();

    foreach ([['planta', 40], ['delivery', 60]] as $indice => [$canal, $total]) {
        $venta = Venta::create([
            'fechaVenta' => now(), 'tipo_comprobante' => 'NOTA_VENTA', 'serie' => 'NV01',
            'correlativo' => $indice + 1, 'total' => $total, 'metodoPago' => 'CREDITO',
            'estadoVenta' => Venta::ESTADO_PENDIENTE, 'tipo_entrega' => $canal,
            'cliente_id' => $cliente->id, 'user_id' => $usuario->id,
        ]);

        DeudaCliente::create([
            'cliente_id' => $cliente->id, 'venta_id' => $venta->id,
            'monto_original' => $total, 'saldo' => $total,
            'fecha_limite' => $indice === 0 ? today()->subDay() : today()->addDay(),
            'estado' => DeudaCliente::ESTADO_PENDIENTE,
        ]);
    }

    Producto::create([
        'nombreProducto' => 'Bidón crítico', 'estado' => true, 'unidad_medida' => 'UND',
        'stock_minimo' => 10, 'stock' => 4, 'tipoProducto' => 'RETORNABLE',
    ]);
    Inventario::create([
        'nombre_insumo' => 'Tapas críticas', 'slug' => 'tapas-criticas', 'unidad_medida' => 'UND',
        'stock_actual' => 2, 'stock_minimo_alerta' => 20, 'precio_unitario' => 0.10,
    ]);

    $indicadores = app(DashboardService::class)->obtenerIndicadores();

    expect($indicadores['ventasHoy'])->toBe(100.0)
        ->and($indicadores['ventasPorCanal']['planta'])->toBe(40.0)
        ->and($indicadores['ventasPorCanal']['delivery'])->toBe(60.0)
        ->and($indicadores['cartera']['total'])->toBe(100.0)
        ->and($indicadores['cartera']['vencida'])->toBe(40.0)
        ->and($indicadores['productosStockBajo'])->toHaveCount(1)
        ->and($indicadores['insumosStockBajo'])->toHaveCount(1);

    $this->withoutMiddleware()->actingAs($usuario)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Planta S/ 40.00')
        ->assertSee('Reparto S/ 60.00')
        ->assertSee('Tapas críticas');
});
