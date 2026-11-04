<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Sede;
use Illuminate\Http\JsonResponse;

final class CoberturaRepartoController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $sedes = Sede::query()->where('activo', true)
            ->with(['zonas' => fn ($query) => $query->where('activo', true)->orderBy('nombre')])
            ->orderBy('nombre')->get()
            ->map(fn (Sede $sede): array => [
                'id' => $sede->id,
                'codigo' => $sede->codigo,
                'nombre' => $sede->nombre,
                'distrito' => $sede->distrito,
                'latitud' => $sede->latitud !== null ? (float) $sede->latitud : null,
                'longitud' => $sede->longitud !== null ? (float) $sede->longitud : null,
                'es_principal' => (bool) $sede->es_principal,
                'zonas' => $sede->zonas->map(fn ($zona): array => [
                    'id' => $zona->id,
                    'codigo' => $zona->codigo,
                    'nombre' => $zona->nombre,
                    'distrito' => $zona->distrito,
                    'sector' => $zona->sector,
                    'latitud' => $zona->latitud !== null ? (float) $zona->latitud : null,
                    'longitud' => $zona->longitud !== null ? (float) $zona->longitud : null,
                    'radio_cobertura_km' => $zona->radio_cobertura_km !== null ? (float) $zona->radio_cobertura_km : null,
                ])->values(),
            ])->values();

        return response()->json(['success' => true, 'message' => 'Cobertura de reparto obtenida.', 'data' => $sedes]);
    }
}
