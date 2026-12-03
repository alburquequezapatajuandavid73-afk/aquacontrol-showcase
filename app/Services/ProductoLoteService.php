<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\HistorialInventario;
use App\Models\LoteProducto;
use App\Models\Producto;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Consumo y reintegro de lotes de producto terminado (Fase 3, P1-3).
 *
 * `productos.stock` sigue siendo la autoridad de disponibilidad: este servicio
 * solo descuenta stock a través del Kardex y, además, rebaja los lotes FEFO para
 * dejar trazabilidad. Si el stock no tiene lotes suficientes (por ejemplo, stock
 * histórico anterior a la implantación), el remanente se mueve sin lote y la
 * operación continúa: los lotes nunca bloquean una venta ni un despacho.
 */
final class ProductoLoteService
{
    public function __construct(private readonly KardexService $kardex) {}

    /**
     * Descuenta stock del producto consumiendo primero los lotes más próximos a
     * vencer. Devuelve el primer lote tocado (para enlazar la línea comercial) y
     * el costo promedio ponderado realmente consumido.
     *
     * @return array{
     *     lote_producto_id: int|null,
     *     costo_unitario: float,
     *     costo_total: float,
     *     lotes: array<int, array{lote_producto_id: int, cantidad: float, costo_unitario: float}>
     * }
     */
    public function consumir(
        Producto $producto,
        float $cantidad,
        string $concepto,
        int $userId,
        string $referenciaTipo,
        ?int $referenciaId = null,
        string $categoria = 'SALIDA',
    ): array {
        if ($cantidad <= 0) {
            return [
                'lote_producto_id' => null,
                'costo_unitario' => 0.0,
                'costo_total' => 0.0,
                'lotes' => [],
            ];
        }

        return DB::transaction(function () use ($producto, $cantidad, $concepto, $userId, $referenciaTipo, $referenciaId, $categoria): array {
            $producto = Producto::query()->lockForUpdate()->findOrFail($producto->id);

            // Un lote vencido no debe consumirse, pero tampoco debe impedir la venta:
            // su saldo queda fuera del FEFO y el stock global sigue mandando.
            LoteProducto::query()
                ->where('producto_id', $producto->id)
                ->where('estado', LoteProducto::ESTADO_DISPONIBLE)
                ->where('saldo_actual', '>', 0)
                ->whereNotNull('fecha_vencimiento')
                ->whereDate('fecha_vencimiento', '<', today())
                ->update(['estado' => LoteProducto::ESTADO_VENCIDO]);

            $lotes = LoteProducto::query()
                ->where('producto_id', $producto->id)
                ->where('estado', LoteProducto::ESTADO_DISPONIBLE)
                ->where('saldo_actual', '>', 0)
                ->where(fn ($query) => $query
                    ->whereNull('fecha_vencimiento')
                    ->orWhereDate('fecha_vencimiento', '>=', today()))
                ->orderByRaw('CASE WHEN fecha_vencimiento IS NULL THEN 1 ELSE 0 END')
                ->orderBy('fecha_vencimiento')
                ->orderBy('fecha_produccion')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $pendiente = $cantidad;
            $costoTotal = 0.0;
            $asignaciones = [];

            foreach ($lotes as $lote) {
                if ($pendiente <= 0.0001) {
                    break;
                }

                $tomada = min($pendiente, (float) $lote->saldo_actual);
                if ($tomada <= 0) {
                    continue;
                }

                $nuevoSaldo = max(0.0, (float) $lote->saldo_actual - $tomada);
                $lote->update([
                    'saldo_actual' => $nuevoSaldo,
                    'estado' => $nuevoSaldo <= 0.0001
                        ? LoteProducto::ESTADO_AGOTADO
                        : LoteProducto::ESTADO_DISPONIBLE,
                ]);

                $costoUnitario = (float) $lote->costo_unitario;
                $this->kardex->registrarEgreso(
                    $producto,
                    $tomada,
                    $concepto,
                    $lote->codigo_lote,
                    $costoUnitario,
                    $userId,
                    $categoria,
                    $referenciaTipo,
                    $referenciaId,
                    (int) $lote->id,
                );

                $asignaciones[] = [
                    'lote_producto_id' => (int) $lote->id,
                    'cantidad' => $tomada,
                    'costo_unitario' => $costoUnitario,
                ];
                $costoTotal += $tomada * $costoUnitario;
                $pendiente -= $tomada;
            }

            // Remanente sin lote: stock heredado o lotes incompletos. Se registra
            // igual para que el Kardex y `productos.stock` sigan cuadrando.
            if ($pendiente > 0.0001) {
                $costoUnitario = (float) $producto->costo_promedio;
                $this->kardex->registrarEgreso(
                    $producto,
                    $pendiente,
                    $concepto,
                    null,
                    $costoUnitario,
                    $userId,
                    $categoria,
                    $referenciaTipo,
                    $referenciaId,
                    null,
                );
                $costoTotal += $pendiente * $costoUnitario;
            }

            return [
                'lote_producto_id' => $asignaciones[0]['lote_producto_id'] ?? null,
                'costo_unitario' => round($costoTotal / $cantidad, 4),
                'costo_total' => round($costoTotal, 4),
                'lotes' => $asignaciones,
            ];
        }, 3);
    }

    /**
     * Reintegra unidades al lote de origen cuando se conoce; si no, crea un lote
     * de retorno valorizado. Mantiene la suma de saldos alineada con el stock.
     */
    public function reintegrar(
        Producto $producto,
        float $cantidad,
        ?int $loteProductoId,
        string $concepto,
        int $userId,
        string $referenciaTipo,
        ?int $referenciaId = null,
        ?float $costoUnitario = null,
    ): ?HistorialInventario {
        if ($cantidad <= 0) {
            return null;
        }

        return DB::transaction(function () use ($producto, $cantidad, $loteProductoId, $concepto, $userId, $referenciaTipo, $referenciaId, $costoUnitario): HistorialInventario {
            $producto = Producto::query()->lockForUpdate()->findOrFail($producto->id);
            $lote = $loteProductoId !== null
                ? LoteProducto::query()
                    ->whereKey($loteProductoId)
                    ->where('producto_id', $producto->id)
                    ->where('estado', '!=', LoteProducto::ESTADO_ANULADO)
                    ->lockForUpdate()
                    ->first()
                : null;

            if ($lote) {
                $nuevoSaldo = (float) $lote->saldo_actual + $cantidad;
                $vencido = $lote->fecha_vencimiento !== null
                    && $lote->fecha_vencimiento->lt(today());
                $lote->update([
                    'saldo_actual' => $nuevoSaldo,
                    'estado' => $vencido ? LoteProducto::ESTADO_VENCIDO : LoteProducto::ESTADO_DISPONIBLE,
                ]);
                $codigo = $lote->codigo_lote;
                $costo = $costoUnitario ?? (float) $lote->costo_unitario;
            } else {
                $costo = $costoUnitario ?? (float) $producto->costo_promedio;
                $lote = LoteProducto::create([
                    'producto_id' => $producto->id,
                    'codigo_lote' => 'RET-'.$referenciaTipo.'-'.($referenciaId ?? '0').'-'.Str::upper(Str::random(6)),
                    'origen' => LoteProducto::ORIGEN_AJUSTE,
                    'fecha_produccion' => today(),
                    'fecha_vencimiento' => null,
                    'cantidad_inicial' => $cantidad,
                    'saldo_actual' => $cantidad,
                    'costo_unitario' => $costo,
                    'estado' => LoteProducto::ESTADO_DISPONIBLE,
                ]);
                $codigo = $lote->codigo_lote;
            }

            return $this->kardex->registrarIngreso(
                $producto,
                $cantidad,
                $concepto,
                $codigo,
                $costo,
                $userId,
                'ENTREGA',
                $referenciaTipo,
                $referenciaId,
                (int) $lote->id,
            );
        }, 3);
    }
}
