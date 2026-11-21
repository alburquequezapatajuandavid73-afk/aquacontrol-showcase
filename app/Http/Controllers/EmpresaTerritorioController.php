<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\GuardarSedeRequest;
use App\Http\Requests\GuardarZonaRepartoRequest;
use App\Models\Sede;
use App\Models\User;
use App\Models\ZonaReparto;
use App\Services\SedeOperativaService;
use App\Services\TerritorioRepartoService;
use App\Support\ReglaEmpresa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Gestión de sucursales (sedes) y sus zonas de cobertura desde el módulo Empresa.
 *
 * Reparto queda enfocado en la operación diaria (rutas, lotes, incidencias y
 * seguimiento); la definición del territorio vive junto a los datos de la empresa.
 */
final class EmpresaTerritorioController extends Controller
{
    public function __construct(
        private readonly TerritorioRepartoService $territorio,
        private readonly SedeOperativaService $sedesOperativas,
    ) {}

    public function index(Request $request)
    {
        $this->asegurarAdministracionTerritorio($request);

        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'estado' => ['nullable', 'in:activas,inactivas,todas'],
            'sede' => ['nullable', 'integer', ReglaEmpresa::existe('sedes', 'id')],
        ]);
        $estado = $filtros['estado'] ?? 'activas';
        $busqueda = trim((string) ($filtros['q'] ?? ''));
        $estadosAbiertos = ['pendiente', 'reprogramacion_pendiente', 'asignado', 'en_ruta'];
        $actor = $request->user();

        $sedesQuery = Sede::query();
        if ($actor instanceof User) {
            $sedesQuery = $this->sedesOperativas->limitarSedes($sedesQuery, $actor);
        }

        $sedes = $sedesQuery
            ->when($estado !== 'todas', fn ($query) => $query->where('activo', $estado === 'activas'))
            ->when($busqueda !== '', fn ($query) => $query->where(function ($sub) use ($busqueda): void {
                $sub->where('nombre', 'like', "%{$busqueda}%")
                    ->orWhere('codigo', 'like', "%{$busqueda}%")
                    ->orWhere('distrito', 'like', "%{$busqueda}%")
                    ->orWhere('direccion', 'like', "%{$busqueda}%");
            }))
            ->withCount([
                'zonas',
                'repartidores as repartidores_activos_count' => fn ($query) => $query->where('estado', true),
                'pedidos as pedidos_activos_count' => fn ($query) => $query->whereIn('estado_entrega', $estadosAbiertos),
                'rutas as rutas_activas_count' => fn ($query) => $query->whereIn('reparto_lotes.estado', ['asignado', 'en_ruta']),
            ])
            ->orderByDesc('es_principal')->orderBy('nombre')->get();

        $todasLasSedesQuery = Sede::query();
        if ($actor instanceof User) {
            $todasLasSedesQuery = $this->sedesOperativas->limitarSedes($todasLasSedesQuery, $actor);
        }

        $todasLasSedes = $todasLasSedesQuery
            ->with(['zonas' => fn ($query) => $query
                ->withCount([
                    'repartidores as repartidores_activos_count' => fn ($sub) => $sub->where('estado', true),
                    'pedidos as pedidos_pendientes_count' => fn ($sub) => $sub->whereIn('estado_entrega', $estadosAbiertos),
                ])->orderByRaw("CASE prioridad_operativa WHEN 'ALTA' THEN 1 WHEN 'NORMAL' THEN 2 ELSE 3 END")->orderBy('nombre')])
            ->orderByDesc('es_principal')->orderBy('nombre')->get();

        $sedeSeleccionada = $todasLasSedes->firstWhere('id', (int) ($filtros['sede'] ?? 0))
            ?? $todasLasSedes->firstWhere('es_principal', true)
            ?? $todasLasSedes->first();

        $resumen = [
            'sedes_activas' => $todasLasSedes->where('activo', true)->count(),
            'zonas_activas' => $todasLasSedes->sum(fn (Sede $sede) => $sede->zonas->where('activo', true)->count()),
            'sin_coordenadas' => $todasLasSedes->filter(fn (Sede $sede) => $sede->latitud === null || $sede->longitud === null)->count()
                + $todasLasSedes->sum(fn (Sede $sede) => $sede->zonas->filter(fn (ZonaReparto $zona) => $zona->latitud === null || $zona->longitud === null)->count()),
        ];

        return view('empresa.territorio.index', compact('sedes', 'todasLasSedes', 'sedeSeleccionada', 'resumen', 'estado', 'busqueda'));
    }

    public function storeSede(GuardarSedeRequest $request): RedirectResponse
    {
        $this->asegurarAdministracionTerritorio($request);
        abort_if(
            $request->user() instanceof User && $this->sedesOperativas->limitadoASuSede($request->user()),
            403,
            'Solo la administración de la empresa puede crear sucursales.',
        );

        $sede = $this->territorio->crearSede($request->validated());

        return redirect()->route('empresa.sedes.index', ['sede' => $sede->id])->with('success', 'Sucursal registrada correctamente.');
    }

    public function updateSede(GuardarSedeRequest $request, Sede $sede): RedirectResponse
    {
        $this->asegurarAdministracionTerritorio($request);
        $this->autorizarAdministracionSede($request, $sede);
        $this->territorio->actualizarSede($sede, $request->validated());

        return back()->with('success', 'Sucursal actualizada correctamente.');
    }

    public function toggleSede(Sede $sede): RedirectResponse
    {
        $this->asegurarAdministracionTerritorio(request());
        $this->autorizarAdministracionSede(request(), $sede);
        $this->territorio->cambiarEstadoSede($sede);

        return back()->with('success', $sede->refresh()->activo ? 'Sucursal activada.' : 'Sucursal desactivada.');
    }

    public function storeZona(GuardarZonaRepartoRequest $request): RedirectResponse
    {
        $this->asegurarAdministracionTerritorio($request);
        $this->autorizarSede($request, $request->integer('sede_id'));
        $zona = $this->territorio->crearZona($request->validated());

        return redirect()->route('empresa.sedes.zonas', $zona->sede_id)->with('success', 'Zona de reparto registrada correctamente.');
    }

    public function updateZona(GuardarZonaRepartoRequest $request, ZonaReparto $zona): RedirectResponse
    {
        $this->asegurarAdministracionTerritorio($request);
        $this->autorizarSede($request, $zona->sede_id);
        $this->territorio->actualizarZona($zona, $request->validated());

        return redirect()->route('empresa.sedes.zonas', $zona->sede_id)->with('success', 'Zona actualizada correctamente.');
    }

    public function toggleZona(ZonaReparto $zona): RedirectResponse
    {
        $this->asegurarAdministracionTerritorio(request());
        $this->autorizarSede(request(), $zona->sede_id);
        $this->territorio->cambiarEstadoZona($zona);

        return back()->with('success', $zona->refresh()->activo ? 'Zona activada.' : 'Zona desactivada.');
    }

    public function showSede(Request $request, Sede $sede)
    {
        $this->asegurarAdministracionTerritorio($request);
        $this->autorizarSede($request, $sede);
        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'estado' => ['nullable', 'in:activas,inactivas,todas'],
        ]);
        $estado = $filtros['estado'] ?? 'todas';
        $busqueda = trim((string) ($filtros['q'] ?? ''));
        $estadosAbiertos = ['pendiente', 'reprogramacion_pendiente', 'asignado', 'en_ruta'];

        $sede->loadCount([
            'zonas',
            'repartidores as repartidores_activos_count' => fn ($query) => $query->where('estado', true),
            'pedidos as pedidos_activos_count' => fn ($query) => $query->whereIn('estado_entrega', $estadosAbiertos),
            'rutas as rutas_activas_count' => fn ($query) => $query->whereIn('reparto_lotes.estado', ['asignado', 'en_ruta']),
            'usuarios as usuarios_activos_count' => fn ($query) => $query->where('estado', true),
        ]);

        $zonas = $sede->zonas()
            ->when($estado !== 'todas', fn ($query) => $query->where('activo', $estado === 'activas'))
            ->when($busqueda !== '', fn ($query) => $query->where(function ($sub) use ($busqueda): void {
                $sub->where('nombre', 'like', "%{$busqueda}%")
                    ->orWhere('codigo', 'like', "%{$busqueda}%")
                    ->orWhere('distrito', 'like', "%{$busqueda}%")
                    ->orWhere('sector', 'like', "%{$busqueda}%");
            }))
            ->withCount([
                'repartidores as repartidores_activos_count' => fn ($query) => $query->where('estado', true),
                'pedidos as pedidos_pendientes_count' => fn ($query) => $query->whereIn('estado_entrega', $estadosAbiertos),
            ])
            ->orderByRaw("CASE prioridad_operativa WHEN 'ALTA' THEN 1 WHEN 'NORMAL' THEN 2 ELSE 3 END")
            ->orderBy('nombre')->get();

        $sedesActivasQuery = Sede::query()->where('activo', true);
        if ($request->user() instanceof User) {
            $sedesActivasQuery = $this->sedesOperativas->limitarSedes($sedesActivasQuery, $request->user());
        }
        $sedesActivas = $sedesActivasQuery->orderByDesc('es_principal')->orderBy('nombre')->get();
        $sedeOperativa = $request->user() instanceof User ? $this->sedesOperativas->resolverDesdeRequest($request) : null;

        return view('empresa.territorio.zonas', compact(
            'sede', 'zonas', 'sedesActivas', 'estado', 'busqueda', 'sedeOperativa'
        ));
    }

    private function autorizarSede(Request $request, Sede|int|null $sede): void
    {
        $actor = $request->user();
        if ($actor instanceof User) {
            $this->sedesOperativas->autorizarSedeDe($actor, $sede);
        }
    }

    /**
     * La administración del territorio no es una tarea del repartidor operativo.
     * El resto de perfiles conserva el comportamiento previo del módulo delivery.
     */
    private function asegurarAdministracionTerritorio(Request $request): void
    {
        $actor = $request->user();

        abort_unless(
            $actor instanceof User && $actor->puedeAdministrarTerritorio(),
            403,
            'No tiene autorización para administrar sucursales y zonas.',
        );
    }

    /**
     * La administración del territorio no exige que la sede esté activa; solo
     * que pertenezca a la empresa y, para un alcance restringido, que sea la propia.
     */
    private function autorizarAdministracionSede(Request $request, Sede|int|null $sede): void
    {
        $actor = $request->user();
        if ($actor instanceof User) {
            $this->sedesOperativas->autorizarAdministracionSede($actor, $sede);
        }
    }
}
