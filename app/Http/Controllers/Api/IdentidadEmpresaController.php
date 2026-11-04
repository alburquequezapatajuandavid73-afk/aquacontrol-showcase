<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\EmpresaActual;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

final class IdentidadEmpresaController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $empresa = app(EmpresaActual::class)->modelo();
        $nombre = trim((string) ($empresa?->nombre_comercial ?: $empresa?->razon_social ?: 'AquaVida'));
        $iconoUrl = $empresa?->icono_marca
            ? url(Storage::disk('public')->url($empresa->icono_marca))
            : null;

        return response()->json([
            'success' => true,
            'message' => 'Identidad de la empresa obtenida.',
            'data' => [
                'nombre_comercial' => $nombre,
                'icono_url' => $iconoUrl,
            ],
        ]);
    }
}
