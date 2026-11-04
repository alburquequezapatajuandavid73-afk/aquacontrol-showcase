<?php

use App\Models\CierreCaja;
use App\Models\Cliente;
use App\Models\Sede;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function usuarioComercialDeSede(string $dni, Sede $sede, string $nombre): User
{
    $rol = Role::findOrCreate('Operador comercial de prueba', 'web');
    $rol->givePermissionTo([
        Permission::findOrCreate('modulo ventas', 'web'),
        Permission::findOrCreate('anular ventas', 'web'),
    ]);

    $usuario = User::factory()->create([
        'dni' => $dni,
        'usuario' => $nombre,
        'sede_id' => $sede->id,
        'estado' => true,
    ]);
    $usuario->assignRole($rol);

    return $usuario;
}

function clienteParaDocumentoComercial(string $documento): Cliente
{
    return Cliente::create([
        'email' => "cliente-{$documento}@example.test",
        'password' => 'secret123',
        'tipo_cliente' => 'Persona',
        'nombre' => "Cliente {$documento}",
        'documento' => $documento,
        'direccion' => 'Av. de prueba 123',
        'condicion_pago' => 'Contado',
        'comprobante_predeterminado' => 'Boleta',
        'estado' => true,
    ]);
}

function cierreComercialDeSede(Sede $sede, User $responsable, string $estado = 'CERRADO'): CierreCaja
{
    return CierreCaja::create([
        'fecha_cierre' => today('America/Lima'),
        'turno' => 'mañana',
        'monto_inicial' => 0,
        'total_sistema' => 0,
        'total_real_entregado' => 0,
        'descuadrado' => 0,
        'estado' => $estado,
        'abierto_at' => now()->subHour(),
        'cerrado_at' => $estado === 'CERRADO' ? now() : null,
        'user_id' => $responsable->id,
        'sede_id' => $sede->id,
        'cerrado_por_user_id' => $estado === 'CERRADO' ? $responsable->id : null,
    ]);
}

function ventaComercialEnCierre(CierreCaja $cierre, User $responsable, Cliente $cliente, int $correlativo): Venta
{
    return Venta::create([
        'fechaVenta' => now(),
        'tipo_comprobante' => 'NOTA_VENTA',
        'serie' => 'NV01',
        'correlativo' => $correlativo,
        'total' => 10,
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

beforeEach(function (): void {
    empresaPrueba([
        'razon_social' => 'AquaVida Pruebas SAC',
        'nombre_comercial' => 'AquaVida',
        'ruc' => '20123456789',
        'direccion' => 'Planta principal',
    ]);
});

it('permite consultar ticket y cierre únicamente a usuarios de la misma sede', function (): void {
    $norte = Sede::create(['codigo' => 'DOC-NORTE', 'nombre' => 'Norte', 'activo' => true, 'es_principal' => true]);
    $sur = Sede::create(['codigo' => 'DOC-SUR', 'nombre' => 'Sur', 'activo' => true]);
    $usuarioNorte = usuarioComercialDeSede('75551001', $norte, 'Operador Norte');
    $usuarioSur = usuarioComercialDeSede('75551002', $sur, 'Operador Sur');
    $cliente = clienteParaDocumentoComercial('75552001');
    $cierre = cierreComercialDeSede($norte, $usuarioNorte);
    $venta = ventaComercialEnCierre($cierre, $usuarioNorte, $cliente, 1);

    $this->withoutMiddleware()->actingAs($usuarioNorte)
        ->get(route('ventas.ticket', $venta))
        ->assertOk()
        ->assertSee('NV01-00001');
    $this->withoutMiddleware()->actingAs($usuarioNorte)
        ->get(route('ventas.cierrePdf', $cierre))
        ->assertOk();

    $this->withoutMiddleware()->actingAs($usuarioSur)
        ->get(route('ventas.ticket', $venta))
        ->assertForbidden();
    $this->withoutMiddleware()->actingAs($usuarioSur)
        ->get(route('ventas.cierrePdf', $cierre))
        ->assertForbidden();
});

it('impide anular una venta de otra sede antes de modificar existencias o estado', function (): void {
    $norte = Sede::create(['codigo' => 'ANU-NORTE', 'nombre' => 'Norte', 'activo' => true, 'es_principal' => true]);
    $sur = Sede::create(['codigo' => 'ANU-SUR', 'nombre' => 'Sur', 'activo' => true]);
    $usuarioNorte = usuarioComercialDeSede('75551003', $norte, 'Operador Norte');
    $usuarioSur = usuarioComercialDeSede('75551004', $sur, 'Operador Sur');
    $cliente = clienteParaDocumentoComercial('75552002');
    $venta = ventaComercialEnCierre(
        cierreComercialDeSede($norte, $usuarioNorte),
        $usuarioNorte,
        $cliente,
        2,
    );

    $this->withoutMiddleware()->actingAs($usuarioSur)
        ->post(route('ventas.anular', $venta), ['justificacion' => 'Intento desde una sede distinta.'])
        ->assertForbidden();

    expect($venta->refresh()->estadoVenta)->toBe(Venta::ESTADO_COMPLETADA)
        ->and($venta->motivo_anulacion)->toBeNull()
        ->and($venta->anulada_at)->toBeNull();
});

it('permite que la sede propietaria anule y que SuperAdmin audite documentos entre sedes', function (): void {
    $sede = Sede::create(['codigo' => 'GLOBAL-SUR', 'nombre' => 'Sur', 'activo' => true, 'es_principal' => true]);
    $operador = usuarioComercialDeSede('75551005', $sede, 'Operador Sur');
    $cliente = clienteParaDocumentoComercial('75552003');
    $cierre = cierreComercialDeSede($sede, $operador);
    $venta = ventaComercialEnCierre($cierre, $operador, $cliente, 3);

    $superAdmin = User::factory()->create(['dni' => '75551006', 'sede_id' => null, 'estado' => true]);
    $superAdmin->assignRole(Role::findOrCreate('SuperAdmin', 'web'));

    $this->withoutMiddleware()->actingAs($superAdmin)
        ->get(route('ventas.ticket', $venta))
        ->assertOk();
    $this->withoutMiddleware()->actingAs($superAdmin)
        ->get(route('ventas.cierrePdf', $cierre))
        ->assertOk();

    $this->withoutMiddleware()->actingAs($operador)
        ->post(route('ventas.anular', $venta), ['justificacion' => 'Anulación autorizada desde la sede propietaria.'])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($venta->refresh()->estadoVenta)->toBe(Venta::ESTADO_ANULADO);
});

it('conserva lectura histórica pero bloquea modificaciones cuando la sede queda inactiva', function (): void {
    $sede = Sede::create(['codigo' => 'HIST-INACTIVA', 'nombre' => 'Histórica', 'activo' => true, 'es_principal' => true]);
    $operador = usuarioComercialDeSede('75551007', $sede, 'Auditor histórico');
    $cliente = clienteParaDocumentoComercial('75552004');
    $cierre = cierreComercialDeSede($sede, $operador);
    $venta = ventaComercialEnCierre($cierre, $operador, $cliente, 4);
    $sede->update(['activo' => false]);

    $this->withoutMiddleware()->actingAs($operador)
        ->get(route('ventas.ticket', $venta))
        ->assertOk();
    $this->withoutMiddleware()->actingAs($operador)
        ->post(route('ventas.anular', $venta), ['justificacion' => 'No debe operar sobre una sede inactiva.'])
        ->assertForbidden();

    expect($venta->refresh()->estadoVenta)->toBe(Venta::ESTADO_COMPLETADA);
});

it('rechaza con un mensaje la anulación repetida de una venta en lugar de fallar', function (): void {
    $sede = Sede::create(['codigo' => 'ANULA-DOBLE', 'nombre' => 'Doble anulación', 'activo' => true, 'es_principal' => true]);
    $operador = usuarioComercialDeSede('75551008', $sede, 'Operador doble');
    $cliente = clienteParaDocumentoComercial('75552005');
    $venta = ventaComercialEnCierre(cierreComercialDeSede($sede, $operador), $operador, $cliente, 5);

    $this->withoutMiddleware()->actingAs($operador)
        ->post(route('ventas.anular', $venta), ['justificacion' => 'Primera anulación autorizada.'])
        ->assertSessionHas('success');

    $this->withoutMiddleware()->actingAs($operador)
        ->post(route('ventas.anular', $venta), ['justificacion' => 'Segunda anulación por doble clic.'])
        ->assertRedirect()
        ->assertSessionHas('error', 'La venta ya fue anulada.');
});

it('agrupa el gráfico mensual sin depender de funciones de MySQL y excluye ventas anuladas', function (): void {
    $sede = Sede::create(['codigo' => 'GRAFICO', 'nombre' => 'Gráfico', 'activo' => true, 'es_principal' => true]);
    $operador = usuarioComercialDeSede('75551009', $sede, 'Operador gráfico');
    $cliente = clienteParaDocumentoComercial('75552006');
    $cierre = cierreComercialDeSede($sede, $operador);
    ventaComercialEnCierre($cierre, $operador, $cliente, 6);
    ventaComercialEnCierre($cierre, $operador, $cliente, 7)->update(['estadoVenta' => Venta::ESTADO_ANULADO]);

    $respuesta = $this->withoutMiddleware()->actingAs($operador)
        ->getJson(route('ventas.grafico-mensual', ['periodo' => 6]))
        ->assertOk()
        ->assertJsonCount(6, 'labels');

    expect(end($respuesta->json()['data']))->toEqual(10);
});

it('ofrece anular desde el historial y muestra un único aviso de resultado', function (): void {
    $sede = Sede::create(['codigo' => 'ANULA-UI', 'nombre' => 'Anulación UI', 'activo' => true, 'es_principal' => true]);
    $operador = usuarioComercialDeSede('75551010', $sede, 'Operador UI');
    $cliente = clienteParaDocumentoComercial('75552007');
    $venta = ventaComercialEnCierre(cierreComercialDeSede($sede, $operador), $operador, $cliente, 8);
    $filtros = ['dia_filtro' => today('America/Lima')->toDateString(), 'turno_filtro' => ''];

    $this->withoutMiddleware()->actingAs($operador)
        ->get(route('ventas.index', $filtros))
        ->assertOk()
        ->assertSee('/ventas/${anular?.id}/anular', false)
        ->assertSee('Confirmar anulación')
        ->assertSee(route('ventas.ticket', $venta->id), false);

    $html = $this->withoutMiddleware()->actingAs($operador)
        ->withSession(['error' => 'La venta ya fue anulada.'])
        ->get(route('ventas.index', $filtros))
        ->assertOk()
        ->getContent();

    expect(substr_count($html, 'La venta ya fue anulada.'))->toBe(1)
        ->and(substr_count($html, 'data-flash="error"'))->toBe(1);
});
