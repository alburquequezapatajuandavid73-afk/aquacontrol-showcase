<?php

declare(strict_types=1);

use App\Models\Compra;
use App\Models\DetalleCompra;
use App\Models\HistorialInventario;
use App\Models\Inventario;
use App\Models\LoteInventario;
use App\Models\Merma;
use App\Models\MovimientoEnvase;
use App\Models\Proveedor;
use App\Models\TipoEnvase;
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

function fondoEnvaseBaja(float $stock = 10, array $atributos = []): Inventario
{
    $tipo = TipoEnvase::query()->where('codigo', 'BIDON_20L')->firstOrFail();

    return Inventario::create(array_merge([
        'nombre_insumo' => 'Envases en planta · Bidón retornable 20 L',
        'slug' => 'envases_planta_'.uniqid(),
        'unidad_medida' => 'UND',
        'stock_actual' => $stock,
        'precio_unitario' => 8,
        'stock_minimo_alerta' => 0,
        'controla_stock' => true,
        'naturaleza' => 'CONTROL_ENVASE',
        'tipo_envase_id' => $tipo->id,
        'requiere_vencimiento' => false,
        'activo' => true,
    ], $atributos));
}

it('rechaza la baja por vencimiento del fondo fisico de envases', function (): void {
    $usuario = User::factory()->create(['estado' => true]);
    $fondo = fondoEnvaseBaja(50);
    $lote = loteBajaVencido($fondo, 'FISICO-LOTE-1', 50, today()->subDay()->toDateString());

    expect(fn () => app(LoteInventarioService::class)->darDeBajaVencido($lote, $usuario->id))
        ->toThrow(RuntimeException::class, 'no vencen');

    expect((float) $fondo->refresh()->stock_actual)->toBe(50.0)
        ->and((float) $lote->refresh()->saldo_actual)->toBe(50.0)
        ->and($lote->estado)->toBe('DISPONIBLE')
        ->and(Merma::query()->where('inventario_id', $fondo->id)->count())->toBe(0);
});

it('acompaña la baja de un envase nuevo con la salida del fondo fisico', function (): void {
    $usuario = User::factory()->create(['estado' => true]);
    $tipo = TipoEnvase::query()->where('codigo', 'BIDON_20L')->firstOrFail();
    $nuevo = insumoBajaVencido([
        'nombre_insumo' => 'Envase Bidón Nuevo sin caño 20L',
        'slug' => 'envase_nuevo_20l',
        'unidad_medida' => 'UND',
        'stock_actual' => 10,
        'naturaleza' => 'ENVASE_NUEVO',
        'tipo_envase_id' => $tipo->id,
        'requiere_vencimiento' => true,
    ]);
    $fondo = fondoEnvaseBaja(10, ['tipo_envase_id' => $tipo->id]);

    $loteNuevo = loteBajaVencido($nuevo, 'CMP-ENV-1', 10, today()->subDay()->toDateString());
    $loteFondo = loteBajaVencido($fondo, 'FISICO-CMP-ENV-1', 10, null);

    $resultado = app(LoteInventarioService::class)->darDeBajaVencido($loteNuevo, $usuario->id);

    expect((float) $nuevo->refresh()->stock_actual)->toBe(0.0)
        ->and((float) $fondo->refresh()->stock_actual)->toBe(0.0)
        ->and((float) $loteFondo->refresh()->saldo_actual)->toBe(0.0)
        ->and($loteFondo->estado)->toBe('AGOTADO');

    $this->assertDatabaseHas('movimientos_envases', [
        'tipo_envase_id' => $tipo->id,
        'tipo_movimiento' => 'BAJA_FISICA',
        'cantidad' => 10,
    ]);

    $merma = Merma::query()->findOrFail($resultado['merma_id']);
    expect($merma->referencia_tipo)->toBe('LOTE_INVENTARIO')
        ->and((int) $merma->referencia_id)->toBe($loteNuevo->id);
});

it('registra la merma de un envase en planta sin duplicar el consumo fisico', function (): void {
    $usuario = User::factory()->create(['estado' => true]);
    $fondo = fondoEnvaseBaja(10);
    $loteFondo = loteBajaVencido($fondo, 'FISICO-MERMA-1', 10, null);

    $this->withoutMiddleware()->actingAs($usuario)
        ->post(route('produccion.mermas.store'), [
            'tipo_elemento' => 'INSUMO',
            'inventario_id' => $fondo->id,
            'cantidad' => 3,
            'categoria' => 'insumo',
            'motivo' => 'Bidón roto en planta',
        ])
        ->assertRedirect(route('produccion.mermas'));

    expect((float) $fondo->refresh()->stock_actual)->toBe(7.0)
        ->and((float) $loteFondo->refresh()->saldo_actual)->toBe(7.0)
        ->and(MovimientoEnvase::query()->where('tipo_movimiento', 'BAJA_FISICA')->count())->toBe(1)
        ->and(HistorialInventario::query()
            ->where('entidad_id', $fondo->id)
            ->where('categoria_movimiento', 'MERMA')
            ->count())->toBe(1);
});

it('no marca como vencidos los lotes del fondo fisico de envases', function (): void {
    $fondo = fondoEnvaseBaja(5);
    $loteFondo = loteBajaVencido($fondo, 'FISICO-VENCIDO-1', 5, today()->subDay()->toDateString());

    $this->artisan('inventario:marcar-vencidos')->assertSuccessful();

    expect($loteFondo->refresh()->estado)->toBe('DISPONIBLE');
});

it('normaliza solo los lotes activos del fondo fisico al ejecutar la migracion', function (): void {
    $fondo = fondoEnvaseBaja(5);
    $activo = loteBajaVencido($fondo, 'FISICO-ACTIVO-1', 5, today()->subDay()->toDateString());
    $activo->update(['fecha_fabricacion' => today()->subYear(), 'estado' => 'VENCIDO']);
    $historico = loteBajaVencido($fondo, 'FISICO-HISTORICO-1', 0, today()->subMonth()->toDateString());
    $historico->update(['fecha_fabricacion' => today()->subMonths(2), 'estado' => 'AGOTADO']);

    $migracion = require database_path('migrations/2026_12_05_010000_normalizar_lotes_fondo_envases.php');
    $migracion->up();

    $activo->refresh();
    $historico->refresh();

    expect($activo->fecha_vencimiento)->toBeNull()
        ->and($activo->fecha_fabricacion)->toBeNull()
        ->and($activo->estado)->toBe('DISPONIBLE')
        ->and($historico->fecha_vencimiento?->toDateString())->toBe(today()->subMonth()->toDateString())
        ->and($historico->estado)->toBe('AGOTADO');
});
