<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ClienteDireccion;
use App\Models\ZonaReparto;

final class VerificacionTerritorialService
{
    /**
     * @return array{estado:string,distancia_km:?float,radio_km:?float,requiere_revision:bool,revision_obligatoria:bool,mensaje:string}
     */
    public function evaluar(?float $latitud, ?float $longitud, ?ZonaReparto $zona): array
    {
        if ($latitud === null || $longitud === null) {
            return $this->resultado(
                ClienteDireccion::VERIFICACION_SIN_UBICACION,
                null,
                $this->radio($zona),
                false,
                false,
                'Sin ubicación: se utilizarán la dirección escrita y la referencia.',
            );
        }

        if ($zona === null) {
            return $this->resultado(
                ClienteDireccion::VERIFICACION_SIN_ZONA,
                null,
                null,
                true,
                true,
                'La ubicación está registrada, pero falta clasificar la zona.',
            );
        }

        $radio = $this->radio($zona);
        if ($zona->latitud === null || $zona->longitud === null || $radio === null) {
            return $this->resultado(
                ClienteDireccion::VERIFICACION_PENDIENTE,
                null,
                $radio,
                false,
                false,
                'La zona no tiene centro y radio suficientes para comparar la ubicación.',
            );
        }

        $distancia = $this->distanciaKm(
            $latitud,
            $longitud,
            (float) $zona->latitud,
            (float) $zona->longitud,
        );
        $margen = max(0.0, min(0.49, (float) config('reparto.verificacion.margen_limite_porcentaje', 15) / 100));
        $limiteInterior = $radio * (1 - $margen);
        $limiteExterior = $radio * (1 + $margen);

        if ($distancia < $limiteInterior) {
            return $this->resultado(
                ClienteDireccion::VERIFICACION_COHERENTE,
                $distancia,
                $radio,
                false,
                false,
                'La ubicación es coherente con el radio orientativo de la zona.',
            );
        }

        if ($distancia <= $limiteExterior) {
            return $this->resultado(
                ClienteDireccion::VERIFICACION_CERCA_LIMITE,
                $distancia,
                $radio,
                true,
                false,
                'La ubicación está cerca del límite orientativo; se recomienda revisarla.',
            );
        }

        return $this->resultado(
            ClienteDireccion::VERIFICACION_FUERA_ZONA,
            $distancia,
            $radio,
            true,
            true,
            'La ubicación está fuera del radio orientativo y requiere confirmación administrativa.',
        );
    }

    public function distanciaKm(float $latitudOrigen, float $longitudOrigen, float $latitudDestino, float $longitudDestino): float
    {
        $radioTierraKm = 6371.0088;
        $latitud1 = deg2rad($latitudOrigen);
        $latitud2 = deg2rad($latitudDestino);
        $deltaLatitud = deg2rad($latitudDestino - $latitudOrigen);
        $deltaLongitud = deg2rad($longitudDestino - $longitudOrigen);
        $a = sin($deltaLatitud / 2) ** 2
            + cos($latitud1) * cos($latitud2) * sin($deltaLongitud / 2) ** 2;
        // Protege atan2/sqrt ante los pequeños desbordes de coma flotante
        // que pueden aparecer en coordenadas casi antipodales.
        $a = max(0.0, min(1.0, $a));

        return round($radioTierraKm * 2 * atan2(sqrt($a), sqrt(1 - $a)), 3);
    }

    private function radio(?ZonaReparto $zona): ?float
    {
        if ($zona?->radio_cobertura_km === null || (float) $zona->radio_cobertura_km <= 0) {
            return null;
        }

        return round((float) $zona->radio_cobertura_km, 3);
    }

    /**
     * @return array{estado:string,distancia_km:?float,radio_km:?float,requiere_revision:bool,revision_obligatoria:bool,mensaje:string}
     */
    private function resultado(
        string $estado,
        ?float $distancia,
        ?float $radio,
        bool $requiereRevision,
        bool $revisionObligatoria,
        string $mensaje,
    ): array {
        return [
            'estado' => $estado,
            'distancia_km' => $distancia,
            'radio_km' => $radio,
            'requiere_revision' => $requiereRevision,
            'revision_obligatoria' => $revisionObligatoria,
            'mensaje' => $mensaje,
        ];
    }
}
