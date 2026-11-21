<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\IncidenciaReparto;
use App\Models\Pedido;
use App\Support\EmpresaActual;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Fuente única del historial de incidencias: mezcla los reportes de reparto con
 * los pedidos descartados (fraude de pago, territorio no autorizado u otra
 * causa) para que la planta los audite en una sola línea de tiempo.
 */
final class HistorialIncidenciasService
{
    private const POR_PAGINA = 20;

    /** @param array{dia: string, origen: string, tipo: string} $filtros */
    public function paginar(array $filtros, ?int $sedeId = null): LengthAwarePaginator
    {
        $eventos = DB::query()->fromSub($this->consultaUnificada($sedeId), 'eventos');

        if ($filtros['dia'] === 'hoy') {
            $eventos->whereDate('fecha', today());
        } elseif ($filtros['dia'] === 'anteriores') {
            $eventos->whereDate('fecha', '<', today());
        }

        if ($filtros['origen'] === 'reparto') {
            $eventos->where('origen', 'reparto');
        } elseif ($filtros['origen'] === 'cancelados') {
            $eventos->where('origen', 'cancelacion');
        }

        if ($filtros['tipo'] !== 'todos') {
            $eventos->where('tipo', $filtros['tipo']);
        }

        return $eventos
            ->orderByDesc('fecha')
            ->orderByDesc('evento_id')
            ->paginate(self::POR_PAGINA)
            ->withQueryString();
    }

    /**
     * @return array{total_hoy: int, reparto_hoy: int, cancelados_hoy: int, pago_hoy: int, territorio_hoy: int}
     */
    public function resumenHoy(?int $sedeId = null): array
    {
        $incidencias = IncidenciaReparto::query()
            ->whereDate('created_at', today())
            ->when($sedeId !== null, fn ($query) => $query->whereHas(
                'entrega.pedido',
                fn ($pedido) => $pedido->where('sede_id', $sedeId),
            ))
            ->count();

        $cancelados = Pedido::query()
            ->where('estado_entrega', DeliveryService::CANCELADO)
            ->when($sedeId !== null, fn ($query) => $query->where('sede_id', $sedeId))
            ->whereDate('cancelado_at', today());

        $pago = (clone $cancelados)
            ->where('categoria_cancelacion', Pedido::CANCELACION_PAGO)
            ->count();
        $territorio = (clone $cancelados)
            ->where('categoria_cancelacion', Pedido::CANCELACION_TERRITORIO)
            ->count();
        $totalCancelados = (clone $cancelados)->count();

        return [
            'total_hoy' => $incidencias + $totalCancelados,
            'reparto_hoy' => $incidencias,
            'cancelados_hoy' => $totalCancelados,
            'pago_hoy' => $pago,
            'territorio_hoy' => $territorio,
        ];
    }

    private function consultaUnificada(?int $sedeId = null): \Illuminate\Database\Query\Builder
    {
        $empresaId = app(EmpresaActual::class)->idParaRegistro();

        $incidencias = DB::table('incidencias_reparto as i')
            ->join('deliveries as d', 'd.id', '=', 'i.delivery_id')
            ->join('pedidos as p', 'p.id', '=', 'd.pedido_id')
            ->leftJoin('clientes as c', 'c.id', '=', 'p.cliente_id')
            ->leftJoin('pedido_detalles as pd', 'pd.id', '=', 'i.pedido_detalle_id')
            ->leftJoin('productos as pr', 'pr.id', '=', 'pd.producto_id')
            ->leftJoin('users as u', 'u.id', '=', 'i.reportado_por_id')
            ->where('i.empresa_id', $empresaId)
            ->where('p.empresa_id', $empresaId)
            ->when($sedeId !== null, fn ($query) => $query->where('p.sede_id', $sedeId))
            ->selectRaw("'reparto' as origen")
            ->selectRaw('i.id as evento_id')
            ->selectRaw('p.id as pedido_id')
            ->selectRaw('p.codigo_comprobante as codigo_comprobante')
            ->selectRaw('c.nombre as cliente_nombre')
            ->selectRaw('i.tipo as tipo')
            ->selectRaw('pr.nombreProducto as producto')
            ->selectRaw('i.cantidad as cantidad')
            ->selectRaw('i.observacion as observacion')
            ->selectRaw('i.created_at as fecha')
            ->selectRaw('p.estado_entrega as estado_entrega')
            ->selectRaw('u.usuario as reportado_por')
            ->selectRaw('p.direccion_envio as direccion')
            ->selectRaw('p.categoria_cancelacion as categoria_cancelacion');

        $cancelados = DB::table('pedidos as p')
            ->leftJoin('clientes as c', 'c.id', '=', 'p.cliente_id')
            ->where('p.empresa_id', $empresaId)
            ->where('p.estado_entrega', DeliveryService::CANCELADO)
            ->when($sedeId !== null, fn ($query) => $query->where('p.sede_id', $sedeId))
            ->selectRaw("'cancelacion' as origen")
            ->selectRaw('p.id as evento_id')
            ->selectRaw('p.id as pedido_id')
            ->selectRaw('p.codigo_comprobante as codigo_comprobante')
            ->selectRaw('c.nombre as cliente_nombre')
            ->selectRaw("COALESCE(p.categoria_cancelacion, 'otro') as tipo")
            ->selectRaw('NULL as producto')
            ->selectRaw('0 as cantidad')
            ->selectRaw('p.motivo_cancelacion as observacion')
            ->selectRaw('COALESCE(p.cancelado_at, p.updated_at) as fecha')
            ->selectRaw("'cancelado' as estado_entrega")
            ->selectRaw('NULL as reportado_por')
            ->selectRaw('p.direccion_envio as direccion')
            ->selectRaw('p.categoria_cancelacion as categoria_cancelacion');

        return $incidencias->unionAll($cancelados);
    }

    public static function fechaLegible(mixed $fecha): string
    {
        if ($fecha === null || $fecha === '') {
            return 'Sin fecha';
        }

        return Carbon::parse($fecha)->locale('es')->translatedFormat('d M Y · H:i');
    }
}
