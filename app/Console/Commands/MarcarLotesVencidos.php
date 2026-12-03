<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\LoteInventario;
use App\Models\LoteProducto;
use Illuminate\Console\Command;

/**
 * Marca como VENCIDO todo lote con saldo cuya fecha de vencimiento ya pasó.
 *
 * Cubre insumos (`lotes_inventario`, Fase 0) y producto terminado
 * (`lotes_producto`, Fase 4). Antes el estado solo cambiaba al intentar
 * consumir y, si el consumo fallaba, el rollback lo dejaba como DISPONIBLE.
 *
 * Es idempotente: ejecutarlo dos veces no cambia nada la segunda vez.
 */
final class MarcarLotesVencidos extends Command
{
    protected $signature = 'inventario:marcar-vencidos
                            {--dry-run : Muestra los lotes que se marcarían sin modificar la base}';

    protected $description = 'Marca como VENCIDO los lotes de insumos y de producto cuya fecha de vencimiento ya pasó';

    public function handle(): int
    {
        $consultaInsumos = LoteInventario::query()
            ->where('saldo_actual', '>', 0)
            ->where('estado', 'DISPONIBLE')
            ->whereNotNull('fecha_vencimiento')
            ->whereDate('fecha_vencimiento', '<', today());

        $consultaProductos = LoteProducto::query()
            ->where('saldo_actual', '>', 0)
            ->where('estado', LoteProducto::ESTADO_DISPONIBLE)
            ->whereNotNull('fecha_vencimiento')
            ->whereDate('fecha_vencimiento', '<', today());

        $totalInsumos = (clone $consultaInsumos)->count();
        $totalProductos = (clone $consultaProductos)->count();

        if ($this->option('dry-run')) {
            $this->info("Simulación: {$totalInsumos} lote(s) de insumos y {$totalProductos} lote(s) de producto vencido(s) con saldo se marcarían como VENCIDO.");

            (clone $consultaInsumos)
                ->with('inventario:id,nombre_insumo,unidad_medida')
                ->orderBy('fecha_vencimiento')
                ->get()
                ->each(fn (LoteInventario $lote) => $this->line(sprintf(
                    ' · [Insumo] %s · %s · saldo %s %s · venció %s',
                    $lote->inventario?->nombre_insumo ?? 'Insumo inexistente',
                    $lote->codigo_lote,
                    number_format((float) $lote->saldo_actual, 3),
                    $lote->inventario?->unidad_medida ?? '',
                    $lote->fecha_vencimiento?->format('d/m/Y') ?? '-',
                )));

            (clone $consultaProductos)
                ->with('producto:id,nombreProducto,unidad_medida')
                ->orderBy('fecha_vencimiento')
                ->get()
                ->each(fn (LoteProducto $lote) => $this->line(sprintf(
                    ' · [Producto] %s · %s · saldo %s %s · venció %s',
                    $lote->producto?->nombreProducto ?? 'Producto inexistente',
                    $lote->codigo_lote,
                    number_format((float) $lote->saldo_actual, 3),
                    $lote->producto?->unidad_medida ?? '',
                    $lote->fecha_vencimiento?->format('d/m/Y') ?? '-',
                )));

            return self::SUCCESS;
        }

        $actualizadosInsumos = $consultaInsumos->update(['estado' => 'VENCIDO']);
        $actualizadosProductos = $consultaProductos->update(['estado' => LoteProducto::ESTADO_VENCIDO]);

        $this->info("Lotes de insumos marcados como VENCIDO: {$actualizadosInsumos}.");
        $this->info("Lotes de producto marcados como VENCIDO: {$actualizadosProductos}.");

        return self::SUCCESS;
    }
}
