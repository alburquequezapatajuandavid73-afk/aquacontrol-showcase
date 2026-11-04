<?php

namespace App\Services;

use App\Models\Actividad;
use App\Models\Cliente;
use App\Models\DeudaCliente;
use App\Models\Inventario;
use App\Models\Pedido;
use App\Models\Produccion;
use App\Models\Producto;
use App\Models\Venta;
use Carbon\CarbonImmutable;

final class DashboardService
{
    /**
     * @return array<string, mixed>
     */
    public function obtenerIndicadores(): array
    {
        $hoy = CarbonImmutable::now('America/Lima')->startOfDay();
        $ayer = $hoy->subDay();

        $ventasPorCanal = Venta::query()
            ->whereDate('fechaVenta', $hoy)
            ->where('estadoVenta', '!=', Venta::ESTADO_ANULADO)
            ->selectRaw('tipo_entrega, SUM(total) as total')
            ->groupBy('tipo_entrega')
            ->pluck('total', 'tipo_entrega');

        $ventasHoy = (float) $ventasPorCanal->sum();
        $ventasAyer = (float) Venta::query()
            ->whereDate('fechaVenta', $ayer)
            ->where('estadoVenta', '!=', Venta::ESTADO_ANULADO)
            ->sum('total');

        $clientesTotales = Cliente::query()->count();
        $clientesAyer = Cliente::query()->where('created_at', '<', $hoy)->count();
        $produccionHoy = $this->produccionDelDia($hoy);
        $produccionAyer = $this->produccionDelDia($ayer);

        $carteraBase = DeudaCliente::query()->conSaldo();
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
            'pedidosHoy' => Pedido::query()->whereDate('created_at', $hoy)->count(),
            'cartera' => [
                'total' => $carteraTotal,
                'vigente' => max(0, $carteraTotal - $carteraVencida),
                'vencida' => $carteraVencida,
            ],
            'actividadesHoy' => Actividad::query()->with('user:id,usuario')->whereBetween('created_at', [$hoy, $hoy->endOfDay()])->latest()->limit(20)->get(),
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
