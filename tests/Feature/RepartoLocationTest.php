<?php

use App\Models\Cliente;
use App\Models\Delivery;
use App\Models\Pedido;
use App\Models\RepartoLote;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function usuarioUbicacion(string $rol, string $dni): User
{
    $role = Role::findOrCreate($rol, 'web');
    $role->update(['estado' => true]);
    $user = User::factory()->create(['dni' => $dni, 'estado' => true]);
    $user->assignRole($role);

    return $user;
}

it('registra la última ubicación de una ruta sin exponer otros lotes', function (): void {
    $repartidor = usuarioUbicacion('Repartidor', '74441001');
    $otro = usuarioUbicacion('Repartidor', '74441002');
    $admin = usuarioUbicacion('SuperAdmin', '74441003');
    $lote = RepartoLote::create([
        'repartidor_id' => $repartidor->id,
        'asignado_por_id' => $admin->id,
        'estado' => RepartoLote::EN_RUTA,
        'asignado_at' => now(),
        'iniciado_at' => now(),
    ]);

    Sanctum::actingAs($repartidor, ['role:repartidor']);
    $this->postJson("/api/repartidor/lotes/{$lote->id}/ubicaciones", [
        'tipo' => 'CHECKPOINT',
        'latitud' => -6.7714,
        'longitud' => -79.8409,
        'precision_metros' => 8.5,
        'capturado_at' => now()->toISOString(),
    ])->assertCreated()
        ->assertJsonPath('data.lote_id', $lote->id)
        ->assertJsonPath('data.latitud', -6.7714)
        ->assertJsonPath('data.longitud', -79.8409);

    $this->assertDatabaseHas('reparto_ubicaciones', [
        'reparto_lote_id' => $lote->id,
        'repartidor_id' => $repartidor->id,
        'tipo' => 'CHECKPOINT',
    ]);

    Sanctum::actingAs($otro, ['role:repartidor']);
    $this->postJson("/api/repartidor/lotes/{$lote->id}/ubicaciones", [
        'tipo' => 'CHECKPOINT', 'latitud' => -6.77, 'longitud' => -79.84,
        'capturado_at' => now()->toISOString(),
    ])->assertUnprocessable();
});

it('rechaza checkpoints automáticos cuando el lote todavía no está en ruta', function (): void {
    $repartidor = usuarioUbicacion('Repartidor', '74441006');
    $admin = usuarioUbicacion('SuperAdmin', '74441007');
    $lote = RepartoLote::create([
        'repartidor_id' => $repartidor->id,
        'asignado_por_id' => $admin->id,
        'estado' => RepartoLote::ASIGNADO,
        'asignado_at' => now(),
    ]);

    Sanctum::actingAs($repartidor, ['role:repartidor']);
    $this->postJson("/api/repartidor/lotes/{$lote->id}/ubicaciones", [
        'tipo' => 'CHECKPOINT',
        'latitud' => -4.579,
        'longitud' => -81.271,
        'precision_metros' => 12,
        'capturado_at' => now()->toISOString(),
    ])->assertUnprocessable();

    $this->assertDatabaseMissing('reparto_ubicaciones', ['reparto_lote_id' => $lote->id]);
});

it('entrega al panel web la leyenda y el recorrido de lotes activos', function (): void {
    $repartidor = usuarioUbicacion('Repartidor', '74441004');
    $admin = usuarioUbicacion('SuperAdmin', '74441005');
    $admin->givePermissionTo(Permission::findOrCreate('modulo delivery', 'web'));
    $lote = RepartoLote::create([
        'repartidor_id' => $repartidor->id,
        'asignado_por_id' => $admin->id,
        'estado' => RepartoLote::EN_RUTA,
        'vehiculo_placa' => 'GPS-101',
        'asignado_at' => now(),
        'iniciado_at' => now(),
    ]);
    $inicio = now()->subMinutes(2);
    $cliente = Cliente::create([
        'tipo_cliente' => 'Persona', 'nombre' => 'Cliente mapa',
        'documento' => '74441006', 'password' => 'secret123', 'estado' => true,
    ]);
    $pedido = Pedido::create([
        'cliente_id' => $cliente->id, 'codigo_comprobante' => 'PED-MAPA-001',
        'metodo_pago' => 'efectivo', 'tipo_comprobante' => 'NOTA_VENTA',
        'direccion_alias' => 'Casa', 'direccion_envio' => 'Av. Mapa 123',
        'referencia_entrega' => 'Portón celeste', 'zona_nombre_entrega' => 'Zona mapa',
        'latitud_entrega' => -4.846, 'longitud_entrega' => -80.871,
        'estado_pago' => 'pendiente', 'estado_entrega' => 'en_ruta', 'total' => 20,
    ]);
    Delivery::create([
        'reparto_lote_id' => $lote->id, 'pedido_id' => $pedido->id,
        'repartidor_id' => $repartidor->id, 'estado' => 'EN_RUTA',
    ]);
    DB::table('reparto_ubicaciones')->insert(collect(range(1, 105))->map(fn (int $indice): array => [
        'empresa_id' => $lote->empresa_id,
        'reparto_lote_id' => $lote->id,
        'repartidor_id' => $repartidor->id,
        'tipo' => $indice === 1 ? 'INICIO_RUTA' : 'CHECKPOINT',
        'latitud' => -6.7714 + ($indice / 100000),
        'longitud' => -79.8409 + ($indice / 100000),
        'precision_metros' => 5,
        'capturado_at' => $inicio->copy()->addSeconds($indice),
        'recibido_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ])->all());

    $this->actingAs($admin)->getJson(route('pedidos.mapa'))
        ->assertOk()
        ->assertJsonPath('data.0.id', $lote->id)
        ->assertJsonPath('data.0.vehiculo_placa', 'GPS-101')
        ->assertJsonPath('data.0.senal', 'reciente')
        ->assertJsonPath('data.0.pedidos.0.destino.alias', 'Casa')
        ->assertJsonPath('data.0.pedidos.0.destino.direccion', 'Av. Mapa 123')
        ->assertJsonPath('data.0.pedidos.0.destino.latitud', -4.846)
        ->assertJsonPath('data.0.pedidos.0.destino.longitud', -80.871)
        ->assertJsonCount(100, 'data.0.recorrido')
        ->assertJsonPath('meta.refresco_segundos', 60);
});
