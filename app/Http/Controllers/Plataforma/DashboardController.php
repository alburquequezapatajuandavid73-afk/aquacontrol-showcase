<?php

namespace App\Http\Controllers\Plataforma;

use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Pedido;
use App\Models\Sede;
use App\Models\User;
use App\Models\Venta;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Vista general de toda la plataforma: cómo están las empresas y cuáles necesitan soporte.
 */
class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $ahora = CarbonImmutable::now('America/Lima');
        $inicioMes = $ahora->startOfMonth();
        $empresas = Empresa::query()->orderBy('razon_social')->get();

        $ventasMes = $this->porEmpresa(Venta::entreEmpresas()->vigentes()->where('fechaVenta', '>=', $inicioMes), 'SUM(total)');
        $pedidosHoy = $this->porEmpresa(Pedido::entreEmpresas()->where('created_at', '>=', $ahora->startOfDay()->utc()), 'COUNT(*)');
        $usuarios = $this->porEmpresa(User::entreEmpresas()->whereNotNull('empresa_id')->where('estado', true), 'COUNT(*)');
        $ultimaVenta = Venta::entreEmpresas()->vigentes()->selectRaw('empresa_id, MAX(fechaVenta) as total')
            ->groupBy('empresa_id')->pluck('total', 'empresa_id');

        $activas = $empresas->where('activo', true);
        $ranking = $activas
            ->map(fn (Empresa $empresa) => [
                'empresa' => $empresa,
                'ventas_mes' => (float) ($ventasMes[$empresa->id] ?? 0),
                'pedidos_hoy' => (int) ($pedidosHoy[$empresa->id] ?? 0),
                'usuarios' => (int) ($usuarios[$empresa->id] ?? 0),
                'ultima_venta' => isset($ultimaVenta[$empresa->id]) ? CarbonImmutable::parse($ultimaVenta[$empresa->id]) : null,
            ])
            ->sortByDesc('ventas_mes')
            ->values();

        return view('plataforma.dashboard', [
            'kpis' => [
                'empresas_activas' => $activas->count(),
                'empresas_total' => $empresas->count(),
                'sucursales' => Sede::entreEmpresas()->where('activo', true)->count(),
                'usuarios' => $usuarios->sum(),
                'clientes' => Cliente::entreEmpresas()->count(),
                'ventas_mes' => (float) $ventasMes->sum(),
                'pedidos_hoy' => (int) $pedidosHoy->sum(),
            ],
            'ranking' => $ranking,
            'atencion' => $this->atencion($ranking, $empresas, $ahora),
            'ventasMensuales' => $this->ventasMensuales($ahora),
            'actividad' => Actividad::entreEmpresas()
                ->whereIn('tipo', ['plataforma', 'soporte'])
                ->with('empresa:id,razon_social,nombre_comercial')
                ->latest()
                ->limit(8)
                ->get(),
        ]);
    }

    /** Empresas que conviene revisar: sin personal activo, sin ventas recientes o desactivadas. */
    private function atencion(Collection $ranking, Collection $empresas, CarbonImmutable $ahora): Collection
    {
        $alertas = collect();
        foreach ($ranking as $fila) {
            $nombre = $fila['empresa']->nombre_comercial ?: $fila['empresa']->razon_social;
            if ($fila['usuarios'] === 0) {
                $alertas->push(['empresa' => $fila['empresa'], 'tono' => 'rose', 'mensaje' => "{$nombre} no tiene usuarios activos."]);
            }
            if ($fila['ultima_venta'] === null || $fila['ultima_venta']->lt($ahora->subDays(30))) {
                $alertas->push(['empresa' => $fila['empresa'], 'tono' => 'amber', 'mensaje' => "{$nombre} no registra ventas en los últimos 30 días."]);
            }
        }
        foreach ($empresas->where('activo', false) as $empresa) {
            $alertas->push(['empresa' => $empresa, 'tono' => 'slate', 'mensaje' => ($empresa->nombre_comercial ?: $empresa->razon_social).' está desactivada.']);
        }

        return $alertas;
    }

    /** Ventas vigentes de toda la plataforma en los últimos 6 meses. */
    private function ventasMensuales(CarbonImmutable $ahora): Collection
    {
        $periodoSql = match (DB::connection()->getDriverName()) {
            'sqlite' => "strftime('%Y-%m', fechaVenta)",
            'pgsql' => "to_char(\"fechaVenta\", 'YYYY-MM')",
            default => "DATE_FORMAT(fechaVenta, '%Y-%m')",
        };
        $inicio = $ahora->startOfMonth()->subMonths(5);
        $totales = Venta::entreEmpresas()->vigentes()
            ->where('fechaVenta', '>=', $inicio)
            ->selectRaw("{$periodoSql} as periodo, SUM(total) as total")
            ->groupByRaw($periodoSql)
            ->pluck('total', 'periodo');

        return collect(range(0, 5))->map(function (int $desplazamiento) use ($inicio, $totales): array {
            $mes = $inicio->addMonths($desplazamiento);

            return [
                'etiqueta' => ucfirst($mes->locale('es')->shortMonthName),
                'total' => (float) ($totales[$mes->format('Y-m')] ?? 0),
            ];
        });
    }

    private function porEmpresa($consulta, string $agregado): Collection
    {
        return $consulta->selectRaw("empresa_id, {$agregado} as total")->groupBy('empresa_id')->pluck('total', 'empresa_id');
    }
}
