<?php

namespace App\Http\Controllers;

use App\Models\Venta;
use App\Services\DashboardService;
use App\Services\SedeOperativaService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardService $dashboardService,
        private readonly SedeOperativaService $sedesOperativas,
    ) {}

    public function index()
    {
        return view('dashboard', $this->dashboardService->obtenerIndicadores());
    }

    /**
     * Endpoint AJAX para el gráfico interactivo de ventas mensuales
     */
    public function getVentasMensuales(Request $request)
    {
        $periodo = (int) $request->get('periodo', 6) === 12 ? 12 : 6;

        // Fijamos la fecha base siempre en el día 1 del mes actual para evitar desbordamientos de días
        $ahora = Carbon::now('America/Lima')->startOfMonth();

        // Fecha inicio según el periodo seleccionado
        $fechaInicio = (clone $ahora)->subMonths($periodo - 1)->startOfMonth();

        // Expresión de agrupación por mes compatible con MySQL (operación) y SQLite (pruebas).
        $periodoSql = match (DB::connection()->getDriverName()) {
            'sqlite' => "strftime('%Y-%m', fechaVenta)",
            'pgsql' => "to_char(\"fechaVenta\", 'YYYY-MM')",
            default => "DATE_FORMAT(fechaVenta, '%Y-%m')",
        };

        $ventas = Venta::query()
            ->when($request->user() !== null, function ($query) use ($request) {
                $sedeId = $this->sedesOperativas->sedeFiltro($request->user());

                return $sedeId === null
                    ? $query
                    : $query->whereHas('cierreCaja', fn ($cierre) => $cierre->where('sede_id', $sedeId));
            })
            ->selectRaw("{$periodoSql} as periodo, SUM(total) as total_mes")
            ->where('fechaVenta', '>=', $fechaInicio)
            ->where('estadoVenta', '!=', Venta::ESTADO_ANULADO)
            ->groupByRaw($periodoSql)
            ->get()
            ->keyBy('periodo');

        $labels = [];
        $data = [];
        $maxMonto = 0;

        for ($i = $periodo - 1; $i >= 0; $i--) {
            // Usamos la fecha base ajustada para evitar meses duplicados
            $fecha = (clone $ahora)->subMonths($i);
            $key = $fecha->format('Y-m');

            $labels[] = ucfirst($fecha->locale('es')->shortMonthName);

            $monto = isset($ventas[$key]) ? (float) $ventas[$key]->total_mes : 0;
            $data[] = $monto;

            if ($monto > $maxMonto) {
                $maxMonto = $monto;
            }
        }

        return response()->json([
            'labels' => $labels,
            'data' => $data,
            'max_monto' => $maxMonto > 0 ? $maxMonto : 1,
        ]);
    }
}
