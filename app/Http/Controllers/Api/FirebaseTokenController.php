<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Services\FirebaseCustomTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class FirebaseTokenController extends Controller
{
    public function __invoke(Request $request, FirebaseCustomTokenService $tokens): JsonResponse
    {
        abort_unless((bool) config('firebase_tracking.enabled'), 503, 'El seguimiento en tiempo real no está disponible.');

        /** @var Cliente $cliente */
        $cliente = $request->user();

        return response()->json([
            'success' => true,
            'message' => 'Token temporal de seguimiento generado.',
            'data' => [
                'custom_token' => $tokens->crearPara($cliente),
                'expires_in' => 3600,
                'project_id' => (string) config('firebase_tracking.project_id'),
                'collection' => (string) config('firebase_tracking.collection'),
            ],
        ]);
    }
}
