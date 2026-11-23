<?php

use App\Http\Controllers\ClienteController;
use App\Models\Cliente;
use App\Models\ClienteDireccion;
use App\Models\ConfiguracionPrecio;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Sede;
use App\Models\TarifaProducto;
use App\Models\User;
use App\Models\ZonaReparto;
use App\Services\ClasificacionTerritorialService;
use App\Services\DeliveryService;
use App\Services\TerritorioRepartoService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

function clienteParaDirecciones(string $documento): Cliente
{
    return Cliente::create([
        'email' => "{$documento}@direcciones.test",
        'password' => 'secret123',
        'tipo_cliente' => 'Persona',
        'nombre' => "Cliente {$documento}",
        'documento' => $documento,
        'telefono' => '999999999',
        'condicion_pago' => 'Contado',
        'comprobante_predeterminado' => 'Boleta',
        'estado' => true,
    ]);
}

function territorioParaDirecciones(): array
{
    $sede = Sede::create(['codigo' => 'SEDE-DIR', 'nombre' => 'Sede Direcciones', 'activo' => true]);
    $zona = ZonaReparto::create([
        'sede_id' => $sede->id,
        'codigo' => 'ZONA-DIR',
        'nombre' => 'Zona Direcciones',
        'distrito' => 'Talara',
        'sector' => 'Centro',
        'activo' => true,
    ]);

    return [$sede, $zona];
}

it('deriva la sede desde la zona y mantiene una direccion predeterminada', function (): void {
    [$sede, $zona] = territorioParaDirecciones();
    $cliente = clienteParaDirecciones('70000001');
    $servicio = app(ClasificacionTerritorialService::class);

    $casa = $servicio->crearDireccion($cliente, [
        'alias' => 'Casa', 'direccion' => 'Calle Uno 123', 'referencia' => 'Frente al parque',
        'zona_reparto_id' => $zona->id, 'sede_id' => 999999, 'latitud' => -4.579, 'longitud' => -81.271,
    ]);
    $negocio = $servicio->crearDireccion($cliente, [
        'alias' => 'Negocio', 'direccion' => 'Avenida Dos 450', 'zona_reparto_id' => null,
    ]);

    expect($casa->sede_id)->toBe($sede->id)
        ->and($casa->estado_clasificacion)->toBe(ClienteDireccion::CLASIFICADA)
        ->and($casa->es_predeterminada)->toBeTrue()
        ->and($negocio->sede_id)->toBeNull()
        ->and($negocio->estado_clasificacion)->toBe(ClienteDireccion::SIN_CLASIFICAR)
        ->and($negocio->es_predeterminada)->toBeFalse();

    $servicio->marcarPredeterminada($negocio);
    expect($casa->refresh()->es_predeterminada)->toBeFalse()
        ->and($negocio->refresh()->es_predeterminada)->toBeTrue();

    $servicio->desactivarDireccion($negocio);
    expect($negocio->refresh()->activo)->toBeFalse()
        ->and($casa->refresh()->es_predeterminada)->toBeTrue();
});

it('copia una fotografia de la direccion al pedido movil y protege la pertenencia', function (): void {
    [$sede, $zona] = territorioParaDirecciones();
    $cliente = clienteParaDirecciones('70000002');
    $otro = clienteParaDirecciones('70000003');
    $servicio = app(ClasificacionTerritorialService::class);
    $capturadaAt = now()->subMinutes(2)->startOfSecond();
    $direccion = $servicio->crearDireccion($cliente, [
        'alias' => 'Casa', 'direccion' => 'Jr. Agua 100', 'referencia' => 'Portón azul',
        'zona_reparto_id' => $zona->id,
        'latitud' => -4.5794321, 'longitud' => -81.2715432,
        'precision_metros' => 6.5, 'ubicacion_fuente' => ClienteDireccion::FUENTE_GPS,
        'ubicacion_capturada_at' => $capturadaAt->toISOString(),
    ]);
    $capturadaGuardada = $direccion->refresh()->ubicacion_capturada_at;
    $ajena = $servicio->crearDireccion($otro, [
        'alias' => 'Casa', 'direccion' => 'Calle Ajena 200', 'zona_reparto_id' => $zona->id,
    ]);
    $pendiente = $servicio->crearDireccion($cliente, [
        'alias' => 'Casa de mamá', 'direccion' => 'Calle Nueva 300',
        'referencia' => 'Después del canal', 'zona_sugerida' => 'Sector Nuevo Horizonte',
        'latitud' => -4.5801000, 'longitud' => -81.2721000,
        'ubicacion_fuente' => ClienteDireccion::FUENTE_MAPA,
        'ubicacion_capturada_at' => now()->subMinute()->toISOString(),
    ]);

    $producto = Producto::create([
        'nombreProducto' => 'Bidón prueba', 'estado' => true, 'unidad_medida' => 'UND',
        'stock_minimo' => 1, 'stock' => 20, 'tipoProducto' => 'DESCARTABLE',
    ]);
    $tarifa = ConfiguracionPrecio::create([
        'nombre_version' => 'Tarifa direcciones', 'limite_unidades' => 10,
        'activo' => true, 'fecha_inicio' => now()->subDay(),
    ]);
    TarifaProducto::create([
        'configuracion_precio_id' => $tarifa->id, 'producto_id' => $producto->id,
        'precio_planta' => 8, 'precio_delivery' => 10,
        'precio_mayor_planta' => 7, 'precio_mayor_delivery' => 9,
    ]);

    Sanctum::actingAs($cliente, ['role:cliente']);
    $respuesta = $this->postJson('/api/pedidos/crear', [
        'cliente_direccion_id' => $direccion->id,
        'metodo_pago' => 'efectivo', 'tipo_comprobante' => 'NOTA_VENTA',
        'productos' => [['producto_id' => $producto->id, 'cantidad' => 1]],
    ])->assertCreated();

    $pedido = Pedido::findOrFail($respuesta->json('data.id'));
    expect($pedido->cliente_direccion_id)->toBe($direccion->id)
        ->and($pedido->direccion_alias)->toBe('Casa')
        ->and($pedido->direccion_envio)->toBe('Jr. Agua 100')
        ->and($pedido->referencia_entrega)->toBe('Portón azul')
        ->and($pedido->sede_id)->toBe($sede->id)
        ->and($pedido->sede_nombre_entrega)->toBe($sede->nombre)
        ->and($pedido->zona_reparto_id)->toBe($zona->id)
        ->and($pedido->zona_nombre_entrega)->toBe($zona->nombre)
        ->and($pedido->clasificacion_entrega)->toBe(ClienteDireccion::CLASIFICADA)
        ->and($pedido->latitud_entrega)->toBe('-4.5794321')
        ->and($pedido->longitud_entrega)->toBe('-81.2715432')
        ->and($pedido->precision_entrega_metros)->toBe('6.50')
        ->and($pedido->ubicacion_fuente_entrega)->toBe(ClienteDireccion::FUENTE_GPS)
        ->and($pedido->ubicacion_entrega_capturada_at?->equalTo($capturadaGuardada))->toBeTrue()
        ->and($pedido->estado_verificacion_territorial)->toBe(ClienteDireccion::VERIFICACION_PENDIENTE);

    $respuestaPendiente = $this->postJson('/api/pedidos/crear', [
        'cliente_direccion_id' => $pendiente->id,
        'metodo_pago' => 'efectivo', 'tipo_comprobante' => 'NOTA_VENTA',
        'productos' => [['producto_id' => $producto->id, 'cantidad' => 1]],
    ])->assertCreated()
        ->assertJsonPath('data.requiere_clasificacion', true)
        ->assertJsonPath('message', 'Pedido recibido. La planta confirmará la cobertura antes de asignarlo a reparto.');

    $pedidoPendiente = Pedido::findOrFail($respuestaPendiente->json('data.id'));
    expect($pedidoPendiente->estado_entrega)->toBe(DeliveryService::PENDIENTE)
        ->and($pedidoPendiente->clasificacion_entrega)->toBe(ClienteDireccion::SIN_CLASIFICAR)
        ->and($pedidoPendiente->sede_id)->toBeNull()
        ->and($pedidoPendiente->zona_reparto_id)->toBeNull()
        ->and($pedidoPendiente->latitud_entrega)->toBe('-4.5801000')
        ->and($pedidoPendiente->longitud_entrega)->toBe('-81.2721000')
        ->and($pedidoPendiente->ubicacion_fuente_entrega)->toBe(ClienteDireccion::FUENTE_MAPA)
        ->and($pedidoPendiente->estado_verificacion_territorial)->toBe(ClienteDireccion::VERIFICACION_SIN_ZONA);
    $this->assertDatabaseHas('tracking_eventos', [
        'pedido_id' => $pedidoPendiente->id,
        'estado' => 'PENDIENTE',
        'mensaje' => 'Tu pedido fue recibido. La planta confirmará la cobertura de la dirección antes de asignarlo a reparto.',
    ]);
    $this->getJson("/api/pedidos/{$pedidoPendiente->id}/tracking")
        ->assertOk()
        ->assertJsonPath('data.etiqueta', 'Cobertura por confirmar')
        ->assertJsonPath('data.requiere_clasificacion', true)
        ->assertJsonPath('data.mensaje', 'Tu pedido fue recibido. La planta confirmará la cobertura de la dirección antes de asignarlo a reparto.');

    Role::findOrCreate('Repartidor', 'web');
    $repartidor = User::create([
        'usuario' => 'Repartidor cobertura', 'email' => 'repartidor.cobertura@direcciones.test',
        'dni' => '70999991', 'password' => 'secret123', 'estado' => true,
        'sede_id' => $sede->id, 'disponible_reparto' => true,
    ]);
    $repartidor->assignRole('Repartidor');
    $repartidor->zonasReparto()->attach($zona->id, ['prioridad' => 'PRINCIPAL']);
    expect(fn () => app(DeliveryService::class)->asignarLote(
        [$pedidoPendiente->id],
        $repartidor->id,
        $repartidor->id,
    ))->toThrow(ValidationException::class, 'Clasifica la sede y zona');

    $servicio->actualizarDireccion($direccion, [
        'alias' => 'Casa', 'direccion' => 'Jr. Agua 999', 'zona_reparto_id' => $zona->id,
    ]);
    $sede->update(['nombre' => 'Sede renombrada después']);
    $zona->update(['nombre' => 'Zona renombrada después']);
    $pedido->refresh();
    expect($pedido->direccion_envio)->toBe('Jr. Agua 100')
        ->and($pedido->sede_nombre_entrega)->not->toBe($sede->fresh()->nombre)
        ->and($pedido->zona_nombre_entrega)->not->toBe($zona->fresh()->nombre)
        ->and($pedido->latitud_entrega)->toBe('-4.5794321')
        ->and($pedido->precision_entrega_metros)->toBe('6.50')
        ->and($pedido->ubicacion_fuente_entrega)->toBe(ClienteDireccion::FUENTE_GPS);

    $historial = $this->getJson('/api/mis-pedidos')->assertOk();
    $destinoHistorial = collect($historial->json('data'))
        ->firstWhere('id', $pedido->id)['destino'];
    expect($destinoHistorial['alias'])->toBe('Casa')
        ->and($destinoHistorial['direccion'])->toBe('Jr. Agua 100')
        ->and($destinoHistorial['referencia'])->toBe('Portón azul')
        ->and($destinoHistorial['sede'])->toBe('Sede Direcciones')
        ->and($destinoHistorial['zona'])->toBe('Zona Direcciones')
        ->and($destinoHistorial['latitud'])->toBe(-4.5794321)
        ->and($destinoHistorial['longitud'])->toBe(-81.2715432)
        ->and($destinoHistorial['tiene_coordenadas'])->toBeTrue();

    $this->getJson("/api/pedidos/{$pedido->id}/tracking")
        ->assertOk()
        ->assertJsonPath('data.destino.direccion', 'Jr. Agua 100')
        ->assertJsonPath('data.destino.sede', 'Sede Direcciones')
        ->assertJsonPath('data.destino.zona', 'Zona Direcciones');

    $this->postJson('/api/pedidos/crear', [
        'cliente_direccion_id' => $ajena->id,
        'metodo_pago' => 'efectivo', 'tipo_comprobante' => 'NOTA_VENTA',
        'productos' => [['producto_id' => $producto->id, 'cantidad' => 1]],
    ])->assertUnprocessable()
        ->assertJsonStructure(['data' => ['errors' => ['cliente_direccion_id']]]);
});

it('permite al cliente administrar únicamente sus propias direcciones desde la app', function (): void {
    [, $zona] = territorioParaDirecciones();
    $cliente = clienteParaDirecciones('70000006');
    $otro = clienteParaDirecciones('70000007');
    $ajena = app(ClasificacionTerritorialService::class)->crearDireccion($otro, [
        'alias' => 'Casa', 'direccion' => 'Dirección ajena', 'zona_reparto_id' => $zona->id,
    ]);

    Sanctum::actingAs($cliente, ['role:cliente']);

    $creada = $this->postJson('/api/cliente/direcciones', [
        'alias' => 'Negocio',
        'direccion' => 'Av. Comercio 123',
        'referencia' => 'Local azul',
        'zona_reparto_id' => $zona->id,
        'latitud' => -4.5791234,
        'longitud' => -81.2712345,
        'precision_metros' => 8.45,
        'ubicacion_fuente' => 'gps',
        'ubicacion_capturada_at' => now()->subMinute()->toISOString(),
        'es_predeterminada' => true,
    ])->assertCreated()
        ->assertJsonPath('data.alias', 'Negocio')
        ->assertJsonPath('data.puede_pedir', true)
        ->assertJsonPath('data.latitud', -4.5791234)
        ->assertJsonPath('data.longitud', -81.2712345)
        ->assertJsonPath('data.precision_metros', 8.45)
        ->assertJsonPath('data.ubicacion_fuente', ClienteDireccion::FUENTE_GPS)
        ->assertJsonPath('data.estado_verificacion_territorial', ClienteDireccion::VERIFICACION_PENDIENTE)
        ->assertJsonPath('data.es_predeterminada', true);

    $direccionId = $creada->json('data.id');
    $this->getJson('/api/cliente/direcciones')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $direccionId);

    $this->putJson("/api/cliente/direcciones/{$direccionId}", [
        'alias' => 'Tienda',
        'direccion' => 'Av. Comercio 456',
        'zona_reparto_id' => $zona->id,
        'latitud' => -4.5800000,
        'longitud' => -81.2720000,
        'ubicacion_fuente' => 'MAPA',
        'ubicacion_capturada_at' => now()->toISOString(),
    ])->assertOk()->assertJsonPath('data.alias', 'Tienda');

    $this->assertDatabaseHas('cliente_direcciones', [
        'id' => $direccionId,
        'latitud' => -4.5800000,
        'longitud' => -81.2720000,
        'precision_metros' => null,
        'ubicacion_fuente' => ClienteDireccion::FUENTE_MAPA,
        'estado_verificacion_territorial' => ClienteDireccion::VERIFICACION_PENDIENTE,
    ]);

    $this->putJson("/api/cliente/direcciones/{$ajena->id}", [
        'alias' => 'Manipulada', 'direccion' => 'No debe cambiar', 'zona_reparto_id' => $zona->id,
    ])->assertNotFound();

    $this->deleteJson("/api/cliente/direcciones/{$direccionId}")
        ->assertOk();
    $this->assertDatabaseHas('cliente_direcciones', [
        'id' => $direccionId, 'activo' => false,
    ]);
});

it('rechaza coordenadas incompletas o fuera de rango en direcciones móviles', function (): void {
    [, $zona] = territorioParaDirecciones();
    $cliente = clienteParaDirecciones('70000016');
    Sanctum::actingAs($cliente, ['role:cliente']);

    $this->postJson('/api/cliente/direcciones', [
        'alias' => 'Casa',
        'direccion' => 'Av. Prueba 100',
        'zona_reparto_id' => $zona->id,
        'latitud' => -4.579,
    ])->assertUnprocessable()
        ->assertJsonStructure(['data' => ['errors' => ['longitud']]]);

    $this->postJson('/api/cliente/direcciones', [
        'alias' => 'Casa',
        'direccion' => 'Av. Prueba 100',
        'zona_reparto_id' => $zona->id,
        'latitud' => -91,
        'longitud' => -181,
    ])->assertUnprocessable()
        ->assertJsonStructure(['data' => ['errors' => ['latitud', 'longitud']]]);

    $this->postJson('/api/cliente/direcciones', [
        'alias' => 'Casa',
        'direccion' => 'Av. Prueba 100',
        'zona_reparto_id' => $zona->id,
        'precision_metros' => 10,
        'ubicacion_fuente' => 'GPS',
    ])->assertUnprocessable()
        ->assertJsonStructure(['data' => ['errors' => ['precision_metros', 'ubicacion_fuente']]]);

    $this->postJson('/api/cliente/direcciones', [
        'alias' => 'Casa',
        'direccion' => 'Av. Prueba 100',
        'zona_reparto_id' => $zona->id,
        'latitud' => -4.579,
        'longitud' => -81.271,
        'ubicacion_fuente' => 'GPS',
        'ubicacion_capturada_at' => now()->addHour()->toISOString(),
    ])->assertUnprocessable()
        ->assertJsonStructure(['data' => ['errors' => ['ubicacion_capturada_at']]]);
});

it('guarda una zona no encontrada como pendiente y permite clasificarla después', function (): void {
    [, $zona] = territorioParaDirecciones();
    $cliente = clienteParaDirecciones('70000010');
    Sanctum::actingAs($cliente, ['role:cliente']);

    $pendiente = $this->postJson('/api/cliente/direcciones', [
        'alias' => 'Casa de mamá',
        'direccion' => 'Calle sin cobertura 123',
        'referencia' => 'Después del puente',
        'zona_sugerida' => 'Asentamiento Nuevo Horizonte',
        'es_predeterminada' => true,
    ])->assertCreated()
        ->assertJsonPath('data.estado_clasificacion', ClienteDireccion::SIN_CLASIFICAR)
        ->assertJsonPath('data.ubicacion_fuente', ClienteDireccion::FUENTE_SIN_UBICACION)
        ->assertJsonPath('data.estado_verificacion_territorial', ClienteDireccion::VERIFICACION_SIN_UBICACION)
        ->assertJsonPath('data.puede_pedir', true)
        ->assertJsonPath('data.puede_enviar_pedido', true)
        ->assertJsonPath('data.requiere_clasificacion', true)
        ->assertJsonPath('data.estado_operativo', 'PENDIENTE_CLASIFICACION')
        ->assertJsonPath('data.mensaje_cobertura', 'Puedes enviar el pedido. La planta confirmará la cobertura antes de asignarlo a reparto.');

    $direccionId = $pendiente->json('data.id');
    $this->assertDatabaseHas('cliente_direcciones', [
        'id' => $direccionId,
        'zona_reparto_id' => null,
        'sede_id' => null,
        'sector' => 'Asentamiento Nuevo Horizonte',
        'estado_clasificacion' => ClienteDireccion::SIN_CLASIFICAR,
    ]);

    $this->postJson('/api/cliente/direcciones', [
        'alias' => 'Destino temporal',
        'direccion' => 'Calle sin cobertura 456',
        'zona_sugerida' => 'Nuevo sector',
        'latitud' => -4.581,
        'longitud' => -81.273,
        'ubicacion_fuente' => 'MAPA',
        'ubicacion_capturada_at' => now()->toISOString(),
    ])->assertCreated()
        ->assertJsonPath('data.estado_clasificacion', ClienteDireccion::SIN_CLASIFICAR)
        ->assertJsonPath('data.estado_verificacion_territorial', ClienteDireccion::VERIFICACION_SIN_ZONA);

    $this->putJson("/api/cliente/direcciones/{$direccionId}", [
        'alias' => 'Casa de mamá',
        'direccion' => 'Calle sin cobertura 123',
        'referencia' => 'Después del puente',
        'zona_reparto_id' => $zona->id,
    ])->assertOk()
        ->assertJsonPath('data.estado_clasificacion', ClienteDireccion::CLASIFICADA)
        ->assertJsonPath('data.puede_pedir', true)
        ->assertJsonPath('data.puede_enviar_pedido', true)
        ->assertJsonPath('data.requiere_clasificacion', false)
        ->assertJsonPath('data.estado_operativo', 'LISTA_PARA_REPARTO');
});

it('sincroniza la clasificacion de direcciones al cambiar el estado de una zona', function (): void {
    [$sede, $zona] = territorioParaDirecciones();
    $cliente = clienteParaDirecciones('70000004');
    $direccion = app(ClasificacionTerritorialService::class)->crearDireccion($cliente, [
        'alias' => 'Casa', 'direccion' => 'Calle Tres 300', 'zona_reparto_id' => $zona->id,
    ]);
    $territorios = app(TerritorioRepartoService::class);

    $territorios->cambiarEstadoZona($zona);
    expect($direccion->refresh()->estado_clasificacion)->toBe(ClienteDireccion::SIN_CLASIFICAR)
        ->and($direccion->sede_id)->toBeNull();

    $territorios->cambiarEstadoZona($zona->refresh());
    expect($direccion->refresh()->estado_clasificacion)->toBe(ClienteDireccion::CLASIFICADA)
        ->and($direccion->sede_id)->toBe($sede->id);
});

it('conserva el registro movil actual creando su primera direccion sin clasificar', function (): void {
    $this->postJson('/api/clientes', [
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente Nuevo',
        'documento' => '70000005',
        'email' => 'nuevo@direcciones.test',
        'telefono' => '988777666',
        'direccion' => 'Avenida Inicial 500',
        'referencia' => 'Junto al mercado',
        'zona_sugerida' => 'Sector todavía no configurado',
        'password' => 'Password123!',
    ])->assertCreated();

    $cliente = Cliente::where('documento', '70000005')->firstOrFail();
    expect($cliente->telefono)->toBe('988777666')
        ->and($cliente->telefono_whatsapp)->toBeNull();
    $this->assertDatabaseHas('cliente_direcciones', [
        'cliente_id' => $cliente->id,
        'alias' => 'Casa',
        'direccion' => 'Avenida Inicial 500',
        'referencia' => 'Junto al mercado',
        'sector' => 'Sector todavía no configurado',
        'estado_clasificacion' => ClienteDireccion::SIN_CLASIFICAR,
        'es_predeterminada' => true,
        'activo' => true,
    ]);
});

it('registra el cliente móvil con un whatsapp distinto al teléfono de llamadas', function (): void {
    $this->postJson('/api/clientes', [
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente WhatsApp Movil',
        'documento' => '70000012',
        'email' => 'whatsapp.movil@direcciones.test',
        'telefono' => '988777667',
        'telefono_whatsapp' => '977666557',
        'password' => 'Password123!',
    ])->assertCreated();

    $cliente = Cliente::where('documento', '70000012')->firstOrFail();
    expect($cliente->telefono)->toBe('988777667')
        ->and($cliente->telefono_whatsapp)->toBe('977666557')
        ->and($cliente->telefonoParaWhatsapp())->toBe('977666557')
        ->and($cliente->whatsappInternacional())->toBe('51977666557');
});

it('registra al cliente móvil con una dirección clasificada desde la zona elegida', function (): void {
    [$sede, $zona] = territorioParaDirecciones();

    $this->postJson('/api/clientes', [
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente Clasificado',
        'documento' => '70000008',
        'email' => 'clasificado@direcciones.test',
        'telefono' => '977666555',
        'direccion_alias' => 'Negocio',
        'direccion' => 'Avenida Comercial 800',
        'referencia' => 'Puerta verde',
        'zona_reparto_id' => $zona->id,
        'latitud' => -4.5794321,
        'longitud' => -81.2715432,
        'ubicacion_fuente' => 'MAPA',
        'ubicacion_capturada_at' => now()->subSeconds(30)->toISOString(),
        'password' => 'Password123!',
    ])->assertCreated();

    $cliente = Cliente::where('documento', '70000008')->firstOrFail();
    $this->assertDatabaseHas('cliente_direcciones', [
        'cliente_id' => $cliente->id,
        'alias' => 'Negocio',
        'zona_reparto_id' => $zona->id,
        'sede_id' => $sede->id,
        'estado_clasificacion' => ClienteDireccion::CLASIFICADA,
        'latitud' => -4.5794321,
        'longitud' => -81.2715432,
        'ubicacion_fuente' => ClienteDireccion::FUENTE_MAPA,
        'estado_verificacion_territorial' => ClienteDireccion::VERIFICACION_PENDIENTE,
    ]);
});

it('crea y edita clientes web derivando sede distrito y sector únicamente desde la zona', function (): void {
    [$sede, $zona] = territorioParaDirecciones();

    $this->withoutMiddleware()->post(route('clientes.store'), [
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente Web Territorial',
        'documento' => '70000009',
        'telefono' => '966555444',
        'email' => 'web.territorial@example.test',
        'direccion_alias' => 'Negocio',
        'direccion' => 'Calle Web 900',
        'referencia' => 'Portón blanco',
        'zona_reparto_id' => $zona->id,
        'sede_id' => 999999,
        'distrito' => 'Distrito manipulado',
        'sector' => 'Sector manipulado',
        'condicion_pago' => 'Contado',
        'comprobante_predeterminado' => 'Boleta',
    ])->assertRedirect(route('clientes.index'));

    $cliente = Cliente::where('documento', '70000009')->firstOrFail();
    expect($cliente->sede_id)->toBe($sede->id)
        ->and($cliente->zona_reparto_id)->toBe($zona->id)
        ->and($cliente->distrito)->toBe($zona->distrito)
        ->and($cliente->sector)->toBe($zona->sector);
    $this->assertDatabaseHas('cliente_direcciones', [
        'cliente_id' => $cliente->id,
        'alias' => 'Negocio',
        'sede_id' => $sede->id,
        'zona_reparto_id' => $zona->id,
        'distrito' => $zona->distrito,
        'sector' => $zona->sector,
    ]);
});

it('reactiva una dirección conservando trazabilidad y exige reclasificar si su zona dejó de estar activa', function (): void {
    [, $zona] = territorioParaDirecciones();
    $cliente = clienteParaDirecciones('70000010');
    $servicio = app(ClasificacionTerritorialService::class);
    $direccion = $servicio->crearDireccion($cliente, [
        'alias' => 'Casa',
        'direccion' => 'Calle Reactivación 10',
        'zona_reparto_id' => $zona->id,
        'es_predeterminada' => true,
    ]);

    $servicio->desactivarDireccion($direccion);
    $zona->update(['activo' => false]);
    $reactivada = $servicio->activarDireccion($direccion);

    expect($reactivada->activo)->toBeTrue()
        ->and($reactivada->es_predeterminada)->toBeTrue()
        ->and($reactivada->zona_reparto_id)->toBeNull()
        ->and($reactivada->sede_id)->toBeNull()
        ->and($reactivada->estado_clasificacion)->toBe(ClienteDireccion::SIN_CLASIFICAR)
        ->and($cliente->refresh()->direccion)->toBe('Calle Reactivación 10');
});

it('impide desactivar un cliente con pedidos abiertos y permite hacerlo al finalizar sus operaciones', function (): void {
    $operador = User::create([
        'usuario' => 'operador-clientes', 'email' => 'operador-clientes@example.test', 'dni' => '80808080',
        'password' => 'secret123', 'estado' => true,
    ]);
    $cliente = clienteParaDirecciones('70000011');
    $pedido = Pedido::create([
        'cliente_id' => $cliente->id,
        'codigo_comprobante' => 'PED-CLIENTE-001',
        'origen' => Pedido::ORIGEN_POS,
        'tipo_comprobante' => 'NOTA_VENTA',
        'metodo_pago' => 'EFECTIVO',
        'direccion_envio' => 'Dirección de prueba',
        'estado_pago' => 'pendiente',
        'estado_entrega' => 'pendiente',
        'total' => 10,
    ]);

    $request = Request::create(route('clientes.destroy', $cliente), 'DELETE');
    $request->setUserResolver(fn () => $operador);
    $respuesta = app(ClienteController::class)->destroy($request, $cliente);
    expect($respuesta->getStatusCode())->toBe(302)
        ->and(session('error'))->toContain('pedidos abiertos');
    expect($cliente->refresh()->estado)->toBeTrue();

    $pedido->update(['estado_entrega' => 'entregado']);
    $respuesta = app(ClienteController::class)->destroy($request, $cliente);
    expect($respuesta->getStatusCode())->toBe(302)
        ->and(session('success'))->toContain('desactivado');
    expect($cliente->refresh()->estado)->toBeFalse();
});

it('rechaza correos duplicados en el alta web de clientes', function (): void {
    clienteParaDirecciones('70000012');

    $this->withoutMiddleware()->postJson(route('clientes.store'), [
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente correo duplicado',
        'documento' => '70000013',
        'telefono' => '966555444',
        'email' => '70000012@direcciones.test',
        'direccion_alias' => 'Casa',
        'condicion_pago' => 'Contado',
        'comprobante_predeterminado' => 'Boleta',
    ])->assertUnprocessable()->assertJsonValidationErrors('email');

    $this->assertDatabaseMissing('clientes', ['documento' => '70000013']);
});

it('compara la ubicación con la zona y exige confirmación administrativa cuando queda fuera', function (): void {
    [$sede, $zona] = territorioParaDirecciones();
    $zona->update([
        'latitud' => 0,
        'longitud' => 0,
        'radio_cobertura_km' => 1,
    ]);
    $cliente = clienteParaDirecciones('70000020');
    $servicio = app(ClasificacionTerritorialService::class);

    $coherente = $servicio->crearDireccion($cliente, [
        'alias' => 'Casa',
        'direccion' => 'Dentro de la zona',
        'zona_reparto_id' => $zona->id,
        'latitud' => 0.004,
        'longitud' => 0,
        'ubicacion_fuente' => ClienteDireccion::FUENTE_MAPA,
    ]);
    $limite = $servicio->crearDireccion($cliente, [
        'alias' => 'Negocio',
        'direccion' => 'Cerca del límite',
        'zona_reparto_id' => $zona->id,
        'latitud' => 0.009,
        'longitud' => 0,
        'ubicacion_fuente' => ClienteDireccion::FUENTE_MAPA,
    ]);
    $fuera = $servicio->crearDireccion($cliente, [
        'alias' => 'Destino temporal',
        'direccion' => 'Fuera del radio',
        'zona_reparto_id' => $zona->id,
        'latitud' => 0.020,
        'longitud' => 0,
        'ubicacion_fuente' => ClienteDireccion::FUENTE_MAPA,
    ]);

    expect($coherente->estado_verificacion_territorial)->toBe(ClienteDireccion::VERIFICACION_COHERENTE)
        ->and($coherente->estado_clasificacion)->toBe(ClienteDireccion::CLASIFICADA)
        ->and((float) $coherente->radio_zona_evaluado_km)->toBe(1.0)
        ->and($limite->estado_verificacion_territorial)->toBe(ClienteDireccion::VERIFICACION_CERCA_LIMITE)
        ->and($limite->estado_clasificacion)->toBe(ClienteDireccion::CLASIFICADA)
        ->and($fuera->estado_verificacion_territorial)->toBe(ClienteDireccion::VERIFICACION_FUERA_ZONA)
        ->and($fuera->estado_clasificacion)->toBe(ClienteDireccion::SIN_CLASIFICAR)
        ->and((float) $fuera->distancia_zona_km)->toBeGreaterThan(2.0);

    Sanctum::actingAs($cliente, ['role:cliente']);
    $this->getJson('/api/cliente/direcciones')
        ->assertOk()
        ->assertJsonPath('data.2.estado_verificacion_territorial', ClienteDireccion::VERIFICACION_FUERA_ZONA)
        ->assertJsonPath('data.2.requiere_revision_territorial', true)
        ->assertJsonPath('data.2.revision_territorial_obligatoria', true)
        ->assertJsonPath('data.2.puede_enviar_pedido', true);

    $pedido = Pedido::create([
        'cliente_id' => $cliente->id,
        'cliente_direccion_id' => $fuera->id,
        'codigo_comprobante' => 'PED-RADIO-001',
        'origen' => Pedido::ORIGEN_APP_MOVIL,
        'tipo_comprobante' => 'NOTA_VENTA',
        'metodo_pago' => 'EFECTIVO',
        'direccion_envio' => $fuera->direccion,
        'estado_pago' => 'pendiente',
        'estado_entrega' => DeliveryService::PENDIENTE,
        'sede_id' => $sede->id,
        'zona_reparto_id' => $zona->id,
        'clasificacion_entrega' => ClienteDireccion::SIN_CLASIFICAR,
        'latitud_entrega' => $fuera->latitud,
        'longitud_entrega' => $fuera->longitud,
        'estado_verificacion_territorial' => ClienteDireccion::VERIFICACION_FUERA_ZONA,
        'distancia_zona_entrega_km' => $fuera->distancia_zona_km,
        'radio_zona_entrega_km' => $fuera->radio_zona_evaluado_km,
        'total' => 10,
    ]);
    Role::findOrCreate('Repartidor', 'web');
    $repartidor = User::create([
        'usuario' => 'Repartidor radio',
        'email' => 'repartidor.radio@direcciones.test',
        'dni' => '70999992',
        'password' => 'secret123',
        'estado' => true,
        'sede_id' => $sede->id,
        'disponible_reparto' => true,
    ]);
    $repartidor->assignRole('Repartidor');
    $repartidor->zonasReparto()->attach($zona->id, ['prioridad' => 'PRINCIPAL']);

    expect(fn () => app(DeliveryService::class)->asignarLote([$pedido->id], $repartidor->id, $repartidor->id))
        ->toThrow(ValidationException::class, 'revisión territorial obligatoria');

    $servicio->reclasificarPedido($pedido, $zona, $repartidor->id);
    expect($pedido->refresh()->clasificacion_entrega)->toBe(ClienteDireccion::CLASIFICADA)
        ->and($pedido->estado_verificacion_territorial)->toBe(ClienteDireccion::VERIFICACION_FUERA_ZONA)
        ->and($fuera->refresh()->estado_clasificacion)->toBe(ClienteDireccion::CLASIFICADA);

    $lote = app(DeliveryService::class)->asignarLote([$pedido->id], $repartidor->id, $repartidor->id);
    expect($lote->entregas)->toHaveCount(1)
        ->and($pedido->refresh()->estado_entrega)->toBe(DeliveryService::ASIGNADO);
});
