<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\DetalleVenta;
use App\Models\HistorialInventario;
use App\Models\LoteProducto;
use App\Models\Merma;
use App\Models\PedidoDetalle;
use App\Models\Producto;
use App\Services\ProductoVencidoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Fase 4 (P1-3): reporte y trazabilidad de lotes de producto terminado.
 *
 * Consulta de lotes + baja transaccional explícita de producto vencido.
 * `productos.stock` sigue siendo la autoridad de disponibilidad. La escritura
 * se delega a ProductoVencidoService; el reporte no modifica nada por sí mismo.
 */
final class LoteProductoController extends Controller
{
    public function index(Request $request): View
    {
        $filtros = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'producto_id' => ['nullable', 'integer', 'exists:productos,id'],
            'estado' => ['nullable', 'in:DISPONIBLE,AGOTADO,VENCIDO,ANULADO'],
            'origen' => ['nullable', 'in:PRODUCCION,SALDO_INICIAL,AJUSTE'],
            'vencimiento' => ['nullable', 'in:vencidos,por_vencer,vigentes,sin_vencimiento'],
        ]);

        $diasAlerta = max(1, (int) config('inventario.dias_alerta_vencimiento', 7));

        $lotes = LoteProducto::query()
            ->with([
                'producto:id,nombreProducto,unidad_medida,stock',
                'produccion:id,lote_codigo,costo_total,cantidad_producida',
            ])
            ->withCount(['pedidoDetalles', 'detalleVentas', 'mermas'])
            ->when(filled($filtros['search'] ?? null), function ($query) use ($filtros): void {
                $termino = trim((string) $filtros['search']);
                $query->where(fn ($filtro) => $filtro
                    ->where('codigo_lote', 'like', "%{$termino}%")
                    ->orWhereHas('producto', fn ($producto) => $producto->where('nombreProducto', 'like', "%{$termino}%")));
            })
            ->when($filtros['producto_id'] ?? null, fn ($query, $productoId) => $query->where('producto_id', $productoId))
            ->when($filtros['origen'] ?? null, fn ($query, $origen) => $query->where('origen', $origen))
            ->when($filtros['estado'] ?? null, function ($query, string $estado): void {
                if ($estado === LoteProducto::ESTADO_VENCIDO) {
                    $query->where(fn ($filtro) => $filtro
                        ->where('estado', LoteProducto::ESTADO_VENCIDO)
                        ->orWhere(fn ($vencido) => $vencido
                            ->where('saldo_actual', '>', 0)
                            ->whereNotNull('fecha_vencimiento')
                            ->whereDate('fecha_vencimiento', '<', today())));

                    return;
                }

                $query->where('estado', $estado);
            })
            ->when($filtros['vencimiento'] ?? null, function ($query, string $vencimiento) use ($diasAlerta): void {
                match ($vencimiento) {
                    'vencidos' => $query
                        ->where('saldo_actual', '>', 0)
                        ->whereNotNull('fecha_vencimiento')
                        ->whereDate('fecha_vencimiento', '<', today()),
                    'por_vencer' => $query
                        ->where('saldo_actual', '>', 0)
                        ->whereBetween('fecha_vencimiento', [today(), today()->addDays($diasAlerta)]),
                    'vigentes' => $query
                        ->where('saldo_actual', '>', 0)
                        ->where(fn ($filtro) => $filtro
                            ->whereNull('fecha_vencimiento')
                            ->orWhereDate('fecha_vencimiento', '>=', today())),
                    'sin_vencimiento' => $query->whereNull('fecha_vencimiento'),
                };
            })
            ->orderByRaw('CASE WHEN fecha_vencimiento IS NULL THEN 1 ELSE 0 END')
            ->orderBy('fecha_vencimiento')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $lotesVigentes = LoteProducto::query()->where('estado', '!=', LoteProducto::ESTADO_ANULADO);
        $saldoLotes = (float) (clone $lotesVigentes)->where('saldo_actual', '>', 0)->sum('saldo_actual');
        $stockProductos = (float) Producto::query()->sum('stock');

        $lotesVencidos = (clone $lotesVigentes)
            ->where('saldo_actual', '>', 0)
            ->whereNotNull('fecha_vencimiento')
            ->whereDate('fecha_vencimiento', '<', today())
            ->count();

        $lotesPorVencer = (clone $lotesVigentes)
            ->where('saldo_actual', '>', 0)
            ->whereBetween('fecha_vencimiento', [today(), today()->addDays($diasAlerta)])
            ->count();

        // Conciliación: stock físico del producto vs. suma de saldos de sus lotes.
        // Las diferencias son esperables mientras exista stock histórico sin lote
        // (Fase 5 los regularizará con el lote virtual SALDO INICIAL).
        $conciliacion = Producto::query()
            ->select(['id', 'nombreProducto', 'unidad_medida', 'stock'])
            ->withSum([
                'lotesProducto as saldo_lotes' => fn ($query) => $query->where('estado', '!=', LoteProducto::ESTADO_ANULADO),
            ], 'saldo_actual')
            ->get()
            ->map(function (Producto $producto): Producto {
                $saldo = round((float) ($producto->getAttribute('saldo_lotes') ?? 0), 3);
                $producto->setAttribute('saldo_lotes', $saldo);
                $producto->setAttribute('diferencia', round((float) $producto->stock - $saldo, 3));

                return $producto;
            })
            ->filter(fn (Producto $producto): bool => abs((float) $producto->getAttribute('diferencia')) > 0.001)
            ->sortByDesc(fn (Producto $producto): float => abs((float) $producto->getAttribute('diferencia')))
            ->values();

        $productos = Producto::query()
            ->select(['id', 'nombreProducto'])
            ->orderBy('nombreProducto')
            ->get();

        $productosConVidaUtil = Producto::query()
            ->whereNotNull('vida_util_dias')
            ->where('vida_util_dias', '>', 0)
            ->count();

        return view('produccion.lotes-producto.index', [
            'lotes' => $lotes,
            'filtros' => $filtros,
            'productos' => $productos,
            'diasAlerta' => $diasAlerta,
            'saldoLotes' => $saldoLotes,
            'stockProductos' => $stockProductos,
            'lotesVencidos' => $lotesVencidos,
            'lotesPorVencer' => $lotesPorVencer,
            'conciliacion' => $conciliacion,
            'productosConVidaUtil' => $productosConVidaUtil,
            'totalLotes' => (clone $lotesVigentes)->count(),
        ]);
    }

    public function darDeBajaForm(int $lote): View
    {
        $lote = LoteProducto::query()->with('producto')->findOrFail($lote);

        return view('produccion.lotes-producto.baja', ['lote' => $lote]);
    }

    public function darDeBaja(int $lote, ProductoVencidoService $productosVencidos): RedirectResponse
    {
        $loteModel = LoteProducto::query()->findOrFail($lote);
        $actorId = (int) Auth::id();
        if ($actorId < 1) {
            return redirect()->route('produccion.lotesProducto.baja', $loteModel)
                ->with('error', 'Se requiere un usuario activo para registrar la baja.');
        }

        $merma = $productosVencidos->darDeBajaLoteVencido($loteModel, $actorId);
        if ($merma === null) {
            return redirect()->route('produccion.lotesProducto.baja', $loteModel)
                ->with('error', 'No se puede dar de baja: revisa vencimiento, saldo, vida útil, reservas, stock, empresa y si ya fue procesado.');
        }

        return redirect()->route('produccion.lotesProducto.show', $loteModel)
            ->with('success', "Baja registrada: {$merma->cantidad} unidad(es) en merma y stock/Kardex actualizados.");
    }

    public function show(int $lote): View
    {
        $lote = LoteProducto::query()->findOrFail($lote);

        $lote->load([
            'producto:id,nombreProducto,unidad_medida,stock,costo_promedio',
            'produccion:id,lote_codigo,producto_id,cantidad_programada,cantidad_producida,costo_merma,costo_total,estado,user_id,created_at',
            'produccion.usuario:id,usuario',
            'produccion.detalles.inventario:id,nombre_insumo,unidad_medida',
        ]);

        $pedidos = PedidoDetalle::query()
            ->where('lote_producto_id', $lote->id)
            ->with(['pedido:id,codigo_comprobante,estado_entrega,cliente_id,created_at', 'pedido.cliente:id,nombre'])
            ->latest('id')
            ->get();

        $ventas = DetalleVenta::query()
            ->where('lote_producto_id', $lote->id)
            ->with(['venta:id,cliente_id,total,estadoVenta,created_at', 'venta.cliente:id,nombre'])
            ->latest('id')
            ->get();

        $mermas = Merma::query()
            ->where('lote_producto_id', $lote->id)
            ->with(['user:id,usuario', 'pedido:id,codigo_comprobante'])
            ->latest('id')
            ->get();

        $movimientos = HistorialInventario::query()
            ->where('lote_producto_id', $lote->id)
            ->with('usuario:id,usuario')
            ->orderBy('id')
            ->get();

        return view('produccion.lotes-producto.show', [
            'lote' => $lote,
            'pedidos' => $pedidos,
            'ventas' => $ventas,
            'mermas' => $mermas,
            'movimientos' => $movimientos,
        ]);
    }
}
