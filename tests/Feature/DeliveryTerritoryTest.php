<?php

use App\Models\Cliente;
use App\Models\ClienteDireccion;
use App\Models\Delivery;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\RepartoLote;
use App\Models\Sede;
use App\Models\User;
use App\Models\ZonaReparto;
use App\Services\DeliveryService;
use App\Services\PlanificacionRepartoService;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function usuarioTerritorial(string $rol, string $dni): User
{
    $role = Role::findOrCreate($rol, 'web');
    $role->update(['estado' => true]);
    $user = User::create([
        'usuario' => "{$rol} {$dni}", 'email' => "{$dni}@territorio.test", 'dni' => $dni,
        'password' => 'secret123', 'estado' => true,
    ]);
    $user->assignRole($role);

    return $user;
}

function coberturaTerritorial(): array
{
    $sede = Sede::create([
        'codigo' => 'SEDE-NORTE', 'nombre' => 'Sede Norte', 'activo' => true, 'es_principal' => true,
        'latitud' => -4.5791000, 'longitud' => -81.2711000,
    ]);
    $zona = ZonaReparto::create([
        'sede_id' => $sede->id, 'codigo' => 'ZONA-TAHUANTINSUYO', 'nombre' => 'Tahuantinsuyo',
        'distrito' => 'San Pedro', 'sector' => 'Sector 1', 'activo' => true,
        'latitud' => -4.5792000, 'longitud' => -81.2712000, 'radio_cobertura_km' => 3.5,
    ]);

    return [$sede, $zona];
}

it('administra sedes y zonas sin eliminar la trazabilidad histórica', function (): void {
    $admin = usuarioTerritorial('SuperAdmin', '71110001');
    $admin->givePermissionTo(Permission::findOrCreate('modulo delivery', 'web'));

    $this->actingAs($admin)->post(route('reparto.sedes.store'), [
        'codigo' => 'sede-sur', 'nombre' => 'Sede Sur', 'direccion' => 'Av. Principal 100',
        'distrito' => 'Distrito Sur', 'es_principal' => '1',
    ])->assertRedirect();
    $sede = Sede::where('codigo', 'SEDE-SUR')->firstOrFail();
    $this->actingAs($admin)->post(route('reparto.zonas.store'), [
        'sede_id' => $sede->id, 'codigo' => 'zona-centro', 'nombre' => 'Centro',
        'distrito' => 'Distrito Central', 'sector' => 'Sector central', 'prioridad_operativa' => 'ALTA',
    ])->assertRedirect();

    $this->assertDatabaseHas('zonas_reparto', ['codigo' => 'ZONA-CENTRO', 'sede_id' => $sede->id, 'activo' => true]);
    $this->actingAs($admin)->patch(route('reparto.sedes.estado', $sede))->assertSessionHasErrors('sede');
});

it('presenta sedes y zonas como tablas operativas con métricas territoriales', function (): void {
    [$sede, $zona] = coberturaTerritorial();
    $admin = usuarioTerritorial('SuperAdmin', '71110013');
    $admin->givePermissionTo(Permission::findOrCreate('modulo delivery', 'web'));

    $this->actingAs($admin)->get(route('empresa.sedes.index'))
        ->assertOk()
        ->assertSee('Pedidos activos')
        ->assertSee(route('empresa.sedes.zonas', $sede), false)
        ->assertSee('data-confirm-territory', false)
        ->assertSee('x-on:click="abrirSede(JSON.parse(', false);

    $this->actingAs($admin)->get(route('empresa.sedes.zonas', $sede))
        ->assertOk()
        ->assertSee('Zonas registradas')
        ->assertSee($zona->nombre)
        ->assertSee('x-on:click="abrirZona(JSON.parse(', false)
        ->assertSee('data-territory-picker', false)
        ->assertSee('Módulos de esta sucursal')
        ->assertDontSee('Latitud (opcional)');
});

it('redirige las rutas antiguas de reparto hacia el modulo empresa', function (): void {
    [$sede] = coberturaTerritorial();
    $admin = usuarioTerritorial('SuperAdmin', '71110030');
    $admin->givePermissionTo(Permission::findOrCreate('modulo delivery', 'web'));

    $this->actingAs($admin)->get(route('reparto.configuracion'))
        ->assertRedirect('/empresa/sucursales');

    $this->actingAs($admin)->get(route('reparto.sedes.zonas', $sede))
        ->assertRedirect(route('empresa.sedes.zonas', $sede));
});

it('edita y activa o desactiva registros desde sus acciones territoriales', function (): void {
    $admin = usuarioTerritorial('SuperAdmin', '71110017');
    $admin->givePermissionTo(Permission::findOrCreate('modulo delivery', 'web'));
    $sede = Sede::create([
        'codigo' => 'SEDE-ACCIONES', 'nombre' => 'Sede Acciones', 'direccion' => 'Calle original',
        'distrito' => 'Norte', 'activo' => true, 'es_principal' => false,
    ]);

    $this->actingAs($admin)->from(route('empresa.sedes.zonas', $sede))->put(route('empresa.sedes.update', $sede), [
        'codigo' => 'SEDE-ACCIONES', 'nombre' => 'Sede Editada', 'direccion' => 'Calle corregida',
        'distrito' => 'Centro', 'es_principal' => '0',
    ])->assertRedirect(route('empresa.sedes.zonas', $sede));
    expect($sede->refresh()->nombre)->toBe('Sede Editada');

    $this->actingAs($admin)->from(route('empresa.sedes.index'))->patch(route('empresa.sedes.estado', $sede))
        ->assertRedirect(route('empresa.sedes.index'));
    expect($sede->refresh()->activo)->toBeFalse();

    $this->actingAs($admin)->patch(route('empresa.sedes.estado', $sede))->assertRedirect();
    expect($sede->refresh()->activo)->toBeTrue();
});

it('mantiene una sola sede principal y audita el cambio', function (): void {
    $admin = usuarioTerritorial('SuperAdmin', '71110014');
    $admin->givePermissionTo(Permission::findOrCreate('modulo delivery', 'web'));
    $primera = Sede::create(['codigo' => 'SEDE-UNO', 'nombre' => 'Sede Uno', 'direccion' => 'Calle 1', 'distrito' => 'Norte', 'activo' => true, 'es_principal' => true]);

    $this->actingAs($admin)->post(route('reparto.sedes.store'), [
        'codigo' => 'SEDE-DOS', 'nombre' => 'Sede Dos', 'direccion' => 'Calle 2',
        'distrito' => 'Sur', 'es_principal' => '1',
    ])->assertRedirect();

    expect($primera->refresh()->es_principal)->toBeFalse()
        ->and(Sede::where('es_principal', true)->count())->toBe(1);
    $this->assertDatabaseHas('actividades', ['tipo' => 'reparto', 'titulo' => 'Sede creada']);
});

it('impide trasladar una zona que ya tiene trazabilidad operativa', function (): void {
    [$sede, $zona] = coberturaTerritorial();
    $otraSede = Sede::create(['codigo' => 'SEDE-DESTINO', 'nombre' => 'Destino', 'direccion' => 'Calle 2', 'distrito' => 'Sur', 'activo' => true]);
    $repartidor = usuarioTerritorial('Repartidor', '71110015');
    $repartidor->update(['sede_id' => $sede->id]);
    $repartidor->zonasReparto()->attach($zona->id, ['prioridad' => 'PRINCIPAL']);
    $admin = usuarioTerritorial('SuperAdmin', '71110016');
    $admin->givePermissionTo(Permission::findOrCreate('modulo delivery', 'web'));

    $this->actingAs($admin)->from(route('reparto.configuracion', ['sede' => $sede->id]))
        ->put(route('reparto.zonas.update', $zona), [
            'sede_id' => $otraSede->id, 'codigo' => $zona->codigo, 'nombre' => $zona->nombre,
            'distrito' => 'Sur', 'sector' => 'Sector trasladado', 'prioridad_operativa' => 'NORMAL',
        ])->assertSessionHasErrors('sede_id');

    expect($zona->refresh()->sede_id)->toBe($sede->id);
});

it('guarda sede zona principal apoyos y placa en la ficha del repartidor', function (): void {
    [$sede, $principal] = coberturaTerritorial();
    $apoyo = ZonaReparto::create(['sede_id' => $sede->id, 'codigo' => 'ZONA-APOYO', 'nombre' => 'Zona Apoyo', 'activo' => true]);
    $admin = usuarioTerritorial('SuperAdmin', '71110002');
    $admin->givePermissionTo(Permission::findOrCreate('modulo usuarios', 'web'));
    Role::findOrCreate('Repartidor', 'web')->update(['estado' => true]);

    $this->actingAs($admin)->post(route('usuarios.store'), [
        'usuario' => 'Repartidor Norte', 'email' => 'repartidor.norte@test.local', 'dni' => '71110003',
        'password' => 'secret123', 'password_confirmation' => 'secret123', 'estado' => '1', 'rol' => 'Repartidor',
        'sede_id' => $sede->id, 'zonas_reparto' => [$principal->id, $apoyo->id],
        'zona_principal_id' => $principal->id, 'vehiculo_placa_predeterminada' => 'abc-123',
        'capacidad_vehiculo_unidades' => 80, 'disponible_reparto' => '1',
    ])->assertRedirect(route('usuarios.index'));

    $repartidor = User::where('dni', '71110003')->firstOrFail();
    expect($repartidor->sede_id)->toBe($sede->id)
        ->and($repartidor->vehiculo_placa_predeterminada)->toBe('ABC-123')
        ->and($repartidor->capacidad_vehiculo_unidades)->toBe(80)
        ->and($repartidor->disponible_reparto)->toBeTrue()
        ->and($repartidor->zonasReparto()->wherePivot('prioridad', 'PRINCIPAL')->value('zonas_reparto.id'))->toBe($principal->id)
        ->and($repartidor->zonasReparto()->wherePivot('prioridad', 'APOYO')->value('zonas_reparto.id'))->toBe($apoyo->id);
});

it('oculta el perfil logistico hasta seleccionar el rol repartidor', function (): void {
    $admin = usuarioTerritorial('SuperAdmin', '71110018');
    $admin->givePermissionTo(Permission::findOrCreate('modulo usuarios', 'web'));
    Role::findOrCreate('Repartidor', 'web')->update(['estado' => true]);

    $this->actingAs($admin)->get(route('usuarios.create'))
        ->assertOk()
        ->assertSee('x-model="rol"', false)
        ->assertSee('x-show="rol === \'Repartidor\'"', false)
        ->assertSee('Esto no registra asistencia', false);
});

it('limpia toda la configuracion logistica al cambiar a un rol no repartidor', function (): void {
    [$sede, $principal] = coberturaTerritorial();
    $admin = usuarioTerritorial('SuperAdmin', '71110019');
    $admin->givePermissionTo(Permission::findOrCreate('modulo usuarios', 'web'));
    Role::findOrCreate('Cliente', 'web')->update(['estado' => true]);
    $repartidor = usuarioTerritorial('Repartidor', '71110020');
    $repartidor->update([
        'sede_id' => $sede->id, 'vehiculo_placa_predeterminada' => 'ABC-999',
        'capacidad_vehiculo_unidades' => 50, 'disponible_reparto' => true,
    ]);
    $repartidor->zonasReparto()->attach($principal->id, ['prioridad' => 'PRINCIPAL']);

    $this->actingAs($admin)->put(route('usuarios.update', $repartidor), [
        'usuario' => $repartidor->usuario, 'email' => $repartidor->email, 'dni' => $repartidor->dni,
        'rol' => 'Cliente', 'estado' => '1', 'sede_id' => $sede->id,
    ])->assertRedirect(route('usuarios.index'));

    $repartidor->refresh();
    expect($repartidor->hasRole('Cliente'))->toBeTrue()
        ->and($repartidor->sede_id)->toBe($sede->id)
        ->and($repartidor->vehiculo_placa_predeterminada)->toBeNull()
        ->and($repartidor->capacidad_vehiculo_unidades)->toBeNull()
        ->and($repartidor->disponible_reparto)->toBeFalse()
        ->and($repartidor->zonasReparto()->count())->toBe(0);
});

it('impide asignar lotes a un repartidor no disponible', function (): void {
    [$sede, $zona] = coberturaTerritorial();
    $admin = usuarioTerritorial('SuperAdmin', '71110021');
    $repartidor = usuarioTerritorial('Repartidor', '71110022');
    $repartidor->update(['sede_id' => $sede->id, 'disponible_reparto' => false]);
    $repartidor->zonasReparto()->attach($zona->id, ['prioridad' => 'PRINCIPAL']);
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => 'Cliente disponibilidad', 'documento' => '71110023',
        'password' => 'secret123', 'estado' => true,
    ]);
    $pedido = Pedido::create([
        'cliente_id' => $cliente->id, 'codigo_comprobante' => 'PED-DISP-001',
        'metodo_pago' => 'efectivo', 'tipo_comprobante' => 'NOTA_VENTA', 'direccion_envio' => 'Calle 2',
        'estado_pago' => 'pendiente', 'estado_entrega' => 'pendiente', 'sede_id' => $sede->id,
        'zona_reparto_id' => $zona->id, 'total' => 10,
    ]);

    expect(fn () => app(DeliveryService::class)->asignarLote([$pedido->id], $repartidor->id, $admin->id))
        ->toThrow(ValidationException::class, 'no está disponible');
});

it('clasifica un pedido pendiente y prioriza la cobertura del repartidor', function (): void {
    [$sede, $zona] = coberturaTerritorial();
    $admin = usuarioTerritorial('SuperAdmin', '71110004');
    $admin->givePermissionTo(Permission::findOrCreate('modulo delivery', 'web'));
    $repartidor = usuarioTerritorial('Repartidor', '71110005');
    $repartidor->update(['sede_id' => $sede->id]);
    $repartidor->zonasReparto()->attach($zona->id, ['prioridad' => 'PRINCIPAL']);
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => 'Cliente de zona', 'documento' => '71110006',
        'direccion' => 'Calle 1', 'condicion_pago' => 'Contado', 'comprobante_predeterminado' => 'Boleta',
        'password' => 'secret123', 'estado' => true,
    ]);
    $pedido = Pedido::create([
        'cliente_id' => $cliente->id, 'codigo_comprobante' => 'PED-ZONA-001', 'metodo_pago' => 'efectivo',
        'tipo_comprobante' => 'NOTA_VENTA', 'direccion_envio' => 'Calle 1', 'estado_pago' => 'pendiente',
        'estado_entrega' => 'pendiente', 'total' => 10,
    ]);

    $this->actingAs($admin)->patch(route('pedidos.cobertura', $pedido), ['zona_reparto_id' => $zona->id])->assertRedirect();
    expect($pedido->refresh()->sede_id)->toBe($sede->id)
        ->and($pedido->sede_nombre_entrega)->toBe($sede->nombre)
        ->and($pedido->zona_reparto_id)->toBe($zona->id)
        ->and($pedido->zona_nombre_entrega)->toBe($zona->nombre)
        ->and($pedido->estado_verificacion_territorial)->toBe(ClienteDireccion::VERIFICACION_SIN_UBICACION)
        ->and($pedido->distrito_entrega)->toBe('San Pedro');

    $respuesta = $this->actingAs($admin)->get(route('pedidos.index', [
        'estado' => 'pendiente', 'repartidor_id' => $repartidor->id,
    ]));
    $respuesta->assertOk()
        ->assertViewHas('filtros', fn (array $filtros): bool => $filtros['compatibilidad'] === 'todos')
        ->assertSee('ZONA PRINCIPAL')
        ->assertSee('Revisa la propuesta y modifica la selección de pedidos antes de asignar.')
        ->assertSee('Restaurar sugerencia');
});

it('ordena todos los pendientes y sugiere solo la cobertura que cabe en el vehículo', function (): void {
    [$sede, $principal] = coberturaTerritorial();
    $apoyo = ZonaReparto::create([
        'sede_id' => $sede->id, 'codigo' => 'ZONA-APOYO-PLAN', 'nombre' => 'Zona Apoyo', 'activo' => true,
    ]);
    $fuera = ZonaReparto::create([
        'sede_id' => $sede->id, 'codigo' => 'ZONA-FUERA-PLAN', 'nombre' => 'Fuera de cobertura', 'activo' => true,
    ]);
    $otraSede = Sede::create(['codigo' => 'SEDE-PLAN-SUR', 'nombre' => 'Sede Sur', 'activo' => true]);
    $otraZona = ZonaReparto::create([
        'sede_id' => $otraSede->id, 'codigo' => 'ZONA-PLAN-SUR', 'nombre' => 'Zona Sur', 'activo' => true,
    ]);
    $admin = usuarioTerritorial('SuperAdmin', '71110101');
    $admin->givePermissionTo(Permission::findOrCreate('modulo delivery', 'web'));
    $repartidor = usuarioTerritorial('Repartidor', '71110102');
    $repartidor->update([
        'sede_id' => $sede->id, 'disponible_reparto' => true, 'capacidad_vehiculo_unidades' => 3,
    ]);
    $repartidor->zonasReparto()->attach($principal->id, ['prioridad' => 'PRINCIPAL']);
    $repartidor->zonasReparto()->attach($apoyo->id, ['prioridad' => 'APOYO']);
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => 'Cliente planificación', 'documento' => '71110103',
        'password' => 'secret123', 'estado' => true,
    ]);
    $producto = Producto::create([
        'nombreProducto' => 'Bidón planificación', 'estado' => true, 'unidad_medida' => 'UND',
        'stock_minimo' => 1, 'stock' => 50, 'tipoProducto' => 'DESCARTABLE', 'incluye_envase' => false,
    ]);
    $crear = function (string $codigo, ?Sede $sedePedido, ?ZonaReparto $zona, int $cantidad) use ($cliente, $producto): Pedido {
        $pedido = Pedido::create([
            'cliente_id' => $cliente->id, 'codigo_comprobante' => $codigo, 'metodo_pago' => 'efectivo',
            'tipo_comprobante' => 'NOTA_VENTA', 'direccion_envio' => $codigo, 'estado_pago' => 'pendiente',
            'estado_entrega' => 'pendiente', 'sede_id' => $sedePedido?->id, 'zona_reparto_id' => $zona?->id,
            'clasificacion_entrega' => $zona ? 'CLASIFICADA' : 'SIN_CLASIFICAR', 'total' => $cantidad * 10,
        ]);
        $pedido->detalles()->create([
            'producto_id' => $producto->id, 'cantidad' => $cantidad, 'precio' => 10, 'subtotal' => $cantidad * 10,
        ]);

        return $pedido;
    };
    $pedidoPrincipal = $crear('PED-PLAN-PRINCIPAL', $sede, $principal, 2);
    $pedidoApoyo = $crear('PED-PLAN-APOYO', $sede, $apoyo, 1);
    $pedidoMismaSede = $crear('PED-PLAN-MISMA-SEDE', $sede, $fuera, 1);
    $pedidoOtraSede = $crear('PED-PLAN-OTRA-SEDE', $otraSede, $otraZona, 1);
    $pedidoSinClasificar = $crear('PED-PLAN-SIN-CLASIFICAR', null, null, 1);

    $respuesta = $this->actingAs($admin)->get(route('pedidos.index', [
        'estado' => 'pendiente', 'repartidor_id' => $repartidor->id,
    ]));

    $respuesta->assertOk()
        ->assertViewHas('pedidos', fn ($pagina): bool => $pagina->getCollection()->pluck('id')->all() === [
            $pedidoPrincipal->id, $pedidoApoyo->id, $pedidoMismaSede->id, $pedidoOtraSede->id, $pedidoSinClasificar->id,
        ])
        ->assertViewHas('sugerencias', fn (array $sugerencias): bool => array_column($sugerencias, 'id') === [
            $pedidoPrincipal->id, $pedidoApoyo->id,
        ])
        ->assertSee('ZONA PRINCIPAL')
        ->assertSee('ZONA DE APOYO')
        ->assertSee('PENDIENTE DE CLASIFICACIÓN')
        // Con repartidor elegido solo se muestra su cobertura: lo que está fuera
        // de sus zonas se descarta temporalmente de la bandeja de asignación.
        ->assertDontSee('MISMA SEDE · FUERA DE COBERTURA')
        ->assertDontSee('OTRA SEDE')
        ->assertDontSee($pedidoMismaSede->codigo_comprobante)
        ->assertDontSee($pedidoOtraSede->codigo_comprobante)
        // El pedido sin clasificar queda al final para aceptarlo o descartarlo.
        ->assertSeeInOrder([
            $pedidoPrincipal->codigo_comprobante,
            $pedidoApoyo->codigo_comprobante,
            $pedidoSinClasificar->codigo_comprobante,
        ])
        ->assertSee('Confirma la zona o descarta el pedido')
        ->assertSee('Planificador operativo')
        ->assertSee('Puedes cambiarlo; cobertura, capacidad y selección se recalcularán.')
        ->assertSee('Todos priorizados');
});

it('muestra primero los comprobantes por verificar y no los propone para el lote', function (): void {
    [$sede, $zona] = coberturaTerritorial();
    $admin = usuarioTerritorial('SuperAdmin', '71110131');
    $admin->givePermissionTo(Permission::findOrCreate('modulo delivery', 'web'));
    $repartidor = usuarioTerritorial('Repartidor', '71110132');
    $repartidor->update([
        'sede_id' => $sede->id, 'disponible_reparto' => true, 'capacidad_vehiculo_unidades' => 10,
    ]);
    $repartidor->zonasReparto()->attach($zona->id, ['prioridad' => 'PRINCIPAL']);
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => 'Cliente comprobantes', 'documento' => '71110133',
        'password' => 'secret123', 'estado' => true,
    ]);
    $producto = Producto::create([
        'nombreProducto' => 'Bidón comprobantes', 'estado' => true, 'unidad_medida' => 'UND',
        'stock_minimo' => 1, 'stock' => 50, 'tipoProducto' => 'DESCARTABLE', 'incluye_envase' => false,
    ]);
    $crear = function (string $codigo, ?ZonaReparto $zonaPedido, string $verificacion) use ($cliente, $producto, $sede): Pedido {
        $pedido = Pedido::create([
            'cliente_id' => $cliente->id, 'codigo_comprobante' => $codigo, 'metodo_pago' => 'yape',
            'tipo_comprobante' => 'NOTA_VENTA', 'direccion_envio' => $codigo, 'estado_pago' => 'pendiente',
            'estado_entrega' => 'pendiente', 'sede_id' => $zonaPedido ? $sede->id : null,
            'zona_reparto_id' => $zonaPedido?->id,
            'clasificacion_entrega' => $zonaPedido ? 'CLASIFICADA' : 'SIN_CLASIFICAR',
            'estado_verificacion_pago' => $verificacion, 'total' => 10,
        ]);
        $pedido->detalles()->create([
            'producto_id' => $producto->id, 'cantidad' => 1, 'precio' => 10, 'subtotal' => 10,
        ]);

        return $pedido;
    };
    $pedidoPago = $crear('PED-PAGO-PRIMERO', $zona, Pedido::PAGO_PENDIENTE_REVISION);
    $pedidoNormal = $crear('PED-PAGO-NORMAL', $zona, Pedido::PAGO_NO_REQUIERE_VERIFICACION);
    $pedidoSinClasificar = $crear('PED-PAGO-SIN-ZONA', null, Pedido::PAGO_NO_REQUIERE_VERIFICACION);

    $this->actingAs($admin)->get(route('pedidos.index', [
        'estado' => 'pendiente', 'repartidor_id' => $repartidor->id,
    ]))->assertOk()
        ->assertSeeInOrder([
            'Pagos por verificar',
            $pedidoPago->codigo_comprobante,
            $pedidoNormal->codigo_comprobante,
            $pedidoSinClasificar->codigo_comprobante,
        ])
        ->assertSee('Confirma el comprobante antes de asignar')
        ->assertSee('Confirma la zona o descarta el pedido')
        // Un comprobante en revisión nunca entra a la propuesta automática.
        ->assertViewHas('sugerencias', fn (array $sugerencias): bool => array_column($sugerencias, 'id') === [
            $pedidoNormal->id,
        ]);
});

it('muestra el selector operativo dentro de la tarjeta inicial de planificación', function (): void {
    [$sede, $zona] = coberturaTerritorial();
    $admin = usuarioTerritorial('SuperAdmin', '71110111');
    $admin->givePermissionTo(Permission::findOrCreate('modulo delivery', 'web'));
    $repartidor = usuarioTerritorial('Repartidor', '71110112');
    $repartidor->update(['sede_id' => $sede->id, 'disponible_reparto' => true]);
    $repartidor->zonasReparto()->attach($zona->id, ['prioridad' => 'PRINCIPAL']);
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => 'Cliente selector', 'documento' => '71110113',
        'telefono' => '987654321', 'password' => 'secret123', 'estado' => true,
    ]);
    Pedido::create([
        'cliente_id' => $cliente->id, 'codigo_comprobante' => 'PED-SELECTOR-001', 'metodo_pago' => 'efectivo',
        'tipo_comprobante' => 'NOTA_VENTA', 'direccion_envio' => 'Zona selector', 'estado_pago' => 'pendiente',
        'estado_entrega' => 'pendiente', 'sede_id' => $sede->id, 'zona_reparto_id' => $zona->id,
        'clasificacion_entrega' => 'CLASIFICADA', 'total' => 10,
    ]);

    $this->actingAs($admin)->get(route('pedidos.index', ['estado' => 'pendiente']))
        ->assertOk()
        ->assertSee('Crear lote asistido')
        ->assertSee('Repartidor para el lote')
        ->assertSee('La propuesta se calculará según su cobertura y capacidad.')
        ->assertSee('Principal')
        ->assertSee('Fuera de cobertura')
        ->assertSee('Sin clasificar')
        ->assertSee('Buscar o filtrar pedidos')
        ->assertSee('Propuesta automática')
        ->assertSee('Llamar')
        ->assertSee('WhatsApp')
        ->assertSee('Cómo llegar')
        ->assertSee('destination=Zona%20selector', false)
        ->assertSee('wa.me/51987654321', false)
        ->assertDontSee('Selecciona primero un repartidor')
        ->assertSee('Selecciona uno para preparar la propuesta del lote.')
        ->assertSee($repartidor->usuario);
});

it('usa el whatsapp del cliente cuando es distinto al teléfono de llamadas', function (): void {
    [$sede, $zona] = coberturaTerritorial();
    $admin = usuarioTerritorial('SuperAdmin', '71110114');
    $admin->givePermissionTo(Permission::findOrCreate('modulo delivery', 'web'));
    Role::findOrCreate('Repartidor', 'web');
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => 'Cliente dos números', 'documento' => '71110115',
        'telefono' => '987654321', 'telefono_whatsapp' => '912345678',
        'password' => 'secret123', 'estado' => true,
    ]);
    Pedido::create([
        'cliente_id' => $cliente->id, 'codigo_comprobante' => 'PED-WHATSAPP-001', 'metodo_pago' => 'efectivo',
        'tipo_comprobante' => 'NOTA_VENTA', 'direccion_envio' => 'Zona whatsapp', 'estado_pago' => 'pendiente',
        'estado_entrega' => 'pendiente', 'sede_id' => $sede->id, 'zona_reparto_id' => $zona->id,
        'clasificacion_entrega' => 'CLASIFICADA', 'total' => 10,
    ]);

    $this->actingAs($admin)->get(route('pedidos.index', ['estado' => 'pendiente']))
        ->assertOk()
        ->assertSee('tel:987654321', false)
        ->assertSee('wa.me/51912345678', false)
        ->assertDontSee('wa.me/51987654321', false);
});

it('muestra un resumen operativo permanente de los pedidos pendientes sin elegir repartidor', function (): void {
    [$sede, $zona] = coberturaTerritorial();
    $zonaInactiva = ZonaReparto::create([
        'sede_id' => $sede->id,
        'codigo' => 'ZONA-INACTIVA-RESUMEN',
        'nombre' => 'Zona inactiva',
        'activo' => false,
    ]);
    $admin = usuarioTerritorial('SuperAdmin', '71110121');
    $admin->givePermissionTo(Permission::findOrCreate('modulo delivery', 'web'));
    $repartidor = usuarioTerritorial('Repartidor', '71110122');
    $repartidor->update(['sede_id' => $sede->id, 'disponible_reparto' => true]);
    $repartidor->zonasReparto()->attach($zona->id, ['prioridad' => 'PRINCIPAL']);
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente resumen operativo',
        'documento' => '71110123',
        'password' => 'secret123',
        'estado' => true,
    ]);
    $producto = Producto::create([
        'nombreProducto' => 'Bidón resumen operativo',
        'estado' => true,
        'unidad_medida' => 'UND',
        'stock_minimo' => 1,
        'stock' => 50,
        'tipoProducto' => 'DESCARTABLE',
        'incluye_envase' => false,
    ]);

    foreach ([
        ['PED-RESUMEN-LISTO', $sede->id, $zona->id, 'CLASIFICADA', 2],
        ['PED-RESUMEN-SIN-ZONA', null, null, 'SIN_CLASIFICAR', 1],
        ['PED-RESUMEN-INACTIVO', $sede->id, $zonaInactiva->id, 'CLASIFICADA', 4],
    ] as [$codigo, $sedeId, $zonaId, $clasificacion, $cantidad]) {
        $pedido = Pedido::create([
            'cliente_id' => $cliente->id,
            'codigo_comprobante' => $codigo,
            'metodo_pago' => 'efectivo',
            'tipo_comprobante' => 'NOTA_VENTA',
            'direccion_envio' => $codigo,
            'estado_pago' => 'pendiente',
            'estado_entrega' => 'pendiente',
            'sede_id' => $sedeId,
            'zona_reparto_id' => $zonaId,
            'clasificacion_entrega' => $clasificacion,
            'total' => $cantidad * 10,
        ]);
        $pedido->detalles()->create([
            'producto_id' => $producto->id,
            'cantidad' => $cantidad,
            'precio' => 10,
            'subtotal' => $cantidad * 10,
        ]);
    }

    $this->actingAs($admin)->get(route('pedidos.index', ['estado' => 'pendiente']))
        ->assertOk()
        ->assertViewHas('resumenOperativo', fn (array $resumen): bool => $resumen === [
            'pendientes' => 3,
            'listos' => 1,
            'requieren_revision' => 2,
            'revision_recomendada' => 0,
            'fuera_radio' => 0,
            'sin_clasificar' => 1,
            'pagos_por_verificar' => 0,
            'monto_pagos_por_verificar' => 0.0,
            'monto_pendientes' => 70.0,
            'repartidores_disponibles' => 1,
            'unidades_pendientes' => 7,
        ])
        ->assertSee('Resumen general de reparto')
        ->assertSee('Descartados')
        ->assertSee('Atención')
        ->assertSee('1 sin clasificar')
        ->assertSee('2 pedidos requieren revisión territorial');
});

it('abre cada bandeja del resumen en el centro de reparto unificado', function (): void {
    [$sede, $zona] = coberturaTerritorial();
    $admin = usuarioTerritorial('SuperAdmin', '71110124');
    $admin->givePermissionTo(Permission::findOrCreate('modulo delivery', 'web'));
    usuarioTerritorial('Repartidor', '71110127');
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente panel consolidado',
        'documento' => '71110125',
        'telefono' => '987654322',
        'password' => 'secret123',
        'estado' => true,
    ]);

    $bandejas = [
        'pendiente' => 'PED-PANEL-PENDIENTE',
        'asignado' => 'PED-PANEL-ASIGNADO',
        'en_ruta' => 'PED-PANEL-RUTA',
        'entregado' => 'PED-PANEL-ENTREGADO',
        'reprogramacion_pendiente' => 'PED-PANEL-REPROGRAMAR',
        'cancelado' => 'PED-PANEL-CANCELADO',
    ];

    foreach ($bandejas as $estado => $codigo) {
        Pedido::create([
            'cliente_id' => $cliente->id,
            'codigo_comprobante' => $codigo,
            'metodo_pago' => 'efectivo',
            'tipo_comprobante' => 'NOTA_VENTA',
            'direccion_envio' => 'Dirección '.$estado,
            'estado_pago' => 'pendiente',
            'estado_entrega' => $estado,
            'sede_id' => $sede->id,
            'zona_reparto_id' => $zona->id,
            'clasificacion_entrega' => 'CLASIFICADA',
            'total' => 20,
        ]);
    }

    $this->actingAs($admin)->get(route('pedidos.index', ['estado' => 'pendiente']))
        ->assertOk()
        ->assertSee('Resumen general de reparto')
        ->assertSee('Pendientes')
        ->assertSee('Asignados')
        ->assertSee('En ruta')
        ->assertSee('Entregados')
        ->assertSee('Reprogramar')
        ->assertSee('Descartados')
        ->assertSee('Atención')
        ->assertDontSee('Panel consolidado')
        ->assertDontSee('Vista consolidada');

    foreach ($bandejas as $estado => $codigo) {
        $this->actingAs($admin)->get(route('pedidos.index', ['estado' => $estado]))
            ->assertOk()
            ->assertSee($codigo);
    }

    $this->actingAs($admin)->get(route('pedidos.panel'))
        ->assertOk()
        ->assertSee('El panel consolidado ahora es el centro de reparto')
        ->assertSee('Ir al centro de reparto')
        ->assertSee('Historial unificado');
});

it('abre el mapa de rutas en una ventana dedicada sin el resto de la bandeja', function (): void {
    $admin = usuarioTerritorial('SuperAdmin', '71110126');
    $admin->givePermissionTo(Permission::findOrCreate('modulo delivery', 'web'));
    usuarioTerritorial('Repartidor', '71110128');

    $this->actingAs($admin)->get(route('pedidos.index', ['estado' => 'en_ruta', 'vista' => 'mapa']))
        ->assertOk()
        ->assertSee('Mapa de rutas activas')
        ->assertSee('Cerrar ventana')
        ->assertSee('data-reparto-map', false)
        ->assertDontSee('Resumen general de reparto');
});

it('organiza las bandejas de asignados y entregados por lotes desplegables', function (): void {
    [$sede, $zona] = coberturaTerritorial();
    $admin = usuarioTerritorial('SuperAdmin', '71110131');
    $admin->givePermissionTo(Permission::findOrCreate('modulo delivery', 'web'));
    $repartidor = usuarioTerritorial('Repartidor', '71110132');
    $repartidor->update(['sede_id' => $sede->id, 'disponible_reparto' => false]);
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => 'Cliente por lote', 'documento' => '71110133',
        'password' => 'secret123', 'estado' => true,
    ]);
    $producto = Producto::create([
        'nombreProducto' => 'Bidón agrupado', 'estado' => true, 'unidad_medida' => 'UND',
        'stock_minimo' => 1, 'stock' => 50, 'tipoProducto' => 'DESCARTABLE', 'incluye_envase' => false,
    ]);
    $crearLote = function (string $estadoPedido, string $estadoLote, string $codigo, int $cantidad) use ($admin, $repartidor, $cliente, $producto, $sede, $zona): array {
        $lote = RepartoLote::create([
            'repartidor_id' => $repartidor->id,
            'asignado_por_id' => $admin->id,
            'estado' => $estadoLote,
            'vehiculo_placa' => 'ABC-123',
            'asignado_at' => now()->subHour(),
            'completado_at' => $estadoLote === RepartoLote::COMPLETADO ? now() : null,
        ]);
        $pedido = Pedido::create([
            'cliente_id' => $cliente->id, 'codigo_comprobante' => $codigo, 'metodo_pago' => 'efectivo',
            'tipo_comprobante' => 'NOTA_VENTA', 'direccion_envio' => 'Destino '.$codigo,
            'estado_pago' => 'pendiente', 'estado_entrega' => $estadoPedido, 'sede_id' => $sede->id,
            'zona_reparto_id' => $zona->id, 'clasificacion_entrega' => 'CLASIFICADA', 'total' => $cantidad * 10,
        ]);
        $pedido->detalles()->create([
            'producto_id' => $producto->id, 'cantidad' => $cantidad, 'precio' => 10, 'subtotal' => $cantidad * 10,
        ]);
        Delivery::create([
            'reparto_lote_id' => $lote->id, 'pedido_id' => $pedido->id, 'numero_intento' => 1,
            'repartidor_id' => $repartidor->id, 'vehiculo_placa' => 'ABC-123',
            'hora_asignacion' => now()->subHour(), 'hora_entrega' => $estadoPedido === 'entregado' ? now() : null,
            'estado' => strtoupper($estadoPedido),
        ]);

        return [$lote, $pedido];
    };

    [$loteAsignado, $pedidoAsignado] = $crearLote('asignado', RepartoLote::ASIGNADO, 'PED-LOTE-ASIGNADO', 2);
    [$loteEntregado, $pedidoEntregado] = $crearLote('entregado', RepartoLote::COMPLETADO, 'PED-LOTE-ENTREGADO', 3);

    $this->actingAs($admin)->get(route('pedidos.index', ['estado' => 'asignado']))
        ->assertOk()
        ->assertSee('Lotes preparados para reparto')
        ->assertSee('Lote #'.str_pad((string) $loteAsignado->id, 6, '0', STR_PAD_LEFT))
        ->assertSee('Ver pedidos')
        ->assertSee($pedidoAsignado->codigo_comprobante)
        ->assertDontSee($pedidoEntregado->codigo_comprobante);

    $this->actingAs($admin)->get(route('pedidos.index', ['estado' => 'entregado']))
        ->assertOk()
        ->assertSee('Historial de lotes completados')
        ->assertSee('Lote #'.str_pad((string) $loteEntregado->id, 6, '0', STR_PAD_LEFT))
        ->assertSee('Completado')
        ->assertSee('3 unidades')
        ->assertSee($pedidoEntregado->codigo_comprobante)
        ->assertDontSee($pedidoAsignado->codigo_comprobante);
});

it('impide crear un lote que exceda la capacidad configurada del vehículo', function (): void {
    [$sede, $zona] = coberturaTerritorial();
    $admin = usuarioTerritorial('SuperAdmin', '71110031');
    $repartidor = usuarioTerritorial('Repartidor', '71110032');
    $repartidor->update([
        'sede_id' => $sede->id,
        'disponible_reparto' => true,
        'capacidad_vehiculo_unidades' => 3,
    ]);
    $repartidor->zonasReparto()->attach($zona->id, ['prioridad' => 'PRINCIPAL']);
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => 'Cliente capacidad', 'documento' => '71110033',
        'password' => 'secret123', 'estado' => true,
    ]);
    $producto = Producto::create([
        'nombreProducto' => 'Bidón para capacidad', 'estado' => true, 'unidad_medida' => 'UND',
        'stock_minimo' => 1, 'stock' => 20, 'tipoProducto' => 'DESCARTABLE', 'incluye_envase' => false,
    ]);
    $pedidos = collect([1, 2])->map(function (int $numero) use ($cliente, $producto, $sede, $zona): Pedido {
        $pedido = Pedido::create([
            'cliente_id' => $cliente->id, 'codigo_comprobante' => 'PED-CAP-'.$numero,
            'metodo_pago' => 'efectivo', 'tipo_comprobante' => 'NOTA_VENTA',
            'direccion_envio' => 'Zona capacidad', 'estado_pago' => 'pendiente', 'estado_entrega' => 'pendiente',
            'sede_id' => $sede->id, 'zona_reparto_id' => $zona->id,
            'clasificacion_entrega' => 'CLASIFICADA', 'total' => 20,
        ]);
        $pedido->detalles()->create([
            'producto_id' => $producto->id, 'cantidad' => 2, 'precio' => 10, 'subtotal' => 20,
        ]);

        return $pedido;
    });

    expect(fn () => app(DeliveryService::class)->asignarLote(
        $pedidos->pluck('id')->all(), $repartidor->id, $admin->id
    ))->toThrow(ValidationException::class, 'supera la capacidad');

    expect($pedidos->map(fn (Pedido $pedido) => $pedido->refresh()->estado_entrega)->unique()->all())
        ->toBe(['pendiente']);
});

it('impide mezclar zonas de otra sede en la cobertura de un repartidor', function (): void {
    [$sede, $zona] = coberturaTerritorial();
    $otraSede = Sede::create(['codigo' => 'SEDE-OTRA', 'nombre' => 'Otra sede', 'activo' => true]);
    $otraZona = ZonaReparto::create(['sede_id' => $otraSede->id, 'codigo' => 'ZONA-OTRA', 'nombre' => 'Otra zona', 'activo' => true]);
    $admin = usuarioTerritorial('SuperAdmin', '71110007');
    $admin->givePermissionTo(Permission::findOrCreate('modulo usuarios', 'web'));
    Role::findOrCreate('Repartidor', 'web')->update(['estado' => true]);

    $this->actingAs($admin)->from(route('usuarios.create'))->post(route('usuarios.store'), [
        'usuario' => 'Cobertura inválida', 'email' => 'invalida@test.local', 'dni' => '71110008',
        'password' => 'secret123', 'password_confirmation' => 'secret123', 'estado' => '1', 'rol' => 'Repartidor',
        'sede_id' => $sede->id, 'zonas_reparto' => [$zona->id, $otraZona->id], 'zona_principal_id' => $zona->id,
    ])->assertRedirect(route('usuarios.create'))->assertSessionHasErrors('zonas_reparto');
    $this->assertDatabaseMissing('users', ['dni' => '71110008']);
});

it('publica únicamente la cobertura activa al cliente móvil autenticado', function (): void {
    [$sede, $zona] = coberturaTerritorial();
    $inactiva = ZonaReparto::create([
        'sede_id' => $sede->id, 'codigo' => 'ZONA-INACTIVA', 'nombre' => 'Zona inactiva', 'activo' => false,
    ]);
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => 'Cliente móvil', 'documento' => '71110009',
        'condicion_pago' => 'Contado', 'comprobante_predeterminado' => 'Boleta', 'password' => 'secret123', 'estado' => true,
    ]);
    Sanctum::actingAs($cliente, ['role:cliente']);

    $this->getJson('/api/reparto/cobertura')->assertOk()
        ->assertJsonPath('data.0.id', $sede->id)
        ->assertJsonPath('data.0.latitud', -4.5791)
        ->assertJsonPath('data.0.es_principal', true)
        ->assertJsonPath('data.0.zonas.0.id', $zona->id)
        ->assertJsonPath('data.0.zonas.0.latitud', -4.5792)
        ->assertJsonPath('data.0.zonas.0.radio_cobertura_km', 3.5)
        ->assertJsonMissing(['id' => $inactiva->id]);
});

it('hace estricta la sede y las zonas al asignar un lote territorial', function (): void {
    [$sede, $zona] = coberturaTerritorial();
    $otraZona = ZonaReparto::create([
        'sede_id' => $sede->id, 'codigo' => 'ZONA-FUERA', 'nombre' => 'Zona fuera de ruta', 'activo' => true,
    ]);
    $admin = usuarioTerritorial('SuperAdmin', '71110010');
    $repartidor = usuarioTerritorial('Repartidor', '71110011');
    $repartidor->update(['sede_id' => $sede->id]);
    $repartidor->zonasReparto()->attach($zona->id, ['prioridad' => 'PRINCIPAL']);
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => 'Cliente fuera', 'documento' => '71110012',
        'password' => 'secret123', 'estado' => true,
    ]);
    $pedido = Pedido::create([
        'cliente_id' => $cliente->id, 'codigo_comprobante' => 'PED-ZONA-STRICT',
        'metodo_pago' => 'efectivo', 'tipo_comprobante' => 'NOTA_VENTA',
        'direccion_envio' => 'Calle fuera', 'estado_pago' => 'pendiente', 'estado_entrega' => 'pendiente',
        'sede_id' => $sede->id, 'zona_reparto_id' => $otraZona->id,
        'clasificacion_entrega' => ClienteDireccion::CLASIFICADA, 'total' => 10,
    ]);

    expect(fn () => app(DeliveryService::class)->asignarLote([$pedido->id], $repartidor->id, $admin->id))
        ->toThrow(ValidationException::class, 'zonas asignadas');
});

/**
 * Escenario reutilizable: repartidor con cobertura y capacidad, cliente y
 * producto listos para crear pedidos medidos en unidades.
 *
 * @return array{admin: User, repartidor: User, crear: callable(string, int): Pedido}
 */
function escenarioCapacidadReparto(string $sufijo, int $capacidad): array
{
    [$sede, $zona] = coberturaTerritorial();
    $admin = usuarioTerritorial('SuperAdmin', '7111'.$sufijo.'01');
    $repartidor = usuarioTerritorial('Repartidor', '7111'.$sufijo.'02');
    $repartidor->update([
        'sede_id' => $sede->id,
        'disponible_reparto' => true,
        'capacidad_vehiculo_unidades' => $capacidad,
    ]);
    $repartidor->zonasReparto()->attach($zona->id, ['prioridad' => 'PRINCIPAL']);
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => 'Cliente capacidad '.$sufijo,
        'documento' => '7111'.$sufijo.'03', 'password' => 'secret123', 'estado' => true,
    ]);
    $producto = Producto::create([
        'nombreProducto' => 'Bidón capacidad '.$sufijo, 'estado' => true, 'unidad_medida' => 'UND',
        'stock_minimo' => 1, 'stock' => 50, 'tipoProducto' => 'DESCARTABLE', 'incluye_envase' => false,
    ]);
    $crear = function (string $codigo, int $cantidad) use ($cliente, $producto, $sede, $zona): Pedido {
        $pedido = Pedido::create([
            'cliente_id' => $cliente->id, 'codigo_comprobante' => $codigo,
            'metodo_pago' => 'efectivo', 'tipo_comprobante' => 'NOTA_VENTA',
            'direccion_envio' => 'Zona '.$codigo, 'estado_pago' => 'pendiente', 'estado_entrega' => 'pendiente',
            'sede_id' => $sede->id, 'zona_reparto_id' => $zona->id,
            'clasificacion_entrega' => 'CLASIFICADA', 'total' => $cantidad * 10,
        ]);
        $pedido->detalles()->create([
            'producto_id' => $producto->id, 'cantidad' => $cantidad, 'precio' => 10, 'subtotal' => $cantidad * 10,
        ]);

        return $pedido;
    };

    return ['admin' => $admin, 'repartidor' => $repartidor, 'crear' => $crear];
}

it('agrega pedidos al mismo lote mientras el repartidor no inicie ruta', function (): void {
    ['admin' => $admin, 'repartidor' => $repartidor, 'crear' => $crear] = escenarioCapacidadReparto('0201', 5);
    $primero = $crear('PED-AGREGA-1', 2);
    $segundo = $crear('PED-AGREGA-2', 3);

    $lote = app(DeliveryService::class)->asignarLote([$primero->id], $repartidor->id, $admin->id);
    $mismoLote = app(DeliveryService::class)->asignarLote([$segundo->id], $repartidor->id, $admin->id);

    expect($mismoLote->id)->toBe($lote->id)
        ->and(RepartoLote::count())->toBe(1)
        ->and($mismoLote->entregas()->count())->toBe(2)
        ->and($primero->refresh()->estado_entrega)->toBe('asignado')
        ->and($segundo->refresh()->estado_entrega)->toBe('asignado')
        ->and($repartidor->refresh()->unidadesEnLotePendiente())->toBe(5)
        ->and($repartidor->estadoReparto())->toBe('lleno')
        ->and($repartidor->puedeRecibirLote())->toBeFalse();
});

it('valida el cupo acumulado del lote al agregar más pedidos', function (): void {
    ['admin' => $admin, 'repartidor' => $repartidor, 'crear' => $crear] = escenarioCapacidadReparto('0202', 5);
    $primero = $crear('PED-CUPO-1', 3);
    $segundo = $crear('PED-CUPO-2', 3);

    app(DeliveryService::class)->asignarLote([$primero->id], $repartidor->id, $admin->id);

    expect(fn () => app(DeliveryService::class)->asignarLote([$segundo->id], $repartidor->id, $admin->id))
        ->toThrow(ValidationException::class, 'Cupo disponible: 2');

    expect($segundo->refresh()->estado_entrega)->toBe('pendiente')
        ->and($repartidor->refresh()->unidadesEnLotePendiente())->toBe(3);
});

it('cierra el lote y bloquea nuevas asignaciones cuando el repartidor inicia ruta', function (): void {
    ['admin' => $admin, 'repartidor' => $repartidor, 'crear' => $crear] = escenarioCapacidadReparto('0203', 10);
    $enRuta = $crear('PED-RUTA-1', 2);
    $posterior = $crear('PED-RUTA-2', 1);

    $lote = app(DeliveryService::class)->asignarLote([$enRuta->id], $repartidor->id, $admin->id);
    app(DeliveryService::class)->iniciarLote($lote->id, $repartidor->id);

    expect($repartidor->refresh()->puedeRecibirLote())->toBeFalse()
        ->and($repartidor->estadoReparto())->toBe('en_ruta')
        ->and(User::query()->disponiblesParaReparto()->whereKey($repartidor->id)->exists())->toBeFalse();

    expect(fn () => app(DeliveryService::class)->asignarLote([$posterior->id], $repartidor->id, $admin->id))
        ->toThrow(ValidationException::class, 'ya inició la ruta');
});

it('descuenta del cupo las unidades ya comprometidas al sugerir pedidos', function (): void {
    ['repartidor' => $repartidor, 'crear' => $crear] = escenarioCapacidadReparto('0204', 5);
    $crear('PED-COMPROMETIDO', 3);
    $pequeno = $crear('PED-SUGERIDO-1', 1);
    $grande = $crear('PED-SUGERIDO-3', 3);

    $servicio = app(PlanificacionRepartoService::class);
    $pendientes = Pedido::query()
        ->whereIn('id', [$pequeno->id, $grande->id])
        ->with(['detalles', 'cliente', 'sede', 'zonaReparto'])
        ->orderBy('id')
        ->get();

    $sugerencias = $servicio->sugerencias($servicio->ordenar($pendientes, $repartidor), $repartidor, 3);
    $resumen = $servicio->resumen($pendientes, $repartidor, 3);

    expect(array_column($sugerencias, 'id'))->toBe([$pequeno->id])
        ->and($resumen['unidades_comprometidas'])->toBe(3)
        ->and($resumen['capacidad'])->toBe(5)
        ->and($resumen['cupo_restante'])->toBe(2);
});
