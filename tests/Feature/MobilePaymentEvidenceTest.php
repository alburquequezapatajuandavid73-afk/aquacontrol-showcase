<?php

use App\Models\Cliente;
use App\Models\ConfiguracionPrecio;
use App\Models\Empresa;
use App\Models\MedioPagoEmpresa;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\TarifaProducto;
use App\Models\User;
use App\Services\DeliveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function clienteEvidenciaPago(): Cliente
{
    return Cliente::create([
        'tipo_cliente' => 'Persona',
        'nombre' => 'Cliente evidencia',
        'documento' => '78880001',
        'email' => 'evidencia@example.test',
        'password' => 'ClaveSegura123',
        'estado' => true,
    ]);
}

function productoEvidenciaPago(): Producto
{
    $producto = Producto::create([
        'nombreProducto' => 'Bidón con evidencia',
        'estado' => true,
        'unidad_medida' => 'UND',
        'stock' => 12,
        'stock_minimo' => 1,
        'tipoProducto' => 'RETORNABLE',
    ]);
    $tarifa = ConfiguracionPrecio::create([
        'nombre_version' => 'Tarifa evidencia',
        'limite_unidades' => 10,
        'activo' => true,
        'fecha_inicio' => today()->subDay(),
        'fecha_fin' => today()->addDay(),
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

function configurarMedioEvidenciaPago(string $tipo = MedioPagoEmpresa::YAPE): void
{
    $empresa = empresaPrueba([
        'razon_social' => 'AquaVida Evidencia S.A.C.',
        'ruc' => '20999888777',
        'direccion' => 'Av. Principal 123',
    ]);
    MedioPagoEmpresa::create([
        'empresa_id' => $empresa->id,
        'alcance_clave' => 'GENERAL',
        'tipo' => $tipo,
        'activo' => true,
        'titular' => 'AquaVida Evidencia S.A.C.',
    ]);
}

it('exige, conserva de forma privada y deja pendiente de revisión la evidencia de pago móvil', function (): void {
    Storage::fake('local');
    $cliente = clienteEvidenciaPago();
    $producto = productoEvidenciaPago();
    configurarMedioEvidenciaPago();
    $token = $cliente->createToken('flutter_app', ['role:cliente'])->plainTextToken;
    $base = [
        'metodo_pago' => 'yape',
        'nro_operacion' => 'YA-998812',
        'tipo_comprobante' => 'NOTA_VENTA',
        'direccion_envio' => 'Av. Pago 123',
        'productos' => [['producto_id' => $producto->id, 'cantidad' => 1]],
    ];

    $this->withToken($token)->postJson('/api/pedidos/crear', $base)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('comprobante_pago', 'data.errors');

    $respuesta = $this->withToken($token)->post('/api/pedidos/crear', [
        ...$base,
        'comprobante_pago' => UploadedFile::fake()->image('pago-yape.png', 800, 1200),
    ])->assertCreated()
        ->assertJsonPath('data.estado_pago', 'pendiente')
        ->assertJsonPath('data.estado_verificacion_pago', Pedido::PAGO_PENDIENTE_REVISION)
        ->assertJsonMissing(['comprobante_pago_path']);

    $pedido = Pedido::findOrFail($respuesta->json('data.id'));
    expect($pedido->estado_pago)->toBe('pendiente')
        ->and($pedido->estado_verificacion_pago)->toBe(Pedido::PAGO_PENDIENTE_REVISION)
        ->and($pedido->comprobante_pago_subido_at)->not->toBeNull()
        ->and($pedido->comprobante_pago_path)->toStartWith('comprobantes-pago/');
    Storage::disk('local')->assertExists($pedido->comprobante_pago_path);
});

it('rechaza un medio digital que no está habilitado para el destino', function (): void {
    $cliente = clienteEvidenciaPago();
    $producto = productoEvidenciaPago();
    configurarMedioEvidenciaPago(MedioPagoEmpresa::YAPE);
    $token = $cliente->createToken('flutter_app', ['role:cliente'])->plainTextToken;

    $this->withToken($token)->post('/api/pedidos/crear', [
        'metodo_pago' => 'plin',
        'nro_operacion' => 'PL-998812',
        'tipo_comprobante' => 'NOTA_VENTA',
        'direccion_envio' => 'Av. Pago 123',
        'productos' => [['producto_id' => $producto->id, 'cantidad' => 1]],
        'comprobante_pago' => UploadedFile::fake()->image('pago-plin.png'),
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('metodo_pago', 'data.errors');
});

it('no acepta una evidencia digital para un pedido en efectivo', function (): void {
    $cliente = clienteEvidenciaPago();
    $producto = productoEvidenciaPago();
    $token = $cliente->createToken('flutter_app', ['role:cliente'])->plainTextToken;

    $this->withToken($token)->post('/api/pedidos/crear', [
        'metodo_pago' => 'efectivo',
        'tipo_comprobante' => 'NOTA_VENTA',
        'direccion_envio' => 'Av. Efectivo 456',
        'productos' => [['producto_id' => $producto->id, 'cantidad' => 1]],
        'comprobante_pago' => UploadedFile::fake()->image('no-corresponde.png'),
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('comprobante_pago', 'data.errors');
});

it('bloquea el lote hasta confirmar el voucher y mantiene la evidencia privada', function (): void {
    Storage::fake('local');
    $cliente = clienteEvidenciaPago();
    $producto = productoEvidenciaPago();
    configurarMedioEvidenciaPago();
    $token = $cliente->createToken('flutter_app', ['role:cliente'])->plainTextToken;
    $respuesta = $this->withToken($token)->post('/api/pedidos/crear', [
        'metodo_pago' => 'yape',
        'nro_operacion' => 'YA-554433',
        'tipo_comprobante' => 'NOTA_VENTA',
        'direccion_envio' => 'Av. Pago 789',
        'productos' => [['producto_id' => $producto->id, 'cantidad' => 1]],
        'comprobante_pago' => UploadedFile::fake()->image('voucher-seguro.png'),
    ])->assertCreated();
    $pedido = Pedido::findOrFail($respuesta->json('data.id'));
    Storage::disk('local')->assertExists($pedido->comprobante_pago_path);
    $repartidor = User::factory()->create(['estado' => true, 'disponible_reparto' => true]);
    Role::findOrCreate('Repartidor', 'web');
    $repartidor->assignRole('Repartidor');

    expect(fn () => app(DeliveryService::class)->asignarLote([$pedido->id], $repartidor->id, $repartidor->id))
        ->toThrow(ValidationException::class, 'Confirma primero los comprobantes');

    $administrador = User::factory()->create(['estado' => true]);
    Permission::findOrCreate('modulo delivery', 'web');
    $administrador->givePermissionTo('modulo delivery');
    $this->actingAs($administrador)
        ->get(route('pedidos.comprobantePago', $pedido))
        ->assertOk()
        ->assertHeader('cache-control', 'no-store, private');
    $this->withoutMiddleware(VerifyCsrfToken::class)->patch(route('pedidos.confirmarComprobantePago', $pedido))
        ->assertRedirect();

    $pedido->refresh();
    expect($pedido->estado_pago)->toBe('pagado')
        ->and($pedido->estado_verificacion_pago)->toBe(Pedido::PAGO_VERIFICADO)
        ->and($pedido->pago_verificado_por_user_id)->toBe($administrador->id)
        ->and($pedido->pago_verificado_at)->not->toBeNull();

    $lote = app(DeliveryService::class)->asignarLote([$pedido->id], $repartidor->id, $administrador->id);
    expect($lote->entregas)->toHaveCount(1);
});
