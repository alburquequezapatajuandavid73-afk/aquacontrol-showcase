<?php

declare(strict_types=1);

use App\Models\Inventario;
use App\Models\TipoEnvase;
use App\Models\User;
use App\Services\SaldoInicialEnvaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function operadorAperturaEnvases(): User
{
    $usuario = User::factory()->create(['estado' => true]);
    $ajustar = Permission::findOrCreate('ajustar inventario', 'web');
    $produccion = Permission::findOrCreate('modulo produccion', 'web');
    $usuario->givePermissionTo([$ajustar, $produccion]);

    return $usuario;
}

/**
 * La instalación siembra solo el bidón de 20 L. Esta prueba crea una segunda
 * presentación para validar que el catálogo abierto sigue funcionando.
 */
function tipoEnvaseAdicional(): TipoEnvase
{
    return TipoEnvase::query()->firstOrCreate(
        ['codigo' => 'BIDON_13L'],
        [
            'nombre' => 'Bidón retornable 13 L',
            'capacidad_litros' => 13,
            'material' => 'Policarbonato / PET',
            'retornable' => true,
            'activo' => true,
        ],
    );
}

it('reserva la apertura para usuarios autorizados a ajustar inventario', function (): void {
    $usuario = User::factory()->create(['estado' => true]);
    $tipo = tipoEnvaseAdicional();

    $this->withoutMiddleware()->actingAs($usuario)
        ->post(route('inventarios.configurarStockInicial'), [
            'tipo_envase_id' => $tipo->id,
            'cantidad' => 30,
            'fecha_inventario' => today()->toDateString(),
            'justificacion' => 'Conteo inicial sin autorización suficiente.',
            'confirmacion' => 1,
        ])->assertForbidden();

    $this->assertDatabaseMissing('inventarios', [
        'naturaleza' => 'CONTROL_ENVASE',
        'tipo_envase_id' => $tipo->id,
    ]);
});

it('registra una sola apertura por presentación sin crear compra caja ni deuda', function (): void {
    $usuario = operadorAperturaEnvases();
    $tipo = tipoEnvaseAdicional();
    $fecha = today()->subDay()->toDateString();

    $this->withoutMiddleware()->actingAs($usuario)
        ->post(route('inventarios.configurarStockInicial'), [
            'tipo_envase_id' => $tipo->id,
            'cantidad' => 125,
            'costo_unitario' => 18.75,
            'fecha_inventario' => $fecha,
            'justificacion' => 'Conteo físico existente antes de implementar el sistema.',
            'confirmacion' => 1,
            '_origen_formulario' => 'saldo_apertura',
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $fondo = Inventario::query()
        ->where('naturaleza', 'CONTROL_ENVASE')
        ->where('tipo_envase_id', $tipo->id)
        ->firstOrFail();

    expect((float) $fondo->stock_actual)->toBe(125.0)
        ->and((float) $fondo->precio_unitario)->toBe(18.75);
    $this->assertDatabaseHas('lotes_inventario', [
        'inventario_id' => $fondo->id,
        'cantidad_inicial' => 125,
        'saldo_actual' => 125,
        'costo_unitario' => 18.75,
        'estado' => 'DISPONIBLE',
    ]);
    expect($fondo->lotes()->firstOrFail()->fecha_ingreso->toDateString())->toBe($fecha);
    $this->assertDatabaseHas('historial_inventarios', [
        'tipo_entidad' => 'insumo',
        'entidad_id' => $fondo->id,
        'categoria_movimiento' => 'APERTURA',
        'tipo_movimiento' => 'ingreso',
        'cantidad' => 125,
        'stock_anterior' => 0,
        'stock_posterior' => 125,
        'referencia_tipo' => 'SALDO_APERTURA_ENVASE',
        'referencia_id' => $tipo->id,
    ]);
    $this->assertDatabaseCount('compras', 0);
    $this->assertDatabaseCount('cierre_cajas', 0);
    $this->assertDatabaseCount('deuda_clientes', 0);
});

it('bloquea una segunda apertura y conserva intacto el saldo operativo', function (): void {
    $usuario = operadorAperturaEnvases();
    $tipo = TipoEnvase::query()->where('codigo', 'BIDON_20L')->firstOrFail();
    $datos = [
        'tipo_envase_id' => $tipo->id,
        'cantidad' => 80,
        'costo_unitario' => 20,
        'fecha_inventario' => today()->toDateString(),
        'justificacion' => 'Inventario de apertura validado por administración.',
        'confirmacion' => 1,
        '_origen_formulario' => 'saldo_apertura',
    ];

    $this->withoutMiddleware()->actingAs($usuario)
        ->post(route('inventarios.configurarStockInicial'), $datos)
        ->assertSessionHasNoErrors();
    $this->withoutMiddleware()->actingAs($usuario)
        ->post(route('inventarios.configurarStockInicial'), [...$datos, 'cantidad' => 40])
        ->assertRedirect()
        ->assertSessionHasErrors('tipo_envase_id');

    $fondo = Inventario::query()
        ->where('naturaleza', 'CONTROL_ENVASE')
        ->where('tipo_envase_id', $tipo->id)
        ->firstOrFail();
    expect((float) $fondo->stock_actual)->toBe(80.0)
        ->and($fondo->lotes()->count())->toBe(1);
    $this->assertDatabaseCount('historial_inventarios', 1);
});

it('clasifica qué presentaciones aún admiten saldo inicial y expone la interfaz', function (): void {
    $usuario = operadorAperturaEnvases();
    $disponible = tipoEnvaseAdicional();
    $operativo = TipoEnvase::query()->where('codigo', 'BIDON_20L')->firstOrFail();

    $this->withoutMiddleware()->actingAs($usuario)
        ->post(route('inventarios.configurarStockInicial'), [
            'tipo_envase_id' => $operativo->id,
            'cantidad' => 20,
            'fecha_inventario' => today()->toDateString(),
            'justificacion' => 'Existencias verificadas durante la puesta en marcha.',
            'confirmacion' => 1,
        ])->assertSessionHasNoErrors();

    $opciones = app(SaldoInicialEnvaseService::class)->opciones()->keyBy('id');
    expect($opciones[$disponible->id]['habilitado'])->toBeTrue()
        ->and($opciones[$operativo->id]['habilitado'])->toBeFalse()
        ->and($opciones[$operativo->id]['stock_actual'])->toBe(20.0);

    $interfaz = file_get_contents(resource_path('views/produccion/materiaprima.blade.php'));
    expect($interfaz)->toContain('Saldo inicial de envases')
        ->toContain('data-testid="acciones-principales-almacen"')
        ->toContain('data-testid="menu-configuracion-almacen"')
        ->toContain('data-testid="aviso-saldo-inicial"')
        ->toContain('data-icon="envases-planta"')
        ->toContain('data-icon="envases-clientes"')
        ->toContain('data-icon="articulos-visibles"')
        ->toContain('data-icon="reponer-ahora"')
        ->toContain('YA OPERATIVA')
        ->toContain('No genera compra, deuda, caja ni comprobante.');

    $this->actingAs($usuario)
        ->get(route('produccion.materiaprima'))
        ->assertOk()
        ->assertSeeInOrder(['Configuración', 'Registrar compra', 'Nuevo artículo'])
        ->assertSee('data-testid="aviso-saldo-inicial"', false)
        ->assertSee('1 presentación disponible');

    $this->withoutMiddleware()->actingAs($usuario)
        ->post(route('inventarios.configurarStockInicial'), [
            'tipo_envase_id' => $disponible->id,
            'cantidad' => 15,
            'fecha_inventario' => today()->toDateString(),
            'justificacion' => 'Conteo final para cerrar la configuración inicial.',
            'confirmacion' => 1,
        ])->assertSessionHasNoErrors();

    $this->actingAs($usuario)
        ->get(route('produccion.materiaprima'))
        ->assertOk()
        ->assertSee('data-testid="menu-configuracion-almacen"', false)
        ->assertDontSee('data-testid="aviso-saldo-inicial"', false);
});
