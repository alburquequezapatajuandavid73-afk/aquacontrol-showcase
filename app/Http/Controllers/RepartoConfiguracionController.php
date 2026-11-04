<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\GuardarSedeRequest;
use App\Http\Requests\GuardarZonaRepartoRequest;
use App\Models\Sede;
use App\Models\ZonaReparto;
use App\Services\TerritorioRepartoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class RepartoConfiguracionController extends Controller
{
    public function __construct(private readonly TerritorioRepartoService $territorio) {}

    public function index(Request $request)
    {
        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'estado' => ['nullable', 'in:activas,inactivas,todas'],
            'sede' => ['nullable', 'integer', 'exists:sedes,id'],
        ]);
        $estado = $filtros['estado'] ?? 'activas';
        $busqueda = trim((string) ($filtros['q'] ?? ''));
        $estadosAbiertos = ['pendiente', 'reprogramacion_pendiente', 'asignado', 'en_ruta'];

        $sedes = Sede::query()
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

        $todasLasSedes = Sede::query()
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

        return view('pedidos.configuracion', compact('sedes', 'todasLasSedes', 'sedeSeleccionada', 'resumen', 'estado', 'busqueda'));
    }

    public function storeSede(GuardarSedeRequest $request): RedirectResponse
    {
        $sede = $this->territorio->crearSede($request->validated());

        return redirect()->route('reparto.configuracion', ['sede' => $sede->id])->with('success', 'Sede registrada correctamente.');
    }

    public function updateSede(GuardarSedeRequest $request, Sede $sede): RedirectResponse
    {
        $this->territorio->actualizarSede($sede, $request->validated());

        return back()->with('success', 'Sede actualizada correctamente.');
    }

    public function toggleSede(Sede $sede): RedirectResponse
    {
        $this->territorio->cambiarEstadoSede($sede);

        return back()->with('success', $sede->refresh()->activo ? 'Sede activada.' : 'Sede desactivada.');
    }

    public function storeZona(GuardarZonaRepartoRequest $request): RedirectResponse
    {
        $zona = $this->territorio->crearZona($request->validated());

        return redirect()->route('reparto.sedes.zonas', $zona->sede_id)->with('success', 'Zona de reparto registrada correctamente.');
    }

    public function updateZona(GuardarZonaRepartoRequest $request, ZonaReparto $zona): RedirectResponse
    {
        $this->territorio->actualizarZona($zona, $request->validated());

        return redirect()->route('reparto.sedes.zonas', $zona->sede_id)->with('success', 'Zona actualizada correctamente.');
    }

    public function toggleZona(ZonaReparto $zona): RedirectResponse
    {
        $this->territorio->cambiarEstadoZona($zona);

        return back()->with('success', $zona->refresh()->activo ? 'Zona activada.' : 'Zona desactivada.');
    }

    public function showSede(Request $request, Sede $sede)
    {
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

        $sedesActivas = Sede::query()->where('activo', true)->orderByDesc('es_principal')->orderBy('nombre')->get();

        return view('pedidos.sede-zonas', compact('sede', 'zonas', 'sedesActivas', 'estado', 'busqueda'));
    }
}
