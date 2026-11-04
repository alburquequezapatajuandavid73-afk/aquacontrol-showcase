<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Empresa;
use App\Models\HistorialInventario;
use App\Models\User;
use App\Support\EmpresaActual;
use Barryvdh\DomPDF\Facade\Pdf as Dompdf;
use Barryvdh\DomPDF\PDF;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

final class KardexReportService
{
    public function movimiento(HistorialInventario $movimiento, User $generadoPor): PDF
    {
        $movimiento->loadMissing('usuario');

        return Dompdf::loadView('kardex.pdf-movimiento', [
            'empresa' => $this->empresa(),
            'movimiento' => $movimiento,
            'generadoPor' => $generadoPor,
        ])->setPaper('a4');
    }

    public function diario(Carbon $fecha, User $generadoPor): PDF
    {
        $movimientos = HistorialInventario::query()
            ->with('usuario:id,usuario')
            ->whereDate('created_at', $fecha->toDateString())
            ->orderBy('secuencia')
            ->get();

        return Dompdf::loadView('kardex.pdf-diario', [
            'empresa' => $this->empresa(),
            'fecha' => $fecha,
            'movimientos' => $movimientos,
            'resumen' => $this->resumen($movimientos),
            'stockFinal' => $this->stockFinal($fecha),
            'generadoPor' => $generadoPor,
        ])->setPaper('a4', 'landscape');
    }

    private function empresa(): Empresa
    {
        return app(EmpresaActual::class)->modelo() ?? new Empresa([
            'razon_social' => 'Planta de Tratamiento de Agua Potable',
            'nombre_comercial' => 'AquaControl PTAP',
            'ruc' => '00000000000',
            'direccion' => 'Dirección de planta no configurada',
        ]);
    }

    private function resumen(Collection $movimientos): array
    {
        return collect(KardexService::CATEGORIAS)->mapWithKeys(fn (string $categoria) => [
            $categoria => [
                'operaciones' => $movimientos->where('categoria_movimiento', $categoria)->count(),
                'cantidad' => (float) $movimientos->where('categoria_movimiento', $categoria)->sum('cantidad'),
            ],
        ])->all();
    }

    private function stockFinal(Carbon $fecha): Collection
    {
        return HistorialInventario::query()
            ->where('created_at', '<=', $fecha->copy()->endOfDay())
            ->orderBy('tipo_entidad')->orderBy('entidad_id')->orderBy('created_at')->orderBy('id')
            ->get()
            ->groupBy(fn (HistorialInventario $item) => "{$item->tipo_entidad}:{$item->entidad_id}")
            ->map(fn (Collection $items) => $items->last())
            ->sortBy('nombre_elemento')
            ->values();
    }
}
