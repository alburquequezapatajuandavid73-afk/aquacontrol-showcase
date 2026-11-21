<?php

namespace App\Services;

use App\Models\Actividad;
use App\Models\Cliente;
use App\Models\DeudaCliente;
use App\Models\Inventario;
use App\Models\Pedido;
use App\Models\Produccion;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;

final class DashboardService
{
    public function __construct(private readonly SedeOperativaService $sedes) {}

    /**
     * @return array<string, mixed>
     */
    public function obtenerIndicadores(): array
    {
        $hoy = CarbonImmutable::now('America/Lima')->startOfDay();
        $ayer = $hoy->subDay();

        // El Administrador de sucursal solo ve los indicadores comerciales de su
        // sede. Los catálogos e inventario son corporativos y no tienen dimensión
        // territorial propia. El alcance -1 (sin sede activa) no devuelve datos.
        $actor = Auth::user();
        $sedeId = $actor instanceof User ? $this->sedes->sedeFiltro($actor) : null;

        $ventasPorCanal = Venta::query()
            ->when($sedeId !== null, fn ($query) => $query->whereHas(
                'cierreCaja',
                fn ($cierre) => $cierre->where('sede_id', $sedeId),
            ))
            ->whereDate('fechaVenta', $hoy)
            ->where('estadoVenta', '!=', Venta::ESTADO_ANULADO)
            ->selectRaw('tipo_entrega, SUM(total) as total')
            ->groupBy('tipo_entrega')
            ->pluck('total', 'tipo_entrega');

        $ventasHoy = (float) $ventasPorCanal->sum();
        $ventasAyer = (float) Venta::query()
            ->when($sedeId !== null, fn ($query) => $query->whereHas(
                'cierreCaja',
                fn ($cierre) => $cierre->where('sede_id', $sedeId),
            ))
            ->whereDate('fechaVenta', $ayer)
            ->where('estadoVenta', '!=', Venta::ESTADO_ANULADO)
            ->sum('total');

        $clientesTotales = Cliente::query()
            ->when($sedeId !== null, fn ($query) => $query->where('sede_id', $sedeId))
            ->count();
        $clientesAyer = Cliente::query()
            ->when($sedeId !== null, fn ($query) => $query->where('sede_id', $sedeId))
            ->where('created_at', '<', $hoy)
            ->count();
        $produccionHoy = $this->produccionDelDia($hoy);
        $produccionAyer = $this->produccionDelDia($ayer);

        $carteraBase = DeudaCliente::query()
            ->conSaldo()
            ->when($sedeId !== null, fn ($query) => $query->whereHas(
                'venta.cierreCaja',
                fn ($cierre) => $cierre->where('sede_id', $sedeId),
            ));
        $carteraVencida = (float) (clone $carteraBase)->vencidas($hoy)->sum('saldo');
        $carteraTotal = (float) (clone $carteraBase)->sum('saldo');

        return [
            'ventasHoy' => $ventasHoy,
            'ventasPorCanal' => [
                'planta' => (float) ($ventasPorCanal['planta'] ?? 0),
                'delivery' => (float) ($ventasPorCanal['delivery'] ?? 0),
            ],
            'porcentajeVentas' => $this->variacion($ventasHoy, $ventasAyer),
            'clientesTotales' => $clientesTotales,
            'porcentajeClientes' => $this->variacion($clientesTotales, $clientesAyer),
            'stockTotal' => (int) Producto::query()->sum('stock'),
            'productosStockBajo' => Producto::query()->where('estado', true)->whereColumn('stock', '<=', 'stock_minimo')->orderBy('stock')->get(['id', 'nombreProducto', 'stock', 'stock_minimo']),
            'insumosStockBajo' => Inventario::query()
                ->where('activo', true)
                ->where('controla_stock', true)
                ->where('naturaleza', '!=', 'CONTROL_ENVASE')
                ->whereColumn('stock_actual', '<=', 'stock_minimo_alerta')
                ->orderBy('stock_actual')
                ->get(['id', 'nombre_insumo', 'stock_actual', 'stock_minimo_alerta', 'unidad_medida']),
            'produccionHoy' => $produccionHoy,
            'porcentajeProduccion' => $this->variacion($produccionHoy, $produccionAyer),
            'pedidosHoy' => Pedido::query()
                ->when($sedeId !== null, fn ($query) => $query->where('sede_id', $sedeId))
                ->whereDate('created_at', $hoy)
                ->count(),
            'cartera' => [
                'total' => $carteraTotal,
                'vigente' => max(0, $carteraTotal - $carteraVencida),
                'vencida' => $carteraVencida,
            ],
            'actividadesHoy' => Actividad::query()
                ->with('user:id,usuario')
                ->when($sedeId !== null, fn ($query) => $query->where('sede_id', $sedeId))
                ->whereBetween('created_at', [$hoy, $hoy->endOfDay()])
                ->latest()
                ->limit(20)
                ->get(),
        ];
    }

    private function produccionDelDia(CarbonImmutable $fecha): float
    {
        return (float) Produccion::query()
            ->whereDate('created_at', $fecha)
            ->where('estado', 'completado')
            ->sum('cantidad_producida');
    }

    private function variacion(float|int $actual, float|int $anterior): float
    {
        return $anterior > 0 ? (($actual - $anterior) / $anterior) * 100 : 0;
    }
}
