<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Actividad;
use App\Models\Sede;
use App\Models\User;
use App\Services\SedeOperativaService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Bitácora de cambios relevantes (no de lecturas).
 *
 * La empresa queda aislada por el alcance global de Actividad. La sucursal se
 * limita en backend: un Administrador de sucursal solo consulta la propia y
 * nunca los eventos sin sede.
 */
final class ActividadController extends Controller
{
    public function __construct(private readonly SedeOperativaService $sedes) {}

    public function index(Request $request)
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $filtros = $request->validate([
            'tipo' => ['nullable', 'string', 'max:50'],
            'sede_id' => ['nullable', 'string', 'max:20'],
            'buscar' => ['nullable', 'string', 'max:120'],
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
        ]);

        $puedeCambiarSede = $this->sedes->puedeCambiarContexto($actor);
        $limite = $this->sedes->sedeFiltro($actor);

        $sedes = $this->sedes
            ->limitarSedes(Sede::query()->orderByDesc('es_principal')->orderBy('nombre'), $actor)
            ->get();

        $consulta = Actividad::query()->with(['user:id,usuario', 'sede:id,nombre,codigo']);

        if ($limite !== null) {
            $consulta->where('sede_id', $limite);
        }

        $sedeSeleccionada = null;
        $sedeSolicitada = $filtros['sede_id'] ?? null;
        if ($puedeCambiarSede && is_numeric($sedeSolicitada)) {
            $sedeSeleccionada = $sedes->firstWhere('id', (int) $sedeSolicitada);
            if (! $sedeSeleccionada) {
                throw ValidationException::withMessages([
                    'sede_id' => 'La sede seleccionada no pertenece a tu empresa.',
                ]);
            }
            $consulta->where('sede_id', $sedeSeleccionada->id);
        }

        $consulta
            ->when(filled($filtros['tipo'] ?? null), fn ($query) => $query->where('tipo', $filtros['tipo']))
            ->when(filled($filtros['buscar'] ?? null), function ($query) use ($filtros): void {
                $buscar = trim((string) $filtros['buscar']);
                $query->where(function ($sub) use ($buscar): void {
                    $sub->where('titulo', 'like', "%{$buscar}%")
                        ->orWhere('descripcion', 'like', "%{$buscar}%");
                });
            })
            ->when(filled($filtros['desde'] ?? null), fn ($query) => $query->whereDate('created_at', '>=', $filtros['desde']))
            ->when(filled($filtros['hasta'] ?? null), fn ($query) => $query->whereDate('created_at', '<=', $filtros['hasta']));

        $tipos = Actividad::query()
            ->when($limite !== null, fn ($query) => $query->where('sede_id', $limite))
            ->select('tipo')
            ->distinct()
            ->orderBy('tipo')
            ->pluck('tipo');

        $actividades = $consulta->latest()->paginate(30)->withQueryString();

        return view('actividades.index', compact(
            'actividades', 'sedes', 'sedeSeleccionada', 'puedeCambiarSede', 'tipos', 'filtros'
        ));
    }
}
