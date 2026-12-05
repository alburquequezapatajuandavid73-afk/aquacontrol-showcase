<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\LoteInventario;
use App\Models\LoteProducto;
use App\Models\Merma;
use App\Models\Producto;
use App\Models\ReservaStockPedido;
use Illuminate\Support\Collection;

/**
 * Estructura para notificación dinámica de alertas de inventario (Bloque C):
 * lotes vencidos con saldo, lotes por vencer, productos sin costo y reservas.
 *
 * Los lotes se agrupan por insumo para que el administrador vea una sola línea
 * accionable por insumo (saldo total, fecha más próxima y enlace a la baja) en
 * lugar de una línea por lote. El resultado conserva las claves históricas
 * (`tipo`, `mensaje`, `url`) y agrega datos de apoyo sin romper consumidores.
 */
final class InventarioAlertasService
{
    private const LIMITE_GRUPOS = 5;

    /** @return array{items: array<int, array<string, mixed>>, total: int} */
    public function notificables(): array
    {
        $items = [
            ...$this->alertasVencidos(),
            ...$this->alertasPorVencer(),
            ...$this->alertasProductosVencidos(),
            ...$this->alertasProductosPorVencer(),
            ...$this->alertasMermasProductoVencido(),
            ...$this->alertasSinCosto(),
            ...$this->alertasReservas(),
        ];

        return ['items' => $items, 'total' => count($items)];
    }

    /** @return array<int, array<string, mixed>> */
    private function alertasVencidos(): array
    {
        $lotes = LoteInventario::query()
            ->whereHas('inventario', fn ($query) => $query->where('naturaleza', '!=', 'CONTROL_ENVASE'))
            ->where('saldo_actual', '>', 0)
            ->whereDate('fecha_vencimiento', '<', today())
            ->with('inventario')
            ->orderBy('fecha_vencimiento')
            ->orderBy('id')
            ->get();

        return $this->agruparLotes($lotes, 'lote_vencido', true);
    }

    /** @return array<int, array<string, mixed>> */
    private function alertasPorVencer(): array
    {
        $diasAlerta = max(0, (int) config('inventario.dias_alerta_vencimiento', 7));

        $lotes = LoteInventario::query()
            ->whereHas('inventario', fn ($query) => $query->where('naturaleza', '!=', 'CONTROL_ENVASE'))
            ->where('saldo_actual', '>', 0)
            ->where('estado', 'DISPONIBLE')
            ->whereNotNull('fecha_vencimiento')
            ->whereDate('fecha_vencimiento', '>=', today())
            ->whereDate('fecha_vencimiento', '<=', today()->addDays($diasAlerta))
            ->with('inventario')
            ->orderBy('fecha_vencimiento')
            ->orderBy('id')
            ->get();

        return $this->agruparLotes($lotes, 'lote_por_vencer', false);
    }

    /**
     * Agrupa los lotes por insumo y devuelve como máximo LIMITE_GRUPOS alertas.
     * Cuando hay más insumos de los mostrados, la última línea termina en
     * "y N más" para que el banner no oculte información.
     *
     * @param  Collection<int, LoteInventario>  $lotes
     * @return array<int, array<string, mixed>>
     */
    private function agruparLotes(Collection $lotes, string $tipo, bool $vencido): array
    {
        $grupos = $lotes
            ->groupBy('inventario_id')
            ->map(function (Collection $delInsumo) use ($tipo, $vencido): array {
                /** @var LoteInventario $primero */
                $primero = $delInsumo->first();
                $inventario = $primero->inventario;
                $nombre = $inventario?->nombre_insumo ?? 'Insumo';
                $unidad = $inventario?->unidad_medida ?? '';
                $saldo = (float) $delInsumo->sum('saldo_actual');
                $cantidadLotes = $delInsumo->count();
                $fecha = $delInsumo->pluck('fecha_vencimiento')->filter()->sort()->first();
                $saldoTexto = $this->formatearCantidad($saldo);

                if ($vencido) {
                    $mensaje = "Lote vencido: {$nombre} · {$saldoTexto} {$unidad} vencidos el "
                        .($fecha?->format('d/m/Y') ?? '-')
                        .' · pendiente de baja';
                } else {
                    $dias = $fecha ? abs((int) today()->diffInDays($fecha)) : 0;
                    $mensaje = "Lote por vencer: {$nombre} · {$saldoTexto} {$unidad} vence en {$dias} día(s)"
                        .($fecha ? ' ('.$fecha->format('d/m/Y').')' : '');
                }

                $parametros = ['inventario' => $primero->inventario_id];
                if ($vencido) {
                    $parametros['estado'] = 'VENCIDO';
                }
                $url = route('inventarios.lotes', $parametros);

                return [
                    'tipo' => $tipo,
                    'mensaje' => $mensaje,
                    'url' => $url,
                    'accion_url' => $url,
                    'inventario_id' => $primero->inventario_id,
                    'insumo' => $nombre,
                    'saldo' => round($saldo, 3),
                    'unidad' => $unidad,
                    'lotes_count' => $cantidadLotes,
                    'fecha_vencimiento' => $fecha?->toDateString(),
                    'pendiente_baja' => $vencido,
                ];
            })
            ->values();

        return $this->limitarGrupos($grupos);
    }

    /**
     * Recorta la lista de grupos al límite visible y anota cuántos quedaron
     * fuera en la última línea.
     *
     * @param  Collection<int, array<string, mixed>>  $grupos
     * @return array<int, array<string, mixed>>
     */
    private function limitarGrupos(Collection $grupos): array
    {
        if ($grupos->count() > self::LIMITE_GRUPOS) {
            $ocultos = $grupos->count() - self::LIMITE_GRUPOS;
            $visibles = $grupos->take(self::LIMITE_GRUPOS)->all();
            $ultimo = count($visibles) - 1;
            $visibles[$ultimo]['mensaje'] .= " · y {$ocultos} más";

            return $visibles;
        }

        return $grupos->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function alertasProductosVencidos(): array
    {
        $lotes = LoteProducto::query()
            ->where('saldo_actual', '>', 0)
            ->whereNotNull('fecha_vencimiento')
            ->whereDate('fecha_vencimiento', '<', today())
            ->where('estado', '!=', LoteProducto::ESTADO_ANULADO)
            ->with('producto:id,nombreProducto,unidad_medida')
            ->orderBy('fecha_vencimiento')
            ->orderBy('id')
            ->get();

        return $this->agruparLotesProducto($lotes, 'producto_lote_vencido', true);
    }

    /** @return array<int, array<string, mixed>> */
    private function alertasProductosPorVencer(): array
    {
        $diasAlerta = max(0, (int) config('inventario.dias_alerta_vencimiento', 7));

        $lotes = LoteProducto::query()
            ->where('saldo_actual', '>', 0)
            ->where('estado', LoteProducto::ESTADO_DISPONIBLE)
            ->whereNotNull('fecha_vencimiento')
            ->whereDate('fecha_vencimiento', '>=', today())
            ->whereDate('fecha_vencimiento', '<=', today()->addDays($diasAlerta))
            ->with('producto:id,nombreProducto,unidad_medida')
            ->orderBy('fecha_vencimiento')
            ->orderBy('id')
            ->get();

        return $this->agruparLotesProducto($lotes, 'producto_lote_por_vencer', false);
    }

    /**
     * Agrupa lotes de producto terminado por producto. El enlace abre el reporte
     * de lotes filtrado por ese producto y su estado de vencimiento.
     *
     * @param  Collection<int, LoteProducto>  $lotes
     * @return array<int, array<string, mixed>>
     */
    private function agruparLotesProducto(Collection $lotes, string $tipo, bool $vencido): array
    {
        $grupos = $lotes
            ->groupBy('producto_id')
            ->map(function (Collection $delProducto) use ($tipo, $vencido): array {
                /** @var LoteProducto $primero */
                $primero = $delProducto->first();
                $producto = $primero->producto;
                $nombre = $producto?->nombreProducto ?? 'Producto';
                $unidad = $producto?->unidad_medida ?? '';
                $saldo = (float) $delProducto->sum('saldo_actual');
                $cantidadLotes = $delProducto->count();
                $fecha = $delProducto->pluck('fecha_vencimiento')->filter()->sort()->first();
                $saldoTexto = $this->formatearCantidad($saldo);

                if ($vencido) {
                    $mensaje = "Producto vencido: {$nombre} · {$saldoTexto} {$unidad} vencidos el "
                        .($fecha?->format('d/m/Y') ?? '-');
                } else {
                    $dias = $fecha ? abs((int) today()->diffInDays($fecha)) : 0;
                    $mensaje = "Producto por vencer: {$nombre} · {$saldoTexto} {$unidad} vence en {$dias} día(s)"
                        .($fecha ? ' ('.$fecha->format('d/m/Y').')' : '');
                }

                $url = route('produccion.lotesProducto.index', [
                    'producto_id' => $primero->producto_id,
                    'vencimiento' => $vencido ? 'vencidos' : 'por_vencer',
                ]);

                // `url` conserva el destino histórico. La acción principal lleva
                // directamente al formulario transaccional de baja cuando hay saldo vencido.
                $accionUrl = $vencido
                    ? route('produccion.lotesProducto.baja', $primero->id)
                    : $url;

                return [
                    'tipo' => $tipo,
                    'mensaje' => $mensaje,
                    'url' => $url,
                    'accion_url' => $accionUrl,
                    'producto_id' => $primero->producto_id,
                    'producto' => $nombre,
                    'saldo' => round($saldo, 3),
                    'unidad' => $unidad,
                    'lotes_count' => $cantidadLotes,
                    'fecha_vencimiento' => $fecha?->toDateString(),
                    'pendiente_baja' => $vencido,
                ];
            })
            ->values();

        return $this->limitarGrupos($grupos);
    }

    /** @return array<int, array<string, mixed>> */
    private function alertasMermasProductoVencido(): array
    {
        $url = route('produccion.lotesProducto.index');

        return Merma::query()
            ->where('referencia_tipo', 'MERMA_PRODUCTO_VENCIDO')
            ->where('motivo', 'Producto vencido')
            ->with('producto:id,nombreProducto,unidad_medida')
            ->orderByDesc('id')
            ->limit(self::LIMITE_GRUPOS)
            ->get()
            ->map(fn (Merma $merma): array => [
                'tipo' => 'merma_producto_vencido',
                'mensaje' => 'Baja automática por vencimiento: '
                    .($merma->producto?->nombreProducto ?? 'Producto').' · '
                    .$this->formatearCantidad((float) $merma->cantidad).' '
                    .($merma->producto?->unidad_medida ?? '')
                    .' · lote '.($merma->lote_codigo ?? '-'),
                'url' => $url,
                'accion_url' => $url,
                'producto_id' => $merma->producto_id,
                'producto' => $merma->producto?->nombreProducto,
                'lote_codigo' => $merma->lote_codigo,
                'lote_producto_id' => $merma->lote_producto_id,
                'saldo' => round((float) $merma->cantidad, 3),
                'unidad' => $merma->producto?->unidad_medida ?? '',
                'costo_total' => (float) $merma->costo_total,
            ])
            ->values()
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function alertasSinCosto(): array
    {
        $items = [];
        foreach (Producto::query()->where('estado', true)->where('costo_promedio', '<=', 0)->orderBy('nombreProducto')->limit(self::LIMITE_GRUPOS)->get() as $producto) {
            $items[] = [
                'tipo' => 'sin_costo',
                'mensaje' => "Producto sin costo: {$producto->nombreProducto}",
                'url' => route('produccion.recetas.edit', $producto),
            ];
        }

        return $items;
    }

    /** @return array<int, array<string, mixed>> */
    private function alertasReservas(): array
    {
        $items = [];
        foreach (ReservaStockPedido::query()->where('estado', ReservaStockPedido::RESERVADA)->with('pedido')->limit(self::LIMITE_GRUPOS)->get() as $reserva) {
            $items[] = [
                'tipo' => 'reserva_activa',
                'mensaje' => "Reserva activa: Pedido {$reserva->pedido?->codigo_comprobante}",
                'url' => route('pedidos.index'),
                'accion_url' => route('pedidos.index'),
            ];
        }

        return $items;
    }

    private function formatearCantidad(float $cantidad): string
    {
        $texto = number_format($cantidad, 3, '.', ',');

        return rtrim(rtrim($texto, '0'), '.') ?: '0';
    }
}
