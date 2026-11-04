<?php

use App\Http\Middleware\CheckEstado;
use App\Http\Middleware\EnsureApiRole;
use App\Http\Middleware\EnsureSedeOperativa;
use App\Http\Middleware\ResolverEmpresaActual;
use App\Http\Middleware\ResolveSedeOperativa;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {

        $middleware->alias([
            'check.estado' => CheckEstado::class,

            'api.role' => EnsureApiRole::class,

            'empresa.contexto' => ResolverEmpresaActual::class,

            'sede.contexto' => ResolveSedeOperativa::class,

            'sede.operativa' => EnsureSedeOperativa::class,

            'permission' => PermissionMiddleware::class,

            'role' => RoleMiddleware::class,

        ]);

        // La empresa debe resolverse antes del route model binding: de lo contrario
        // /clientes/{cliente} podría cargar registros de otra empresa.
        $middleware->prependToPriorityList(SubstituteBindings::class, ResolverEmpresaActual::class);

    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (ValidationException $e, $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Los datos enviados no son válidos.',
                    'data' => ['errors' => $e->errors()],
                ], 422);
            }
        });
        $exceptions->render(function (AuthenticationException $e, $request) {
            if ($request->is('api/*')) {
                return response()->json(['success' => false, 'message' => 'Token ausente o inválido.', 'data' => null], 401);
            }
        });
        $exceptions->render(function (ModelNotFoundException $e, $request) {
            if ($request->is('api/*')) {
                return response()->json(['success' => false, 'message' => 'Recurso no encontrado.', 'data' => null], 404);
            }
        });
        $exceptions->render(function (HttpExceptionInterface $e, $request) {
            if ($request->is('api/*')) {
                // Los abort() de negocio (empresa no indicada, conflicto, servicio sin configurar)
                // explican al cliente móvil qué corregir; el resto conserva el mensaje genérico.
                $mensaje = match (true) {
                    $e->getStatusCode() === 403 => 'No tiene autorización para esta operación.',
                    $e->getStatusCode() === 429 => 'Demasiados intentos. Espera un momento y vuelve a intentarlo.',
                    in_array($e->getStatusCode(), [409, 422, 503], true) && filled($e->getMessage()) => $e->getMessage(),
                    default => 'Recurso no disponible.',
                };

                return response()->json([
                    'success' => false,
                    'message' => $mensaje,
                    'data' => null,
                ], $e->getStatusCode());
            }
        });
        $exceptions->render(function (Throwable $e, $request) {
            if ($request->is('api/*')) {
                return response()->json(['success' => false, 'message' => 'Ocurrió un error interno.', 'data' => null], 500);
            }
        });
    })->create();
