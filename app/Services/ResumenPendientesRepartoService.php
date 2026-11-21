<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ClienteDireccion;
use App\Models\Pedido;
use App\Models\User;

final class ResumenPendientesRepartoService
{
    /**
     * @return array{
     *     pendientes: int,
     *     listos: int,
     *     requieren_revision: int,
     *     revision_recomendada: int,
     *     fuera_radio: int,
     *     sin_clasificar: int,
     *     pagos_por_verificar: int,
     *     monto_pagos_por_verificar: float,
     *     monto_pendientes: float,
     *     repartidores_disponibles: int,
     *     unidades_pendientes: int
     * }
     */
    public function obtener(?int $sedeId = null): array
    {
        $pendientes = Pedido::query()
            ->where('estado_entrega', DeliveryService::PENDIENTE)
            ->when($sedeId !== null, fn ($query) => $query->where('pedidos.sede_id', $sedeId));

        $total = (clone $pendientes)->count();
        $sinClasificar = (clone $pendientes)
            ->where(function ($query): void {
                $query->whereNull('sede_id')
                    ->orWhereNull('zona_reparto_id')
                    ->orWhere('clasificacion_entrega', '!=', ClienteDireccion::CLASIFICADA);
            })
            ->count();

        $listos = (clone $pendientes)
            ->where('clasificacion_entrega', ClienteDireccion::CLASIFICADA)
            ->whereNotNull('sede_id')
            ->whereNotNull('zona_reparto_id')
            ->whereHas('sede', fn ($sede) => $sede->where('activo', true))
            ->whereHas('zonaReparto', fn ($zona) => $zona->where('activo', true)
                ->whereColumn('zonas_reparto.sede_id', 'pedidos.sede_id'))
            ->whereNotIn('estado_verificacion_pago', [Pedido::PAGO_PENDIENTE_REVISION, Pedido::PAGO_OBSERVADO])
            ->count();
        $pagosPorVerificar = (clone $pendientes)
            ->whereIn('estado_verificacion_pago', [Pedido::PAGO_PENDIENTE_REVISION, Pedido::PAGO_OBSERVADO])
            ->count();

        $unidades = (int) Pedido::query()
            ->where('pedidos.estado_entrega', DeliveryService::PENDIENTE)
            ->when($sedeId !== null, fn ($query) => $query->where('pedidos.sede_id', $sedeId))
            ->join('pedido_detalles', 'pedido_detalles.pedido_id', '=', 'pedidos.id')
            ->sum('pedido_detalles.cantidad');
        $revisionRecomendada = (clone $pendientes)
            ->where('estado_verificacion_territorial', ClienteDireccion::VERIFICACION_CERCA_LIMITE)
            ->where('clasificacion_entrega', ClienteDireccion::CLASIFICADA)
            ->count();
        $fueraRadio = (clone $pendientes)
            ->where('estado_verificacion_territorial', ClienteDireccion::VERIFICACION_FUERA_ZONA)
            ->count();

        $montoPendientes = (float) (clone $pendientes)->sum('total');
        $montoPagosPorVerificar = (float) (clone $pendientes)
            ->whereIn('estado_verificacion_pago', [Pedido::PAGO_PENDIENTE_REVISION, Pedido::PAGO_OBSERVADO])
            ->sum('total');

        return [
            'pendientes' => (int) $total,
            'listos' => (int) $listos,
            'requieren_revision' => max(0, $total - $listos),
            'revision_recomendada' => (int) $revisionRecomendada,
            'fuera_radio' => (int) $fueraRadio,
            'sin_clasificar' => (int) $sinClasificar,
            'pagos_por_verificar' => (int) $pagosPorVerificar,
            'monto_pagos_por_verificar' => $montoPagosPorVerificar,
            'monto_pendientes' => $montoPendientes,
            // Disponible = puede recibir pedidos: no está en ruta y aún le queda
            // cupo en su lote preparado (o no tiene límite configurado).
            'repartidores_disponibles' => (int) User::query()
                ->disponiblesParaReparto()
                ->when($sedeId !== null, fn ($query) => $query->where('users.sede_id', $sedeId))
                ->with('lotePendiente.entregas.pedido.detalles')
                ->get()
                ->filter(fn (User $repartidor): bool => ($repartidor->cupoRestante() ?? 1) > 0)
                ->count(),
            'unidades_pendientes' => (int) $unidades,
        ];
    }
}
