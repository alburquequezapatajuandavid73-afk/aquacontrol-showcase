<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Controllers\Api\AuthController;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureApiRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $usuario = $request->user();
        $rol = $usuario ? AuthController::rolMovil($usuario) : null;

        if (! $usuario || ! $rol || ! in_array($rol, $roles, true) || ! $request->user()->tokenCan("role:{$rol}")) {
            return new JsonResponse([
                'success' => false,
                'message' => 'No tiene autorización para esta operación.',
                'data' => null,
            ], 403);
        }

        if (! (bool) $usuario->getAttribute('estado')) {
            $usuario->currentAccessToken()?->delete();

            return new JsonResponse([
                'success' => false,
                'message' => 'La cuenta está desactivada.',
                'data' => null,
            ], 403);
        }

        return $next($request);
    }
}
