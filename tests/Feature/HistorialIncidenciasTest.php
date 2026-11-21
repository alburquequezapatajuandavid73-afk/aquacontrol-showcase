<?php

declare(strict_types=1);

use App\Models\Cliente;
use App\Models\Delivery;
use App\Models\IncidenciaReparto;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\User;
use App\Services\HistorialIncidenciasService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function usuarioHistorialIncidencias(string $dni): User
{
    Role::findOrCreate('SuperAdmin', 'web');
    $usuario = User::create([
        'usuario' => 'Auditor '.$dni,
        'email' => $dni.'@historial.example.test',
        'dni' => $dni,
        'password' => 'secret123',
        'estado' => true,
    ]);
    $usuario->assignRole('SuperAdmin');
    $usuario->givePermissionTo(Permission::findOrCreate('modulo delivery', 'web'));

    return $usuario;
}

function clienteHistorialIncidencias(string $documento): Cliente
{
    return Cliente::create([
        'email' => $documento.'@cliente.example.test', 'password' => 'secret123', 'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente Historial '.$documento, 'documento' => $documento,
        'direccion' => 'Av. Historial 100', 'condicion_pago' => 'Contado',
        'comprobante_predeterminado' => 'Boleta', 'estado' => true,
    ]);
}

function pedidoHistorialIncidencias(
    Cliente $cliente,
    string $codigo,
    string $estado = 'reprogramacion_pendiente',
): Pedido {
    $producto = Producto::create([
        'nombreProducto' => 'Bidón Historial 20L', 'estado' => true, 'unidad_medida' => 'UND',
        'stock_minimo' => 1, 'stock' => 10, 'tipoProducto' => 'DESCARTABLE', 'incluye_envase' => false,
    ]);

    $pedido = Pedido::create([
        'cliente_id' => $cliente->id, 'codigo_comprobante' => $codigo,
        'metodo_pago' => 'efectivo', 'tipo_comprobante' => 'NOTA_VENTA',
        'direccion_envio' => 'Av. Historial 100', 'estado_pago' => 'pendiente',
        'estado_entrega' => $estado, 'total' => 24,
    ]);
    $pedido->detalles()->create([
        'producto_id' => $producto->id, 'cantidad' => 2, 'precio' => 12, 'subtotal' => 24,
    ]);

    return $pedido;
}

it('une incidencias de reparto y pedidos descartados con filtros por día y origen', function (): void {
    $usuario = usuarioHistorialIncidencias('79000001');
    $cliente = clienteHistorialIncidencias('79000002');
    $servicio = app(HistorialIncidenciasService::class);

    $pedidoIncidente = pedidoHistorialIncidencias($cliente, 'PED-HIST-INCIDENTE');
    $delivery = Delivery::create([
        'pedido_id' => $pedidoIncidente->id, 'numero_intento' => 1, 'repartidor_id' => $usuario->id,
        'estado' => 'CON_INCIDENCIA', 'hora_asignacion' => now(), 'hora_salida' => now(), 'hora_entrega' => now(),
    ]);
    $detalle = $pedidoIncidente->detalles()->firstOrFail();
    IncidenciaReparto::create([
        'delivery_id' => $delivery->id, 'reportado_por_id' => $usuario->id,
        'pedido_detalle_id' => $detalle->id, 'tipo' => IncidenciaReparto::FUGA,
        'cantidad' => 1, 'observacion' => 'Fuga detectada al cargar el pedido',
        'estado' => 'procesada', 'afecta_inventario' => true, 'procesada_at' => now(),
    ]);

    $pedidoPago = pedidoHistorialIncidencias($cliente, 'PED-HIST-PAGO');
    $pedidoPago->update([
        'estado_entrega' => 'cancelado', 'cancelado_at' => now(),
        'motivo_cancelacion' => 'Comprobante de pago no verificable',
        'categoria_cancelacion' => Pedido::CANCELACION_PAGO,
    ]);

    $pedidoTerritorio = pedidoHistorialIncidencias($cliente, 'PED-HIST-TERRITORIO');
    $pedidoTerritorio->update([
        'estado_entrega' => 'cancelado', 'cancelado_at' => now(),
        'motivo_cancelacion' => 'La dirección está fuera de la zona de cobertura autorizada',
        'categoria_cancelacion' => Pedido::CANCELACION_TERRITORIO,
    ]);

    $pedidoAnterior = pedidoHistorialIncidencias($cliente, 'PED-HIST-ANTERIOR');
    $pedidoAnterior->update([
        'estado_entrega' => 'cancelado', 'cancelado_at' => now()->subDay(),
        'motivo_cancelacion' => 'El cliente ya no necesita el pedido',
        'categoria_cancelacion' => Pedido::CANCELACION_CLIENTE,
    ]);

    $hoy = $servicio->paginar(['dia' => 'hoy', 'origen' => 'todos', 'tipo' => 'todos']);
    expect($hoy->total())->toBe(3)
        ->and(collect($hoy->items())->pluck('tipo')->all())
        ->toContain(IncidenciaReparto::FUGA)
        ->toContain(Pedido::CANCELACION_PAGO)
        ->toContain(Pedido::CANCELACION_TERRITORIO);

    $anteriores = $servicio->paginar(['dia' => 'anteriores', 'origen' => 'todos', 'tipo' => 'todos']);
    expect($anteriores->total())->toBe(1)
        ->and($anteriores->items()[0]->tipo)->toBe(Pedido::CANCELACION_CLIENTE);

    $soloReparto = $servicio->paginar(['dia' => 'hoy', 'origen' => 'reparto', 'tipo' => 'todos']);
    expect($soloReparto->total())->toBe(1)
        ->and($soloReparto->items()[0]->producto)->toBe('Bidón Historial 20L');

    $soloPago = $servicio->paginar(['dia' => 'todos', 'origen' => 'todos', 'tipo' => Pedido::CANCELACION_PAGO]);
    expect($soloPago->total())->toBe(1)
        ->and($soloPago->items()[0]->codigo_comprobante)->toBe('PED-HIST-PAGO');
});

it('muestra el historial unificado con el resumen del día en el panel', function (): void {
    $usuario = usuarioHistorialIncidencias('79000003');
    $repartidor = User::create([
        'usuario' => 'Repartidor Historial', 'email' => '79000008@reparto.example.test',
        'dni' => '79000008', 'password' => 'secret123', 'estado' => true,
    ]);
    $repartidor->assignRole(Role::findOrCreate('Repartidor', 'web'));
    $cliente = clienteHistorialIncidencias('79000004');
    $pedido = pedidoHistorialIncidencias($cliente, 'PED-HIST-VISTA');
    $pedido->update([
        'estado_entrega' => 'cancelado', 'cancelado_at' => now(),
        'motivo_cancelacion' => 'Comprobante digital observado por la planta',
        'categoria_cancelacion' => Pedido::CANCELACION_PAGO,
    ]);

    $this->actingAs($usuario)
        ->get(route('pedidos.incidencias'))
        ->assertOk()
        ->assertSee('Una sola línea de tiempo para reparto y descartes')
        ->assertSee('PED-HIST-VISTA')
        ->assertSee('Fraude o pago no verificado');

    $this->actingAs($usuario)
        ->get(route('pedidos.incidencias', ['origen' => 'cancelados', 'dia' => 'todos']))
        ->assertOk()
        ->assertSee('PED-HIST-VISTA');

    $this->actingAs($usuario)
        ->get(route('pedidos.panel'))
        ->assertOk()
        ->assertSee('Incidencias')
        ->assertSee(route('pedidos.incidencias'), false);
});

it('guarda la categoría al cancelar manualmente un pedido', function (): void {
    $usuario = usuarioHistorialIncidencias('79000005');
    $pedido = pedidoHistorialIncidencias(clienteHistorialIncidencias('79000006'), 'PED-HIST-CANCELA', 'pendiente');

    $this->actingAs($usuario)
        ->patch(route('pedidos.cancelar', $pedido), [
            'motivo_cancelacion' => 'La dirección no pertenece a una zona autorizada',
            'categoria_cancelacion' => Pedido::CANCELACION_TERRITORIO,
        ])
        ->assertRedirect(route('pedidos.index', ['estado' => 'pendiente']));

    expect($pedido->refresh()->estado_entrega)->toBe('cancelado')
        ->and($pedido->categoria_cancelacion)->toBe(Pedido::CANCELACION_TERRITORIO);
});
