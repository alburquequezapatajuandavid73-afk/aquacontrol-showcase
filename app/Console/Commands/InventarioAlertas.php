<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\LoteInventario;
use App\Models\Producto;
use App\Models\ReservaStockPedido;
use Illuminate\Console\Command;

/**
 * Alertas operativas de inventario (Bloque C, P2): productos sin costo,
 * lotes vencidos con saldo y reservas stock activas atascadas.
 */
final class InventarioAlertas extends Command
{
    protected $signature = 'inventario:alertas';

    protected $description = 'Reporta alertas operativas: productos sin costo, lotes vencidos y reservas atascadas';

    public function handle(): int
    {
        $productosSinCosto = Producto::query()->where('costo_promedio', '<=', 0)->where('estado', true)->orderBy('nombreProducto')->get();
        $lotesVencidos = LoteInventario::query()->whereHas('inventario', fn ($query) => $query->where('naturaleza', '!=', 'CONTROL_ENVASE'))->where('saldo_actual', '>', 0)->whereDate('fecha_vencimiento', '<', today())->with('inventario')->get();
        $diasAlerta = (int) config('inventario.dias_alerta_vencimiento', 7);
        $lotesPorVencer = LoteInventario::query()
            ->whereHas('inventario', fn ($query) => $query->where('naturaleza', '!=', 'CONTROL_ENVASE'))
            ->where('saldo_actual', '>', 0)
            ->where('estado', 'DISPONIBLE')
            ->whereNotNull('fecha_vencimiento')
            ->whereDate('fecha_vencimiento', '>=', today())
            ->whereDate('fecha_vencimiento', '<=', today()->addDays($diasAlerta))
            ->with('inventario')
            ->orderBy('fecha_vencimiento')
            ->get();
        $reservasAtascadas = ReservaStockPedido::query()->where('estado', ReservaStockPedido::RESERVADA)->with('pedido')->orderBy('id')->get();

        $this->line(sprintf(
            'Productos sin costo = %d | Lotes vencidos con saldo = %d | Lotes por vencer (%d días) = %d | Reservas RESERVADAS = %d',
            $productosSinCosto->count(),
            $lotesVencidos->count(),
            $diasAlerta,
            $lotesPorVencer->count(),
            $reservasAtascadas->count(),
        ));

        foreach ($productosSinCosto as $producto) {
            $this->warn("Producto sin costo: {$producto->nombreProducto} (id {$producto->id}, costo {$producto->costo_promedio})");
        }
        foreach ($lotesVencidos as $lote) {
            $this->warn("Lote vencido: {$lote->inventario?->nombre_insumo} (lote {$lote->codigo_lote}, saldo {$lote->saldo_actual})");
        }
        foreach ($lotesPorVencer as $lote) {
            $dias = abs((int) today()->diffInDays($lote->fecha_vencimiento));
            $this->warn("Lote por vencer: {$lote->inventario?->nombre_insumo} (lote {$lote->codigo_lote}, saldo {$lote->saldo_actual}, vence en {$dias} día(s))");
        }
        foreach ($reservasAtascadas as $reserva) {
            $pedido = $reserva->pedido;
            $this->warn(sprintf(
                'Reserva atascada #%d · pedido %s · producto %s · cantidad %s · estado %s',
                (int) $reserva->id,
                $pedido?->codigo_comprobante ?? 'inexistente',
                $pedido?->detalles?->first()?->producto?->nombreProducto ?? '-',
                (string) $reserva->cantidad,
                $reserva->estado,
            ));
        }

        return 0;
    }
}
