<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Cliente;
use App\Models\MovimientoEnvase;
use App\Models\Pedido;
use App\Services\EnvaseService;
use App\Support\EmpresaActual;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 * Corrige la custodia de envases cuando un pedido registró más entregas que
 * las unidades realmente despachadas (por ejemplo, tras una reprogramación).
 *
 * Por defecto solo simula. Usa --apply para persistir los ajustes.
 */
final class ReconciliarEntregasEnvases extends Command
{
    protected $signature = 'envases:reconciliar-entregas
        {--apply : Persiste los ajustes; sin esta opción solo simula}
        {--pedido= : ID de un pedido específico}';

    protected $description = 'Concilia la custodia de envases contra el detalle real de cada pedido';

    public function __construct(private readonly EnvaseService $envases)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $aplicar = (bool) $this->option('apply');
        $pedidoId = $this->option('pedido');

        $consulta = MovimientoEnvase::query()
            ->where('tipo_movimiento', 'ENTREGA_LLENO')
            ->when($pedidoId, fn ($query) => $query->where('pedido_id', (int) $pedidoId))
            ->distinct()
            ->pluck('pedido_id')
            ->filter()
            ->values();

        if ($consulta->isEmpty()) {
            $this->info('No hay pedidos con movimientos ENTREGA_LLENO para revisar.');

            return self::SUCCESS;
        }

        $pedidos = Pedido::query()
            ->whereIn('id', $consulta)
            ->with(['detalles.producto.insumos', 'delivery'])
            ->orderBy('id')
            ->get();

        $ajustes = 0;
        foreach ($pedidos as $pedido) {
            $empresaId = (int) ($pedido->empresa_id ?? 0);
            $procesar = function () use ($pedido, $aplicar, &$ajustes): void {
                $this->procesarPedido($pedido, $aplicar, $ajustes);
            };
            if ($empresaId > 0) {
                app(EmpresaActual::class)->ejecutarComo($empresaId, $procesar);
            } else {
                $procesar();
            }
        }

        $this->info(sprintf(
            '%s: %d ajuste(s) de envases detectado(s).',
            $aplicar ? 'Aplicado' : 'Simulación',
            $ajustes,
        ));

        return self::SUCCESS;
    }

    private function procesarPedido(Pedido $pedido, bool $aplicar, int &$ajustes): void
    {
        $esperado = $pedido->detalles
            ->groupBy(fn ($detalle) => (int) ($detalle->producto?->tipo_envase_id ?: 0))
            ->map(fn ($detalles): int => (int) $detalles->sum(
                fn ($detalle): float => (float) $detalle->cantidad * ($detalle->producto?->cantidadEnvasesPorUnidad() ?? 0)
            ))
            ->filter(fn (int $cantidad, int $tipo): bool => $tipo > 0 && $cantidad > 0);

        $entregas = MovimientoEnvase::query()
            ->where('pedido_id', $pedido->id)
            ->where('tipo_movimiento', 'ENTREGA_LLENO')
            ->selectRaw('tipo_envase_id, SUM(cantidad) AS cantidad')
            ->groupBy('tipo_envase_id')
            ->pluck('cantidad', 'tipo_envase_id')
            ->map(fn ($cantidad): int => (int) $cantidad);

        // Los ajustes ya aplicados forman parte del saldo real: sin esto la
        // conciliación volvería a descontar la misma diferencia en cada corrida.
        $ajustesPrevios = MovimientoEnvase::query()
            ->where('pedido_id', $pedido->id)
            ->where('tipo_movimiento', 'AJUSTE')
            ->selectRaw("tipo_envase_id,
                SUM(CASE WHEN origen = 'CLIENTE' AND destino = 'PLANTA' THEN cantidad ELSE 0 END) AS devueltos,
                SUM(CASE WHEN origen = 'PLANTA' AND destino = 'CLIENTE' THEN cantidad ELSE 0 END) AS entregados")
            ->groupBy('tipo_envase_id')
            ->get()
            ->keyBy('tipo_envase_id');

        $tipos = $esperado->keys()->merge($entregas->keys())->merge($ajustesPrevios->keys())->unique();

        foreach ($tipos as $tipoEnvaseId) {
            $tipoEnvaseId = (int) $tipoEnvaseId;
            $cantidadEsperada = (int) ($esperado[$tipoEnvaseId] ?? 0);
            $ajuste = $ajustesPrevios->get($tipoEnvaseId);
            $cantidadReal = (int) ($entregas[$tipoEnvaseId] ?? 0)
                - (int) ($ajuste->devueltos ?? 0)
                + (int) ($ajuste->entregados ?? 0);
            $diferencia = $cantidadReal - $cantidadEsperada;

            if ($diferencia === 0) {
                continue;
            }

            $this->line(sprintf(
                'Pedido %s · envase #%d: esperado %d, registrado %d, diferencia %+d',
                $pedido->codigo_comprobante,
                $tipoEnvaseId,
                $cantidadEsperada,
                $cantidadReal,
                $diferencia,
            ));

            if (! $this->envases->generaCustodia($tipoEnvaseId)) {
                $this->warn('  Envase no retornable: no se ajusta custodia.');
                continue;
            }

            $ajustes++;
            if (! $aplicar) {
                continue;
            }

            try {
                $cliente = Cliente::query()->findOrFail($pedido->cliente_id);
                $this->envases->ajustarCustodiaCliente($cliente, $tipoEnvaseId, -$diferencia);

                MovimientoEnvase::forceCreate([
                    'empresa_id' => $pedido->empresa_id,
                    'tipo_envase_id' => $tipoEnvaseId,
                    'cliente_id' => $pedido->cliente_id,
                    'pedido_id' => $pedido->id,
                    'user_id' => $pedido->delivery?->repartidor_id,
                    'tipo_movimiento' => 'AJUSTE',
                    'cantidad' => abs($diferencia),
                    'origen' => $diferencia > 0 ? 'CLIENTE' : 'PLANTA',
                    'destino' => $diferencia > 0 ? 'PLANTA' : 'CLIENTE',
                    'observacion' => "Conciliación de entrega de envases en {$pedido->codigo_comprobante} (diferencia {$diferencia})",
                ]);
            } catch (ValidationException $exception) {
                $this->error('  No se pudo ajustar: '.$exception->getMessage());
            }
        }
    }
}
