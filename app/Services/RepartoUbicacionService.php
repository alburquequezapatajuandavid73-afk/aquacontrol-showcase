<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Delivery;
use App\Models\RepartoLote;
use App\Models\RepartoUbicacion;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class RepartoUbicacionService
{
    /** @param array<string, mixed> $datos */
    public function registrar(RepartoLote $lote, int $repartidorId, array $datos): RepartoUbicacion
    {
        if ((int) $lote->repartidor_id !== $repartidorId) {
            throw ValidationException::withMessages(['lote' => 'Esta ruta no pertenece al repartidor autenticado.']);
        }

        $tipo = (string) $datos['tipo'];
        if ($lote->estado !== RepartoLote::EN_RUTA) {
            $terminal = in_array($tipo, [RepartoUbicacion::ENTREGA, RepartoUbicacion::INCIDENCIA], true)
                && $lote->estado === RepartoLote::COMPLETADO
                && $lote->completado_at?->greaterThanOrEqualTo(now()->subMinutes(15));
            if (! $terminal) {
                throw ValidationException::withMessages(['lote' => 'Solo se registra ubicación durante una ruta activa.']);
            }
        }

        $pedidoId = isset($datos['pedido_id']) ? (int) $datos['pedido_id'] : null;
        if ($pedidoId && ! Delivery::query()->where('reparto_lote_id', $lote->id)->where('pedido_id', $pedidoId)->exists()) {
            throw ValidationException::withMessages(['pedido_id' => 'El pedido no pertenece a este lote.']);
        }

        $capturado = CarbonImmutable::parse((string) $datos['capturado_at']);
        if ($capturado->isAfter(now()->addMinutes(5)) || $capturado->isBefore(now()->subDay())) {
            throw ValidationException::withMessages(['capturado_at' => 'La fecha de ubicación no es válida.']);
        }

        return RepartoUbicacion::create([
            'reparto_lote_id' => $lote->id,
            'repartidor_id' => $repartidorId,
            'pedido_id' => $pedidoId,
            'tipo' => $tipo,
            'latitud' => $datos['latitud'],
            'longitud' => $datos['longitud'],
            'precision_metros' => $datos['precision_metros'] ?? null,
            'velocidad_mps' => $datos['velocidad_mps'] ?? null,
            'bateria_porcentaje' => $datos['bateria_porcentaje'] ?? null,
            'capturado_at' => $capturado,
            'recibido_at' => now(),
        ]);
    }
}
