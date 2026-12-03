<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\HistorialInventario;
use App\Models\Inventario;
use App\Models\LoteInventario;
use App\Models\Producto;
use Illuminate\Console\Command;

/**
 * Revaloriza costos heredados sin alterar cantidades ni asientos del kardex.
 *
 * - Insumos con precio 0: usa el costo promedio ponderado de sus lotes con saldo.
 * - Productos sin costo promedio: usa el costo de su receta vigente. El kardex
 *   queda como respaldo porque puede contener ingresos heredados mal valorizados.
 */
final class RevalorizarInventario extends Command
{
    protected $signature = 'inventario:revalorizar {--apply : Persiste los cambios; sin esta opción solo simula}';

    protected $description = 'Completa costos de insumos y productos heredados sin costo';

    public function handle(): int
    {
        $aplicar = (bool) $this->option('apply');
        $insumos = 0;
        $productos = 0;

        Inventario::query()
            ->where('precio_unitario', 0)
            ->orderBy('id')
            ->chunkById(200, function ($lote) use ($aplicar, &$insumos): void {
                foreach ($lote as $insumo) {
                    $costo = (float) LoteInventario::query()
                        ->where('inventario_id', $insumo->id)
                        ->where('saldo_actual', '>', 0)
                        ->where('costo_unitario', '>', 0)
                        ->selectRaw('SUM(saldo_actual * costo_unitario) / NULLIF(SUM(saldo_actual), 0) AS costo')
                        ->value('costo');

                    if ($costo <= 0) {
                        continue;
                    }

                    $this->line(sprintf(
                        'Insumo #%d %s: %.2f -> %.4f',
                        $insumo->id,
                        $insumo->nombre_insumo,
                        0,
                        $costo,
                    ));
                    if ($aplicar) {
                        $insumo->update(['precio_unitario' => round($costo, 4)]);
                    }
                    $insumos++;
                }
            });

        Producto::query()
            ->where('costo_promedio', 0)
            ->with('insumos')
            ->orderBy('id')
            ->chunkById(200, function ($lote) use ($aplicar, &$productos): void {
                foreach ($lote as $producto) {
                    $costo = (float) $producto->insumos->sum(
                        fn ($insumo): float => (float) $insumo->pivot->cantidad_consumida * (float) $insumo->precio_unitario,
                    );

                    if ($costo <= 0) {
                        $costo = (float) HistorialInventario::query()
                            ->where('tipo_entidad', 'producto')
                            ->where('entidad_id', $producto->id)
                            ->where('tipo_movimiento', 'ingreso')
                            ->where('precio_unitario', '>', 0)
                            ->selectRaw('SUM(cantidad * precio_unitario) / NULLIF(SUM(cantidad), 0) AS costo')
                            ->value('costo');
                    }

                    if ($costo <= 0) {
                        continue;
                    }

                    $this->line(sprintf(
                        'Producto #%d %s: %.2f -> %.4f',
                        $producto->id,
                        $producto->nombreProducto,
                        0,
                        $costo,
                    ));
                    if ($aplicar) {
                        $producto->update(['costo_promedio' => round($costo, 4)]);
                    }
                    $productos++;
                }
            });

        $this->info(sprintf(
            '%s: %d insumo(s) y %d producto(s) revalorizados. Ejecuta con --apply para persistir.',
            $aplicar ? 'Aplicado' : 'Simulación',
            $insumos,
            $productos,
        ));

        return self::SUCCESS;
    }
}
