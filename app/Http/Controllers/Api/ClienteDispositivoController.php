<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegistrarDispositivoRequest;
use App\Models\ClienteDispositivo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ClienteDispositivoController extends Controller
{
    public function store(RegistrarDispositivoRequest $request): JsonResponse
    {
        $data = $request->validated();
        $hash = hash('sha256', $data['token']);

        $dispositivo = ClienteDispositivo::query()->updateOrCreate(
            ['token_hash' => $hash],
            [
                'cliente_id' => $request->user()->getKey(),
                'token_fcm' => $data['token'],
                'plataforma' => $data['plataforma'],
                'nombre_dispositivo' => $data['nombre_dispositivo'] ?? null,
                'activo' => true,
                'ultimo_uso_at' => now(),
            ],
        );

        return response()->json([
            'success' => true,
            'message' => 'Dispositivo habilitado para recibir notificaciones.',
            'data' => ['id' => $dispositivo->getKey(), 'activo' => true],
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:4096'],
        ]);

        ClienteDispositivo::query()
            ->where('cliente_id', $request->user()->getKey())
            ->where('token_hash', hash('sha256', $data['token']))
            ->update(['activo' => false, 'ultimo_uso_at' => now()]);

        return response()->json([
            'success' => true,
            'message' => 'Notificaciones desactivadas en este dispositivo.',
            'data' => null,
        ]);
    }
}
