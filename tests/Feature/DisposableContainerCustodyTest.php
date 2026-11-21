<?php

use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\ConfiguracionPrecio;
use App\Models\Inventario;
use App\Models\LoteInventario;
use App\Models\MovimientoEnvase;
use App\Models\Producto;
use App\Models\Sede;
use App\Models\TarifaProducto;
use App\Models\TipoEnvase;
use App\Models\User;
use App\Models\Venta;
use App\Services\CierreCajaService;
use App\Services\EnvaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function sedeCustodiaEnvase(string $codigo, bool $principal = false): Sede
{
    return Sede::create([
        'codigo' => $codigo,
        'nombre' => "Sede {$codigo}",
        'activo' => true,
        'es_principal' => $principal,
    ]);
}

function usuarioCustodiaEnvase(Sede $sede, string $dni, string $nombre): User
{
    $rol = Role::findOrCreate('Operador de custodia de prueba', 'web');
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

function clienteCustodiaEnvase(string $documento): Cliente
{
    return Cliente::create([
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente Custodia Envases',
        'documento' => $documento,
        'email' => $documento.'@cliente.test',
        'telefono' => '999888771',
        'password' => 'secret123',
        'condicion_pago' => 'Contado',
        'comprobante_predeterminado' => 'Boleta',
        'estado' => true,
    ]);
}

function fondoEnvase(TipoEnvase $tipo): Inventario
{
    $fondo = app(EnvaseService::class)->inventarioPlanta($tipo->id);
    $fondo->update(['stock_actual' => 10]);

    LoteInventario::create([
        'inventario_id' => $fondo->id,
        'codigo_lote' => 'FONDO-'.$tipo->codigo,
        'fecha_ingreso' => now()->toDateString(),
        'cantidad_inicial' => 10,
        'saldo_actual' => 10,
        'costo_unitario' => 0,
        'estado' => 'DISPONIBLE',
    ]);

    return $fondo->fresh();
}

function productoVentaEnvase(TipoEnvase $tipo, int $cantidadEnvases = 1): Producto
{
    $categoria = Categoria::create([
        'nombre' => 'Envases de custodia de prueba',
        'descripcion' => 'Envases retornables y descartables usados en pruebas de custodia',
        'estado' => true,
    ]);

    return Producto::create([
        'nombreProducto' => $tipo->retornable ? 'Bidón retornable de prueba' : 'Botella PET personal de prueba',
        'estado' => true,
        'unidad_medida' => 'UND',
        'stock_minimo' => 0,
        'stock_maximo' => 50,
        'stock' => 50,
        'tipoProducto' => $tipo->retornable ? 'RETORNABLE' : 'DESCARTABLE',
        'modalidad_envase' => 'ENVASE_NUEVO',
        'tipo_envase_id' => $tipo->id,
        'cantidad_envases' => $cantidadEnvases,
        'categoria_id' => $categoria->id,
    ]);
}

function registrarPrecioDeVenta(Producto $producto): void
{
    $configuracion = ConfiguracionPrecio::create([
        'nombre_version' => 'Custodia de envases',
        'limite_unidades' => 10,
        'activo' => true,
        'fecha_inicio' => now()->subDay(),
    ]);
    TarifaProducto::create([
        'configuracion_precio_id' => $configuracion->id,
        'producto_id' => $producto->id,
        'precio_planta' => 10,
        'precio_delivery' => 12,
        'precio_mayor_planta' => 9,
        'precio_mayor_delivery' => 11,
    ]);
}

it('no acumula custodia del cliente ni mueve el fondo al vender un envase descartable', function (): void {
    $sede = sedeCustodiaEnvase('CUST-DESC-PRINCIPAL', true);
    $usuario = usuarioCustodiaEnvase($sede, '71000021', 'Vendedor descartable');
    $caja = app(CierreCajaService::class)->abrirCaja($sede, $usuario, 'mañana', 100);
    $cliente = clienteCustodiaEnvase('70988821');
    $tipoDescartable = TipoEnvase::create([
        'codigo' => 'BOTELLA_PET_PERSONAL',
        'nombre' => 'Botella PET Personal',
        'capacidad_litros' => 0.625,
        'material' => 'PET',
        'retornable' => false,
        'activo' => true,
    ]);
    $fondo = fondoEnvase($tipoDescartable);
    $producto = productoVentaEnvase($tipoDescartable, 1);
    registrarPrecioDeVenta($producto);

    $registrarVenta = function () use ($usuario, $cliente, $producto): void {
        $this->withoutMiddleware()->actingAs($usuario)->postJson(route('ventas.store'), [
            'cliente_id' => $cliente->id,
            'tipo_entrega' => 'planta',
            'metodoPago' => 'EFECTIVO',
            'tipo_comprobante' => 'NOTA_VENTA',
            'formato_comprobante' => 'TICKET_80MM',
            'is_express' => false,
            'productos' => [['producto_id' => $producto->id, 'cantidad' => 1]],
        ])->assertCreated();
    };

    $registrarVenta();
    $venta = Venta::query()->latest('id')->firstOrFail();

    expect($venta->estadoVenta)->toBe(Venta::ESTADO_COMPLETADA);

    expect((float) $fondo->refresh()->stock_actual)->toBe(9.0)
        ->and((int) $cliente->refresh()->envases_en_poder)->toBe(0);

    $this->assertDatabaseHas('movimientos_envases', [
        'tipo_envase_id' => $tipoDescartable->id,
        'cliente_id' => $cliente->id,
        'tipo_movimiento' => 'SALIDA_MOSTRADOR',
        'cantidad' => 1,
    ]);
});

it('acumula la custodia del cliente y mueve el fondo al vender un envase retornable', function (): void {
    $sede = sedeCustodiaEnvase('CUST-RET-PRINCIPAL', true);
    $usuario = usuarioCustodiaEnvase($sede, '71000022', 'Vendedor retornable');
    $caja = app(CierreCajaService::class)->abrirCaja($sede, $usuario, 'mañana', 100);
    $cliente = clienteCustodiaEnvase('70988822');
    $tipoRetornable = TipoEnvase::query()->where('codigo', 'BIDON_20L')->firstOrFail();
    $fondo = fondoEnvase($tipoRetornable);
    $producto = productoVentaEnvase($tipoRetornable, 1);
    registrarPrecioDeVenta($producto);

    $registrarVenta = function () use ($usuario, $cliente, $producto): void {
        $this->withoutMiddleware()->actingAs($usuario)->postJson(route('ventas.store'), [
            'cliente_id' => $cliente->id,
            'tipo_entrega' => 'planta',
            'metodoPago' => 'EFECTIVO',
            'tipo_comprobante' => 'NOTA_VENTA',
            'formato_comprobante' => 'TICKET_80MM',
            'is_express' => false,
            'productos' => [['producto_id' => $producto->id, 'cantidad' => 1]],
        ])->assertCreated();
    };

    $registrarVenta();
    $venta = Venta::query()->latest('id')->firstOrFail();

    expect($venta->estadoVenta)->toBe(Venta::ESTADO_COMPLETADA);
    expect((float) $fondo->refresh()->stock_actual)->toBe(9.0)
        ->and((int) $cliente->refresh()->envases_en_poder)->toBe(1)
        ->and($cliente->envasesPorTipo()->where('tipo_envase_id', $tipoRetornable->id)->sum('cantidad'))->toBe(1);

    $this->assertDatabaseHas('movimientos_envases', [
        'tipo_envase_id' => $tipoRetornable->id,
        'cliente_id' => $cliente->id,
        'tipo_movimiento' => 'SALIDA_MOSTRADOR',
        'cantidad' => 1,
    ]);
});

it('al anular una venta de envase descartable devuelve el fondo sin tocar la custodia', function (): void {
    $sede = sedeCustodiaEnvase('CUST-ANU-DESC', true);
    $usuario = usuarioCustodiaEnvase($sede, '71000023', 'Vendedor anulador descartable');
    $caja = app(CierreCajaService::class)->abrirCaja($sede, $usuario, 'mañana', 100);
    $cliente = clienteCustodiaEnvase('70988823');
    $tipoDescartable = TipoEnvase::create([
        'codigo' => 'BOTELLA_PET_PERSONAL',
        'nombre' => 'Botella PET Personal',
        'capacidad_litros' => 0.625,
        'material' => 'PET',
        'retornable' => false,
        'activo' => true,
    ]);
    $fondo = fondoEnvase($tipoDescartable);
    $producto = productoVentaEnvase($tipoDescartable, 1);
    registrarPrecioDeVenta($producto);

    $registrarVenta = function () use ($usuario, $cliente, $producto): void {
        $this->withoutMiddleware()->actingAs($usuario)->postJson(route('ventas.store'), [
            'cliente_id' => $cliente->id,
            'tipo_entrega' => 'planta',
            'metodoPago' => 'EFECTIVO',
            'tipo_comprobante' => 'NOTA_VENTA',
            'formato_comprobante' => 'TICKET_80MM',
            'is_express' => false,
            'productos' => [['producto_id' => $producto->id, 'cantidad' => 1]],
        ])->assertCreated();
    };

    $registrarVenta();
    $venta = Venta::query()->latest('id')->firstOrFail();

    expect((float) $fondo->refresh()->stock_actual)->toBe(9.0);

    expect($usuario->can('anular ventas'))->toBeTrue();

    $this->withoutMiddleware()->actingAs($usuario)
        ->post(route('ventas.anular', $venta), ['justificacion' => 'Anulación comercial autorizada por el operador.'])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($venta->refresh()->estadoVenta)->toBe(Venta::ESTADO_ANULADO);
    expect((float) $fondo->refresh()->stock_actual)->toBe(10.0)
        ->and((int) $cliente->refresh()->envases_en_poder)->toBe(0);

    $this->assertDatabaseHas('movimientos_envases', [
        'tipo_envase_id' => $tipoDescartable->id,
        'cliente_id' => $cliente->id,
        'tipo_movimiento' => 'ANULACION_VENTA',
        'cantidad' => 1,
    ]);
});

it('al anular una venta de envase retornable devuelve la custodia y restaura el fondo', function (): void {
    $sede = sedeCustodiaEnvase('CUST-ANU-RET', true);
    $usuario = usuarioCustodiaEnvase($sede, '71000024', 'Vendedor anulador retornable');
    $caja = app(CierreCajaService::class)->abrirCaja($sede, $usuario, 'mañana', 100);
    $cliente = clienteCustodiaEnvase('70988824');
    $tipoRetornable = TipoEnvase::query()->where('codigo', 'BIDON_20L')->firstOrFail();
    $fondo = fondoEnvase($tipoRetornable);
    $producto = productoVentaEnvase($tipoRetornable, 1);
    registrarPrecioDeVenta($producto);

    $registrarVenta = function () use ($usuario, $cliente, $producto): void {
        $this->withoutMiddleware()->actingAs($usuario)->postJson(route('ventas.store'), [
            'cliente_id' => $cliente->id,
            'tipo_entrega' => 'planta',
            'metodoPago' => 'EFECTIVO',
            'tipo_comprobante' => 'NOTA_VENTA',
            'formato_comprobante' => 'TICKET_80MM',
            'is_express' => false,
            'productos' => [['producto_id' => $producto->id, 'cantidad' => 1]],
        ])->assertCreated();
    };

    $registrarVenta();
    $venta = Venta::query()->latest('id')->firstOrFail();

    expect((int) $cliente->refresh()->envases_en_poder)->toBe(1);

    $this->withoutMiddleware()->actingAs($usuario)
        ->post(route('ventas.anular', $venta), ['justificacion' => 'Anulación comercial autorizada por el operador.'])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($venta->refresh()->estadoVenta)->toBe(Venta::ESTADO_ANULADO);
    expect((int) $cliente->refresh()->envases_en_poder)->toBe(0)
        ->and((float) $fondo->refresh()->stock_actual)->toBe(10.0);

    $this->assertDatabaseHas('movimientos_envases', [
        'tipo_envase_id' => $tipoRetornable->id,
        'cliente_id' => $cliente->id,
        'tipo_movimiento' => 'ANULACION_VENTA',
        'cantidad' => 1,
    ]);
});
