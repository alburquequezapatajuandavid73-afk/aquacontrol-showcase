<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\MobilePasswordResetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

final class MobilePasswordResetController extends Controller
{
    public function requestCode(Request $request, MobilePasswordResetService $service): JsonResponse
    {
        $data = $request->validate([
            'perfil' => ['required', 'string', 'in:cliente,repartidor'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
        ]);

        $service->requestCode($data['perfil'], $data['email'], $request->ip());

        return response()->json([
            'success' => true,
            'message' => MobilePasswordResetService::GENERIC_MESSAGE,
            'data' => null,
        ]);
    }

    public function reset(Request $request, MobilePasswordResetService $service): JsonResponse
    {
        $data = $request->validate([
            'perfil' => ['required', 'string', 'in:cliente,repartidor'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'code' => ['required', 'digits:6'],
            'password' => [
                'required',
                'confirmed',
                'max:72',
                Password::min(10)->letters()->mixedCase()->numbers(),
            ],
        ]);

        if (! $service->resetPassword($data['perfil'], $data['email'], $data['code'], $data['password'])) {
            return response()->json([
                'success' => false,
                'message' => 'El código es inválido, venció o agotó sus intentos.',
                'data' => null,
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Contraseña actualizada. Inicia sesión nuevamente.',
            'data' => null,
        ]);
    }
}
