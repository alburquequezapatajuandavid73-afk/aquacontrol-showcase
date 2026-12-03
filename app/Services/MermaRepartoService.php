<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\IncidenciaReparto;
use App\Models\Merma;
use App\Models\PedidoDetalle;

final class MermaRepartoService
{
    public function __construct(private readonly InventarioService $inventario) {}

    public function registrar(IncidenciaReparto $incidencia, PedidoDetalle $detalle, int $cantidad, int $actorId): Merma
    {
        $producto = $detalle->producto;
        $costoUnitario = (float) ($detalle->costo_unitario_snapshot ?? 0);
        if ($costoUnitario <= 0) {
            // Descentralizar: sin snapshot, el costo promedio actual es el que se valora.
            $costoUnitario = (float) ($producto->costo_promedio ?? 0);
        }
        if ($costoUnitario <= 0) {
            // Productos heredados sin costo: se usa la receta como último recurso.
            $costoUnitario = (float) $producto->insumos->sum(
                fn ($insumo): float => (float) $insumo->pivot->cantidad_consumida * (float) $insumo->precio_unitario,
            );
        }
        $motivo = match ($incidencia->tipo) {
            IncidenciaReparto::BIDON_ROTO => 'Bidón roto durante el reparto',
            IncidenciaReparto::FUGA => 'Fuga durante el reparto',
            default => 'Otra incidencia registrada durante el reparto',
        };

        $merma = Merma::create([
            'user_id' => $actorId,
            'inventario_id' => null,
            'producto_id' => $producto->id,
            'pedido_id' => $detalle->pedido_id,
            'incidencia_reparto_id' => $incidencia->id,
            'cantidad' => $cantidad,
            'categoria' => 'calidad',
            'motivo' => $motivo,
            'etapa_proceso' => 'Reparto en campo',
            'observaciones' => $incidencia->observacion,
            'lote_codigo' => 'RUTA-'.$incidencia->delivery_id,
            'lote_producto_id' => $detalle->lote_producto_id,
            'costo_unitario' => $costoUnitario,
            'costo_total' => round($cantidad * $costoUnitario, 2),
        ]);

        $this->inventario->registrarMermaDespachada(
            $producto,
            $cantidad,
            "{$motivo} - Pedido #{$detalle->pedido->codigo_comprobante}",
            $actorId,
            'MERMA_REPARTO',
            $merma->id,
            $costoUnitario,
        );

        return $merma;
    }
}
