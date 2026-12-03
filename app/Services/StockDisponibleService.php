<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\StockInsuficienteException;
use App\Models\Producto;
use App\Models\ReservaStockPedido;
use Illuminate\Database\Eloquent\Collection;

/**
 * Fuente única para calcular las existencias que todavía pueden comprometerse.
 *
 * El stock físico incluye unidades reservadas para pedidos pendientes. Por eso
 * una venta inmediata solo puede utilizar: stock físico - reservas activas.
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

    public function disponible(Producto $producto): float
    {
        return $this->calcular((float) $producto->stock, $this->reservadoActivo((int) $producto->getKey()));
    }

    public function calcular(float $stockFisico, float $stockReservado): float
    {
        return max(0.0, $stockFisico - $stockReservado);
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
        $disponible = $this->calcular((float) $producto->stock, $reservado);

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

        return $producto;
    }

    /** @param Collection<int, Producto> $productos */
    public function anexarDisponibilidad(Collection $productos): Collection
    {
        if ($productos->isEmpty()) {
            return $productos;
        }

        $reservas = ReservaStockPedido::query()
            ->whereIn('producto_id', $productos->modelKeys())
            ->where('estado', ReservaStockPedido::RESERVADA)
            ->selectRaw('producto_id, SUM(cantidad) as cantidad_reservada')
            ->groupBy('producto_id')
            ->pluck('cantidad_reservada', 'producto_id');

        return $productos->each(function (Producto $producto) use ($reservas): void {
            $reservado = (int) ($reservas[$producto->getKey()] ?? 0);
            $producto->setAttribute('stock_reservado', $reservado);
            $producto->setAttribute('stock_disponible', $this->calcular((float) $producto->stock, $reservado));
        });
    }
}
