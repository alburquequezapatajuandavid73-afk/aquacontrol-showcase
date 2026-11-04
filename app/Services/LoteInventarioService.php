<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ConsumoLote;
use App\Models\HistorialInventario;
use App\Models\Inventario;
use App\Models\LoteInventario;
use App\Models\Produccion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class LoteInventarioService
{
    public function __construct(private readonly InventarioService $inventarioService) {}

    /**
     * Consume por FEFO y usa FIFO cuando el insumo no tiene vencimiento.
     *
     * @return array{costo_total: float, lotes: Collection<int, ConsumoLote>}
     */
    public function consumir(
        Inventario $inventario,
        float $cantidad,
        string $concepto,
        ?Produccion $produccion,
        int $actorId,
        string $tipo = 'CONSUMO',
    ): array {
        if ($cantidad <= 0) {
            return ['costo_total' => 0.0, 'lotes' => collect()];
        }

        return DB::transaction(function () use ($inventario, $cantidad, $concepto, $produccion, $actorId, $tipo): array {
            $inventario = Inventario::query()->lockForUpdate()->findOrFail($inventario->id);
            $this->validarSaldoAgregadoContraLotes($inventario);
            LoteInventario::query()
                ->where('inventario_id', $inventario->id)
                ->where('saldo_actual', '>', 0)
                ->whereDate('fecha_vencimiento', '<', now()->toDateString())
                ->update(['estado' => 'VENCIDO']);

            $lotes = LoteInventario::query()
                ->where('inventario_id', $inventario->id)
                ->where('saldo_actual', '>', 0)
                ->where('estado', 'DISPONIBLE')
                ->orderByRaw('CASE WHEN fecha_vencimiento IS NULL THEN 1 ELSE 0 END')
                ->orderBy('fecha_vencimiento')
                ->orderBy('fecha_ingreso')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ((float) $lotes->sum('saldo_actual') + 0.0001 < $cantidad) {
                throw new RuntimeException("No existen lotes suficientes para {$inventario->nombre_insumo}.");
            }

            $pendiente = $cantidad;
            $costoTotal = 0.0;
            $consumos = collect();

            foreach ($lotes as $lote) {
                if ($pendiente <= 0.0001) {
                    break;
                }

                $tomada = min($pendiente, (float) $lote->saldo_actual);
                $nuevoSaldo = max(0, (float) $lote->saldo_actual - $tomada);
                $lote->update([
                    'saldo_actual' => $nuevoSaldo,
                    'estado' => $nuevoSaldo <= 0.0001 ? 'AGOTADO' : 'DISPONIBLE',
                ]);

                $this->inventarioService->registrarEgreso(
                    $inventario,
                    $tomada,
                    $concepto,
                    $lote->codigo_lote,
                    (float) $lote->costo_unitario,
                    $actorId,
                    strtoupper($tipo) === 'MERMA' ? 'MERMA' : 'SALIDA',
                    $produccion ? 'PRODUCCION' : strtoupper($tipo),
                    $produccion?->id,
                );

                $costo = round($tomada * (float) $lote->costo_unitario, 2);
                $consumos->push(ConsumoLote::create([
                    'lote_inventario_id' => $lote->id,
                    'produccion_id' => $produccion?->id,
                    'inventario_id' => $inventario->id,
                    'user_id' => $actorId,
                    'tipo' => $tipo,
                    'cantidad' => $tomada,
                    'costo_unitario' => $lote->costo_unitario,
                    'costo_total' => $costo,
                    'concepto' => $concepto,
                ]));
                $costoTotal += $costo;
                $pendiente -= $tomada;
            }

            return ['costo_total' => round($costoTotal, 2), 'lotes' => $consumos];
        });
    }

    public function registrarIngresoConLote(
        Inventario $inventario,
        float $cantidad,
        string $concepto,
        string $codigoLote,
        int $actorId,
        ?float $costoUnitario = null,
        string $categoria = 'ENTREGA',
        ?string $referenciaTipo = null,
        ?int $referenciaId = null,
        ?string $fechaIngreso = null,
    ): LoteInventario {
        if ($cantidad <= 0) {
            throw new RuntimeException('La cantidad de ingreso debe ser mayor a cero.');
        }

        return DB::transaction(function () use ($inventario, $cantidad, $concepto, $codigoLote, $actorId, $costoUnitario, $categoria, $referenciaTipo, $referenciaId, $fechaIngreso): LoteInventario {
            $inventario = Inventario::query()->lockForUpdate()->findOrFail($inventario->id);
            $this->validarSaldoAgregadoContraLotes($inventario);
            $costo = $costoUnitario ?? (float) $inventario->precio_unitario;

            $this->inventarioService->registrarIngreso(
                $inventario,
                $cantidad,
                $concepto,
                $codigoLote,
                $costo,
                $actorId,
                $categoria,
                $referenciaTipo,
                $referenciaId,
            );

            return LoteInventario::create([
                'inventario_id' => $inventario->id,
                'codigo_lote' => $codigoLote,
                'fecha_ingreso' => $fechaIngreso ?? today(),
                'cantidad_inicial' => $cantidad,
                'saldo_actual' => $cantidad,
                'costo_unitario' => $costo,
                'estado' => 'DISPONIBLE',
            ]);
        }, 3);
    }

    public function ajustar(
        Inventario $inventario,
        float $stockFisico,
        string $justificacion,
        int $actorId,
    ): HistorialInventario {
        return DB::transaction(function () use ($inventario, $stockFisico, $justificacion, $actorId): HistorialInventario {
            $inventario = Inventario::query()->lockForUpdate()->findOrFail($inventario->id);
            $stockSistema = (float) $inventario->stock_actual;
            $saldoLotes = (float) LoteInventario::query()
                ->where('inventario_id', $inventario->id)
                ->where('saldo_actual', '>', 0)
                ->lockForUpdate()
                ->sum('saldo_actual');
            // La toma física es también el único punto autorizado para conciliar
            // saldos heredados sin lote: los lotes deben terminar en el mismo stock físico.
            $diferencia = round($stockFisico - $saldoLotes, 3);

            if ($diferencia > 0.0001) {
                LoteInventario::create([
                    'inventario_id' => $inventario->id,
                    'codigo_lote' => 'AJUSTE-'.$inventario->id.'-'.now()->format('YmdHisv'),
                    'fecha_ingreso' => today(),
                    'cantidad_inicial' => $diferencia,
                    'saldo_actual' => $diferencia,
                    'costo_unitario' => $inventario->precio_unitario,
                    'estado' => 'DISPONIBLE',
                ]);
            } elseif ($diferencia < -0.0001) {
                $pendiente = abs($diferencia);
                $lotes = LoteInventario::query()
                    ->where('inventario_id', $inventario->id)
                    ->where('saldo_actual', '>', 0)
                    ->orderByRaw('CASE WHEN fecha_vencimiento IS NULL THEN 1 ELSE 0 END')
                    ->orderBy('fecha_vencimiento')
                    ->orderBy('fecha_ingreso')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                foreach ($lotes as $lote) {
                    if ($pendiente <= 0.0001) {
                        break;
                    }
                    $cantidad = min($pendiente, (float) $lote->saldo_actual);
                    $saldo = max(0, (float) $lote->saldo_actual - $cantidad);
                    $lote->update(['saldo_actual' => $saldo, 'estado' => $saldo <= 0.0001 ? 'AGOTADO' : 'DISPONIBLE']);
                    ConsumoLote::create([
                        'lote_inventario_id' => $lote->id,
                        'inventario_id' => $inventario->id,
                        'user_id' => $actorId,
                        'tipo' => 'AJUSTE',
                        'cantidad' => $cantidad,
                        'costo_unitario' => $lote->costo_unitario,
                        'costo_total' => round($cantidad * (float) $lote->costo_unitario, 2),
                        'concepto' => $justificacion,
                    ]);
                    $pendiente -= $cantidad;
                }

                if ($pendiente > 0.0001) {
                    throw new RuntimeException("Los lotes de {$inventario->nombre_insumo} no cubren el ajuste solicitado.");
                }
            }

            return $this->inventarioService->registrarAjuste($inventario, $stockFisico, $justificacion, $actorId);
        }, 3);
    }

    private function validarSaldoAgregadoContraLotes(Inventario $inventario): void
    {
        $saldoLotes = (float) LoteInventario::query()
            ->where('inventario_id', $inventario->id)
            ->where('saldo_actual', '>', 0)
            ->sum('saldo_actual');
        $diferencia = round((float) $inventario->stock_actual - $saldoLotes, 3);

        if (abs($diferencia) > 0.0001) {
            throw new RuntimeException(
                "El stock de {$inventario->nombre_insumo} no coincide con sus lotes. Registra una conciliación autorizada antes de continuar.",
            );
        }
    }
}
