<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RepartoLote;
use App\Models\RepartoUbicacion;
use App\Services\RepartoUbicacionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class RepartidorUbicacionController extends Controller
{
    public function __construct(private readonly RepartoUbicacionService $ubicaciones) {}

    public function store(Request $request, RepartoLote $lote): JsonResponse
    {
        $data = $request->validate([
            'tipo' => ['required', Rule::in([
                RepartoUbicacion::INICIO_RUTA,
                RepartoUbicacion::CHECKPOINT,
                RepartoUbicacion::ENTREGA,
                RepartoUbicacion::INCIDENCIA,
            ])],
            'pedido_id' => ['nullable', 'integer', 'exists:pedidos,id'],
            'latitud' => ['required', 'numeric', 'between:-90,90'],
            'longitud' => ['required', 'numeric', 'between:-180,180'],
            'precision_metros' => ['nullable', 'numeric', 'min:0', 'max:'.max(1, (int) config('reparto.mapa.precision_maxima_metros', 5000))],
            'velocidad_mps' => ['nullable', 'numeric', 'min:0', 'max:200'],
            'bateria_porcentaje' => ['nullable', 'integer', 'between:0,100'],
            'capturado_at' => ['required', 'date'],
        ]);

        $ubicacion = $this->ubicaciones->registrar($lote, (int) $request->user()->getKey(), $data);

        return response()->json([
            'success' => true,
            'message' => 'Ubicación de ruta registrada.',
            'data' => [
                'id' => $ubicacion->id,
                'lote_id' => $ubicacion->reparto_lote_id,
                'tipo' => $ubicacion->tipo,
                'latitud' => (float) $ubicacion->latitud,
                'longitud' => (float) $ubicacion->longitud,
                'precision_metros' => $ubicacion->precision_metros !== null ? (float) $ubicacion->precision_metros : null,
                'capturado_at' => $ubicacion->capturado_at?->toISOString(),
            ],
        ], 201);
    }
}
