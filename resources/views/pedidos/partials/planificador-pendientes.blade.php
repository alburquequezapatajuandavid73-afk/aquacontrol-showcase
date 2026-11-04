@php
$categoriasPlanificacion = [
[
'nombre' => 'Principal',
'valor' => $resumenPlanificacion['principal'] ?? null,
'detalle' => 'Cobertura prioritaria',
'clases' => 'border-emerald-200 bg-emerald-50/70 text-emerald-800',
'punto' => 'bg-emerald-500',
],
[
'nombre' => 'Apoyo',
'valor' => $resumenPlanificacion['apoyo'] ?? null,
'detalle' => 'Cobertura secundaria',
'clases' => 'border-sky-200 bg-sky-50/70 text-sky-800',
'punto' => 'bg-sky-500',
],
[
'nombre' => 'Fuera de cobertura',
'valor' => $resumenPlanificacion['misma_sede'] ?? null,
'detalle' => 'Misma sede, otra zona',
'clases' => 'border-amber-200 bg-amber-50/70 text-amber-800',
'punto' => 'bg-amber-500',
],
[
'nombre' => 'Otra sede',
'valor' => $resumenPlanificacion['otra_sede'] ?? null,
'detalle' => 'No compatible con su sede',
'clases' => 'border-rose-200 bg-rose-50/70 text-rose-800',
'punto' => 'bg-rose-500',
],
[
'nombre' => 'Sin clasificar',
'valor' => $resumenPlanificacion['sin_clasificar'] ?? null,
'detalle' => 'Requiere revisión territorial',
'clases' => 'border-slate-200 bg-slate-50 text-slate-700',
'punto' => 'bg-slate-400',
],
];
@endphp

<form
    x-ref="asignacion"
    action="{{ route('pedidos.asignarLote') }}"
    method="POST"
    class="w-full min-w-0 space-y-3">
    @csrf
    <template x-for="id in seleccionados" :key="id">
        <input type="hidden" name="pedidos[]" :value="id">
    </template>

    @if($repartidorSeleccionado)
    <input type="hidden" name="repartidor_id" value="{{ $repartidorSeleccionado->id }}">
    @endif

    {{-- Cabecera compacta: el contexto pesado vive en "Cobertura y opciones". --}}
    <section id="planificador" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <header class="flex items-center gap-2.5 border-b border-slate-100 bg-gradient-to-r from-sky-50 via-white to-indigo-50 px-3.5 py-2.5">
            <span class="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-sky-600 text-white shadow-md shadow-sky-200">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="h-4 w-4" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 6.75V15m6-6v8.25m.503 3.498l4.875-2.437c.381-.19.622-.58.622-1.006V4.82c0-.836-.88-1.38-1.628-1.006l-3.869 1.934c-.317.159-.69.159-1.006 0L9.503 3.252a1.125 1.125 0 00-1.006 0L3.622 5.689A1.125 1.125 0 003 6.695V19.18c0 .836.88 1.38 1.628 1.006l3.869-1.934c.317-.159.69-.159 1.006 0l4.994 2.497c.317.158.69.158 1.006 0z" />
                </svg>
            </span>

            <div class="min-w-0 flex-1">
                <p class="text-[9px] font-black uppercase tracking-[.18em] text-sky-700">Planificador operativo</p>
                <h2 class="truncate text-sm font-black text-slate-900">Crear lote asistido</h2>
            </div>

            <span class="shrink-0 rounded-full bg-white px-2 py-1 text-[9px] font-black text-sky-700 ring-1 ring-sky-100">
                {{ $repartidoresDisponibles->count() }} disponibles
            </span>
        </header>

        <div class="space-y-3 p-3">
            {{-- Selección de repartidor: conserva las tarjetas horizontales originales. --}}
            <div class="space-y-2">
                <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                    <span class="text-[9px] font-black uppercase tracking-wider text-slate-500">
                        Repartidor para el lote
                    </span>

                    <span class="shrink-0 rounded-full bg-emerald-50 px-2 py-0.5 text-[9px] font-black text-emerald-700 ring-1 ring-emerald-100">
                        {{ $repartidoresDisponibles->count() }} habilitado(s)
                    </span>
                </div>

                @if($repartidoresParaPlanificar->isNotEmpty())
                <details class="group/repartidores overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm" @if(!$repartidorSeleccionado) open @endif>
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-2 px-3.5 py-3 text-[10px] font-black uppercase tracking-wide text-slate-600 transition hover:bg-slate-50">
                        <span class="flex min-w-0 items-center gap-2">
                            <span class="truncate">Disponibles ahora</span>
                        </span>
                        <span class="text-slate-400 transition group-open/repartidores:rotate-180" aria-hidden="true">⌄</span>
                    </summary>

                    <div class="space-y-2 border-t border-slate-100 p-3">
                        <label class="relative block">
                            <span class="sr-only">Filtrar repartidor</span>
                            <input
                                type="search"
                                x-model="busquedaRepartidor"
                                placeholder="Filtrar por nombre o sede…"
                                autocomplete="off"
                                class="w-full rounded-xl border-slate-200 py-2 pl-8 text-[11px]">
                            <span class="pointer-events-none absolute left-2.5 top-2 text-slate-400" aria-hidden="true">⌕</span>
                        </label>

                        {{-- Cada repartidor ocupa una fila completa; su contenido queda en horizontal. --}}
                        <div class="max-h-64 space-y-2 overflow-y-auto pr-0.5">
                            @foreach($repartidoresParaPlanificar as $repartidor)
                            @php
                            $disponible = $repartidoresDisponibles->contains(
                            fn ($item) => (int) $item->id === (int) $repartidor->id
                            );
                            $seleccionado = $repartidorSeleccionado
                            && (int) $repartidorSeleccionado->id === (int) $repartidor->id;
                            $carga = (int) ($repartidor->carga_activa ?? 0);
                            $estadoReparto = $repartidor->estadoReparto();
                            $unidadesLote = $repartidor->unidadesEnLotePendiente();
                            $capacidadRepartidor = $repartidor->capacidad_vehiculo_unidades;
                            $cupoRepartidor = $repartidor->cupoRestante();
                            $etiquetaEstado = match ($estadoReparto) {
                            'libre' => 'Libre',
                            'preparando' => 'Preparando lote',
                            'lleno' => 'Lote lleno',
                            'en_ruta' => 'En ruta',
                            default => 'No disponible',
                            };
                            $claseEstado = match ($estadoReparto) {
                            'libre' => 'bg-emerald-100 text-emerald-700',
                            'preparando' => 'bg-sky-100 text-sky-700',
                            'lleno' => 'bg-amber-100 text-amber-800',
                            'en_ruta' => 'bg-indigo-100 text-indigo-700',
                            default => 'bg-slate-200 text-slate-600',
                            };
                            $zonasRepartidor = $repartidor->zonasReparto;
                            $textoBusquedaRepartidor = mb_strtolower(
                            $repartidor->usuario.' '.($repartidor->sede?->nombre ?? '')
                            );
                            @endphp

                            <button
                                type="button"
                                aria-pressed="{{ $seleccionado ? 'true' : 'false' }}"
                                @disabled(!$disponible || $seleccionado)
                                x-show="busquedaRepartidor === '' || @js($textoBusquedaRepartidor).includes(busquedaRepartidor.toLowerCase())"
                                x-on:click="
                                            if (cargandoPlanificacion) return;

                                            cargandoPlanificacion = true;
                                            origenFiltro = 'todos';

                                            const destino = new URL(
                                                @js(route('pedidos.index')),
                                                window.location.origin
                                            );

                                            destino.searchParams.set('estado', @js($estadoActual));
                                            destino.searchParams.set('compatibilidad', 'todos');
                                            destino.searchParams.set('origen', 'todos');
                                            destino.searchParams.set('repartidor_id', @js((string) $repartidor->id));
                                            destino.hash = 'pedidos-pendientes';

                                            window.dispatchEvent(
                                                new CustomEvent('aquavida:planificacion-cambio', {
                                                    detail: destino.toString()
                                                })
                                            );
                                        "
                                class="w-full min-w-0 rounded-xl border p-3 text-left transition
                                            {{ $seleccionado
                                                ? 'border-sky-400 bg-sky-50 ring-2 ring-sky-100'
                                                : 'border-slate-200 bg-white hover:border-sky-300 hover:bg-sky-50/40'
                                            }}
                                            {{ $disponible ? '' : 'cursor-not-allowed opacity-75' }}
                                            disabled:cursor-not-allowed">
                                <div class="flex min-w-0 items-start gap-2.5">
                                    <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl text-[11px] font-black {{ $seleccionado ? 'bg-sky-600 text-white' : 'bg-slate-100 text-slate-600' }}">
                                        {{ mb_strtoupper(mb_substr($repartidor->usuario, 0, 2)) }}
                                    </span>

                                    <div class="min-w-0 flex-1">
                                        <div class="flex min-w-0 items-center justify-between gap-2">
                                            <strong class="truncate text-xs font-black text-slate-900">
                                                {{ $repartidor->usuario }}
                                            </strong>
                                            <span class="shrink-0 rounded-full px-1.5 py-0.5 text-[8px] font-black uppercase {{ $claseEstado }}">
                                                {{ $etiquetaEstado }}
                                            </span>
                                        </div>

                                        <p class="mt-0.5 truncate text-[10px] text-slate-500">
                                            {{ $repartidor->sede?->nombre ?? 'Sin sede' }}
                                            @if($capacidadRepartidor !== null)
                                            · {{ $unidadesLote }}/{{ $capacidadRepartidor }} unid.
                                            @elseif($unidadesLote > 0)
                                            · {{ $unidadesLote }} unid.
                                            @endif
                                            @if($carga > 1)
                                            · {{ $carga }} lotes activos
                                            @endif
                                        </p>

                                        <div class="mt-1.5 flex flex-wrap gap-1">
                                            @forelse($zonasRepartidor as $zona)
                                            <span class="rounded-md bg-slate-100 px-1.5 py-0.5 text-[8px] font-bold text-slate-600">
                                                {{ $zona->nombre }}
                                                <span class="text-slate-400">· {{ strtolower($zona->pivot->prioridad) }}</span>
                                            </span>
                                            @empty
                                            <span class="text-[9px] italic text-slate-400">Sin zonas configuradas</span>
                                            @endforelse
                                        </div>

                                        @if($seleccionado)
                                        <p class="mt-1.5 text-[9px] font-black uppercase text-sky-700">
                                            ✓ Repartidor seleccionado
                                        </p>
                                        @elseif($estadoReparto === 'lleno')
                                        <p class="mt-1.5 text-[9px] font-bold text-amber-700">
                                            Lote lleno · puede iniciar ruta, no recibir más
                                        </p>
                                        @elseif($estadoReparto === 'en_ruta')
                                        <p class="mt-1.5 text-[9px] font-bold text-indigo-700">
                                            Ya inició ruta · no recibe pedidos
                                        </p>
                                        @elseif($estadoReparto === 'no_disponible')
                                        <p class="mt-1.5 text-[9px] font-bold text-slate-500">
                                            No disponible para reparto
                                        </p>
                                        @elseif($estadoReparto === 'preparando')
                                        <p class="mt-1.5 text-[9px] font-bold text-sky-700">
                                            Agregar al lote preparado
                                        </p>
                                        @else
                                        <p class="mt-1.5 text-[9px] font-bold text-slate-400">
                                            Pulsar para seleccionar
                                        </p>
                                        @endif
                                    </div>
                                </div>
                            </button>
                            @endforeach
                        </div>
                    </div>
                </details>
                @else
                <div class="rounded-xl border border-dashed border-slate-200 bg-slate-50 p-4 text-center">
                    <p class="text-xs font-bold text-slate-600">
                        No hay repartidores habilitados y disponibles.
                    </p>
                </div>
                @endif

                <span x-show="!cargandoPlanificacion" class="mt-1 block text-[10px] font-semibold {{ $repartidorSeleccionado && !$repartidorDisponible ? 'text-amber-700' : 'text-slate-500' }}">
                    @if($repartidoresParaPlanificar->isEmpty())
                    No hay repartidores habilitados y disponibles.
                    @elseif($repartidorSeleccionado && !$repartidorDisponible)
                    El repartidor ya inició ruta o su lote está lleno; no puede recibir más pedidos.
                    @elseif($repartidorSeleccionado)
                    Puedes cambiarlo; cobertura, capacidad y selección se recalcularán.
                    @else
                    Selecciona uno para preparar la propuesta del lote.
                    @endif
                </span>

                <span x-cloak x-show="cargandoPlanificacion" class="mt-1 block text-[10px] font-black text-sky-700">
                    Recalculando planificación y pedidos recomendados…
                </span>
            </div>
            @if($repartidorSeleccionado)
            <div class="flex flex-wrap items-center gap-1.5 border-t border-slate-100 pt-3">
                <span class="mr-1 text-[8px] font-black uppercase tracking-wide text-slate-500">Mostrar pedidos</span>

                @foreach(['todos' => 'Todos priorizados', 'compatible' => 'Solo compatibles', 'pago_pendiente' => 'Pagos por verificar', 'sin_clasificar' => 'Sin clasificar'] as $valor => $etiqueta)
                <a
                    href="{{ route('pedidos.index', ['estado' => $estadoActual, 'repartidor_id' => $repartidorSeleccionado->id, 'compatibilidad' => $valor, 'origen' => $origenInicial ?? 'APP_MOVIL']) }}#pedidos-pendientes"
                    class="rounded-md border px-2 py-1 text-[9px] font-black transition {{ ($filtros['compatibilidad'] ?? 'todos') === $valor ? 'border-sky-700 bg-sky-700 text-white' : 'border-slate-200 bg-white text-slate-600 hover:border-sky-300 hover:text-sky-700' }}">
                    {{ $etiqueta }}
                </a>
                @endforeach
            </div>
            @endif

            {{-- Resumen rápido: lo esencial sin abrir el detalle. --}}
            <div class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-[9px] font-black uppercase tracking-wider text-slate-400">Propuesta automática</p>

                    <span class="rounded-md bg-slate-900 px-1.5 py-0.5 text-[9px] font-black text-white">
                        <span x-text="compatibles.filter(item => origenFiltro === 'todos' || item.origen === origenFiltro).length"></span> compatibles
                    </span>
                </div>

                <p class="mt-1 text-sm font-black text-slate-800">
                    <span x-text="seleccionados.length"></span> pedidos
                    · <span x-text="unidadesComprometidas + unidadesSeleccionadas()"></span>{{ $capacidadVehiculo ? ' / '.$capacidadVehiculo : '' }} unidades
                </p>

                <p x-show="unidadesComprometidas > 0" class="mt-0.5 text-[9px] font-bold text-sky-700">
                    <span x-text="unidadesComprometidas"></span> ya comprometidas en el lote preparado
                </p>

                <div x-show="capacidad !== null" class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-slate-200">
                    <div
                        class="h-full rounded-full bg-sky-500 transition-all"
                        :style="`width: ${capacidad ? Math.min(100, Math.round(((unidadesComprometidas + unidadesSeleccionadas()) / capacidad) * 100)) : 0}%`"></div>
                </div>
            </div>
            {{-- Todo el contexto operativo, plegado para no robar espacio a los pedidos. --}}
            <details class="group/opciones overflow-hidden rounded-xl border border-slate-200 bg-white" @if(!$repartidorSeleccionado) open @endif>
                <summary class="flex cursor-pointer list-none items-center justify-between gap-2 px-3 py-2.5 text-[10px] font-black uppercase tracking-wide text-slate-600 transition hover:bg-slate-50">
                    Cobertura y opciones
                    <span class="text-slate-400 transition group-open/opciones:rotate-180" aria-hidden="true">⌄</span>
                </summary>

                <div class="space-y-3 border-t border-slate-100 p-3">
                    {{-- Compatibilidad con el repartidor elegido. --}}
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-[9px] font-black uppercase tracking-wider text-slate-500">Compatibilidad</h3>
                            <span class="text-[9px] text-slate-400">Con el repartidor</span>
                        </div>

                        <div class="mt-2 flex flex-wrap gap-1.5">
                            @foreach($categoriasPlanificacion as $categoria)
                            <div title="{{ $categoria['detalle'] }}" class="inline-flex min-w-0 items-center gap-1.5 rounded-lg border px-2 py-1 text-[10px] {{ $categoria['clases'] }} {{ $repartidorSeleccionado ? '' : 'opacity-60' }}">
                                <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $categoria['punto'] }}"></span>
                                <span class="min-w-0 truncate font-semibold">{{ $categoria['nombre'] }}</span>
                                <strong class="text-[11px]">{{ $categoria['valor'] ?? '—' }}</strong>
                            </div>
                            @endforeach
                        </div>
                    </div>

                    @if($repartidorSeleccionado)
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[9px] font-black uppercase tracking-wider text-slate-500">Cobertura asignada</span>
                            <span class="rounded-full px-2 py-0.5 text-[8px] font-black {{ $repartidorDisponible ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">
                                {{ $repartidorDisponible ? 'Puede recibir pedidos' : 'No puede recibir pedidos' }}
                            </span>
                        </div>

                        <p class="mt-1 break-words text-[10px] font-semibold leading-4 text-slate-600">
                            {{ $repartidorSeleccionado->zonasReparto->map(fn ($zona) => $zona->nombre.' ('.strtolower($zona->pivot->prioridad).')')->join(', ') ?: 'Sin zonas configuradas' }}
                        </p>
                    </div>
                    @else
                    <div class="rounded-xl border border-dashed border-slate-200 bg-slate-50 p-3">
                        <p class="text-xs font-bold text-slate-700">Selecciona un repartidor</p>
                        <p class="mt-0.5 text-[10px] text-slate-500">La propuesta se calculará según su cobertura y capacidad.</p>
                    </div>
                    @endif

                    <label class="block">
                        <span class="mb-1 block text-[9px] font-black uppercase tracking-wider text-slate-400">Vehículo</span>
                        <input
                            name="vehiculo_placa"
                            maxlength="15"
                            value="{{ $repartidorSeleccionado?->vehiculo_placa_predeterminada }}"
                            placeholder="Sin placa asignada"
                            @disabled(!$repartidorSeleccionado)
                            class="w-full rounded-xl border-slate-200 bg-white py-2 text-xs font-bold uppercase text-slate-800 placeholder:text-slate-400 disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-400">
                    </label>

                    <button
                        type="button"
                        x-on:click="seleccionarSugeridos()"
                        @disabled(!$repartidorSeleccionado)
                        class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-[10px] font-black text-slate-600 transition hover:border-sky-300 hover:text-sky-700 disabled:cursor-not-allowed disabled:opacity-40">
                        Restaurar sugerencia
                    </button>

                    
                </div>
            </details>

            <p class="text-[10px] leading-4 text-slate-500">
                @if($repartidorSeleccionado)
                Revisa la propuesta y modifica la selección de pedidos antes de asignar.
                @else
                Selecciona un repartidor para habilitar la propuesta y la asignación.
                @endif
            </p>
        </div>
    </section>


</form>