<?php

use App\Models\Cliente;
use App\Models\Delivery;
use App\Models\Empresa;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\RepartoLote;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

function usuarioMovilConRol(string $rol, string $dni): User
{
    Role::findOrCreate($rol, 'web');
    $usuario = User::factory()->create([
        'dni' => $dni,
        'password' => Hash::make('ClaveSegura123'),
    ]);
    $usuario->assignRole($rol);

    return $usuario;
}

it('publica el nombre comercial sin exponer datos fiscales de la empresa', function (): void {
    Storage::fake('public');
    $icono = UploadedFile::fake()->image('icono.png', 512, 512)->store('identidad', 'public');

    empresaPrueba([
        'razon_social' => 'Distribuidora de Agua del Norte S.A.C.',
        'nombre_comercial' => 'AquaVida Norte',
        'ruc' => '20123456789',
        'direccion' => 'Dirección fiscal privada',
        'icono_marca' => $icono,
    ]);

    $this->getJson('/api/empresa/identidad')
        ->assertOk()
        ->assertJsonPath('data.nombre_comercial', 'AquaVida Norte')
        ->assertJsonPath('data.icono_url', url('/storage/'.$icono))
        ->assertJsonMissing(['ruc' => '20123456789'])
        ->assertJsonMissing(['direccion' => 'Dirección fiscal privada']);
});

it('inicia sesión con un contrato común para cliente y repartidor', function (): void {
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente Móvil',
        'documento' => '70001001',
        'email' => 'cliente.movil@example.test',
        'password' => 'ClaveSegura123',
        'estado' => true,
    ]);
    $repartidor = usuarioMovilConRol('Repartidor', '70001002');

    foreach ([
        [$cliente->documento, 'cliente'],
        [$repartidor->dni, 'repartidor'],
    ] as [$identificador, $rol]) {
        $this->postJson('/api/login', [
            'perfil' => $rol,
            'identificador' => $identificador,
            'password' => 'ClaveSegura123',
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.role', $rol)
            ->assertJsonPath('data.usuario.role', $rol)
            ->assertJsonStructure(['data' => ['usuario', 'role', 'token', 'token_type']]);
    }

    expect($repartidor->refresh()->ultimo_acceso_at)->not->toBeNull();
});

it('mantiene a los administradores fuera de la aplicación móvil', function (): void {
    $administrador = usuarioMovilConRol('SuperAdmin', '70001003');

    $this->postJson('/api/login', [
        'perfil' => 'repartidor',
        'identificador' => $administrador->dni,
        'password' => 'ClaveSegura123',
    ])->assertForbidden()->assertJsonPath('message', 'Tu rol no tiene acceso a la aplicación móvil.');

    $tokenAnterior = $administrador->createToken('flutter_app', ['role:administrador'])->plainTextToken;
    $this->app['auth']->forgetGuards();
    $this->withToken($tokenAnterior)->getJson('/api/perfil')->assertForbidden();
});

it('mantiene documento como alias retrocompatible del identificador', function (): void {
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente Compatible',
        'documento' => '70001004',
        'email' => null,
        'password' => 'ClaveSegura123',
        'estado' => true,
    ]);

    $this->postJson('/api/login', [
        'documento' => $cliente->documento,
        'password' => 'ClaveSegura123',
    ])->assertOk()->assertJsonPath('data.role', 'cliente');
});

it('rechaza cuentas inactivas y roles internos no habilitados en móvil', function (): void {
    $inactivo = usuarioMovilConRol('Repartidor', '70001005');
    $inactivo->update(['estado' => false]);
    $operador = usuarioMovilConRol('Almacenero', '70001006');

    $this->postJson('/api/login', [
        'perfil' => 'repartidor',
        'identificador' => $inactivo->dni,
        'password' => 'ClaveSegura123',
    ])->assertForbidden()->assertJsonPath('message', 'La cuenta está desactivada.');

    $this->postJson('/api/login', [
        'perfil' => 'repartidor',
        'identificador' => $operador->dni,
        'password' => 'ClaveSegura123',
    ])->assertForbidden()->assertJsonPath('message', 'Tu rol no tiene acceso a la aplicación móvil.');
});

it('resuelve credenciales duplicadas mediante el perfil elegido', function (): void {
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => 'Identidad Cliente',
        'documento' => '70001020', 'email' => null,
        'password' => 'ClaveCompartida123', 'estado' => true,
    ]);
    $repartidor = usuarioMovilConRol('Repartidor', '70001020');
    $repartidor->update(['password' => Hash::make('ClaveCompartida123')]);

    $this->postJson('/api/login', [
        'perfil' => 'cliente', 'identificador' => '70001020', 'password' => 'ClaveCompartida123',
    ])->assertOk()->assertJsonPath('data.role', 'cliente')
        ->assertJsonPath('data.usuario.id', $cliente->id);

    $this->postJson('/api/login', [
        'perfil' => 'repartidor', 'identificador' => '70001020', 'password' => 'ClaveCompartida123',
    ])->assertOk()->assertJsonPath('data.role', 'repartidor')
        ->assertJsonPath('data.usuario.id', $repartidor->id);
});

it('aísla los endpoints de cliente y repartidor', function (): void {
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente Aislado',
        'documento' => '70001007',
        'email' => null,
        'password' => 'ClaveSegura123',
        'estado' => true,
    ]);
    $repartidor = usuarioMovilConRol('Repartidor', '70001008');

    $tokenCliente = $cliente->createToken('test', ['role:cliente'])->plainTextToken;
    $tokenRepartidor = $repartidor->createToken('test', ['role:repartidor'])->plainTextToken;

    $this->withToken($tokenCliente)->getJson('/api/mis-pedidos')->assertOk();
    $this->withToken($tokenCliente)->getJson('/api/repartidor/lotes')->assertForbidden();

    $this->app['auth']->forgetGuards();
    $respuestaRepartidor = $this->withToken($tokenRepartidor)->getJson('/api/repartidor/lotes');
    $respuestaRepartidor->assertOk();
    $this->withToken($tokenRepartidor)->getJson('/api/mis-pedidos')->assertForbidden();
});

it('muestra al repartidor únicamente sus entregas asignadas', function (): void {
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona',
        'nombre' => 'Destino',
        'documento' => '70001010',
        'telefono' => '987654321', 'telefono_whatsapp' => '912345678',
        'email' => null,
        'password' => 'ClaveSegura123',
        'estado' => true,
    ]);
    $repartidor = usuarioMovilConRol('Repartidor', '70001011');
    $otro = usuarioMovilConRol('Repartidor', '70001012');
    $token = $repartidor->createToken('test', ['role:repartidor'])->plainTextToken;

    $propio = Pedido::create([
        'cliente_id' => $cliente->id, 'codigo_comprobante' => 'PED-100001',
        'metodo_pago' => 'efectivo', 'tipo_comprobante' => 'Boleta',
        'direccion_envio' => 'Jr. Agua 123', 'estado_pago' => 'pendiente',
        'estado_entrega' => 'en_ruta', 'total' => 20, 'nota_adicional' => 'Tocar el timbre',
        'nro_operacion' => '9654',
        'sede_nombre_entrega' => 'Sede histórica', 'zona_nombre_entrega' => 'Zona histórica',
        'latitud_entrega' => -4.5794321, 'longitud_entrega' => -81.2715432,
        'precision_entrega_metros' => 7.25, 'ubicacion_fuente_entrega' => 'GPS',
        'ubicacion_entrega_capturada_at' => now()->subMinute(),
        'estado_verificacion_territorial' => 'PENDIENTE_VERIFICACION',
    ]);
    $ajeno = Pedido::create([
        'cliente_id' => $cliente->id, 'codigo_comprobante' => 'PED-100002',
        'metodo_pago' => 'efectivo', 'tipo_comprobante' => 'Boleta',
        'direccion_envio' => 'Jr. Agua 456', 'estado_pago' => 'pendiente',
        'estado_entrega' => 'en_ruta', 'total' => 30,
    ]);
    $producto = Producto::create([
        'nombreProducto' => 'Bidón Recargable 20L', 'estado' => true,
        'unidad_medida' => 'UND', 'stock_minimo' => 2, 'stock' => 20,
        'tipoProducto' => 'RETORNABLE', 'incluye_envase' => false,
    ]);
    $propio->detalles()->create([
        'producto_id' => $producto->id, 'cantidad' => 2,
        'precio' => 10, 'subtotal' => 20,
    ]);
    $admin = usuarioMovilConRol('SuperAdmin', '70001013');
    $lotePropio = RepartoLote::create(['repartidor_id' => $repartidor->id, 'asignado_por_id' => $admin->id, 'estado' => 'en_ruta', 'asignado_at' => now()]);
    $loteAjeno = RepartoLote::create(['repartidor_id' => $otro->id, 'asignado_por_id' => $admin->id, 'estado' => 'en_ruta', 'asignado_at' => now()]);
    Delivery::create(['reparto_lote_id' => $lotePropio->id, 'pedido_id' => $propio->id, 'repartidor_id' => $repartidor->id, 'estado' => 'EN_RUTA']);
    Delivery::create(['reparto_lote_id' => $loteAjeno->id, 'pedido_id' => $ajeno->id, 'repartidor_id' => $otro->id, 'estado' => 'EN_RUTA']);

    $this->withToken($token)->getJson('/api/repartidor/lotes')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.pedidos.0.pedido_id', $propio->id)
        ->assertJsonPath('data.0.pedidos.0.telefono', '987654321')
        ->assertJsonPath('data.0.pedidos.0.telefono_whatsapp', '912345678')
        ->assertJsonPath('data.0.pedidos.0.whatsapp_internacional', '51912345678')
        ->assertJsonPath('data.0.pedidos.0.telefono_whatsapp', '912345678')
        ->assertJsonPath('data.0.pedidos.0.whatsapp_internacional', '51912345678')
        ->assertJsonPath('data.0.pedidos.0.nota_adicional', 'Tocar el timbre')
        ->assertJsonPath('data.0.pedidos.0.nro_operacion', '9654')
        ->assertJsonPath('data.0.pedidos.0.sede', 'Sede histórica')
        ->assertJsonPath('data.0.pedidos.0.zona', 'Zona histórica')
        ->assertJsonPath('data.0.pedidos.0.latitud', -4.5794321)
        ->assertJsonPath('data.0.pedidos.0.longitud', -81.2715432)
        ->assertJsonPath('data.0.pedidos.0.precision_metros', 7.25)
        ->assertJsonPath('data.0.pedidos.0.ubicacion_fuente', 'GPS')
        ->assertJsonPath('data.0.pedidos.0.estado_verificacion_territorial', 'PENDIENTE_VERIFICACION')
        ->assertJsonPath('data.0.pedidos.0.destino.direccion', 'Jr. Agua 123')
        ->assertJsonPath('data.0.pedidos.0.destino.sede', 'Sede histórica')
        ->assertJsonPath('data.0.pedidos.0.destino.zona', 'Zona histórica')
        ->assertJsonPath('data.0.pedidos.0.destino.latitud', -4.5794321)
        ->assertJsonPath('data.0.pedidos.0.destino.longitud', -81.2715432)
        ->assertJsonPath('data.0.pedidos.0.destino.tiene_coordenadas', true)
        ->assertJsonPath('data.0.pedidos.0.productos.0.nombre', 'Bidón Recargable 20L')
        ->assertJsonPath('data.0.pedidos.0.productos.0.cantidad', 2)
        ->assertJsonPath('data.0.pedidos.0.productos.0.precio_unitario', 10)
        ->assertJsonPath('data.0.pedidos.0.productos.0.subtotal', 20)
        ->assertJsonMissing(['pedido_id' => $ajeno->id]);
});

it('separa inmediatamente la ruta activa del historial y calcula el resumen propio', function (): void {
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => 'Cliente de Ruta',
        'documento' => '70001030', 'password' => 'ClaveSegura123', 'estado' => true,
    ]);
    $repartidor = usuarioMovilConRol('Repartidor', '70001031');
    $admin = usuarioMovilConRol('SuperAdmin', '70001032');
    $token = $repartidor->createToken('test', ['role:repartidor'])->plainTextToken;
    $lote = RepartoLote::create([
        'repartidor_id' => $repartidor->id, 'asignado_por_id' => $admin->id,
        'estado' => 'en_ruta', 'vehiculo_placa' => 'ABC-123',
        'asignado_at' => now(), 'iniciado_at' => now(),
    ]);

    $crearPedido = function (string $codigo, string $estado, float $total) use ($cliente): Pedido {
        return Pedido::create([
            'cliente_id' => $cliente->id, 'codigo_comprobante' => $codigo,
            'metodo_pago' => 'efectivo', 'tipo_comprobante' => 'Boleta',
            'direccion_envio' => 'Ruta móvil 123', 'estado_pago' => 'pendiente',
            'estado_entrega' => $estado, 'total' => $total,
        ]);
    };
    $activo = $crearPedido('PED-RUTA-01', 'en_ruta', 18);
    $entregado = $crearPedido('PED-RUTA-02', 'entregado', 20);
    $incidencia = $crearPedido('PED-RUTA-03', 'con_incidencia', 22);

    Delivery::create(['reparto_lote_id' => $lote->id, 'pedido_id' => $activo->id, 'repartidor_id' => $repartidor->id, 'estado' => 'EN_RUTA']);
    Delivery::create(['reparto_lote_id' => $lote->id, 'pedido_id' => $entregado->id, 'repartidor_id' => $repartidor->id, 'estado' => 'ENTREGADO', 'hora_entrega' => now()]);
    Delivery::create(['reparto_lote_id' => $lote->id, 'pedido_id' => $incidencia->id, 'repartidor_id' => $repartidor->id, 'estado' => 'CON_INCIDENCIA', 'hora_entrega' => now()]);

    $this->withToken($token)->getJson('/api/repartidor/lotes')
        ->assertOk()
        ->assertJsonCount(1, 'data.0.pedidos')
        ->assertJsonPath('data.0.pedidos.0.pedido_id', $activo->id)
        ->assertJsonPath('data.0.total_pedidos', 3)
        ->assertJsonPath('data.0.pedidos_completados', 2)
        ->assertJsonMissing(['pedido_id' => $entregado->id]);

    $this->app['auth']->forgetGuards();
    $this->withToken($token)->getJson('/api/repartidor/historial?periodo=hoy')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 2)
        ->assertJsonFragment(['pedido_id' => $entregado->id, 'estado' => 'entregado'])
        ->assertJsonFragment(['pedido_id' => $incidencia->id, 'estado' => 'con_incidencia'])
        ->assertJsonFragment(['direccion' => 'Ruta móvil 123'])
        ->assertJsonMissing(['pedido_id' => $activo->id]);

    $this->app['auth']->forgetGuards();
    $this->withToken($token)->getJson('/api/repartidor/resumen')
        ->assertOk()
        ->assertJsonPath('data.entregados_hoy', 1)
        ->assertJsonPath('data.incidencias_hoy', 1)
        ->assertJsonPath('data.pendientes', 1)
        ->assertJsonPath('data.efectivo_pendiente', 18)
        ->assertJsonPath('data.vehiculo_placa', 'ABC-123');
});
