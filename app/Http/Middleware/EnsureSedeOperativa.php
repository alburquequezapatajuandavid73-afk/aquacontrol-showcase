<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\SedeOperativaService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class EnsureSedeOperativa
{
    public function __construct(private readonly SedeOperativaService $sedes) {}

    public function handle(Request $request, Closure $next): Response
    {
        $sede = $request->attributes->get(SedeOperativaService::REQUEST_ATTRIBUTE)
            ?? $this->sedes->resolverDesdeRequest($request);

        if ($sede === null) {
            throw ValidationException::withMessages([
                'sede_operativa' => 'Tu cuenta no tiene una sede operativa activa. Solicita al administrador que complete su configuración.',
            ]);
        }

        return $next($request);
    }
}
