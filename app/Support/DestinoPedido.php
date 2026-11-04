<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Pedido;

final class DestinoPedido
{
    /**
     * Proyección única de la fotografía territorial inmutable del pedido.
     * Nunca consulta la dirección actual del cliente.
     *
     * @return array<string, mixed>
     */
    public static function desde(Pedido $pedido): array
    {
        $latitud = $pedido->latitud_entrega !== null ? (float) $pedido->latitud_entrega : null;
        $longitud = $pedido->longitud_entrega !== null ? (float) $pedido->longitud_entrega : null;
        $tieneCoordenadas = $latitud !== null
            && $longitud !== null
            && $latitud >= -90
            && $latitud <= 90
            && $longitud >= -180
            && $longitud <= 180;
        $sedeNombre = $pedido->sede_nombre_entrega ?: $pedido->sede?->nombre;
        $zonaNombre = $pedido->zona_nombre_entrega ?: $pedido->zonaReparto?->nombre;
        $destinoMapa = $tieneCoordenadas
            ? $latitud.','.$longitud
            : collect([
                $pedido->direccion_envio,
                $pedido->sector_entrega,
                $pedido->distrito_entrega,
                'Perú',
            ])->filter()->unique()->implode(', ');

        return [
            'cliente_direccion_id' => $pedido->cliente_direccion_id !== null ? (int) $pedido->cliente_direccion_id : null,
            'alias' => $pedido->direccion_alias,
            'direccion' => $pedido->direccion_envio,
            'referencia' => $pedido->referencia_entrega,
            'sede_id' => $pedido->sede_id !== null ? (int) $pedido->sede_id : null,
            'sede' => $sedeNombre,
            'zona_reparto_id' => $pedido->zona_reparto_id !== null ? (int) $pedido->zona_reparto_id : null,
            'zona' => $zonaNombre,
            'distrito' => $pedido->distrito_entrega,
            'sector' => $pedido->sector_entrega,
            'latitud' => $latitud,
            'longitud' => $longitud,
            'precision_metros' => $pedido->precision_entrega_metros !== null ? (float) $pedido->precision_entrega_metros : null,
            'fuente' => $pedido->ubicacion_fuente_entrega,
            'capturada_at' => $pedido->ubicacion_entrega_capturada_at?->toISOString(),
            'estado_verificacion' => $pedido->estado_verificacion_territorial,
            'distancia_zona_km' => $pedido->distancia_zona_entrega_km !== null ? (float) $pedido->distancia_zona_entrega_km : null,
            'radio_zona_km' => $pedido->radio_zona_entrega_km !== null ? (float) $pedido->radio_zona_entrega_km : null,
            'tiene_coordenadas' => $tieneCoordenadas,
            'destino_mapa' => $destinoMapa,
        ];
    }
}
