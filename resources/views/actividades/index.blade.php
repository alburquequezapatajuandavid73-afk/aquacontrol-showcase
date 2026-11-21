<x-app-layout>
    <div class="space-y-6">
        <header class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <p class="page-kicker">Administración · Auditoría</p>
                <h1 class="page-title">Actividades</h1>
                <p class="page-subtitle">Cambios y operaciones relevantes con actor, sede y valores anteriores y nuevos.</p>
            </div>
            <span class="status-pill status-neutral self-start lg:self-auto">{{ $actividades->total() }} evento(s)</span>
        </header>

        <section class="surface overflow-hidden">
            <form method="GET" action="{{ route('actividades.index') }}" class="grid gap-4 p-5 lg:grid-cols-[minmax(210px,0.8fr)_170px_150px_150px_minmax(240px,1.2fr)_auto] lg:items-end">
                <div>
                    <label for="sede_id" class="field-label">Sede</label>
                    <select id="sede_id" name="sede_id" class="w-full" @disabled(! $puedeCambiarSede)>
                        @if($puedeCambiarSede)
                            <option value="">Todas las sedes</option>
                            @foreach($sedes as $sede)
                                <option value="{{ $sede->id }}" @selected($sedeSeleccionada?->id === $sede->id)>{{ $sede->nombre }}</option>
                            @endforeach
                        @else
                            <option>{{ $sedes->first()?->nombre ?? 'Sin sede' }}</option>
                        @endif
                    </select>
                </div>
                <div>
                    <label for="tipo" class="field-label">Tipo</label>
                    <select id="tipo" name="tipo" class="w-full">
                        <option value="">Todos</option>
                        @foreach($tipos as $tipo)
                            <option value="{{ $tipo }}" @selected(($filtros['tipo'] ?? null) === $tipo)>{{ $tipo }}</option>
                        @endforeach
                    </select>
                </div>
                <div><label for="desde" class="field-label">Desde</label><input id="desde" name="desde" type="date" value="{{ $filtros['desde'] ?? '' }}" class="w-full"></div>
                <div><label for="hasta" class="field-label">Hasta</label><input id="hasta" name="hasta" type="date" value="{{ $filtros['hasta'] ?? '' }}" class="w-full"></div>
                <div><label for="buscar" class="field-label">Buscar</label><input id="buscar" name="buscar" type="search" value="{{ $filtros['buscar'] ?? '' }}" maxlength="120" placeholder="Evento o descripción" class="w-full"></div>
                <div class="flex gap-2">
                    <button class="btn-primary flex-1 justify-center">Filtrar</button>
                    @if(request()->hasAny(['tipo', 'sede_id', 'buscar', 'desde', 'hasta']))
                        <a href="{{ route('actividades.index') }}" class="btn-secondary" aria-label="Limpiar filtros">×</a>
                    @endif
                </div>
            </form>
        </section>

        <section class="surface overflow-hidden">
            <div class="surface-header">
                <div>
                    <h2 class="text-base font-black text-slate-900">Bitácora de cambios</h2>
                    <p class="mt-1 text-xs text-slate-500">No se registran lecturas: solo altas, ediciones, activaciones y operaciones sensibles.</p>
                </div>
                @if($sedeSeleccionada)
                    <span class="status-pill status-info">{{ $sedeSeleccionada->nombre }}</span>
                @elseif(! $puedeCambiarSede)
                    <span class="status-pill status-info">{{ $sedes->first()?->nombre ?? 'Sin sede' }}</span>
                @endif
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[900px]">
                    <thead class="bg-slate-50">
                        <tr class="text-left text-[11px] font-black uppercase tracking-wider text-slate-500">
                            <th class="px-5 py-3.5">Fecha</th>
                            <th class="px-5 py-3.5">Tipo</th>
                            <th class="px-5 py-3.5">Evento</th>
                            <th class="px-5 py-3.5">Sede</th>
                            <th class="px-5 py-3.5">Actor</th>
                            <th class="px-5 py-3.5">Cambios</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($actividades as $actividad)
                            <tr class="align-top">
                                <td class="whitespace-nowrap px-5 py-4 text-sm text-slate-600">
                                    {{ $actividad->created_at?->timezone('America/Lima')->format('d/m/Y H:i') }}
                                </td>
                                <td class="px-5 py-4"><span class="status-pill status-neutral">{{ $actividad->tipo }}</span></td>
                                <td class="px-5 py-4">
                                    <p class="text-sm font-bold text-slate-900">{{ $actividad->titulo }}</p>
                                    <p class="mt-1 max-w-xl whitespace-pre-line text-xs text-slate-500">{{ $actividad->descripcion }}</p>
                                </td>
                                <td class="px-5 py-4 text-sm text-slate-600">{{ $actividad->sede?->nombre ?? 'Sin sede' }}</td>
                                <td class="px-5 py-4 text-sm text-slate-600">{{ $actividad->user?->usuario ?? 'Sistema' }}</td>
                                <td class="px-5 py-4 text-xs text-slate-500">
                                    @if($actividad->datos_anteriores || $actividad->datos_nuevos)
                                        @if($actividad->datos_anteriores)
                                            <p><span class="font-black text-slate-600">Antes:</span> {{ collect($actividad->datos_anteriores)->map(fn ($valor, $campo) => $campo.'='.(is_scalar($valor) || $valor === null ? ($valor ?? 'vacío') : json_encode($valor)))->implode('; ') }}</p>
                                        @endif
                                        @if($actividad->datos_nuevos)
                                            <p class="mt-1"><span class="font-black text-slate-600">Después:</span> {{ collect($actividad->datos_nuevos)->map(fn ($valor, $campo) => $campo.'='.(is_scalar($valor) || $valor === null ? ($valor ?? 'vacío') : json_encode($valor)))->implode('; ') }}</p>
                                        @endif
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-12 text-center text-sm text-slate-500">No hay actividad para los filtros seleccionados.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($actividades->hasPages())
                <div class="border-t border-slate-100 px-5 py-4">{{ $actividades->links() }}</div>
            @endif
        </section>
    </div>
</x-app-layout>
