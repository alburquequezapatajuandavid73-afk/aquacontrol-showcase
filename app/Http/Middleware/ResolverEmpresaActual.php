<?php

namespace App\Http\Middleware;

use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\User;
use App\Support\EmpresaActual;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Determina la empresa con la que opera cada solicitud.
 *
 * - Personal y clientes autenticados: su propia empresa.
 * - SuperAdmin: la empresa elegida en sesión o, en su defecto, la predeterminada.
 * - Solicitudes públicas de la app: cabecera X-Empresa o parámetro "empresa"
 *   (id o código). Si solo hay una empresa activa se usa esa, para no romper
 *   las versiones móviles anteriores al modelo multiempresa.
 */
class ResolverEmpresaActual
{
    public const SESION_EMPRESA = 'empresa_operativa_id';

    public function __construct(private readonly EmpresaActual $empresaActual) {}

    /** Pantallas que el personal de plataforma usa sin haber entrado a una empresa. */
    public const RUTAS_DE_PLATAFORMA = ['plataforma.*', 'profile.*', 'roles.*'];

    public function handle(Request $request, Closure $next): Response
    {
        $anterior = $this->empresaActual->id();
        $modoAnterior = $this->empresaActual->enModoPlataforma();
        $usuario = $request->user();

        try {
            if ($usuario instanceof User && $usuario->tieneAlcanceGlobal()) {
                $soporte = $this->empresaDeSoporte($request);
                if ($soporte !== null) {
                    // Empresa elegida explícitamente desde el panel de plataforma.
                    $this->empresaActual->establecer($soporte);
                } elseif ($request->routeIs(self::RUTAS_DE_PLATAFORMA)) {
                    // Su panel y las pantallas de cuenta no operan sobre una empresa concreta.
                    $this->empresaActual->establecerModoPlataforma(true);
                } else {
                    // Acceso total: entra a un módulo de empresa sin elegir una, así que se
                    // resuelve la empresa activa más antigua en lugar de bloquearlo.
                    $this->empresaActual->establecer($this->empresaPredeterminada());
                }
            } else {
                $this->empresaActual->establecer($this->resolver($request));
            }

            return $next($request);
        } finally {
            $this->empresaActual->establecerModoPlataforma($modoAnterior);
            $this->empresaActual->establecer($anterior);
        }
    }

    /** Empresa que el soporte eligió en esta sesión, si sigue activa. */
    private function empresaDeSoporte(Request $request): ?int
    {
        $elegida = $request->hasSession() ? $request->session()->get(self::SESION_EMPRESA) : null;
        $activa = $elegida ? Empresa::query()->where('activo', true)->whereKey($elegida)->value('id') : null;

        return $activa === null ? null : (int) $activa;
    }

    /** Empresa activa más antigua: contexto por defecto del acceso total sin empresa elegida. */
    private function empresaPredeterminada(): int
    {
        $id = $this->empresaActual->predeterminadaId();
        abort_if($id === null, 503, 'No hay empresas activas configuradas.');

        return $id;
    }

    private function resolver(Request $request): int
    {
        $usuario = $request->user();

        if ($usuario instanceof User || $usuario instanceof Cliente) {
            $empresaId = $usuario->empresa_id ?? $this->unicaOFalla($request);
            abort_unless(Empresa::query()->whereKey($empresaId)->where('activo', true)->exists(), 403, 'La empresa de tu cuenta está inactiva.');

            return (int) $empresaId;
        }

        $solicitada = $request->header('X-Empresa') ?? $request->query('empresa');
        if (filled($solicitada)) {
            $empresa = Empresa::query()
                ->where('activo', true)
                ->where(fn ($query) => $query->where('codigo', (string) $solicitada)
                    ->when(ctype_digit((string) $solicitada), fn ($q) => $q->orWhere('id', (int) $solicitada)))
                ->first();
            abort_if($empresa === null, 404, 'La empresa indicada no existe o no está activa.');

            return (int) $empresa->getKey();
        }

        return $this->unicaOFalla($request);
    }

    /** Sin empresa explícita solo se admite el caso de una única empresa activa. */
    private function unicaOFalla(Request $request): int
    {
        $activas = Empresa::query()->where('activo', true)->orderBy('id')->limit(2)->pluck('id');
        abort_if($activas->isEmpty(), 503, 'No hay empresas activas configuradas.');
        abort_if($activas->count() > 1, $request->user() ? 403 : 422, 'Indica la empresa con la que deseas operar.');

        return (int) $activas->first();
    }
}
