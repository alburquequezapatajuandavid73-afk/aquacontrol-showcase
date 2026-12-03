<?php

declare(strict_types=1);

use App\Models\Compra;
use App\Models\DetalleCompra;
use App\Models\HistorialInventario;
use App\Models\Inventario;
use App\Models\LoteInventario;
use App\Models\Merma;
use App\Models\Proveedor;
use App\Models\User;
use App\Services\CompraService;
use App\Services\LoteInventarioService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function insumoBajaVencido(array $atributos = []): Inventario
{
    return Inventario::create(array_merge([
        'nombre_insumo' => 'Insumo baja vencido',
        'slug' => 'insumo-baja-vencido-'.uniqid(),
        'unidad_medida' => 'LTS',
        'stock_actual' => 100,
        'precio_unitario' => 1,
        'stock_minimo_alerta' => 0,
        'controla_stock' => true,
        'naturaleza' => 'MATERIA_PRIMA',
        'activo' => true,
    ], $atributos));
}

function loteBajaVencido(Inventario $insumo, string $codigo, float $saldo, ?string $vencimiento): LoteInventario
{
    return LoteInventario::create([
        'inventario_id' => $insumo->id,
        'codigo_lote' => $codigo,
        'fecha_ingreso' => today()->subDays(10),
        'fecha_vencimiento' => $vencimiento,
        'cantidad_inicial' => $saldo,
        'saldo_actual' => $saldo,
        'costo_unitario' => 1,
        'estado' => 'DISPONIBLE',
    ]);
}

it('da de baja un lote vencido y descuenta stock, kardex y merma', function (): void {
    $usuario = User::factory()->create(['estado' => true]);
    $insumo = insumoBajaVencido();
    $vencido = loteBajaVencido($insumo, 'LOTE-VENCIDO-1', 60, today()->subDay()->toDateString());
    $vigente = loteBajaVencido($insumo, 'LOTE-VIGENTE-1', 40, today()->addDays(5)->toDateString());

    $resultado = app(LoteInventarioService::class)->darDeBajaVencido($vencido, $usuario->id, 'Descarte físico confirmado');

    expect((float) $insumo->refresh()->stock_actual)->toBe(40.0)
        ->and((float) $vencido->refresh()->saldo_actual)->toBe(0.0)
        ->and($vencido->estado)->toBe('AGOTADO')
        ->and((float) $vigente->refresh()->saldo_actual)->toBe(40.0)
        ->and($resultado['cantidad'])->toBe(60.0)
        ->and($resultado['costo_total'])->toBe(60.0);

    $merma = Merma::query()->findOrFail($resultado['merma_id']);
    expect((float) $merma->cantidad)->toBe(60.0)
        ->and($merma->inventario_id)->toBe($insumo->id)
        ->and($merma->lote_codigo)->toBe('LOTE-VENCIDO-1')
        ->and($merma->motivo)->toBe('Baja de lote vencido');

    $asiento = HistorialInventario::query()
        ->where('entidad_id', $insumo->id)
        ->where('referencia_tipo', 'BAJA_LOTE_VENCIDO')
        ->latest('id')
        ->firstOrFail();

    expect($asiento->categoria_movimiento)->toBe('MERMA')
        ->and((float) $asiento->stock_anterior)->toBe(100.0)
        ->and((float) $asiento->stock_posterior)->toBe(40.0)
        ->and($asiento->user_id)->toBe($usuario->id);
});

it('expone la baja desde la ficha de lotes del insumo', function (): void {
    $usuario = User::factory()->create(['estado' => true]);
    $insumo = insumoBajaVencido(['stock_actual' => 25]);
    $vencido = loteBajaVencido($insumo, 'LOTE-VENCIDO-2', 25, today()->subDays(2)->toDateString());

    $this->withoutMiddleware()
        ->actingAs($usuario)
        ->post(route('inventarios.lotes.baja', [$insumo, $vencido]), ['motivo' => 'Producto irreversible'])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect((float) $insumo->refresh()->stock_actual)->toBe(0.0)
        ->and((float) $vencido->refresh()->saldo_actual)->toBe(0.0);
});

it('rechaza la baja de un lote que aún no vence', function (): void {
    $usuario = User::factory()->create(['estado' => true]);
    $insumo = insumoBajaVencido(['stock_actual' => 10]);
    $vigente = loteBajaVencido($insumo, 'LOTE-VIGENTE-2', 10, today()->addDays(3)->toDateString());

    expect(fn () => app(LoteInventarioService::class)->darDeBajaVencido($vigente, $usuario->id))
        ->toThrow(RuntimeException::class, 'vencidos');

    expect((float) $insumo->refresh()->stock_actual)->toBe(10.0)
        ->and((float) $vigente->refresh()->saldo_actual)->toBe(10.0);
});

it('muestra en la tarjeta de insumos el saldo vencido pendiente de baja sin ocultar lotes vigentes', function (): void {
    $usuario = User::factory()->create(['estado' => true]);
    $insumo = insumoBajaVencido([
        'nombre_insumo' => 'Agua purificada',
        'slug' => 'agua-tarjeta-vencida',
        'stock_actual' => 150,
    ]);
    loteBajaVencido($insumo, 'AGUA-VENCIDA', 100, today()->subDays(3)->toDateString());
    loteBajaVencido($insumo, 'AGUA-VIGENTE', 50, today()->addDays(5)->toDateString());

    $this->withoutMiddleware()->actingAs($usuario)
        ->get(route('produccion.materiaprima'))
        ->assertOk()
        ->assertSee('Agua purificada: 100 LTS vencidos pendientes de baja')
        ->assertSee('dar de baja')
        ->assertDontSee('sin lotes vigentes');
});

it('no permite recibir una compra de agua sin fecha de vencimiento', function (): void {
    $usuario = User::factory()->create(['estado' => true]);
    $proveedor = Proveedor::create([
        'ruc_dni' => '20999999999',
        'razon_social' => 'Proveedor agua sin vencimiento',
        'categoria_insumo' => 'químicos',
        'estado' => true,
    ]);
    $agua = insumoBajaVencido([
        'nombre_insumo' => 'Agua purificada',
        'slug' => 'agua-sin-vencimiento',
        'stock_actual' => 0,
        'requiere_vencimiento' => true,
    ]);

    $compra = Compra::create([
        'proveedor_id' => $proveedor->id,
        'user_id' => $usuario->id,
        'tipo_comprobante' => 'FACTURA',
        'serie_numero' => 'F001-AGUA-1',
        'fecha_compra' => today(),
        'subtotal' => 10,
        'igv' => 0,
        'total' => 10,
        'estado_pago' => 'PAGADO',
        'estado_compra' => Compra::BORRADOR,
    ]);

    DetalleCompra::create([
        'compra_id' => $compra->id,
        'inventario_id' => $agua->id,
        'cantidad' => 10,
        'costo_unitario' => 1,
        'subtotal' => 10,
        'fecha_vencimiento' => null,
    ]);

    expect(fn () => app(CompraService::class)->recepcionar($compra, $usuario->id))
        ->toThrow(ValidationException::class, 'requiere fecha de vencimiento');

    expect((float) $agua->refresh()->stock_actual)->toBe(0.0);
});
