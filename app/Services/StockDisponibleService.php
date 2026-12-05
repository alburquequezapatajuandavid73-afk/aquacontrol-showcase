<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\StockInsuficienteException;
use App\Models\LoteProducto;
use App\Models\Producto;
use App\Models\ReservaStockPedido;
use Illuminate\Database\Eloquent\Collection;

/**
 * Fuente única para calcular las existencias que todavía pueden comprometerse.
 *
 * El stock físico incluye unidades reservadas y, hasta la baja transaccional,
 * puede incluir lotes vencidos. Una venta immediata o nueva reserva solo usa:
 * stock físico - reservas activas - saldo de lotes vencidos no procesados.
 */
final class StockDisponibleService
{
    public function reservadoActivo(int $productoId): int
    {
        return (int) ReservaStockPedido::query()
            ->where('producto_id', $productoId)
            ->where('estado', ReservaStockPedido::RESERVADA)
            ->sum('cantidad');
    }

    /** Saldo de lotes vencidos todavía no retirado por merma/conciliación. */
    public function vencidoNoProcesado(int $productoId): float
    {
        return (float) LoteProducto::query()
            ->where('producto_id', $productoId)
            ->where('saldo_actual', '>', 0)
            ->whereNotNull('fecha_vencimiento')
            ->whereDate('fecha_vencimiento', '<', today())
            ->where('estado', '!=', LoteProducto::ESTADO_ANULADO)
            ->sum('saldo_actual');
    }

    public function disponible(Producto $producto): float
    {
        $productoId = (int) $producto->getKey();

        return $this->calcular(
            (string) $producto->stock,
            (string) $this->reservadoActivo($productoId),
            (string) $this->vencidoNoProcesado($productoId),
        );
    }

    public function calcular(float|int|string $stockFisico, float|int|string $stockReservado, float|int|string $vencidoNoProcesado = 0): float
    {
        $stock = $this->decimal($stockFisico);
        $reservado = $this->decimal($stockReservado);
        $vencido = $this->decimal($vencidoNoProcesado);
        $disponible = bcsub(bcsub($stock, $reservado, 3), $vencido, 3);

        return max(0.0, (float) $disponible);
    }

    /**
     * Bloquea el producto para coordinar ventas inmediatas y nuevas reservas.
     * Los consumidores deben ejecutar este método dentro de una transacción.
     */
    public function bloquearYValidar(int $productoId, int $cantidad): Producto
    {
        $producto = Producto::query()
            ->where('estado', true)
            ->lockForUpdate()
            ->findOrFail($productoId);

        $reservado = $this->reservadoActivo($productoId);
        $vencido = $this->vencidoNoProcesado($productoId);
        $disponible = $this->calcular((string) $producto->stock, (string) $reservado, (string) $vencido);

        if ($cantidad > $disponible) {
            throw new StockInsuficienteException(
                (int) $producto->getKey(),
                (string) $producto->nombreProducto,
                $disponible,
                $reservado,
            );
        }

        $producto->setAttribute('stock_reservado', $reservado);
        $producto->setAttribute('stock_disponible', $disponible);
        $producto->setAttribute('stock_vencido_no_procesado', $vencido);

        return $producto;
    }

    /** @param Collection<int, Producto> $productos */
    public function anexarDisponibilidad(Collection $productos): Collection
    {
        if ($productos->isEmpty()) {
            return $productos;
        }

        $ids = $productos->modelKeys();

        $reservas = ReservaStockPedido::query()
            ->whereIn('producto_id', $ids)
            ->where('estado', ReservaStockPedido::RESERVADA)
            ->selectRaw('producto_id, SUM(cantidad) as cantidad_reservada')
            ->groupBy('producto_id')
            ->pluck('cantidad_reservada', 'producto_id');

        $vencidos = LoteProducto::query()
            ->whereIn('producto_id', $ids)
            ->where('saldo_actual', '>', 0)
            ->whereNotNull('fecha_vencimiento')
            ->whereDate('fecha_vencimiento', '<', today())
            ->where('estado', '!=', LoteProducto::ESTADO_ANULADO)
            ->selectRaw('producto_id, SUM(saldo_actual) as cantidad_vencida')
            ->groupBy('producto_id')
            ->pluck('cantidad_vencida', 'producto_id');

        return $productos->each(function (Producto $producto) use ($reservas, $vencidos): void {
            $id = $producto->getKey();
            $reservado = (int) ($reservas[$id] ?? 0);
            $vencido = (float) ($vencidos[$id] ?? 0);
            $producto->setAttribute('stock_reservado', $reservado);
            $producto->setAttribute('stock_vencido_no_procesado', $vencido);
            $producto->setAttribute(
                'stock_disponible',
                $this->calcular((string) $producto->stock, (string) $reservado, (string) $vencido),
            );
        });
    }

    private function decimal(float|int|string $valor): string
    {
        $valor = (string) $valor;
        if (! preg_match('/^-?\d+(?:\.\d+)?$/', $valor)) {
            return '0';
        }

        return bcadd($valor, '0', 3);
    }
}
