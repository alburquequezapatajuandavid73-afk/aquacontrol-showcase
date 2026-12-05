<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\LoteInventario;
use App\Models\LoteProducto;
use App\Services\ProductoVencidoService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Marca como VENCIDO todo lote con saldo cuya fecha de vencimiento ya pasó.
 *
 * Cubre insumos (`lotes_inventario`, Fase 0) y producto terminado
 * (`lotes_producto`, Fase 4). En producto terminado, si el producto tiene vida
 * útil configurada y no hay reservas conflictivas, Fase D completa registra
 * una baja automática transaccional en mermas + Kardex. Es idempotente.
 */
final class MarcarLotesVencidos extends Command
{
    protected $signature = 'inventario:marcar-vencidos
                            {--dry-run : Muestra los lotes que se marcarían sin modificar la base}';

    protected $description = 'Marca lotes vencidos; en producto con vida útil, registra merma automática transaccional';

    public function handle(ProductoVencidoService $productosVencidos): int
    {
        $consultaInsumos = LoteInventario::query()
            ->whereHas('inventario', fn ($query) => $query->where('naturaleza', '!=', 'CONTROL_ENVASE'))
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
                    number_format((float) $lote->saldo_actual, 3, '.', ','),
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
                    number_format((float) $lote->saldo_actual, 3, '.', ','),
                    $lote->producto?->unidad_medida ?? '',
                    $lote->fecha_vencimiento?->format('d/m/Y') ?? '-',
                )));

            return self::SUCCESS;
        }

        // No se suprime ningún error: lo que no puede escribirse queda pendiente
        // en `producto_lote_vencido` y se informa explícitamente.
        $actualizadosInsumos = $consultaInsumos->update(['estado' => 'VENCIDO']);
        $actualizadosProductos = $consultaProductos->update(['estado' => LoteProducto::ESTADO_VENCIDO]);

        $this->info("Lotes de insumos marcados como VENCIDO: {$actualizadosInsumos}.");
        $this->info("Lotes de producto marcados como VENCIDO: {$actualizadosProductos}.");

        $this->procesarMermasAutomaticas($productosVencidos);

        return self::SUCCESS;
    }

    private function procesarMermasAutomaticas(ProductoVencidoService $productosVencidos): void
    {
        if (! (bool) config('inventario.merma_producto_vencido_automatica', true)) {
            $this->line('Merma automática de producto vencido desactivada; los lotes quedan pendientes de conciliación.');

            return;
        }

        $actorId = $this->operadorMermaId();
        if ($actorId === null) {
            $this->warn('Merma automática pendiente: configura INVENTARIO_MERMA_PRODUCTO_VENCIDO_USER_ID con un usuario activo de cada empresa. No se crea Kardex parcial.');

            return;
        }

        /** @var iterable<LoteProducto> $lotes */
        $lotes = LoteProducto::entreEmpresas()
            ->where('estado', LoteProducto::ESTADO_VENCIDO)
            ->where('saldo_actual', '>', 0)
            ->whereNotNull('fecha_vencimiento')
            ->whereDate('fecha_vencimiento', '<', today())
            ->orderBy('id')
            ->cursor();

        $procesados = 0;
        $pendientes = 0;
        $errores = 0;

        foreach ($lotes as $lote) {
            if ((int) $lote->empresa_id < 1) {
                $pendientes++;

                continue;
            }

            try {
                $merma = $productosVencidos->darDeBajaLoteVencido($lote, $actorId);
                if ($merma !== null) {
                    $procesados++;
                } else {
                    $pendientes++;
                }
            } catch (Throwable $e) {
                $errores++;
                $this->warn("Lote {$lote->codigo_lote}: baja automática revertida. {$e->getMessage()}");
            }
        }

        $this->info("Mermas automáticas de producto vencido: {$procesados}.");
        if ($pendientes > 0) {
            $this->warn("Lotes vencidos pendientes de conciliación/reserva/configuración: {$pendientes}. Revisa inventario.alertas.");
        }
        if ($errores > 0) {
            $this->warn("Bajas automáticas fallidas y revertidas: {$errores}.");
        }
    }

    private function operadorMermaId(): ?int
    {
        $id = config('inventario.merma_producto_vencido_user_id');
        if ($id === null || $id === '' || (int) $id < 1) {
            return null;
        }

        return (int) $id;
    }
}
