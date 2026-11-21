<?php

declare(strict_types=1);

use App\Models\Actividad;
use App\Models\CierreCaja;
use App\Models\Cliente;
use App\Models\ConfiguracionPrecio;
use App\Models\Delivery;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\RepartoLote;
use App\Models\Sede;
use App\Models\TarifaProducto;
use App\Models\User;
use App\Models\Venta;
use App\Models\ZonaReparto;
use App\Services\DeliveryService;
use App\Services\SedeOperativaService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    empresaPrueba([
        'razon_social' => 'Aguas del Valle S.A.C.',
        'nombre_comercial' => 'Aguas del Valle',
        'ruc' => '20456789123',
        'direccion' => 'Planta principal',
    ]);
    // El módulo de reparto consulta este rol aunque la prueba no asigne repartidores.
    Role::findOrCreate('Repartidor', 'web');
});

function alcanceSede(string $codigo): Sede
{
    return Sede::create([
        'codigo' => $codigo,
        'nombre' => "Sucursal {$codigo}",
        'direccion' => "Av. {$codigo} 100",
        'distrito' => "Distrito {$codigo}",
        'activo' => true,
        'es_principal' => false,
    ]);
}

function alcanceZona(Sede $sede, string $codigo): ZonaReparto
{
    return ZonaReparto::create([
        'sede_id' => $sede->id,
        'codigo' => $codigo,
        'nombre' => "Zona {$codigo}",
        'distrito' => "Distrito {$codigo}",
        'sector' => "Sector {$codigo}",
        'prioridad_operativa' => 'NORMAL',
        'activo' => true,
    ]);
}

/**
 * Crea un usuario con permisos puntuales. Cuando $alcance es verdadero recibe
 * el permiso que lo reduce a su propia sucursal.
 */
function alcanceUsuario(string $dni, ?Sede $sede, array $permisos, bool $alcance = true): User
{
    $rol = Role::findOrCreate("Rol alcance {$dni}", 'web');
    $nombres = array_values(array_unique(array_merge(
        $permisos,
        $alcance ? [SedeOperativaService::PERMISO_ALCANCE_SUCURSAL] : [],
    )));
    $rol->syncPermissions(array_map(
        fn (string $permiso) => Permission::findOrCreate($permiso, 'web'),
        $nombres,
    ));

    $usuario = User::factory()->create([
        'dni' => $dni,
        'usuario' => "Usuario {$dni}",
        'sede_id' => $sede?->id,
        'estado' => true,
    ]);
    $usuario->assignRole($rol);

    return $usuario;
}

function alcanceSuperAdmin(string $dni, array $permisos = []): User
{
    $usuario = User::factory()->create([
        'dni' => $dni,
        'usuario' => "SuperAdmin {$dni}",
        'sede_id' => null,
        'estado' => true,
    ]);
    $usuario->assignRole(Role::findOrCreate(User::ROL_PLATAFORMA, 'web'));
    $usuario->givePermissionTo(array_map(
        fn (string $permiso) => Permission::findOrCreate($permiso, 'web'),
        $permisos,
    ));

    return $usuario;
}

function alcanceRepartidor(string $dni, Sede $sede): User
{
    $usuario = User::factory()->create([
        'dni' => $dni,
        'usuario' => "Repartidor {$dni}",
        'sede_id' => $sede->id,
        'estado' => true,
    ]);
    $usuario->assignRole(Role::findOrCreate('Repartidor', 'web'));

    return $usuario;
}

function alcanceCliente(string $documento, string $nombre, ?Sede $sede): Cliente
{
    return Cliente::create([
        'tipo_cliente' => 'Persona',
        'nombre' => $nombre,
        'documento' => $documento,
        'email' => "cliente-{$documento}@example.test",
        'password' => 'secret123',
        'sede_id' => $sede?->id,
        'estado' => true,
    ]);
}

function alcancePedido(
    string $codigo,
    ?Sede $sede,
    ?ZonaReparto $zona = null,
    string $estado = DeliveryService::PENDIENTE,
): Pedido {
    $documento = fake()->unique()->numerify('75######');
    $cliente = alcanceCliente($documento, "Cliente {$codigo}", $sede);

    return Pedido::create([
        'cliente_id' => $cliente->id,
        'codigo_comprobante' => $codigo,
        'origen' => Pedido::ORIGEN_APP_MOVIL,
        'tipo_comprobante' => 'NOTA_VENTA',
        'metodo_pago' => 'EFECTIVO',
        'direccion_envio' => "Destino {$codigo}",
        'sede_id' => $sede?->id,
        'sede_nombre_entrega' => $sede?->nombre,
        'zona_reparto_id' => $zona?->id,
        'zona_nombre_entrega' => $zona?->nombre,
        'distrito_entrega' => $zona?->distrito,
        'sector_entrega' => $zona?->sector,
        'estado_pago' => 'pendiente',
        'estado_entrega' => $estado,
        'total' => 40,
    ]);
}

function alcanceLoteEnRuta(Pedido $pedido, User $repartidor, User $asignador, string $placa): RepartoLote
{
    $lote = RepartoLote::create([
        'repartidor_id' => $repartidor->id,
        'asignado_por_id' => $asignador->id,
        'estado' => RepartoLote::EN_RUTA,
        'vehiculo_placa' => $placa,
        'asignado_at' => now()->subHour(),
        'iniciado_at' => now()->subHour(),
    ]);

    Delivery::create([
        'reparto_lote_id' => $lote->id,
        'pedido_id' => $pedido->id,
        'numero_intento' => 1,
        'repartidor_id' => $repartidor->id,
        'vehiculo_placa' => $placa,
        'hora_asignacion' => now()->subHour(),
        'hora_salida' => now()->subHour(),
        'estado' => 'EN_RUTA',
    ]);

    return $lote;
}

it('limita pedidos, conteos y resumen del panel a la sucursal del operador', function (): void {
    $norte = alcanceSede('PED-NORTE');
    $sur = alcanceSede('PED-SUR');
    $zonaNorte = alcanceZona($norte, 'ZONA-PED-NORTE');
    $zonaSur = alcanceZona($sur, 'ZONA-PED-SUR');
    $operador = alcanceUsuario('75100001', $norte, ['modulo delivery']);
    $administrador = alcanceUsuario('75100002', null, ['modulo delivery'], false);

    alcancePedido('PED-ALCANCE-NORTE', $norte, $zonaNorte);
    alcancePedido('PED-ALCANCE-SUR', $sur, $zonaSur);
    alcancePedido('PED-ALCANCE-SIN-SEDE', null);

    $bandeja = $this->actingAs($operador)
        ->get(route('pedidos.index', ['estado' => DeliveryService::PENDIENTE]))
        ->assertOk();

    expect($bandeja->viewData('pedidos')->pluck('codigo_comprobante')->all())
        ->toBe(['PED-ALCANCE-NORTE'])
        ->and((int) $bandeja->viewData('conteos')['pendiente'])->toBe(1)
        ->and((int) $bandeja->viewData('resumenOperativo')['pendientes'])->toBe(1)
        ->and($bandeja->viewData('sedes')->pluck('id')->all())->toBe([$norte->id]);

    $panel = $this->actingAs($operador)
        ->get(route('pedidos.panel'))
        ->assertOk();

    expect((int) $panel->viewData('conteos')['pendiente'])->toBe(1)
        ->and((int) $panel->viewData('resumenOperativo')['pendientes'])->toBe(1)
        ->and($panel->viewData('sedes')->pluck('id')->all())->toBe([$norte->id]);

    $consolidada = $this->actingAs($administrador)
        ->get(route('pedidos.index', ['estado' => DeliveryService::PENDIENTE]))
        ->assertOk();

    expect($consolidada->viewData('pedidos')->pluck('codigo_comprobante')->sort()->values()->all())
        ->toBe(['PED-ALCANCE-NORTE', 'PED-ALCANCE-SIN-SEDE', 'PED-ALCANCE-SUR'])
        ->and((int) $consolidada->viewData('conteos')['pendiente'])->toBe(3);
});

it('no expone datos ni permite operar cuando el alcance no tiene sucursal activa', function (): void {
    $norte = alcanceSede('LIM-NORTE');
    $zonaNorte = alcanceZona($norte, 'ZONA-LIM-NORTE');
    $sedeInactiva = alcanceSede('LIM-INACTIVA');
    $sedeInactiva->update(['activo' => false]);
    $operador = alcanceUsuario('75100023', $sedeInactiva, ['modulo delivery', 'modulo clientes', 'modulo empresa']);
    $repartidor = alcanceRepartidor('75100024', $norte);
    alcancePedido('PED-LIMITE-SIN-SEDE', $norte, $zonaNorte);

    $bandeja = $this->actingAs($operador)
        ->get(route('pedidos.index', ['estado' => DeliveryService::PENDIENTE]))
        ->assertOk();

    expect($bandeja->viewData('pedidos')->total())->toBe(0)
        ->and($bandeja->viewData('repartidores'))->toHaveCount(0)
        ->and($bandeja->viewData('repartidoresDisponibles'))->toHaveCount(0)
        ->and((int) $bandeja->viewData('resumenOperativo')['pendientes'])->toBe(0);

    $panel = $this->actingAs($operador)->get(route('pedidos.panel'))->assertOk();
    expect((int) ($panel->viewData('conteos')['pendiente'] ?? 0))->toBe(0)
        ->and((int) $panel->viewData('resumenOperativo')['pendientes'])->toBe(0);

    $this->actingAs($operador)->getJson(route('pedidos.mapa'))
        ->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('meta.total', 0);

    $this->actingAs($operador)->get(route('pedidos.incidencias'))
        ->assertOk()
        ->assertDontSee('PED-LIMITE-SIN-SEDE');

    $this->actingAs($operador)->post(route('pedidos.asignarLote'), [
        'pedidos' => [Pedido::query()->where('codigo_comprobante', 'PED-LIMITE-SIN-SEDE')->value('id')],
        'repartidor_id' => $repartidor->id,
    ])->assertForbidden();

    $clientes = $this->actingAs($operador)->get(route('clientes.index'))->assertOk();
    expect($clientes->viewData('clientes')->total())->toBe(0);

    $this->actingAs($operador)->post(route('clientes.store'), [
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente sin sucursal activa',
        'documento' => '75520009',
        'condicion_pago' => 'Contado',
        'comprobante_predeterminado' => 'Boleta',
    ])->assertSessionHasErrors('zona_reparto_id');

    $territorio = $this->actingAs($operador)->get(route('empresa.sedes.index'))->assertOk();
    expect($territorio->viewData('todasLasSedes'))->toHaveCount(0);

    $this->actingAs($operador)->get(route('empresa.sedes.zonas', $norte))->assertForbidden();
});

it('impide operar pedidos de otra sucursal y autoriza los de la propia', function (): void {
    $norte = alcanceSede('ACC-NORTE');
    $sur = alcanceSede('ACC-SUR');
    $zonaNorte = alcanceZona($norte, 'ZONA-ACC-NORTE');
    $zonaSur = alcanceZona($sur, 'ZONA-ACC-SUR');
    $operador = alcanceUsuario('75100003', $norte, ['modulo delivery']);
    $repartidorNorte = alcanceRepartidor('75100004', $norte);
    $repartidorSur = alcanceRepartidor('75100005', $sur);

    $pedidoSur = alcancePedido('PED-ACCION-SUR', $sur, $zonaSur);
    $pedidoNorte = alcancePedido('PED-ACCION-NORTE', $norte, $zonaNorte);
    $pedidoCancelar = alcancePedido('PED-ACCION-CANCELA', $norte, $zonaNorte);

    $this->actingAs($operador)
        ->patch(route('pedidos.cancelar', $pedidoSur), [
            'motivo_cancelacion' => 'Intento de cancelar un pedido de otra sucursal.',
        ])
        ->assertForbidden();

    $this->actingAs($operador)
        ->patch(route('pedidos.cobertura', $pedidoSur), ['zona_reparto_id' => $zonaSur->id])
        ->assertForbidden();

    $this->actingAs($operador)
        ->post(route('pedidos.asignarLote'), [
            'pedidos' => [$pedidoSur->id],
            'repartidor_id' => $repartidorSur->id,
        ])
        ->assertForbidden();

    $this->actingAs($operador)
        ->post(route('pedidos.asignarLote'), [
            'pedidos' => [$pedidoSur->id],
            'repartidor_id' => $repartidorNorte->id,
        ])
        ->assertForbidden();

    $this->actingAs($operador)
        ->get(route('pedidos.comprobantePago', $pedidoSur))
        ->assertForbidden();

    $this->actingAs($operador)
        ->patch(route('pedidos.confirmarComprobantePago', $pedidoSur))
        ->assertForbidden();

    expect($pedidoSur->refresh()->estado_entrega)->toBe(DeliveryService::PENDIENTE)
        ->and($pedidoSur->zona_reparto_id)->toBe($zonaSur->id);

    $this->actingAs($operador)
        ->patch(route('pedidos.cobertura', $pedidoNorte), ['zona_reparto_id' => $zonaNorte->id])
        ->assertRedirect();
    expect($pedidoNorte->refresh()->zona_reparto_id)->toBe($zonaNorte->id)
        ->and($pedidoNorte->clasificacion_entrega)->toBe('CLASIFICADA');

    $this->actingAs($operador)
        ->patch(route('pedidos.cancelar', $pedidoCancelar), [
            'motivo_cancelacion' => 'El cliente pidió anular su pedido de hoy.',
        ])
        ->assertRedirect();
    expect($pedidoCancelar->refresh()->estado_entrega)->toBe(DeliveryService::CANCELADO);
});

it('limita el mapa de rutas activas a los pedidos de la sucursal', function (): void {
    $norte = alcanceSede('MAPA-NORTE');
    $sur = alcanceSede('MAPA-SUR');
    $zonaNorte = alcanceZona($norte, 'ZONA-MAPA-NORTE');
    $zonaSur = alcanceZona($sur, 'ZONA-MAPA-SUR');
    $operador = alcanceUsuario('75100006', $norte, ['modulo delivery']);
    $administrador = alcanceUsuario('75100007', null, ['modulo delivery'], false);
    $repartidorNorte = alcanceRepartidor('75100008', $norte);
    $repartidorSur = alcanceRepartidor('75100009', $sur);

    $pedidoNorte = alcancePedido('PED-MAPA-NORTE', $norte, $zonaNorte, DeliveryService::EN_RUTA);
    $pedidoSur = alcancePedido('PED-MAPA-SUR', $sur, $zonaSur, DeliveryService::EN_RUTA);
    alcanceLoteEnRuta($pedidoNorte, $repartidorNorte, $operador, 'NRT-101');
    alcanceLoteEnRuta($pedidoSur, $repartidorSur, $administrador, 'SUR-202');

    $rutas = $this->actingAs($operador)->getJson(route('pedidos.mapa'))->assertOk();
    $rutas->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.pedidos.0.codigo', 'PED-MAPA-NORTE')
        ->assertJsonPath('meta.total', 1);

    $this->actingAs($administrador)->getJson(route('pedidos.mapa'))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 2);
});

it('limita sedes y zonas, permite editarlas solo en la sucursal propia e impide crear sedes', function (): void {
    $norte = alcanceSede('TER-NORTE');
    $sur = alcanceSede('TER-SUR');
    $zonaNorte = alcanceZona($norte, 'ZONA-TER-NORTE');
    $zonaSur = alcanceZona($sur, 'ZONA-TER-SUR');
    $operador = alcanceUsuario('75100010', $norte, ['modulo empresa']);

    $listado = $this->actingAs($operador)->get(route('empresa.sedes.index'))->assertOk();
    expect($listado->viewData('todasLasSedes')->pluck('id')->all())->toBe([$norte->id])
        ->and($listado->viewData('sedes')->pluck('id')->all())->toBe([$norte->id]);

    $this->actingAs($operador)->get(route('empresa.sedes.zonas', $sur))->assertForbidden();
    $this->actingAs($operador)->get(route('empresa.sedes.zonas', $norte))
        ->assertOk()
        ->assertViewHas('sede', fn (Sede $sede): bool => $sede->id === $norte->id);

    $this->actingAs($operador)->put(route('empresa.sedes.update', $sur), [
        'codigo' => $sur->codigo,
        'nombre' => 'Sucursal secuestrada',
        'direccion' => $sur->direccion,
        'distrito' => $sur->distrito,
        'es_principal' => '0',
    ])->assertForbidden();
    expect($sur->refresh()->nombre)->toBe('Sucursal TER-SUR');

    $this->actingAs($operador)->patch(route('empresa.sedes.estado', $sur))->assertForbidden();
    expect($sur->refresh()->activo)->toBeTrue();

    $this->actingAs($operador)->post(route('empresa.sedes.store'), [
        'codigo' => 'TER-NUEVA',
        'nombre' => 'Sucursal no autorizada',
        'direccion' => 'Av. Nueva 500',
        'distrito' => 'Distrito Nuevo',
        'es_principal' => '0',
    ])->assertForbidden();
    expect(Sede::query()->where('codigo', 'TER-NUEVA')->exists())->toBeFalse();

    $this->actingAs($operador)->post(route('empresa.zonas.store'), [
        'sede_id' => $sur->id,
        'codigo' => 'ZONA-TER-NUEVA',
        'nombre' => 'Zona no autorizada',
        'distrito' => 'Distrito Sur',
        'sector' => 'Sector Sur',
        'prioridad_operativa' => 'NORMAL',
    ])->assertForbidden();
    expect(ZonaReparto::query()->where('codigo', 'ZONA-TER-NUEVA')->exists())->toBeFalse();

    $this->actingAs($operador)->put(route('empresa.zonas.update', $zonaSur), [
        'sede_id' => $sur->id,
        'codigo' => $zonaSur->codigo,
        'nombre' => 'Zona secuestrada',
        'distrito' => $zonaSur->distrito,
        'sector' => $zonaSur->sector,
        'prioridad_operativa' => 'ALTA',
    ])->assertForbidden();
    expect($zonaSur->refresh()->nombre)->toBe('Zona ZONA-TER-SUR');

    $this->actingAs($operador)->patch(route('empresa.zonas.estado', $zonaSur))->assertForbidden();
    expect($zonaSur->refresh()->activo)->toBeTrue();

    $this->actingAs($operador)->put(route('empresa.zonas.update', $zonaNorte), [
        'sede_id' => $norte->id,
        'codigo' => $zonaNorte->codigo,
        'nombre' => 'Zona Norte actualizada',
        'distrito' => $zonaNorte->distrito,
        'sector' => $zonaNorte->sector,
        'prioridad_operativa' => 'ALTA',
    ])->assertRedirect();
    expect($zonaNorte->refresh()->nombre)->toBe('Zona Norte actualizada');
});

it('limita clientes, direcciones y altas al territorio de la sucursal', function (): void {
    $norte = alcanceSede('CLI-NORTE');
    $sur = alcanceSede('CLI-SUR');
    $zonaSur = alcanceZona($sur, 'ZONA-CLI-SUR');
    $operador = alcanceUsuario('75100011', $norte, ['modulo clientes']);
    $administrador = alcanceUsuario('75100012', null, ['modulo clientes'], false);

    $clienteNorte = alcanceCliente('75520001', 'Cliente Norte', $norte);
    $clienteSur = alcanceCliente('75520002', 'Cliente Sur', $sur);
    $clienteSinSede = alcanceCliente('75520003', 'Cliente sin sede', null);

    $listado = $this->actingAs($operador)->get(route('clientes.index'))->assertOk();
    expect($listado->viewData('clientes')->pluck('id')->all())->toBe([$clienteNorte->id]);

    $this->actingAs($operador)->get(route('clientes.show', $clienteSur))->assertForbidden();
    $this->actingAs($operador)->put(route('clientes.update', $clienteSur), [])->assertForbidden();
    expect($clienteSur->refresh()->nombre)->toBe('Cliente Sur');

    $this->actingAs($operador)->delete(route('clientes.destroy', $clienteSur))->assertForbidden();
    expect(Cliente::query()->whereKey($clienteSur->id)->exists())->toBeTrue();

    $this->actingAs($operador)->post(route('clientes.direcciones.store', $clienteSur), [
        'alias' => 'Casa',
        'direccion' => 'Av. Sur 123',
        'zona_reparto_id' => $zonaSur->id,
    ])->assertForbidden();

    $this->actingAs($operador)
        ->post(route('clientes.activacion.reenviar', $clienteSur))
        ->assertForbidden();

    $this->actingAs($operador)
        ->getJson(route('clientes.buscarActivosApi', ['search' => 'Cliente Norte']))
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.id', $clienteNorte->id);

    $this->actingAs($operador)->post(route('clientes.store'), [
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente con zona ajena',
        'documento' => '75520004',
        'zona_reparto_id' => $zonaSur->id,
        'condicion_pago' => 'Contado',
        'comprobante_predeterminado' => 'Boleta',
    ])->assertSessionHasErrors('zona_reparto_id');
    expect(Cliente::query()->where('documento', '75520004')->exists())->toBeFalse();

    $this->actingAs($operador)->post(route('clientes.store'), [
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente nuevo del norte',
        'documento' => '75520005',
        'condicion_pago' => 'Contado',
        'comprobante_predeterminado' => 'Boleta',
    ])->assertRedirect(route('clientes.index'));

    $creado = Cliente::query()->where('documento', '75520005')->firstOrFail();
    expect($creado->sede_id)->toBe($norte->id);

    $consolidada = $this->actingAs($administrador)->get(route('clientes.index'))->assertOk();
    expect($consolidada->viewData('clientes')->pluck('id')->sort()->values()->all())
        ->toBe(collect([$clienteNorte->id, $clienteSur->id, $clienteSinSede->id, $creado->id])->sort()->values()->all());
});

it('limita el historial de incidencias a los pedidos de la sucursal', function (): void {
    $norte = alcanceSede('INC-NORTE');
    $sur = alcanceSede('INC-SUR');
    $zonaNorte = alcanceZona($norte, 'ZONA-INC-NORTE');
    $zonaSur = alcanceZona($sur, 'ZONA-INC-SUR');
    $operador = alcanceUsuario('75100013', $norte, ['modulo delivery']);
    $administrador = alcanceUsuario('75100014', null, ['modulo delivery'], false);

    $canceladoNorte = alcancePedido('PED-INC-NORTE', $norte, $zonaNorte, DeliveryService::CANCELADO);
    $canceladoNorte->update([
        'cancelado_at' => now(),
        'motivo_cancelacion' => 'Cancelación de prueba del norte.',
        'categoria_cancelacion' => Pedido::CANCELACION_OTRO,
    ]);
    $canceladoSur = alcancePedido('PED-INC-SUR', $sur, $zonaSur, DeliveryService::CANCELADO);
    $canceladoSur->update([
        'cancelado_at' => now(),
        'motivo_cancelacion' => 'Cancelación de prueba del sur.',
        'categoria_cancelacion' => Pedido::CANCELACION_OTRO,
    ]);

    $this->actingAs($operador)->get(route('pedidos.incidencias'))
        ->assertOk()
        ->assertSee('PED-INC-NORTE')
        ->assertDontSee('PED-INC-SUR');

    $this->actingAs($administrador)->get(route('pedidos.incidencias'))
        ->assertOk()
        ->assertSee('PED-INC-NORTE')
        ->assertSee('PED-INC-SUR');
});

it('mantiene el directorio de usuarios acotado a la sucursal del operador', function (): void {
    $norte = alcanceSede('USR-NORTE');
    $sur = alcanceSede('USR-SUR');
    $operador = alcanceUsuario('75100015', $norte, ['modulo usuarios']);
    $companeroNorte = alcanceUsuario('75100016', $norte, ['modulo clientes'], false);
    $usuarioSur = alcanceUsuario('75100017', $sur, ['modulo clientes'], false);
    $superAdmin = alcanceSuperAdmin('75100018', ['modulo usuarios']);

    $directorio = $this->actingAs($operador)->get(route('usuarios.index'))->assertOk();
    $idsDirectorio = $directorio->viewData('usuarios')->pluck('id')->all();
    expect($directorio->viewData('usuarios')->pluck('sede_id')->unique()->values()->all())
        ->toBe([$norte->id])
        ->and($idsDirectorio)->toContain($operador->id)
        ->and($idsDirectorio)->toContain($companeroNorte->id)
        ->and($idsDirectorio)->not->toContain($usuarioSur->id);

    $global = $this->actingAs($superAdmin)->get(route('usuarios.index'))->assertOk();
    expect($global->viewData('usuarios')->pluck('id')->all())
        ->toContain($companeroNorte->id, $usuarioSur->id);
});

it('centraliza el alcance por sucursal en el servicio operativo', function (): void {
    $norte = alcanceSede('SRV-NORTE');
    $sur = alcanceSede('SRV-SUR');
    $operador = alcanceUsuario('75100019', $norte, ['modulo clientes']);
    $sinSede = alcanceUsuario('75100020', null, ['modulo clientes']);
    $administrador = alcanceUsuario('75100021', null, ['modulo clientes'], false);
    $superAdmin = alcanceSuperAdmin('75100022', [SedeOperativaService::PERMISO_ALCANCE_SUCURSAL]);

    $clienteNorte = alcanceCliente('75520006', 'Cliente Norte servicio', $norte);
    alcanceCliente('75520007', 'Cliente Sur servicio', $sur);
    alcanceCliente('75520008', 'Cliente sin sede servicio', null);

    $servicio = app(SedeOperativaService::class);

    expect($servicio->limitadoASuSede($operador))->toBeTrue()
        ->and($servicio->sedeLimite($operador)?->id)->toBe($norte->id)
        ->and($servicio->sedeFiltro($operador))->toBe($norte->id)
        ->and($servicio->limitadoASuSede($administrador))->toBeFalse()
        ->and($servicio->sedeFiltro($administrador))->toBeNull()
        ->and($servicio->limitadoASuSede($superAdmin))->toBeFalse();

    expect($servicio->aplicarAlcance(Cliente::query(), $operador)->pluck('id')->all())
        ->toBe([$clienteNorte->id]);

    expect($servicio->aplicarAlcance(Cliente::query(), $sinSede)->count())->toBe(0)
        ->and($servicio->limitarSedes(Sede::query(), $sinSede)->count())->toBe(0)
        ->and($servicio->sedeFiltro($sinSede))->toBe(SedeOperativaService::SEDE_SIN_ASIGNAR);

    expect(fn () => $servicio->autorizarSedeDe($operador, $sur->id))
        ->toThrow(AuthorizationException::class);
});

function alcanceProductoVendible(string $nombre): Producto
{
    $producto = Producto::create([
        'nombreProducto' => $nombre,
        'estado' => true,
        'unidad_medida' => 'UND',
        'stock_minimo' => 1,
        'stock' => 20,
        'tipoProducto' => 'DESCARTABLE',
    ]);
    $tarifa = ConfiguracionPrecio::create([
        'nombre_version' => "Tarifa {$nombre}",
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

    return $producto;
}

it('limita el POS a clientes, zonas y altas express de la sucursal del operador', function (): void {
    $norte = alcanceSede('VEN-NORTE');
    $sur = alcanceSede('VEN-SUR');
    $zonaNorte = alcanceZona($norte, 'ZONA-VEN-NORTE');
    $zonaSur = alcanceZona($sur, 'ZONA-VEN-SUR');
    $operador = alcanceUsuario('75100025', $norte, ['modulo ventas']);
    $clienteNorte = alcanceCliente('75530001', 'Cliente venta norte', $norte);
    $clienteSur = alcanceCliente('75530002', 'Cliente venta sur', $sur);
    $producto = alcanceProductoVendible('Bidón POS de alcance');

    $pos = $this->actingAs($operador)->get(route('ventas.create'))->assertOk();
    expect($pos->viewData('clientes')->pluck('id')->all())->toBe([$clienteNorte->id])
        ->and($pos->viewData('sedes')->pluck('id')->all())->toBe([$norte->id]);

    $this->actingAs($operador)->postJson(route('ventas.store'), [
        'cliente_id' => $clienteSur->id,
        'is_express' => false,
        'tipo_entrega' => 'delivery',
        'tipo_comprobante' => 'NOTA_VENTA',
        'metodoPago' => 'EFECTIVO',
        'direccion_alias' => 'Casa',
        'direccion_envio' => 'Av. Sur 123',
        'zona_reparto_id' => $zonaSur->id,
        'productos' => [['id' => $producto->id, 'cantidad' => 1]],
    ])->assertUnprocessable()->assertJsonValidationErrors('cliente_id');

    $this->actingAs($operador)->postJson(route('ventas.store'), [
        'cliente_id' => $clienteNorte->id,
        'is_express' => false,
        'tipo_entrega' => 'delivery',
        'tipo_comprobante' => 'NOTA_VENTA',
        'metodoPago' => 'EFECTIVO',
        'direccion_alias' => 'Casa',
        'direccion_envio' => 'Av. Norte 123',
        'zona_reparto_id' => $zonaSur->id,
        'productos' => [['id' => $producto->id, 'cantidad' => 1]],
    ])->assertUnprocessable()->assertJsonValidationErrors('zona_reparto_id');

    expect(Pedido::query()->count())->toBe(0)->and(Venta::query()->count())->toBe(0);

    $this->actingAs($operador)->postJson(route('ventas.store'), [
        'cliente_id' => 'CLIENTE-NUEVO',
        'is_express' => true,
        'express_tipo_cliente' => 'Persona',
        'express_nombre' => 'Cliente express del norte',
        'express_dni' => '75530003',
        'express_telefono' => '987654321',
        'tipo_entrega' => 'delivery',
        'tipo_comprobante' => 'NOTA_VENTA',
        'metodoPago' => 'EFECTIVO',
        'direccion_alias' => 'Casa',
        'direccion_envio' => 'Av. Norte 456',
        'zona_sugerida' => 'Sector norte',
        'productos' => [['id' => $producto->id, 'cantidad' => 1]],
    ])->assertCreated();

    $express = Cliente::query()->where('documento', '75530003')->firstOrFail();
    $pedido = Pedido::query()->where('cliente_id', $express->id)->firstOrFail();
    expect((int) $express->sede_id)->toBe($norte->id)
        ->and((int) $pedido->sede_id)->toBe($norte->id);
});

it('bloquea direcciones con zonas de otra sucursal y exige sede activa', function (): void {
    $norte = alcanceSede('DIR-NORTE');
    $sur = alcanceSede('DIR-SUR');
    $zonaNorte = alcanceZona($norte, 'ZONA-DIR-NORTE');
    $zonaSur = alcanceZona($sur, 'ZONA-DIR-SUR');
    $operador = alcanceUsuario('75100026', $norte, ['modulo clientes']);
    $cliente = alcanceCliente('75540001', 'Cliente direcciones norte', $norte);

    $this->actingAs($operador)->post(route('clientes.direcciones.store', $cliente), [
        'alias' => 'Casa',
        'direccion' => 'Av. Sur 999',
        'zona_reparto_id' => $zonaSur->id,
    ])->assertSessionHasErrors('zona_reparto_id');

    expect($cliente->direcciones()->count())->toBe(0);

    $this->actingAs($operador)->post(route('clientes.direcciones.store', $cliente), [
        'alias' => 'Casa',
        'direccion' => 'Av. Norte 123',
        'zona_reparto_id' => $zonaNorte->id,
    ])->assertSessionHasNoErrors();

    $direccion = $cliente->direcciones()->firstOrFail();
    expect((int) $direccion->zona_reparto_id)->toBe($zonaNorte->id)
        ->and((int) $direccion->sede_id)->toBe($norte->id);

    $this->actingAs($operador)->put(route('clientes.direcciones.update', [$cliente, $direccion]), [
        'alias' => 'Casa',
        'direccion' => 'Av. Sur 999',
        'zona_reparto_id' => $zonaSur->id,
    ])->assertSessionHasErrors('zona_reparto_id');

    expect((int) $direccion->refresh()->zona_reparto_id)->toBe($zonaNorte->id);

    $sedeInactiva = alcanceSede('DIR-INACTIVA');
    $sedeInactiva->update(['activo' => false]);
    $sinSede = alcanceUsuario('75100027', $sedeInactiva, ['modulo clientes']);
    $this->actingAs($sinSede)->post(route('clientes.direcciones.store', $cliente), [
        'alias' => 'Casa',
        'direccion' => 'Av. Norte 777',
        'zona_reparto_id' => $zonaNorte->id,
    ])->assertForbidden();
});

function alcanceCierre(Sede $sede, User $responsable): CierreCaja
{
    return CierreCaja::create([
        'fecha_cierre' => today('America/Lima'),
        'turno' => 'mañana',
        'monto_inicial' => 0,
        'total_sistema' => 0,
        'total_real_entregado' => 0,
        'descuadrado' => 0,
        'estado' => 'CERRADO',
        'abierto_at' => now()->subHour(),
        'cerrado_at' => now(),
        'user_id' => $responsable->id,
        'sede_id' => $sede->id,
        'cerrado_por_user_id' => $responsable->id,
    ]);
}

function alcanceVenta(CierreCaja $cierre, User $responsable, Cliente $cliente, float $total, int $correlativo): Venta
{
    return Venta::create([
        'fechaVenta' => now(),
        'tipo_comprobante' => 'NOTA_VENTA',
        'serie' => 'NV01',
        'correlativo' => $correlativo,
        'total' => $total,
        'metodoPago' => 'EFECTIVO',
        'metodo_pago_origen' => 'EFECTIVO',
        'estadoVenta' => Venta::ESTADO_COMPLETADA,
        'tipo_entrega' => 'planta',
        'cliente_id' => $cliente->id,
        'user_id' => $responsable->id,
        'cierre_caja_id' => $cierre->id,
        'comprobante_disponible_at' => now(),
    ]);
}

it('limita los indicadores comerciales del panel a la sucursal del administrador', function (): void {
    $norte = alcanceSede('DASH-NORTE');
    $sur = alcanceSede('DASH-SUR');
    $operador = alcanceUsuario('75100030', $norte, ['modulo dashboard']);
    $consolidado = alcanceUsuario('75100031', null, ['modulo dashboard'], false);

    $clienteNorte = alcanceCliente('75550001', 'Cliente panel norte', $norte);
    $clienteSur = alcanceCliente('75550002', 'Cliente panel sur', $sur);
    $cajaNorte = alcanceCierre($norte, $operador);
    $cajaSur = alcanceCierre($sur, $consolidado);
    alcanceVenta($cajaNorte, $operador, $clienteNorte, 50, 1);
    alcanceVenta($cajaSur, $consolidado, $clienteSur, 30, 1);

    alcancePedido('DASH-PED-NORTE', $norte);
    alcancePedido('DASH-PED-SUR', $sur);

    Actividad::create(['tipo' => 'Usuario', 'titulo' => 'Evento panel norte', 'descripcion' => 'n', 'sede_id' => $norte->id]);
    Actividad::create(['tipo' => 'Usuario', 'titulo' => 'Evento panel sur', 'descripcion' => 's', 'sede_id' => $sur->id]);

    $panel = $this->actingAs($operador)->get(route('dashboard'))->assertOk();
    $titulos = $panel->viewData('actividadesHoy')->pluck('titulo');

    // Hay 2 clientes en Norte: el creado directamente y el que genera el pedido
    // de esa sede (alcancePedido crea su propio cliente). Lo mismo ocurre en Sur.
    expect((float) $panel->viewData('ventasHoy'))->toBe(50.0)
        ->and((float) $panel->viewData('ventasPorCanal')['planta'])->toBe(50.0)
        ->and((int) $panel->viewData('clientesTotales'))->toBe(2)
        ->and((int) $panel->viewData('pedidosHoy'))->toBe(1)
        ->and($titulos->contains('Evento panel norte'))->toBeTrue()
        ->and($titulos->contains('Evento panel sur'))->toBeFalse();

    $grafico = $this->actingAs($operador)->getJson(route('ventas.grafico-mensual'))->assertOk();
    $datos = $grafico->json('data');
    expect((float) $datos[count($datos) - 1])->toBe(50.0);

    $panelConsolidado = $this->actingAs($consolidado)->get(route('dashboard'))->assertOk();
    $titulosConsolidados = $panelConsolidado->viewData('actividadesHoy')->pluck('titulo');

    expect((float) $panelConsolidado->viewData('ventasHoy'))->toBe(80.0)
        ->and((int) $panelConsolidado->viewData('clientesTotales'))->toBe(4)
        ->and((int) $panelConsolidado->viewData('pedidosHoy'))->toBe(2)
        ->and($titulosConsolidados->contains('Evento panel norte'))->toBeTrue()
        ->and($titulosConsolidados->contains('Evento panel sur'))->toBeTrue();
});
