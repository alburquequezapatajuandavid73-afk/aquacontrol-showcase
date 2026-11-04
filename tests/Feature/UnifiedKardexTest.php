<?php

declare(strict_types=1);

use App\Models\HistorialInventario;
use App\Models\Inventario;
use App\Models\User;
use App\Services\KardexService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function operadorKardex(): User
{
    return User::factory()->create(['usuario' => 'Operador Kardex', 'estado' => true]);
}

function insumoKardex(float $stock = 0): Inventario
{
    return Inventario::create([
        'nombre_insumo' => 'Tapas de auditoría', 'slug' => 'tapas-auditoria', 'unidad_medida' => 'UND',
        'stock_actual' => $stock, 'precio_unitario' => 0.25, 'stock_minimo_alerta' => 10,
    ]);
}

it('rechaza cualquier movimiento sin un operador real y conserva el stock', function (): void {
    $insumo = insumoKardex(10);

    expect(fn () => app(KardexService::class)->registrarIngreso($insumo, 5, 'Recepción no autorizada'))
        ->toThrow(DomainException::class);
    expect((float) $insumo->refresh()->stock_actual)->toBe(10.0)
        ->and(HistorialInventario::count())->toBe(0);
});

it('encadena asientos inmutables con responsable y clasificación operativa', function (): void {
    $operador = operadorKardex();
    $insumo = insumoKardex();
    $this->actingAs($operador);
    $kardex = app(KardexService::class);

    $entrada = $kardex->registrarIngreso($insumo, 20, 'Compra recibida', 'LOTE-001', 0.25, null, 'ENTREGA');
    $merma = $kardex->registrarEgreso($insumo, 2, 'Merma por tapas fisuradas', 'LOTE-001', 0.25, null, 'MERMA');

    expect($entrada->secuencia)->toBe(1)
        ->and($merma->secuencia)->toBe(2)
        ->and($entrada->responsable_nombre)->toBe('Operador Kardex')
        ->and($merma->hash_anterior)->toBe($entrada->hash_integridad)
        ->and($kardex->verificarIntegridad()['valido'])->toBeTrue()
        ->and((float) $insumo->refresh()->stock_actual)->toBe(18.0);
    expect(fn () => $entrada->update(['concepto' => 'Manipulado']))->toThrow(LogicException::class);
    expect(fn () => $merma->delete())->toThrow(LogicException::class);
});

it('registra la toma física atómicamente y la publica en el monitor y los PDF', function (): void {
    $operador = operadorKardex();
    Permission::firstOrCreate(['name' => 'ajustar inventario', 'guard_name' => 'web']);
    $operador->givePermissionTo('ajustar inventario');
    $insumo = insumoKardex(25);
    $this->withoutMiddleware()->actingAs($operador);

    $this->post(route('inventarios.ajustes.store'), [
        'tipo_entidad' => 'insumo', 'entidad_id' => $insumo->id,
        'stock_fisico' => 23, 'justificacion' => 'Diferencia confirmada en conteo físico del turno.',
    ])->assertRedirect(route('inventarios.historial'));

    $movimiento = HistorialInventario::firstOrFail();
    expect($movimiento->categoria_movimiento)->toBe('AJUSTE')
        ->and((float) $movimiento->stock_anterior)->toBe(25.0)
        ->and((float) $movimiento->stock_posterior)->toBe(23.0);
    $this->assertDatabaseHas('ajustes_inventario', ['user_id' => $operador->id, 'diferencia' => -2]);
    $this->assertDatabaseHas('actividades', ['user_id' => $operador->id, 'tipo' => 'ajuste_stock']);

    $this->get(route('inventarios.historial'))->assertOk()
        ->assertSee('Kardex unificado de planta')->assertSee('Operador Kardex')->assertSee('window.Swal', false);
    $this->getJson(route('kardex.feed', ['despues_de' => 0]))->assertOk()
        ->assertJsonPath('success', true)->assertJsonPath('data.0.responsable', 'Operador Kardex');
    $this->get(route('kardex.movimientos.pdf', $movimiento))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get(route('kardex.reportes.diario', ['fecha' => today()->toDateString()]))->assertOk()->assertHeader('content-type', 'application/pdf');
});

it('deja el catálogo de insumos vacío y puede ejecutar los demás seeders repetidamente', function (): void {
    $this->seed(DatabaseSeeder::class);
    $movimientos = HistorialInventario::count();
    $stock = (float) Inventario::sum('stock_actual');

    $this->seed(DatabaseSeeder::class);

    expect(HistorialInventario::count())->toBe($movimientos)
        ->and((float) Inventario::sum('stock_actual'))->toBe($stock)
        ->and($movimientos)->toBe(0)
        ->and($stock)->toBe(0.0)
        ->and(Inventario::count())->toBe(0)
        ->and(app(KardexService::class)->verificarIntegridad()['valido'])->toBeTrue();
});
