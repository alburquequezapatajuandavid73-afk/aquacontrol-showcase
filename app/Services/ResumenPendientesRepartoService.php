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
        // Todos los conteos y montos de la bandeja salen de una sola consulta con
        // agregados condicionales. Antes se lanzaba una consulta por indicador.
        $fila = Pedido::query()
            ->leftJoin('sedes', 'sedes.id', '=', 'pedidos.sede_id')
            ->leftJoin('zonas_reparto', 'zonas_reparto.id', '=', 'pedidos.zona_reparto_id')
            ->where('pedidos.estado_entrega', DeliveryService::PENDIENTE)
            ->when($sedeId !== null, fn ($query) => $query->where('pedidos.sede_id', $sedeId))
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw(
                'SUM(CASE WHEN pedidos.sede_id IS NULL OR pedidos.zona_reparto_id IS NULL'
                .' OR pedidos.clasificacion_entrega <> ? THEN 1 ELSE 0 END) AS sin_clasificar',
                [ClienteDireccion::CLASIFICADA],
            )
            ->selectRaw(
                'SUM(CASE WHEN pedidos.clasificacion_entrega = ?'
                .' AND pedidos.sede_id IS NOT NULL AND pedidos.zona_reparto_id IS NOT NULL'
                .' AND sedes.activo = 1 AND zonas_reparto.activo = 1'
                .' AND zonas_reparto.sede_id = pedidos.sede_id'
                .' AND pedidos.estado_verificacion_pago NOT IN (?, ?) THEN 1 ELSE 0 END) AS listos',
                [
                    ClienteDireccion::CLASIFICADA,
                    Pedido::PAGO_PENDIENTE_REVISION,
                    Pedido::PAGO_OBSERVADO,
                ],
            )
            ->selectRaw(
                'SUM(CASE WHEN pedidos.estado_verificacion_pago IN (?, ?) THEN 1 ELSE 0 END) AS pagos_por_verificar',
                [Pedido::PAGO_PENDIENTE_REVISION, Pedido::PAGO_OBSERVADO],
            )
            ->selectRaw(
                'SUM(CASE WHEN pedidos.estado_verificacion_territorial = ?'
                .' AND pedidos.clasificacion_entrega = ? THEN 1 ELSE 0 END) AS revision_recomendada',
                [ClienteDireccion::VERIFICACION_CERCA_LIMITE, ClienteDireccion::CLASIFICADA],
            )
            ->selectRaw(
                'SUM(CASE WHEN pedidos.estado_verificacion_territorial = ? THEN 1 ELSE 0 END) AS fuera_radio',
                [ClienteDireccion::VERIFICACION_FUERA_ZONA],
            )
            ->selectRaw('COALESCE(SUM(pedidos.total), 0) AS monto_pendientes')
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN pedidos.estado_verificacion_pago IN (?, ?)'
                .' THEN pedidos.total ELSE 0 END), 0) AS monto_pagos_por_verificar',
                [Pedido::PAGO_PENDIENTE_REVISION, Pedido::PAGO_OBSERVADO],
            )
            ->first();

        $total = (int) ($fila->total ?? 0);
        $listos = (int) ($fila->listos ?? 0);

        $unidades = (int) Pedido::query()
            ->where('pedidos.estado_entrega', DeliveryService::PENDIENTE)
            ->when($sedeId !== null, fn ($query) => $query->where('pedidos.sede_id', $sedeId))
            ->join('pedido_detalles', 'pedido_detalles.pedido_id', '=', 'pedidos.id')
            ->sum('pedido_detalles.cantidad');

        return [
            'pendientes' => $total,
            'listos' => $listos,
            'requieren_revision' => max(0, $total - $listos),
            'revision_recomendada' => (int) ($fila->revision_recomendada ?? 0),
            'fuera_radio' => (int) ($fila->fuera_radio ?? 0),
            'sin_clasificar' => (int) ($fila->sin_clasificar ?? 0),
            'pagos_por_verificar' => (int) ($fila->pagos_por_verificar ?? 0),
            'monto_pagos_por_verificar' => (float) ($fila->monto_pagos_por_verificar ?? 0),
            'monto_pendientes' => (float) ($fila->monto_pendientes ?? 0),
            // Disponible = puede recibir pedidos: no está en ruta y aún le queda
            // cupo en su lote preparado (o no tiene límite configurado).
            'repartidores_disponibles' => (int) User::query()
                ->disponiblesParaReparto()
                ->when($sedeId !== null, fn ($query) => $query->where('users.sede_id', $sedeId))
                ->with('lotePendiente.entregas.pedido.detalles')
                ->get()
                ->filter(fn (User $repartidor): bool => ($repartidor->cupoRestante() ?? 1) > 0)
                ->count(),
            'unidades_pendientes' => $unidades,
        ];
    }
}
