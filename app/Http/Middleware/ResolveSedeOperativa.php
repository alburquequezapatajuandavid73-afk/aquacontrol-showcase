<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\SedeOperativaService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ResolveSedeOperativa
{
    public function __construct(private readonly SedeOperativaService $sedes) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->sedes->resolverDesdeRequest($request);

        return $next($request);
    }
}
