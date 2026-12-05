@php

$asignable = in_array($estadoActual, ['pendiente', 'reprogramacion_pendiente'], true);

$vistaPorLotes = in_array($estadoActual, ['asignado', 'en_ruta', 'entregado'], true);

$urlMapa = route('pedidos.index', ['estado' => 'en_ruta', 'vista' => 'mapa']);

$grupos = $vistaPorLotes

? $pedidos->getCollection()->groupBy(fn($pedido) => $pedido->delivery?->reparto_lote_id ? 'lote-'.$pedido->delivery->reparto_lote_id : 'pedido-'.$pedido->id)

: ($asignable

? (function () use ($pedidos, $clasificacionesPedidos, $repartidorSeleccionado) {
$coleccion = $pedidos->getCollection();

// Sin repartidor se mantiene la agrupación territorial completa.
if (! $repartidorSeleccionado) {
return $coleccion->groupBy(fn($pedido) => $pedido->zona_reparto_id ? 'zona-'.$pedido->zona_reparto_id : 'sin-clasificar');
}

$categoria = fn($pedido): ?string => $clasificacionesPedidos[$pedido->id] ?? null;

// 1) Comprobantes por verificar: primero, porque bloquean la asignación.
$pagoPendiente = $coleccion->filter(fn($pedido) => $pedido->bloqueadoPorRevisionPago())->values();

$restantes = $coleccion->reject(fn($pedido) => $pedido->bloqueadoPorRevisionPago());

// 2) Solo pedidos de las zonas configuradas del repartidor. El resto
// (misma sede fuera de cobertura u otra sede) queda fuera de esta bandeja.
$compatibles = $restantes->filter(fn($pedido) => in_array($categoria($pedido), [
\App\Services\PlanificacionRepartoService::ZONA_PRINCIPAL,
\App\Services\PlanificacionRepartoService::ZONA_APOYO,
], true));

// 3) Sin clasificar al final: el administrador decide aceptar o descartar.
$sinClasificar = $restantes->filter(
fn($pedido) => $categoria($pedido) === \App\Services\PlanificacionRepartoService::SIN_CLASIFICAR
)->values();

$grupos = collect();

if ($pagoPendiente->isNotEmpty()) {
$grupos->put('pago-pendiente', $pagoPendiente);
}

$grupos = $grupos->merge(
$compatibles->groupBy(fn($pedido) => 'zona-'.$pedido->zona_reparto_id)
);

if ($sinClasificar->isNotEmpty()) {
$grupos->put('sin-clasificar', $sinClasificar);
}

return $grupos;
})()

: collect(['pedidos' => $pedidos->getCollection()]));

$capacidadVehiculo = $repartidorSeleccionado?->capacidad_vehiculo_unidades;

$repartidorDisponible = $repartidorSeleccionado

? $repartidoresDisponibles->contains(fn($item) => (int)$item->id === (int)$repartidorSeleccionado->id)

: false;

$cantidadFiltrosAvanzados = collect([

$filtros['sede_id'] ?? null,

$filtros['zona_id'] ?? null,

!$asignable ? ($filtros['repartidor_id'] ?? null) : null,

])->filter(fn($valor) => filled($valor))->count();

$repartidoresParaPlanificar = $repartidoresDisponibles;

if ($repartidorSeleccionado && !$repartidoresParaPlanificar->contains('id', $repartidorSeleccionado->id)) {

$repartidoresParaPlanificar = $repartidoresParaPlanificar->prepend($repartidorSeleccionado);

}

$origenInicial = in_array(request()->query('origen'), ['APP_MOVIL', 'POS', 'todos'], true)
? (string) request()->query('origen')
: ($repartidorSeleccionado ? 'todos' : 'APP_MOVIL');

$origenesPedidos = $pedidos->getCollection()->mapWithKeys(
fn($pedido) => [(int) $pedido->id => $pedido->origen ?: \App\Models\Pedido::ORIGEN_APP_MOVIL]
);

$totalApp = $pedidos->getCollection()->filter(
fn($pedido) => ($pedido->origen ?: \App\Models\Pedido::ORIGEN_APP_MOVIL) === \App\Models\Pedido::ORIGEN_APP_MOVIL
)->count();

$totalPos = $pedidos->getCollection()->filter(
fn($pedido) => $pedido->origen === \App\Models\Pedido::ORIGEN_POS
)->count();

$totalTodos = $pedidos->getCollection()->count();

$cargaPorRepartidor = $repartidores->keyBy('id');

$compatiblesPlanificacion = collect($compatiblesPlanificacion)->map(function ($item) use ($origenesPedidos) {
$item['origen'] = $origenesPedidos[(int) ($item['id'] ?? 0)] ?? null;

return $item;
})->all();

$sugerencias = collect($sugerencias)->map(function ($item) use ($origenesPedidos) {
$item['origen'] = $origenesPedidos[(int) ($item['id'] ?? 0)] ?? null;

return $item;
})->all();

@endphp

<x-app-layout>

    @push('head')
        {{-- pedidos.index contiene data-reparto-map (Leaflet): recarga completa para reinicializar el mapa. --}}
        <meta name="turbo-visit-control" content="reload">
    @endpush

    <x-slot name="header">

        <h2 class="text-xl font-semibold text-slate-800">Centro de reparto</h2>

    </x-slot>

    @if($vistaMapa)
    <div
        class="fixed inset-0 z-[9999] flex flex-col bg-slate-950 text-white"
        x-data
        x-init="document.body.classList.add('overflow-hidden')">
        <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-white/10 bg-slate-900 px-4 sm:px-6">
            <div class="flex min-w-0 items-center gap-3">
                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-cyan-400 text-slate-950 shadow-lg shadow-cyan-950/30">
                    <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-cyan-400 text-menu shadow-lg shadow-cyan-950/20">
                        @if($empresaGlobal?->icono_marca)
                        <img src="{{ asset('storage/' . $empresaGlobal->icono_marca) }}" alt="" class="h-full w-full rounded-xl object-cover">
                        @else
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                            <path d="M12 2.2S5.1 9.4 5.1 14.4a6.9 6.9 0 0 0 13.8 0C18.9 9.4 12 2.2 12 2.2Zm0 16.4a4.2 4.2 0 0 1-4.18-3.8c1.1.73 2.42 1.15 3.84 1.15 1.7 0 3.27-.61 4.49-1.63v.08A4.2 4.2 0 0 1 12 18.6Z" />
                        </svg>
                        @endif
                    </span>
                </span>

                <div class="min-w-0">
                    <p class="text-[9px] font-black uppercase tracking-[.2em] text-cyan-300">Seguimiento operativo</p>
                    <h1 class="truncate text-sm font-black text-white sm:text-base">Mapa de rutas activas</h1>
                </div>
            </div>

            <div class="flex shrink-0 items-center gap-2">
                <form method="GET" action="{{ route('pedidos.index') }}" class="hidden sm:block">
                    <input type="hidden" name="vista" value="mapa">
                    <label class="sr-only" for="mapa-sede">Sede</label>
                    <select
                        id="mapa-sede"
                        name="sede_id"
                        onchange="this.form.submit()"
                        class="rounded-lg border-white/10 bg-white/10 py-1.5 pl-2 pr-7 text-[11px] font-bold text-white focus:border-cyan-400 focus:ring-cyan-400">
                        <option value="" class="text-slate-900">Todas las sedes</option>
                        @foreach($sedes as $sede)
                        <option value="{{ $sede->id }}" @selected(($filtros['sede_id'] ?? null)==$sede->id) class="text-slate-900">
                            {{ $sede->nombre }}
                        </option>
                        @endforeach
                    </select>
                </form>

                <a href="{{ route('pedidos.index') }}" class="hidden rounded-lg border border-white/15 bg-white/5 px-3 py-1.5 text-[10px] font-black text-slate-200 transition hover:bg-white/10 sm:inline-flex">
                    Centro de reparto
                </a>

                <button type="button" onclick="window.close()" class="hidden rounded-lg border border-white/15 bg-white/5 px-3 py-1.5 text-[10px] font-black text-slate-200 transition hover:bg-white/10 sm:inline-flex">
                    Cerrar ventana
                </button>
            </div>
        </header>

        <div
            data-reparto-map
            data-endpoint="{{ route('pedidos.mapa') }}"
            data-tiles-url="{{ config('reparto.mapa.tiles_url') }}"
            data-attribution="{{ config('reparto.mapa.attribution') }}"
            data-refresh="{{ config('reparto.mapa.actualizacion_segundos', 60) }}"
            data-sede="{{ $filtros['sede_id'] ?? '' }}"
            data-repartidor="{{ $filtros['repartidor_id'] ?? '' }}"
            class="flex min-h-0 flex-1 flex-col lg:grid lg:grid-cols-[380px_1fr]">
            <aside class="order-2 flex min-h-0 flex-col border-t border-white/10 bg-slate-900/80 lg:order-1 lg:border-r lg:border-t-0">
                <div class="border-b border-white/10 p-4">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-[10px] font-black uppercase tracking-[.16em] text-slate-300">Rutas en vivo</h2>
                        <strong data-map-summary class="text-[10px] font-black text-cyan-300">Consultando…</strong>
                    </div>

                    <div class="mt-2 flex items-center justify-between gap-2">
                        <span data-map-status class="truncate text-[10px] text-slate-400">Preparando mapa…</span>
                        <button type="button" data-map-refresh class="shrink-0 rounded-lg border border-white/10 bg-white/5 px-2.5 py-1 text-[9px] font-black text-cyan-300 transition hover:bg-white/10">
                            Actualizar
                        </button>
                    </div>
                </div>

                <div data-map-list class="min-h-0 flex-1 space-y-2 overflow-y-auto p-3"></div>

                <div class="border-t border-white/10 p-3">
                    <p class="text-[9px] font-black uppercase tracking-wider text-slate-400">Leyenda</p>
                    <div class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1.5 text-[9px] text-slate-400">
                        <span class="inline-flex items-center gap-1.5"><i class="h-2 w-2 rounded-full bg-emerald-400"></i> Reciente</span>
                        <span class="inline-flex items-center gap-1.5"><i class="h-2 w-2 rounded-full bg-amber-400"></i> Atrasado</span>
                        <span class="inline-flex items-center gap-1.5"><i class="h-2 w-2 rounded-full bg-rose-500"></i> Sin señal</span>
                        <span class="inline-flex items-center gap-1.5"><i class="h-2 w-2 rounded-full border border-blue-400 bg-white"></i> Destino</span>
                    </div>
                    <p class="mt-2 text-[9px] leading-3 text-slate-500">Mapa © OpenStreetMap. El círculo representa la precisión aproximada del dispositivo.</p>
                </div>
            </aside>

            <div class="relative order-1 h-[55dvh] shrink-0 lg:order-2 lg:h-auto lg:min-h-0">
                <div data-map-canvas class="h-full w-full" role="application" aria-label="Mapa de rutas de reparto"></div>

                <button type="button" data-map-fit class="absolute right-4 top-4 z-[500] rounded-xl bg-white px-3 py-2 text-[10px]   shadow-lg transition hover:bg-cyan-50" class="hidden rounded-lg border border-white/15 bg-white/5 px-3 py-1.5 text-[10px] font-black text-slate-200 transition hover:bg-white/10 sm:inline-flex">
                    Ajustar rutas
                </button>

                <div class="pointer-events-none absolute bottom-4 left-4 z-[500] rounded-xl bg-slate-950/80 px-3 py-2 text-[9px] font-bold text-white shadow-lg backdrop-blur">
                    <span class="inline-flex items-center gap-1.5"><i class="h-2 w-2 rounded-full bg-cyan-400"></i> Repartidor</span>
                    <span class="ml-3 inline-flex items-center gap-1.5"><i class="h-2 w-2 rounded-full border border-blue-400 bg-white"></i> Destino pendiente</span>
                </div>
            </div>
        </div>
    </div>
    @else
    <div
        data-aquavida-panel
        data-repartidor-id="{{ $repartidorSeleccionado?->id ?? '' }}"
        class="min-h-screen bg-slate-50 py-8 w-full min-w-0" x-data="{

        seleccionados: [],

        compatibles: {{ Illuminate\Support\Js::from($compatiblesPlanificacion) }},

        sugeridos: {{ Illuminate\Support\Js::from($sugerencias) }},

        capacidad: {{ Illuminate\Support\Js::from($capacidadVehiculo) }},

        unidadesComprometidas: {{ (int) ($unidadesComprometidas ?? 0) }},

        autoseleccionar: {{ $repartidorSeleccionado && $repartidorDisponible ? 'true' : 'false' }},

        confirmar: false,

        enviando: false,

        cargandoPlanificacion: false,

        detalle: null,

        comprobante: null,

        cancelar: null,

        origenFiltro: @js($origenInicial ?? 'APP_MOVIL'),

        origenes: {{ Illuminate\Support\Js::from($origenesPedidos) }},

        totalApp: {{ $totalApp }},

        totalPos: {{ $totalPos }},

        totalTodos: {{ $totalTodos }},

        busquedaRepartidor: '',

        hayRepartidor: {{ $repartidorSeleccionado ? 'true' : 'false' }},

        repartidorDisponible: {{ $repartidorSeleccionado && $repartidorDisponible ? 'true' : 'false' }},

        conLote: {{ $repartidorSeleccionado && $repartidorSeleccionado->lotePendiente ? 'true' : 'false' }},

        repartidorNombre: @js($repartidorSeleccionado?->usuario),

        elegirRepartidor() {
            document.getElementById('planificador')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            this.$nextTick(() => this.$refs.selectRepartidor?.focus());
        },

        asignarLote() {
            if (!this.hayRepartidor) {
                this.elegirRepartidor();
                return;
            }

            if (!this.repartidorDisponible || this.seleccionados.length === 0) {
                return;
            }

            this.confirmar = true;
        },

        unidadesSeleccionadas() {
    return this.compatibles
        .filter(item =>
            this.seleccionados.includes(Number(item.id))
        )
        .reduce(
            (total, item) => total + Number(item.unidades || 0),
            0
        );
},

seleccionarSugeridos() {
    let usadas = Number(this.unidadesComprometidas || 0);
    const seleccion = [];

    this.sugeridos.forEach(item => {
        const id = Number(item.id);
        const unidades = Number(item.unidades || 0);

        if (!Number.isFinite(id) || id <= 0) {
            return;
        }

        if (this.origenFiltro !== 'todos' && item.origen !== this.origenFiltro) {
            return;
        }

        if (
            this.capacidad === null ||
            usadas + unidades <= Number(this.capacidad)
        ) {
            seleccion.push(id);
            usadas += unidades;
        }
    });

    this.seleccionados = seleccion;
},

cambiarOrigen(valor) {
    this.origenFiltro = valor;
    this.seleccionados = this.seleccionados.filter(
        id => valor === 'todos' || this.origenes[id] === valor
    );
}

    }" x-init="
        if (autoseleccionar) $nextTick(() => seleccionarSugeridos());
        $watch('origenFiltro', () => {
            seleccionados = seleccionados.filter(id => origenFiltro === 'todos' || origenes[id] === origenFiltro);
        });
    ">

        <div class="mx-auto w-full min-w-0 max-w-[1700px] space-y-5 px-4 sm:px-6 lg:px-8">

            @if($asignable)
            <header class="surface p-4 sm:p-5">
                <div class="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
                    <div class="flex min-w-0 items-start gap-3">
                        <span class="grid h-11 w-11 shrink-0 place-items-center rounded-2xl bg-slate-900 text-cyan-300 shadow-lg shadow-slate-200">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="h-6 w-6" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 18.75a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 01-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 00-3.213-9.193 2.056 2.056 0 00-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 00-10.026 0 1.106 1.106 0 00-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12" />
                            </svg>
                        </span>

                        <div class="min-w-0">
                            <p class="text-[10px] font-black uppercase tracking-[.2em] text-sky-600">Operación de última milla</p>
                            <h1 class="mt-0.5 text-xl font-black tracking-tight text-slate-900 sm:text-2xl">Centro de asignación</h1>
                            <p class="mt-0.5 text-sm text-slate-500">Pedidos enviados desde la app móvil, listos para asignar a un repartidor.</p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <div class="rounded-xl border px-3 py-2 text-[11px] font-black {{ $sedeOperativa ? 'border-sky-200 bg-sky-50 text-sky-800' : 'border-amber-200 bg-amber-50 text-amber-800' }}">
                            <span class="block text-[8px] uppercase tracking-[.16em] opacity-70">Sede operativa</span>
                            <span class="mt-0.5 block">{{ $sedeOperativa?->nombre ?? 'Pendiente de asignar' }}</span>
                        </div>

                        <a href="{{ route('pedidos.incidencias') }}" class="inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-black text-rose-700 transition hover:bg-rose-100">
                            <span aria-hidden="true">!</span>
                            Incidencias
                        </a>

                        <button type="button" onclick="window.open('{{ $urlMapa }}', '_blank', 'noopener')" class="btn-secondary justify-center whitespace-nowrap">
                            <span aria-hidden="true">◉</span>
                            Ver mapa
                        </button>

                        @if(Auth::user()?->puedeAdministrarTerritorio())
                        <a href="{{ route('empresa.sedes.index') }}" class="btn-secondary justify-center whitespace-nowrap">
                            <span aria-hidden="true">⚙</span>
                            Sucursales y zonas
                        </a>
                        @endif
                    </div>
                </div>
            </header>
            @else
            <header class="surface p-4 sm:p-5">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <p class="text-[10px] font-black uppercase tracking-[.2em] text-sky-600">Bandeja de reparto</p>
                        <h1 class="mt-0.5 text-xl font-black tracking-tight text-slate-900">
                            @if($estadoActual === 'cancelado')
                            Pedidos descartados
                            @else
                            {{ \App\Support\EtiquetaOperacion::de($estadoActual) }}
                            @endif
                        </h1>
                        <p class="mt-0.5 max-w-2xl text-sm text-slate-500">
                            @if($estadoActual === 'cancelado')
                            Pedidos anulados con motivo registrado. Se conservan para auditoría y seguimiento financiero.
                            @else
                            {{ number_format($pedidos->total()) }} pedido(s) en esta bandeja. Cambia de estado desde el resumen superior.
                            @endif
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('pedidos.index') }}" class="btn-primary justify-center whitespace-nowrap">
                            <span aria-hidden="true">←</span>
                            Volver a asignación
                        </a>

                        <a href="{{ route('pedidos.incidencias') }}" class="inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-black text-rose-700 transition hover:bg-rose-100">
                            <span aria-hidden="true">!</span>
                            Incidencias
                        </a>

                        <button type="button" onclick="window.open('{{ $urlMapa }}', '_blank', 'noopener')" class="btn-secondary justify-center whitespace-nowrap">
                            <span aria-hidden="true">◉</span>
                            Ver mapa
                        </button>
                    </div>
                </div>
            </header>
            @endif

            @unless($vistaMapa)
            @include('pedidos.partials.resumen-general-peiddos', ['modoResumen' => 'asignacion'])

            @if($asignable)
            <div class="flex flex-col gap-2 rounded-2xl border border-slate-200 bg-white p-2 shadow-sm sm:flex-row sm:items-center sm:justify-between">
                <div class="flex flex-wrap items-center gap-1.5">
                    <span class="px-2 text-[9px] font-black uppercase tracking-wider text-slate-400">Origen</span>

                    <button type="button" @click="cambiarOrigen('APP_MOVIL')" :class="origenFiltro==='APP_MOVIL' ? 'bg-slate-900 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100'" class="rounded-lg px-3 py-1.5 text-[10px] font-black transition">
                        App móvil <span class="ml-1 tabular-nums opacity-70" x-text="totalApp"></span>
                    </button>

                    <button type="button" @click="cambiarOrigen('todos')" :class="origenFiltro==='todos' ? 'bg-slate-900 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100'" class="rounded-lg px-3 py-1.5 text-[10px] font-black transition">
                        Todos <span class="ml-1 tabular-nums opacity-70" x-text="totalTodos"></span>
                    </button>

                    <button type="button" @click="cambiarOrigen('POS')" :class="origenFiltro==='POS' ? 'bg-slate-900 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100'" class="rounded-lg px-3 py-1.5 text-[10px] font-black transition">
                        POS <span class="ml-1 tabular-nums opacity-70" x-text="totalPos"></span>
                    </button>
                </div>

                <p class="px-2 text-[10px] font-semibold text-slate-400">
                    Mostrando <span class="font-black text-slate-700" x-text="origenFiltro==='APP_MOVIL' ? totalApp : (origenFiltro==='POS' ? totalPos : totalTodos)"></span> pedido(s) en esta página.
                </p>
            </div>
            @endif





            @if($errors->any())<div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-bold text-rose-800">@foreach($errors->all() as $error)<p>• {{ $error }}</p>@endforeach</div>@endif

            <details class="group rounded-2xl border border-slate-200 bg-white shadow-sm" @if($buscar !=='' || $cantidadFiltrosAvanzados> 0) open @endif>

                <summary class="flex cursor-pointer list-none items-center justify-between gap-4 px-4 py-3 text-sm font-black text-slate-700 transition hover:bg-slate-50">

                    <span class="flex min-w-0 items-center gap-3">

                        <span class="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-slate-100 text-slate-500">

                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="h-4 w-4" aria-hidden="true">

                                <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35m0 0A7.5 7.5 0 106.044 6.044 7.5 7.5 0 0016.65 16.65z" />

                            </svg>

                        </span>

                        <span class="truncate">Buscar o filtrar pedidos</span>

                        @if($buscar !== '' || $cantidadFiltrosAvanzados > 0)

                        <span class="rounded-full bg-sky-100 px-2 py-1 text-[9px] font-black text-sky-700">Filtros activos</span>

                        @endif

                    </span>

                    <span class="text-xs text-slate-400 transition group-open:rotate-180">⌄</span>

                </summary>

                <form method="GET"

                    action="{{ route('pedidos.index') }}"

                    class="grid gap-3 border-t border-slate-100 p-4 md:grid-cols-2 xl:grid-cols-[minmax(260px,1.5fr)_1fr_1fr_auto] xl:items-end">

                    <input type="hidden" name="estado" value="{{ $estadoActual }}">

                    @if($asignable)
                    <input type="hidden" name="origen" :value="origenFiltro">
                    @endif

                    @if($asignable && $repartidorSeleccionado)

                    <input type="hidden" name="repartidor_id"

                        value="{{ $repartidorSeleccionado->id }}">

                    <input type="hidden" name="compatibilidad"

                        value="{{ $filtros['compatibilidad'] ?? 'todos' }}">

                    @endif

                    {{-- Búsqueda automática con una pequeña pausa al escribir --}}

                    <label>

                        <span class="mb-1 block text-[10px] font-black uppercase tracking-wider text-slate-500">

                            Pedido o cliente

                        </span>

                        <input

                            type="search"

                            name="buscar"

                            value="{{ $buscar }}"

                            placeholder="Código, cliente, teléfono o dirección"

                            autocomplete="off"

                            class="w-full rounded-xl border-slate-200 text-sm"

                            x-on:input.debounce.500ms="$el.form.requestSubmit()">

                    </label>

                    {{-- Sede --}}
<label>
    <span class="mb-1 block text-[10px] font-black uppercase tracking-wider text-sky-700">
        Sede
    </span>

    <select
        name="sede_id"
        style="color-scheme: dark;"
        class="w-full rounded-xl border border-sky-200 bg-slate-900 px-3 py-2 text-sm font-semibold text-white shadow-sm transition focus:border-sky-400 focus:outline-none focus:ring-2 focus:ring-sky-100"
        x-on:change="
            const zona = $el.form.querySelector('[name=zona_id]');
            if (zona) zona.value = '';
            $el.form.requestSubmit();
        ">

        <option value="" class="bg-slate-900 text-white">Todas las sedes</option>

        @foreach($sedes as $sede)
            <option value="{{ $sede->id }}"
                class="bg-slate-900 text-white"
                @selected(($filtros['sede_id'] ?? null) === $sede->id)>
                {{ $sede->nombre }}
            </option>
        @endforeach
    </select>
</label>

                    {{-- Zona --}}

                    <label>

                        <span class="mb-1 block text-[10px] font-black uppercase text-slate-500">

                            Zona

                        </span>

                        <select

                            name="zona_id"

                            class="w-full rounded-xl border-slate-200 text-sm"

                            x-on:change="$el.form.requestSubmit()">

                            <option value="">Todas las zonas</option>

                            @foreach($zonas as $zona)

                            <option value="{{ $zona->id }}"

                                @selected(($filtros['zona_id'] ?? null)===$zona->id)>

                                {{ $zona->nombre }}

                            </option>

                            @endforeach

                        </select>

                    </label>

                    {{-- Repartidor: se mantiene oculto en estados asignables --}}

                    @unless($asignable)

                    <label>

                        <span class="mb-1 block text-[10px] font-black uppercase text-slate-500">

                            Repartidor

                        </span>

                        <select

                            name="repartidor_id"

                            class="w-full rounded-xl border-slate-200 text-sm"

                            x-on:change="$el.form.requestSubmit()">

                            <option value="">Todos los repartidores</option>

                            @foreach($repartidores as $repartidor)

                            <option value="{{ $repartidor->id }}"

                                @selected(($filtros['repartidor_id'] ?? null)===$repartidor->id)>

                                {{ $repartidor->usuario }}

                            </option>

                            @endforeach

                        </select>

                    </label>

                    @endunless

                    {{-- Indicador informativo, sin botones de aplicar o limpiar --}}

                    <div class="flex items-center text-xs text-slate-400 md:col-span-2 xl:col-span-1">

                        <span>

                            <span aria-hidden="true">⌕</span>

                            Los filtros se aplican automáticamente.

                        </span>

                    </div>

                </form>

            </details>
            @endunless


            @unless($vistaMapa)
            @if($vistaPorLotes)

            <section class="flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white px-5 py-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">

                <div>

                    <p class="text-[10px] font-black uppercase tracking-[.16em] {{ $estadoActual === 'entregado' ? 'text-emerald-700' : ($estadoActual === 'en_ruta' ? 'text-sky-700' : 'text-violet-700') }}">Bandeja organizada por lotes</p>

                    <h2 class="mt-1 font-black text-slate-900">{{ $estadoActual === 'entregado' ? 'Historial de lotes completados' : ($estadoActual === 'en_ruta' ? 'Lotes actualmente en ruta' : 'Lotes preparados para reparto') }}</h2>

                    <p class="mt-1 text-xs font-semibold text-slate-500">Selecciona un lote para consultar todos sus pedidos, clientes, productos y destinos.</p>

                </div>

                <div class="flex shrink-0 items-center gap-2 text-xs font-black">

                    <span class="rounded-xl bg-slate-100 px-3 py-2 text-slate-700">{{ $grupos->count() }} lote(s) en esta página</span>

                    <span class="rounded-xl bg-slate-900 px-3 py-2 text-white">{{ $pedidos->count() }} pedido(s)</span>

                </div>

            </section>

            @endif

            <div class="{{ $asignable ? 'grid min-w-0 gap-5 xl:grid-cols-[minmax(0,1fr)_320px] 2xl:grid-cols-[minmax(0,1fr)_344px]' : '' }}">
                @if($asignable)
                {{-- En móvil el planificador va primero; en escritorio ocupa la columna derecha. --}}
                <aside class="min-w-0 xl:order-2 xl:sticky xl:top-44 xl:max-h-[calc(100vh-12rem)] xl:overflow-y-auto xl:pr-1">
                    @include('pedidos.partials.planificador-pendientes')
                </aside>
                @endif

                <div class="min-w-0 space-y-5 xl:order-1">
                    <div id="pedidos-pendientes" class="w-full min-w-0 max-w-full space-y-5">

                        @forelse($grupos as $grupoId => $grupoPedidos)

                        @if($vistaPorLotes)

                        @php

                        $lote = $grupoPedidos->first()?->delivery?->lote;

                        $unidadesGrupo = (int)$grupoPedidos->sum(fn($pedido) => $pedido->detalles->sum('cantidad'));

                        $totalGrupo = (float)$grupoPedidos->sum(fn($pedido) => (float)$pedido->total);

                        $repartidorGrupo = $lote?->repartidor ?? $grupoPedidos->first()?->delivery?->repartidor;

                        $estadoVisualLote = $lote?->estado ?? ($estadoActual === 'entregado' ? 'completado' : $estadoActual);

                        $estiloLote = match($estadoVisualLote) {

                        'completado' => 'border-emerald-200 bg-emerald-50 text-emerald-800',

                        'en_ruta' => 'border-sky-200 bg-sky-50 text-sky-800',

                        default => 'border-violet-200 bg-violet-50 text-violet-800',

                        };

                        @endphp

                        <details class="group/lote w-full min-w-0 max-w-full overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">

                            <summary class="flex cursor-pointer list-none flex-col gap-4 p-5 transition hover:bg-slate-50 lg:flex-row lg:items-center lg:justify-between">

                                <div class="flex min-w-0 items-start gap-3">

                                    <span class="grid h-11 w-11 shrink-0 place-items-center rounded-2xl {{ $estadoVisualLote === 'completado' ? 'bg-emerald-100 text-emerald-700' : ($estadoVisualLote === 'en_ruta' ? 'bg-sky-100 text-sky-700' : 'bg-violet-100 text-violet-700') }}">

                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="h-6 w-6" aria-hidden="true">

                                            <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-8.25-4.5-8.25 4.5m16.5 0L12 12m8.25-4.5v9L12 21m0-9L3.75 7.5m8.25 4.5v9m-8.25-13.5v9L12 21" />

                                        </svg>

                                    </span>

                                    <div class="min-w-0">

                                        <div class="flex flex-wrap items-center gap-2">

                                            <h3 class="text-base font-black text-slate-900">{{ $lote ? 'Lote #'.str_pad((string)$lote->id, 6, '0', STR_PAD_LEFT) : 'Pedido histórico sin lote' }}</h3>

                                            <span class="rounded-full border px-2 py-1 text-[9px] font-black uppercase {{ $estiloLote }}">{{ \App\Support\EtiquetaOperacion::de($estadoVisualLote) }}</span>

                                        </div>

                                        <p class="mt-1 truncate text-xs font-semibold text-slate-500">{{ $repartidorGrupo?->usuario ?? 'Sin repartidor registrado' }} · {{ $grupoPedidos->first()?->sede_nombre_entrega ?? $grupoPedidos->first()?->sede?->nombre ?? 'Sin sede' }}{{ $lote?->vehiculo_placa ? ' · '.$lote->vehiculo_placa : '' }}</p>

                                        @if($lote?->completado_at)<p class="mt-1 text-[10px] font-bold text-emerald-700">Completado {{ $lote->completado_at->format('d/m/Y · h:i a') }}</p>@elseif($lote?->iniciado_at)<p class="mt-1 text-[10px] font-bold text-sky-700">Iniciado {{ $lote->iniciado_at->format('d/m/Y · h:i a') }}</p>@elseif($lote?->asignado_at)<p class="mt-1 text-[10px] font-bold text-violet-700">Asignado {{ $lote->asignado_at->format('d/m/Y · h:i a') }}</p>@endif

                                    </div>

                                </div>

                                <div class="flex flex-wrap items-center gap-2 lg:justify-end">

                                    <span class="rounded-xl bg-slate-100 px-3 py-2 text-xs font-black text-slate-700">{{ $grupoPedidos->count() }} pedido(s)</span>

                                    <span class="rounded-xl bg-slate-100 px-3 py-2 text-xs font-black text-slate-700">{{ $unidadesGrupo }} unidades</span>

                                    <span class="rounded-xl bg-slate-900 px-3 py-2 text-xs font-black text-white">S/ {{ number_format($totalGrupo, 2) }}</span>

                                    <span class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-black text-sky-700">Ver pedidos <span class="transition group-open/lote:rotate-180">⌄</span></span>

                                </div>

                            </summary>

                            <div class="grid min-w-0 gap-3 border-t border-slate-100 bg-slate-50/70 p-3 sm:p-4">

                                @elseif($asignable)

                                @php

                                $esGrupoPago = $grupoId === 'pago-pendiente';

                                $esGrupoSinClasificar = $grupoId === 'sin-clasificar';

                                $esGrupoAtencion = $esGrupoPago || $esGrupoSinClasificar;

                                $zonaGrupo = $grupoPedidos->first()?->zonaReparto;

                                $prioridadZonaGrupo = $zonaGrupo && $repartidorSeleccionado
                                ? $repartidorSeleccionado->zonasReparto->firstWhere('id', $zonaGrupo->id)?->pivot?->prioridad
                                : null;

                                $conteoAppGrupo = $grupoPedidos->filter(fn($pedido) => ($pedido->origen ?: \App\Models\Pedido::ORIGEN_APP_MOVIL) === \App\Models\Pedido::ORIGEN_APP_MOVIL)->count();

                                $conteoPosGrupo = $grupoPedidos->filter(fn($pedido) => $pedido->origen === \App\Models\Pedido::ORIGEN_POS)->count();

                                $conteoTotalGrupo = $grupoPedidos->count();

                                $unidadesAppGrupo = (int) $grupoPedidos->filter(fn($pedido) => ($pedido->origen ?: \App\Models\Pedido::ORIGEN_APP_MOVIL) === \App\Models\Pedido::ORIGEN_APP_MOVIL)->sum(fn($pedido) => $pedido->detalles->sum('cantidad'));

                                $unidadesPosGrupo = (int) $grupoPedidos->filter(fn($pedido) => $pedido->origen === \App\Models\Pedido::ORIGEN_POS)->sum(fn($pedido) => $pedido->detalles->sum('cantidad'));

                                $unidadesTotalGrupo = (int) $grupoPedidos->sum(fn($pedido) => $pedido->detalles->sum('cantidad'));

                                @endphp

                                <div
                                    x-show="origenFiltro === 'todos' ? {{ $conteoTotalGrupo }} > 0 : (origenFiltro === 'APP_MOVIL' ? {{ $conteoAppGrupo }} > 0 : {{ $conteoPosGrupo }} > 0)"
                                    class="flex flex-wrap items-center justify-between gap-2 rounded-xl border px-4 py-2.5 {{ $esGrupoAtencion ? 'border-amber-300 bg-amber-50 text-amber-900' : ($repartidorSeleccionado ? 'border-sky-100 bg-sky-50 text-sky-900' : 'border-slate-200 bg-slate-100 text-slate-800') }}">
                                    <div class="flex min-w-0 items-center gap-2">
                                        <span class="grid h-7 w-7 shrink-0 place-items-center rounded-lg text-[11px] shadow-sm {{ $esGrupoAtencion ? 'bg-amber-500 font-black text-white' : 'bg-white/80 text-slate-500' }}" aria-hidden="true">{{ $esGrupoPago ? '!' : ($esGrupoSinClasificar ? '?' : '📍') }}</span>

                                        <span class="truncate text-xs font-black">{{ $esGrupoPago ? 'Pagos por verificar' : ($esGrupoSinClasificar ? 'Sin clasificar' : ($zonaGrupo?->nombre ?? 'Destino sin clasificar')) }}</span>

                                        @if($prioridadZonaGrupo && !$esGrupoAtencion)
                                        <span class="shrink-0 rounded-full bg-white px-2 py-0.5 text-[9px] font-black uppercase tracking-wide {{ $prioridadZonaGrupo === 'PRINCIPAL' ? 'text-emerald-700' : 'text-sky-700' }}">
                                            {{ $prioridadZonaGrupo === 'PRINCIPAL' ? 'Principal' : 'Apoyo' }}
                                        </span>
                                        @endif

                                        <span class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-black {{ $esGrupoAtencion ? 'bg-white text-amber-800' : 'bg-white/80 text-slate-600' }}">
                                            <span x-text="origenFiltro === 'APP_MOVIL' ? {{ $conteoAppGrupo }} : (origenFiltro === 'POS' ? {{ $conteoPosGrupo }} : {{ $conteoTotalGrupo }})"></span> pedido(s)
                                        </span>
                                    </div>

                                    @if($esGrupoPago)
                                    <span class="text-[10px] font-black text-amber-700">Confirma el comprobante antes de asignar</span>
                                    @elseif($esGrupoSinClasificar)
                                    <span class="text-[10px] font-black text-amber-700">Confirma la zona o descarta el pedido</span>
                                    @else
                                    <span class="text-[10px] font-black text-slate-500">
                                        <span x-text="origenFiltro === 'APP_MOVIL' ? {{ $unidadesAppGrupo }} : (origenFiltro === 'POS' ? {{ $unidadesPosGrupo }} : {{ $unidadesTotalGrupo }})"></span> unidades
                                    </span>
                                    @endif
                                </div>

                                @endif

                                <div class="box-border w-full min-w-0 max-w-full {{ $vistaPorLotes ? 'space-y-3' : 'grid grid-cols-1 gap-4' }}">

                                    @foreach($grupoPedidos as $pedido)

                                    @php

                                    $categoriaRuta = $clasificacionesPedidos[$pedido->id] ?? null;

                                    $zonaPrincipal = $categoriaRuta === \App\Services\PlanificacionRepartoService::ZONA_PRINCIPAL;

                                    $zonaApoyo = $categoriaRuta === \App\Services\PlanificacionRepartoService::ZONA_APOYO;

                                    $compatible = $zonaPrincipal || $zonaApoyo;

                                    $pagoPendiente = $pedido->bloqueadoPorRevisionPago();

                                    $pagoVerificado = $pedido->estado_verificacion_pago === \App\Models\Pedido::PAGO_VERIFICADO;

                                    $mismaSede = $categoriaRuta === \App\Services\PlanificacionRepartoService::MISMA_SEDE;

                                    $otraSede = $categoriaRuta === \App\Services\PlanificacionRepartoService::OTRA_SEDE;

                                    $sinClasificar = $categoriaRuta === \App\Services\PlanificacionRepartoService::SIN_CLASIFICAR

                                    || $pedido->clasificacion_entrega !== \App\Models\ClienteDireccion::CLASIFICADA

                                    || $pedido->sede_id === null

                                    || $pedido->zona_reparto_id === null;

                                    $estadoTerritorial = $pedido->estado_verificacion_territorial;

                                    $fueraRadio = $estadoTerritorial === \App\Models\ClienteDireccion::VERIFICACION_FUERA_ZONA;

                                    $cercaLimite = $estadoTerritorial === \App\Models\ClienteDireccion::VERIFICACION_CERCA_LIMITE;

                                    $ubicacionCoherente = $estadoTerritorial === \App\Models\ClienteDireccion::VERIFICACION_COHERENTE;

                                    $unidadesPedido = (int)$pedido->detalles->sum('cantidad');

                                    $destino = \App\Support\DestinoPedido::desde($pedido);

                                    // Solo los campos que consume el modal «Ver detalle».
                                    // Serializar el pedido completo duplicaba relaciones y
                                    // datos sensibles en cada tarjeta, inflando el HTML.
                                    $pedidoDetalle = [
                                        'id' => $pedido->id,
                                        'codigo_comprobante' => $pedido->codigo_comprobante,
                                        'direccion_alias' => $pedido->direccion_alias,
                                        'direccion_envio' => $pedido->direccion_envio,
                                        'referencia_entrega' => $pedido->referencia_entrega,
                                        'nota_adicional' => $pedido->nota_adicional,
                                        'latitud_entrega' => $pedido->latitud_entrega,
                                        'longitud_entrega' => $pedido->longitud_entrega,
                                        'pasarela_pago' => $pedido->pasarela_pago,
                                        'metodo_pago' => $pedido->metodo_pago,
                                        'total' => $pedido->total,
                                        'nro_operacion' => $pedido->nro_operacion,
                                        'cliente' => [
                                            'nombre' => $pedido->cliente?->nombre,
                                            'telefono' => $pedido->cliente?->telefono,
                                        ],
                                        'detalles' => $pedido->detalles->map(fn ($detalle): array => [
                                            'id' => $detalle->id,
                                            'cantidad' => $detalle->cantidad,
                                            'precio' => $detalle->precio,
                                            'subtotal' => $detalle->subtotal,
                                            'producto' => [
                                                'nombreProducto' => $detalle->producto?->nombreProducto,
                                            ],
                                        ])->all(),
                                    ];

                                    $telefonoLlamar = $pedido->cliente?->telefonoParaLlamar();

                                    $telefonoWhatsapp = $pedido->cliente?->whatsappInternacional();

                                    $destinoNavegacion = $destino['destino_mapa'];

                                    $urlNavegacion = 'https://www.google.com/maps/dir/?'.http_build_query([

                                    'api' => '1',

                                    'destination' => $destinoNavegacion,

                                    'travelmode' => 'driving',

                                    'dir_action' => 'navigate',

                                    ], '', '&', PHP_QUERY_RFC3986);

                                    $pedidoAsignable = $asignable

                                    && $repartidorSeleccionado

                                    && $compatible

                                    && !$pagoPendiente;

                                    $datosComprobante = $pedido->comprobante_pago_path ? [

                                    'codigo' => $pedido->codigo_comprobante,

                                    'medio' => \App\Support\EtiquetaOperacion::de($pedido->pasarela_pago ?: $pedido->metodo_pago),

                                    'operacion' => $pedido->nro_operacion,

                                    'url' => route('pedidos.comprobantePago', $pedido),

                                    'confirmarUrl' => route('pedidos.confirmarComprobantePago', $pedido),

                                    'pendiente' => $pedido->estado_verificacion_pago === \App\Models\Pedido::PAGO_PENDIENTE_REVISION,

                                    ] : null;

                                    @endphp

                                    @if($asignable)
                                    @include('pedidos.partials.tarjeta-asignacion', [
                                    'pedido' => $pedido,
                                    'pedidoAsignable' => $pedidoAsignable,
                                    'compatible' => $compatible,
                                    'zonaPrincipal' => $zonaPrincipal,
                                    'zonaApoyo' => $zonaApoyo,
                                    'mismaSede' => $mismaSede,
                                    'otraSede' => $otraSede,
                                    'sinClasificar' => $sinClasificar,
                                    'pagoPendiente' => $pagoPendiente,
                                    'pagoVerificado' => $pagoVerificado,
                                    'unidadesPedido' => $unidadesPedido,
                                    'pedidoDetalle' => $pedidoDetalle,
                                    'telefonoLlamar' => $telefonoLlamar,
                                    'telefonoWhatsapp' => $telefonoWhatsapp,
                                    'urlNavegacion' => $urlNavegacion,
                                    'datosComprobante' => $datosComprobante,
                                    'fueraRadio' => $fueraRadio,
                                    'cercaLimite' => $cercaLimite,
                                    'ubicacionCoherente' => $ubicacionCoherente,
                                    'asignable' => $asignable,
                                    'repartidorSeleccionado' => $repartidorSeleccionado,
                                    'sedes' => $sedes,
                                    ])
                                    @else
                                    <article data-pedido-card data-pedido-id="{{ $pedido->id }}" class="box-border w-full min-w-0 max-w-full overflow-hidden border bg-white transition hover:shadow-md {{ $estadoActual === 'cancelado' ? 'rounded-2xl border-rose-200 shadow-sm' : ($vistaPorLotes ? 'rounded-2xl' : 'rounded-3xl shadow-sm') }} {{ $estadoActual === 'cancelado' ? '' : ($pagoPendiente ? 'border-violet-300' : ($zonaPrincipal ? 'border-emerald-300' : ($zonaApoyo ? 'border-sky-300' : ($otraSede ? 'border-rose-200' : ($mismaSede ? 'border-amber-200' : 'border-slate-200'))))) }}">

                                        @if($estadoActual === 'cancelado')

                                        @php

                                        $motivoCancelacion = trim(

                                        (string) ($pedido->motivo_cancelacion ?? '')

                                        );

                                        $fechaCancelacion = $pedido->cancelado_at;

                                        $pagoConfirmado =

                                        $pedido->estado_verificacion_pago

                                        === \App\Models\Pedido::PAGO_VERIFICADO

                                        || $pedido->estado_pago === 'pagado';

                                        $pagoEnRevision =

                                        $pedido->estado_verificacion_pago

                                        === \App\Models\Pedido::PAGO_PENDIENTE_REVISION;

                                        @endphp

                                        <div class="w-full min-w-0 max-w-full border-l-4 border-rose-500">

                                            {{-- Encabezado de la tarjeta --}}

                                            <header class="flex flex-col gap-3 border-b border-rose-100

            bg-rose-50/70 p-4 sm:flex-row sm:items-start

            sm:justify-between sm:px-5">

                                                <div class="min-w-0">

                                                    <div class="flex flex-wrap items-center gap-2">

                                                        <span class="rounded-full bg-rose-100 px-2.5 py-1

                        text-[10px] font-black uppercase text-rose-800">

                                                            Cancelado

                                                        </span>

                                                        <span class="text-sm font-black text-slate-800">

                                                            {{ $pedido->codigo_comprobante }}

                                                        </span>

                                                    </div>

                                                    <h3 class="mt-2 text-base font-black text-slate-900">

                                                        {{ $pedido->cliente?->nombre ?? 'Cliente móvil' }}

                                                    </h3>

                                                    <p class="mt-1 break-words text-xs text-slate-600">

                                                        {{ $pedido->direccion_alias

                        ? $pedido->direccion_alias.' · '

                        : '' }}{{ $pedido->direccion_envio }}

                                                    </p>

                                                </div>

                                                <div class="shrink-0 sm:text-right">

                                                    <span class="text-[10px] font-black uppercase

                    tracking-wide text-rose-700">

                                                        Fecha de cancelación

                                                    </span>

                                                    <p class="mt-1 text-xs font-bold text-slate-700">

                                                        @if($fechaCancelacion)

                                                        {{ \Illuminate\Support\Carbon::parse($fechaCancelacion)->format('d/m/Y · h:i a') }}

                                                        @else

                                                        No registrada

                                                        @endif

                                                    </p>

                                                </div>

                                            </header>

                                            {{-- Información principal --}}

                                            <div class="grid gap-5 p-4 sm:p-5

            md:grid-cols-[minmax(0,1.2fr)_minmax(220px,0.8fr)]">

                                                <section class="min-w-0">

                                                    <p class="text-[10px] font-black uppercase

                    tracking-wider text-rose-700">

                                                        Motivo de cancelación

                                                    </p>

                                                    <p class="mt-2 whitespace-pre-line break-words

                    text-sm leading-6 text-slate-700">

                                                        {{ $motivoCancelacion !== ''

                        ? $motivoCancelacion

                        : 'No se encontró un motivo registrado.' }}

                                                    </p>

                                                    @if($pedido->referencia_entrega)

                                                    <p class="mt-3 text-xs text-slate-500">

                                                        <span class="font-bold">Referencia:</span>

                                                        {{ $pedido->referencia_entrega }}

                                                    </p>

                                                    @endif

                                                </section>

                                                <section class="grid grid-cols-2 gap-x-4 gap-y-4

                border-t border-slate-100 pt-4 sm:gap-x-5

                md:border-l md:border-t-0 md:pl-5 md:pt-0">

                                                    <div>

                                                        <span class="block text-[10px] font-black

                        uppercase tracking-wide text-slate-400">

                                                            Total del pedido

                                                        </span>

                                                        <p class="mt-1 text-lg font-black text-slate-900">

                                                            S/ {{ number_format((float) $pedido->total, 2) }}

                                                        </p>

                                                    </div>

                                                    <div>

                                                        <span class="block text-[10px] font-black

                        uppercase tracking-wide text-slate-400">

                                                            Productos

                                                        </span>

                                                        <p class="mt-1 text-lg font-black text-slate-900">

                                                            {{ (int) $pedido->detalles->sum('cantidad') }}

                                                            <span class="text-xs font-semibold text-slate-500">

                                                                unidades

                                                            </span>

                                                        </p>

                                                    </div>

                                                    <div class="col-span-2">

                                                        <span class="block text-[10px] font-black

                        uppercase tracking-wide text-slate-400">

                                                            Medio de pago

                                                        </span>

                                                        <p class="mt-1 text-sm font-bold text-slate-700">

                                                            {{ \App\Support\EtiquetaOperacion::de(

                            $pedido->pasarela_pago ?: $pedido->metodo_pago

                        ) }}

                                                        </p>

                                                    </div>

                                                </section>

                                            </div>

                                            {{-- Advertencia financiera solo cuando corresponda --}}

                                            @if($pagoEnRevision || $pagoConfirmado)

                                            <div class="border-t px-4 py-3 sm:px-5

                {{ $pagoEnRevision

                    ? 'border-violet-100 bg-violet-50'

                    : 'border-amber-100 bg-amber-50' }}">

                                                <p class="text-xs font-black

                    {{ $pagoEnRevision

                        ? 'text-violet-800'

                        : 'text-amber-800' }}">

                                                    @if($pagoEnRevision)

                                                    Pago pendiente de revisión

                                                    @else

                                                    Pago registrado o verificado

                                                    @endif

                                                </p>

                                                <p class="mt-1 text-xs leading-5

                    {{ $pagoEnRevision

                        ? 'text-violet-800'

                        : 'text-amber-800' }}">

                                                    @if($pagoEnRevision)

                                                    Comprueba el comprobante y el estado de la operación

                                                    antes de determinar si corresponde una devolución.

                                                    @else

                                                    Verifica si corresponde gestionar una devolución

                                                    según el procedimiento financiero de la planta.

                                                    @endif

                                                </p>

                                            </div>

                                            @endif

                                        </div>

                                        @else

                                        @if($pedidoAsignable)

                                        <div class="mb-4 flex justify-end border-b border-slate-100 pb-3">

                                            <label data-pedido-selector class="inline-flex cursor-pointer items-center gap-2 rounded-xl border px-3 py-2 text-[10px] font-black uppercase transition has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-40" :class="seleccionados.includes({{ $pedido->id }}) ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-slate-200 bg-slate-50 text-slate-600'">

                                                <input type="checkbox" value="{{ $pedido->id }}" x-model.number="seleccionados" :disabled="!seleccionados.includes({{ $pedido->id }}) && capacidad !== null && unidadesSeleccionadas() + {{ $unidadesPedido }} > capacidad" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">

                                                <span x-text="seleccionados.includes({{ $pedido->id }}) ? 'Seleccionado' : 'Seleccionar'"></span>

                                            </label>

                                        </div>

                                        @elseif($asignable && $repartidorSeleccionado)

                                        <div class="mb-4 flex justify-end border-b border-slate-100 pb-3"><span class="rounded-xl {{ $pagoPendiente ? 'bg-violet-50 text-violet-700' : 'bg-amber-50 text-amber-700' }} px-3 py-2 text-[10px] font-black uppercase">{{ $pagoPendiente ? 'Verificar pago antes de asignar' : ($sinClasificar ? 'Clasificar antes de asignar' : 'Requiere otro repartidor') }}</span></div>

                                        @endif

                                        <div data-pedido-layout class="box-border grid w-full min-w-0 max-w-full grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,280px)] xl:items-start">

                                            <div class="min-w-0 flex-1">

                                                <div class="flex w-full min-w-0 max-w-full flex-wrap items-center gap-2 [&>span]:max-w-full [&>span]:whitespace-normal [&>span]:break-words [&>span]:[overflow-wrap:anywhere]"><span class="min-w-0 max-w-full break-words font-black text-slate-900">{{ $pedido->codigo_comprobante }}</span><span class="min-w-0 max-w-full break-words font-bold text-slate-800">{{ $pedido->cliente?->nombre ?? 'Cliente móvil' }}</span><span class="rounded-full bg-slate-100 px-2 py-1 text-[9px] font-black uppercase text-slate-600">{{ $pedido->origen === \App\Models\Pedido::ORIGEN_POS ? 'POS' : 'App' }}</span>

                                                    @if($sinClasificar)<span class="rounded-full bg-amber-100 px-2 py-1 text-[9px] font-black text-amber-800">PENDIENTE DE CLASIFICACIÓN</span>@elseif($zonaPrincipal)<span class="rounded-full bg-emerald-100 px-2 py-1 text-[9px] font-black text-emerald-700">ZONA PRINCIPAL</span>@elseif($zonaApoyo)<span class="rounded-full bg-sky-100 px-2 py-1 text-[9px] font-black text-sky-700">ZONA DE APOYO</span>@elseif($mismaSede)<span class="rounded-full bg-amber-100 px-2 py-1 text-[9px] font-black text-amber-700">MISMA SEDE · FUERA DE COBERTURA</span>@elseif($otraSede)<span class="rounded-full bg-rose-100 px-2 py-1 text-[9px] font-black text-rose-700">OTRA SEDE</span>@endif

                                                    @if($pagoPendiente)<span class="rounded-full bg-violet-100 px-2 py-1 text-[9px] font-black text-violet-800">PAGO DIGITAL POR VERIFICAR</span>@elseif($pagoVerificado)<span class="rounded-full bg-emerald-100 px-2 py-1 text-[9px] font-black text-emerald-800">PAGO VERIFICADO</span>@endif

                                                    @if($sinClasificar && $pedido->latitud_entrega !== null && $pedido->longitud_entrega !== null)<span class="rounded-full bg-sky-100 px-2 py-1 text-[9px] font-black text-sky-700">UBICACIÓN REGISTRADA</span>@elseif($sinClasificar)<span class="rounded-full bg-slate-100 px-2 py-1 text-[9px] font-black text-slate-600">SIN UBICACIÓN</span>@endif

                                                    @if($fueraRadio)<span class="rounded-full bg-rose-100 px-2 py-1 text-[9px] font-black text-rose-700">FUERA DE RADIO{{ $sinClasificar ? ' · REVISIÓN OBLIGATORIA' : ' · REVISADO' }}</span>@elseif($cercaLimite)<span class="rounded-full bg-amber-100 px-2 py-1 text-[9px] font-black text-amber-800">CERCA DEL LÍMITE</span>@elseif($ubicacionCoherente)<span class="rounded-full bg-emerald-100 px-2 py-1 text-[9px] font-black text-emerald-700">UBICACIÓN COHERENTE</span>@endif

                                                </div>

                                                <p class="mt-2 min-w-0 break-words text-sm font-semibold text-slate-700">📍 @if($pedido->direccion_alias)<span class="font-black text-sky-700">{{ $pedido->direccion_alias }} · </span>@endif{{ $pedido->direccion_envio }}</p>

                                                <p class="mt-1 min-w-0 break-words text-xs text-slate-500">{{ $pedido->sede_nombre_entrega ?? $pedido->sede?->nombre ?? 'Sin sede' }} · {{ $pedido->zona_nombre_entrega ?? $pedido->zonaReparto?->nombre ?? 'Sin zona' }}{{ $pedido->sector_entrega ? ' · '.$pedido->sector_entrega : '' }}</p>

                                                @if($pedido->referencia_entrega)<p class="mt-1 text-xs italic text-slate-500">Ref.: {{ $pedido->referencia_entrega }}</p>@endif

                                                @if($pedido->distancia_zona_entrega_km !== null)<p class="mt-1 min-w-0 break-words text-[11px] font-semibold {{ $fueraRadio ? 'text-rose-700' : ($cercaLimite ? 'text-amber-700' : 'text-emerald-700') }}">A {{ number_format((float)$pedido->distancia_zona_entrega_km, 2) }} km del centro{{ $pedido->radio_zona_entrega_km !== null ? ' · radio orientativo '.number_format((float)$pedido->radio_zona_entrega_km, 2).' km' : '' }}</p>@endif

                                            </div>

                                            <div class="grid w-full min-w-0 max-w-full grid-cols-2 gap-3 rounded-xl bg-slate-50 p-3 text-xs">

                                                <div><span class="block text-[9px] font-black uppercase text-slate-400">Productos</span><strong>{{ $pedido->detalles->sum('cantidad') }} unidades</strong></div>

                                                <div><span class="block text-[9px] font-black uppercase text-slate-400">Total</span><strong>S/ {{ number_format((float)$pedido->total, 2) }}</strong></div>

                                                <div class="col-span-2"><span class="block text-[9px] font-black uppercase text-slate-400">Pago</span><strong>{{ \App\Support\EtiquetaOperacion::de($pedido->pasarela_pago ?: $pedido->metodo_pago) }}</strong>{{ $pedido->nro_operacion ? ' · Op. '.$pedido->nro_operacion : '' }}</div>

                                            </div>

                                            <div class="flex min-w-0 max-w-full flex-wrap items-center gap-2 border-t border-slate-100 pt-4 xl:col-span-2 xl:justify-end">

                                                @if($telefonoLlamar)

                                                <a href="tel:{{ $telefonoLlamar }}" class="btn-secondary gap-1.5" title="Llamar al cliente"><span aria-hidden="true">📞</span> Llamar</a>

                                                @endif

                                                @if($telefonoWhatsapp)

                                                <a href="https://wa.me/{{ $telefonoWhatsapp }}?text={{ urlencode('Hola '.$pedido->cliente?->nombre.', le escribimos por su pedido '.$pedido->codigo_comprobante.'.') }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-black text-emerald-700 transition hover:bg-emerald-100" title="Escribir por WhatsApp"><span aria-hidden="true">💬</span> WhatsApp</a>

                                                @endif

                                                <a href="{{ $urlNavegacion }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 rounded-xl border border-sky-200 bg-sky-50 px-3 py-2 text-xs font-black text-sky-700 transition hover:bg-sky-100" title="Abrir ruta en Google Maps"><span aria-hidden="true">🧭</span> Cómo llegar</a>

                                                @if($datosComprobante)

                                                <button type="button" @click="comprobante={{ Illuminate\Support\Js::from($datosComprobante) }}" class="inline-flex items-center gap-1.5 rounded-xl border border-violet-200 bg-violet-50 px-3 py-2 text-xs font-black text-violet-700 transition hover:bg-violet-100" title="Ver captura del pago"><span aria-hidden="true">◉</span> Ver comprobante</button>

                                                @endif

                                                <button type="button" @click="detalle={{ Illuminate\Support\Js::from($pedidoDetalle) }}" class="btn-secondary">Ver detalle</button>

                                                @if($asignable)

                                                <button type="button" @click="cancelar={ codigo: {{ Illuminate\Support\Js::from($pedido->codigo_comprobante) }}, url: {{ Illuminate\Support\Js::from(route('pedidos.cancelar', $pedido)) }} }" class="inline-flex items-center rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-black text-rose-700 transition hover:bg-rose-100">Descartar</button>

                                                @endif

                                                <x-erp.status-badge :status="$pedido->estado_entrega" :label="\App\Support\EtiquetaOperacion::de($pedido->estado_entrega)" />

                                            </div>

                                        </div>

                                        @if($asignable)

                                        @if($fueraRadio && $sinClasificar)<p class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-800">La ubicación está fuera del radio orientativo. Revisa el mapa; guardar una zona será la confirmación administrativa final.</p>@endif

                                        <form action="{{ route('pedidos.cobertura', $pedido) }}" method="POST" class="mt-4 flex w-full min-w-0 flex-col gap-2 border-t border-slate-100 pt-4 sm:flex-row sm:items-center">@csrf @method('PATCH')<span class="text-[10px] font-black uppercase text-slate-500">{{ $sinClasificar ? 'Clasificar destino' : 'Corregir zona' }}</span><select name="zona_reparto_id" required class="min-w-0 flex-1 rounded-xl border-slate-200 py-2 text-xs">

                                                <option value="">Seleccionar zona</option>@foreach($sedes as $sede)<optgroup label="{{ $sede->nombre }}">@foreach($sede->zonas as $zona)<option value="{{ $zona->id }}" @selected($pedido->zona_reparto_id === $zona->id)>{{ $zona->nombre }}{{ $zona->distrito ? ' · '.$zona->distrito : '' }}</option>@endforeach</optgroup>@endforeach

                                            </select>

                                            <button class="btn-secondary justify-center">

                                                {{ $fueraRadio && $sinClasificar

        ? 'Confirmar zona'

        : 'Guardar zona' }}

                                            </button>

                                        </form>

                                        @endif

                                        {{-- Cierra la condición de pedidos cancelados --}}

                                        @endif

                                    </article>
                                    @endif

                                    @endforeach

                                </div>

                                @if($vistaPorLotes)

                            </div>

                        </details>

                        @endif

                        @empty

                        <div class="rounded-3xl border border-dashed border-slate-300 bg-white py-16 text-center">

                            <div class="text-4xl">📭</div>

                            <h3 class="mt-2 font-black text-slate-700">No hay pedidos para estos filtros</h3>

                            <p class="mt-1 text-sm text-slate-400">Prueba otra sede, zona o estado.</p>

                        </div>

                        @endforelse

                        @if($asignable)
                        <div
                            x-cloak
                            x-show="(origenFiltro === 'APP_MOVIL' && totalApp === 0) || (origenFiltro === 'POS' && totalPos === 0)"
                            class="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center">
                            <div class="text-3xl" aria-hidden="true">📭</div>
                            <h3 class="mt-2 font-black text-slate-700">No hay pedidos de este origen en esta página</h3>
                            <p class="mt-1 text-sm text-slate-400">Cambia el origen o revisa los filtros activos.</p>
                            <button type="button" @click="origenFiltro = 'todos'" class="btn-secondary mt-4 justify-center">Ver todos los orígenes</button>
                        </div>
                        @endif

                    </div>

                    <div>{{ $pedidos->links() }}</div>
                </div>
            </div>

            @if($asignable)
            {{-- Deja aire para que la barra fija no tape el final de la lista. --}}
            <div x-cloak x-show="seleccionados.length > 0" class="h-28 sm:h-24" aria-hidden="true"></div>
            @endif

        </div>

        @if($asignable)
        {{-- Barra de acción: aparece solo con pedidos seleccionados. --}}
        <div
            x-cloak
            x-show="seleccionados.length > 0"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="translate-y-8 opacity-0"
            x-transition:enter-end="translate-y-0 opacity-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="translate-y-0 opacity-100"
            x-transition:leave-end="translate-y-8 opacity-0"
            class="pointer-events-none fixed inset-x-0 bottom-0 z-40 px-3 pb-3 sm:px-6 sm:pb-5"
            role="region"
            aria-label="Pedidos seleccionados para asignar">
            <div class="pointer-events-auto mx-auto flex w-full max-w-4xl flex-col gap-2.5 rounded-2xl border border-slate-200 bg-white/95 p-2.5 shadow-xl shadow-slate-950/10 ring-1 ring-sky-500/10 backdrop-blur sm:flex-row sm:items-center sm:gap-4 sm:px-3.5">

                <div class="flex min-w-0 flex-1 items-center gap-3">
                    <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-sky-500 text-sm font-black tabular-nums text-white shadow-sm shadow-sky-500/30" x-text="seleccionados.length" aria-hidden="true"></span>

                    <div class="min-w-0 flex-1">
                        <p class="truncate text-xs font-black text-slate-800 sm:text-[13px]">
                            <span x-text="seleccionados.length"></span> pedido(s) ·
                            <span x-text="unidadesComprometidas + unidadesSeleccionadas()"></span>{{ $capacidadVehiculo ? ' / '.$capacidadVehiculo : '' }} unidades
                            <span class="mx-1 text-slate-400" aria-hidden="true">·</span>
                            <button
                                type="button"
                                @click="elegirRepartidor()"
                                class="max-w-[10rem] truncate text-sky-700 underline decoration-sky-300 decoration-dotted underline-offset-2 transition hover:text-sky-600"
                                title="Cambiar repartidor"
                                x-text="repartidorNombre || 'Sin repartidor'"></button>
                        </p>

                        <div class="mt-1 flex items-center gap-2">
                            <div class="h-1 flex-1 overflow-hidden rounded-full bg-sky-100">
                                <div
                                    class="h-full rounded-full transition-all"
                                    :class="capacidad && (unidadesComprometidas + unidadesSeleccionadas()) > capacidad ? 'bg-rose-500' : 'bg-sky-500'"
                                    :style="`width: ${capacidad ? Math.min(100, Math.round(((unidadesComprometidas + unidadesSeleccionadas()) / capacidad) * 100)) : 0}%`"></div>
                            </div>

                            <span
                                class="shrink-0 text-[9px] font-black uppercase tracking-wide"
                                :class="hayRepartidor ? (repartidorDisponible ? 'text-emerald-600' : 'text-amber-600') : 'text-slate-400'"
                                x-text="hayRepartidor ? (repartidorDisponible ? (conLote ? 'Agregar al lote' : 'Disponible') : 'No disponible') : 'Elige repartidor'"></span>
                        </div>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <button
                        type="button"
                        @click="seleccionados = []"
                        class="rounded-xl px-2.5 py-2 text-[10px] font-black uppercase tracking-wide text-slate-500 transition hover:bg-slate-100 hover:text-slate-800">
                        Limpiar
                    </button>

                    <button
                        type="button"
                        @click="asignarLote()"
                        :disabled="hayRepartidor && !repartidorDisponible"
                        class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl px-4 py-2.5 text-xs font-black text-white shadow-lg transition disabled:cursor-not-allowed disabled:bg-slate-200 disabled:text-slate-400 disabled:shadow-none sm:flex-none"
                        :class="hayRepartidor && repartidorDisponible ? 'bg-emerald-500 shadow-emerald-500/25 hover:bg-emerald-600' : 'bg-sky-600 shadow-sky-600/25 hover:bg-sky-500'">
                        <span aria-hidden="true">⇥</span>
                        <span x-text="!hayRepartidor ? 'Elegir repartidor' : (repartidorDisponible ? (conLote ? 'Agregar al lote' : 'Asignar lote') : 'Repartidor no disponible')"></span>
                    </button>
                </div>
            </div>
        </div>
        @endif

        <div x-cloak x-show="confirmar" x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-sm" @keydown.escape.window="if(!enviando) confirmar=false">

            <div @click.outside="if(!enviando) confirmar=false" class="w-full max-w-md rounded-3xl bg-white p-6 shadow-2xl">

                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-amber-100 text-2xl">🚚</div>

                <h2 class="mt-4 text-center text-lg font-black text-slate-900" x-text="conLote ? 'Agregar al lote' : 'Confirmar lote'"></h2>

                <p class="mt-2 text-center text-sm text-slate-600">
                    <template x-if="conLote">
                        <span>Agregarás <strong x-text="seleccionados.length"></strong> pedido(s), equivalentes a <strong x-text="unidadesSeleccionadas()"></strong> unidades, al lote que el repartidor aún no inicia. El cupo restante se valida al confirmar.</span>
                    </template>
                    <template x-if="!conLote">
                        <span>Asignarás <strong x-text="seleccionados.length"></strong> pedido(s), equivalentes a <strong x-text="unidadesSeleccionadas()"></strong> unidades. Laravel volverá a validar sede, cobertura, disponibilidad y capacidad antes de crear el lote.</span>
                    </template>
                </p>

                <div class="mt-4 space-y-1.5 rounded-2xl bg-slate-50 p-3 text-xs">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-500">Repartidor</span>
                        <strong class="truncate text-slate-800">{{ $repartidorSeleccionado?->usuario ?? 'Sin repartidor' }}</strong>
                    </div>

                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-500">Unidades</span>
                        <strong class="text-slate-800"><span x-text="unidadesComprometidas + unidadesSeleccionadas()"></span>@if($capacidadVehiculo) / {{ $capacidadVehiculo }}@endif</strong>
                    </div>

                    <div x-show="conLote" class="flex items-center justify-between gap-2">
                        <span class="text-slate-500">Ya en el lote</span>
                        <strong class="text-slate-800"><span x-text="unidadesComprometidas"></span> unidades</strong>
                    </div>
                </div>

                <div class="mt-6 grid grid-cols-2 gap-3"><button @click="confirmar=false" type="button" class="btn-secondary justify-center">Cancelar</button><button type="button" @click="enviando=true; $refs.asignacion.submit()" class="btn-primary justify-center">Confirmar asignación</button></div>

            </div>

        </div>

        <div x-cloak x-show="detalle" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4" @keydown.escape.window="detalle=null">

            <div @click.outside="detalle=null" class="max-h-[90vh] w-full max-w-xl overflow-y-auto rounded-3xl bg-white p-6 shadow-2xl">

                <div class="flex items-start justify-between">

                    <div>

                        <p class="text-xs font-black uppercase text-sky-600" x-text="detalle?.codigo_comprobante"></p>

                        <h2 class="text-xl font-black text-slate-900" x-text="detalle?.cliente?.nombre || 'Cliente móvil'"></h2>

                        <p class="text-sm text-slate-500" x-text="detalle?.cliente?.telefono || 'Sin teléfono'"></p>

                    </div><button @click="detalle=null" class="rounded-xl bg-slate-100 p-2">✕</button>

                </div>

                <div class="mt-5 space-y-4 text-sm">

                    <section class="rounded-2xl bg-amber-50 p-4">

                        <p class="text-[10px] font-black uppercase text-amber-700">Destino</p>

                        <p class="mt-1 text-xs font-black text-sky-700" x-show="detalle?.direccion_alias" x-text="detalle?.direccion_alias"></p>

                        <p class="mt-1 font-bold text-slate-800" x-text="detalle?.direccion_envio"></p>

                        <p class="mt-1 text-xs italic text-slate-500" x-show="detalle?.referencia_entrega" x-text="'Ref: '+detalle?.referencia_entrega"></p>

                        <p class="mt-1 text-xs text-slate-500" x-show="detalle?.nota_adicional" x-text="'Nota: '+detalle?.nota_adicional"></p><a x-show="detalle?.latitud_entrega && detalle?.longitud_entrega" :href="`https://www.google.com/maps?q=${detalle?.latitud_entrega},${detalle?.longitud_entrega}`" target="_blank" rel="noopener" class="mt-2 inline-flex text-xs font-black text-sky-700">Ver ubicación ↗</a>

                    </section>

                    <section>

                        <p class="mb-2 text-[10px] font-black uppercase text-slate-500">Productos solicitados</p><template x-for="item in (detalle?.detalles || [])" :key="item.id">

                            <div class="mb-2 flex justify-between rounded-xl border border-sky-100 bg-sky-50 p-3"><span><strong x-text="item.cantidad+'x '"></strong><span x-text="item.producto?.nombreProducto || 'Producto'"></span></span><strong x-text="'S/ '+Number(item.subtotal || 0).toFixed(2)"></strong></div>

                        </template>

                    </section>

                    <section class="rounded-2xl bg-slate-900 p-4 text-white">

                        <div class="flex justify-between"><span>Condición de pago</span><strong x-text="detalle?.pasarela_pago || detalle?.metodo_pago"></strong></div>

                        <div class="mt-2 flex justify-between"><span>Total</span><strong x-text="'S/ '+Number(detalle?.total || 0).toFixed(2)"></strong></div>

                        <p class="mt-2 text-xs text-slate-300" x-show="detalle?.nro_operacion" x-text="'Operación: '+detalle?.nro_operacion"></p>

                    </section>

                </div>

            </div>

        </div>

        <div x-cloak x-show="comprobante" class="fixed inset-0 z-[55] flex items-center justify-center bg-slate-950/70 p-4 backdrop-blur-sm" @keydown.escape.window="comprobante=null">

            <div @click.outside="comprobante=null" class="max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-3xl bg-white p-6 shadow-2xl">

                <div class="flex items-start justify-between gap-4">

                    <div>

                        <p class="text-[10px] font-black uppercase tracking-[.16em] text-violet-700">Comprobante de pago digital</p>

                        <h2 class="mt-1 text-lg font-black text-slate-900" x-text="comprobante?.codigo"></h2>

                        <p class="mt-1 text-xs font-semibold text-slate-500"><span x-text="comprobante?.medio"></span><span x-show="comprobante?.operacion"> · Op. <span x-text="comprobante?.operacion"></span></span></p>

                    </div>

                    <button type="button" @click="comprobante=null" class="rounded-xl bg-slate-100 p-2 text-slate-600 transition hover:bg-slate-200" aria-label="Cerrar">✕</button>

                </div>

                <div class="mt-5 overflow-hidden rounded-2xl border border-slate-200 bg-slate-50">

                    <img :src="comprobante?.url" alt="Captura enviada por el cliente" class="max-h-[58vh] w-full object-contain" loading="lazy">

                </div>

                <p class="mt-3 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs leading-5 text-amber-900">Confirma únicamente después de contrastar el monto y número de operación en la plataforma de pago. Esta acción habilita el pedido para la planificación, pero no crea una venta ni descuenta stock.</p>

                <form x-show="comprobante?.pendiente" method="POST" :action="comprobante?.confirmarUrl" class="mt-5 grid grid-cols-2 gap-3">

                    @csrf

                    @method('PATCH')

                    <button type="button" @click="comprobante=null" class="btn-secondary justify-center">Volver</button>

                    <button type="submit" class="inline-flex items-center justify-center rounded-xl bg-emerald-600 px-4 py-2 text-sm font-black text-white transition hover:bg-emerald-700">Confirmar comprobante</button>

                </form>

                <div x-show="!comprobante?.pendiente" class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-bold text-emerald-800">Este comprobante ya fue confirmado. El pedido mantiene su trazabilidad de pago.</div>

            </div>

        </div>

        <div x-cloak x-show="cancelar" x-transition.opacity class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-sm" @keydown.escape.window="cancelar=null">

            <form method="POST" :action="cancelar?.url" class="w-full max-w-md rounded-3xl bg-white p-6 shadow-2xl" @click.outside="cancelar=null">

                @csrf

                @method('PATCH')

                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-rose-100 text-2xl">⚠</div>

                <h2 class="mt-4 text-center text-lg font-black text-slate-900">Cancelar pedido</h2>

                <p class="mt-2 text-center text-sm text-slate-600">El pedido <strong x-text="cancelar?.codigo"></strong> no será eliminado. Se liberará su reserva de stock y quedará registrado para auditoría.</p>

                <label class="mt-5 block text-xs font-black uppercase tracking-wide text-slate-600">Categoría
                    <select name="categoria_cancelacion" class="mt-2 w-full rounded-2xl border-slate-200 text-sm">
                        @foreach(\App\Models\Pedido::etiquetasCancelacion() as $valor => $etiqueta)
                        <option value="{{ $valor }}" @selected($valor===\App\Models\Pedido::CANCELACION_OTRO)>{{ $etiqueta }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="mt-4 block text-xs font-black uppercase tracking-wide text-slate-600">Motivo obligatorio

                    <textarea name="motivo_cancelacion" required minlength="10" maxlength="500" rows="4" class="mt-2 w-full rounded-2xl border-slate-200 text-sm" placeholder="Ej. pago no verificable, pedido duplicado, solicitud del cliente o dirección no atendida"></textarea>

                </label>

                <p class="mt-2 text-xs text-amber-700">El descarte aplica a cualquier causa operativa. Si existe un pago anticipado, la devolución deberá validarse por el procedimiento financiero de la empresa.</p>

                <div class="mt-6 grid grid-cols-2 gap-3"><button type="button" @click="cancelar=null" class="btn-secondary justify-center">Volver</button><button type="submit" class="inline-flex items-center justify-center rounded-xl bg-rose-600 px-4 py-2 text-sm font-black text-white hover:bg-rose-700">Confirmar cancelación</button></div>

            </form>

        </div>

    </div>

    <script>
        (() => {
            if (window.__aquaVidaPlanificacionAjax) return;
            window.__aquaVidaPlanificacionAjax = true;

            let solicitudActual = 0;
            const selectorPanel = '[data-aquavida-panel]';

            const esRutaPedidos = (url) =>
                url.pathname.replace(/\/+$/, '').endsWith('/pedidos');

            // Cualquier bandeja del centro de reparto se intercambia sin recargar.
            // El mapa se abre en una ventana aparte, por eso queda excluido.
            const esBandeja = (url) => {
                if (!esRutaPedidos(url)) return false;
                return url.searchParams.get('vista') !== 'mapa';
            };

            function mostrarCarga() {
                let indicador = document.getElementById('aquavida-planificacion-carga');
                if (!indicador) {
                    indicador = document.createElement('div');
                    indicador.id = 'aquavida-planificacion-carga';
                    indicador.className = 'fixed right-4 top-4 z-[9999] rounded-xl border border-sky-200 bg-white px-4 py-3 text-xs font-bold text-sky-700 shadow-lg';
                    indicador.setAttribute('role', 'status');
                    indicador.textContent = 'Actualizando bandeja…';
                    document.body.appendChild(indicador);
                }
            }

            function ocultarCarga() {
                document.getElementById('aquavida-planificacion-carga')?.remove();
            }

            async function actualizarPanel(destino, opciones = {}) {
                const url = new URL(destino, window.location.href);
                const agregarHistorial = opciones.historial !== false;

                if (!esBandeja(url)) {
                    window.location.href = url.href;
                    return;
                }

                const numeroSolicitud = ++solicitudActual;
                const posicionScroll = window.scrollY;
                const panelActual = document.querySelector(selectorPanel);
                const datosActuales = (window.Alpine && panelActual) ?
                    window.Alpine.$data(panelActual) :
                    null;
                const seleccionAnterior = Array.isArray(datosActuales?.seleccionados) ? [...datosActuales.seleccionados].map(Number) : [];
                // Identificador del repartidor con el que se renderizó la página actual.
                const repartidorActual = panelActual?.dataset.repartidorId || '';

                // Identificador solicitado para la nueva planificación.
                const repartidorDestino = url.searchParams.get('repartidor_id') || '';

                // Solo conservar la selección manual si no cambió el repartidor.
                const conservarSeleccion = repartidorActual === repartidorDestino;
                mostrarCarga();

                try {
                    const respuesta = await fetch(url.href, {
                        method: 'GET',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'text/html'
                        },
                        credentials: 'same-origin'
                    });

                    if (!respuesta.ok) {
                        throw new Error(`No se pudo actualizar la bandeja (HTTP ${respuesta.status}).`);
                    }

                    const html = await respuesta.text();
                    if (numeroSolicitud !== solicitudActual) return;

                    const documento = new DOMParser().parseFromString(html, 'text/html');
                    const panelNuevo = documento.querySelector(selectorPanel);
                    const panelVigente = document.querySelector(selectorPanel);

                    if (!panelVigente || !panelNuevo) {
                        throw new Error('No se encontró el panel de planificación.');
                    }

                    // Si sigue el mismo repartidor, no vuelvas a seleccionar toda la sugerencia:
                    // conserva únicamente la selección manual que siga visible y seleccionable.
                    if (conservarSeleccion) {
                        panelNuevo.removeAttribute('x-init');
                    }

                    if (window.Alpine) window.Alpine.destroyTree(panelVigente);
                    panelVigente.replaceWith(panelNuevo);
                    if (window.Alpine) window.Alpine.initTree(panelNuevo);

                    if (agregarHistorial) {
                        history.pushState({
                            scrollY: posicionScroll
                        }, '', url.href);
                    }

                    if (window.Alpine && conservarSeleccion) {
                        const idsDisponibles = new Set(
                            [...panelNuevo.querySelectorAll('[data-pedido-selector] input[type="checkbox"]')]
                            .map((input) => Number(input.value))
                        );
                        const nuevosDatos = window.Alpine.$data(panelNuevo);
                        nuevosDatos.seleccionados = seleccionAnterior.filter((id) => idsDisponibles.has(id));
                    }

                    requestAnimationFrame(() => {
                        window.scrollTo(0, posicionScroll);

                        if (url.hash) {
                            try {
                                document.querySelector(url.hash)?.scrollIntoView({
                                    block: 'start',
                                    behavior: 'smooth'
                                });
                            } catch (error) {
                                // Un ancla inválida no debe romper el cambio de bandeja.
                            }
                        }
                    });
                } catch (error) {
                    if (numeroSolicitud === solicitudActual) {
                        console.error('Error actualizando la bandeja:', error);
                        // Respaldo: si falla la actualización parcial, la navegación normal sigue disponible.
                        window.location.href = url.href;
                    }
                } finally {
                    if (numeroSolicitud === solicitudActual) ocultarCarga();
                }
            }

            // Filtros de compatibilidad y demás enlaces a la bandeja de planificación.
            document.addEventListener('click', (evento) => {
                if (evento.defaultPrevented || evento.button !== 0 || evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.altKey) return;
                const enlace = evento.target.closest('a[href]');
                if (!enlace || !enlace.closest(selectorPanel)) return;
                if (enlace.target === '_blank' || enlace.hasAttribute('download')) return;

                const url = new URL(enlace.href, window.location.href);
                if (!esBandeja(url)) return;
                evento.preventDefault();
                actualizarPanel(url.href);
            });

            // Filtros GET del dashboard, que pueden enviarse automáticamente desde Alpine.
            document.addEventListener('submit', (evento) => {
                const formulario = evento.target;
                if (!(formulario instanceof HTMLFormElement)) return;
                if (!formulario.closest(selectorPanel) || formulario.method.toLowerCase() !== 'get') return;

                const url = new URL(formulario.action || window.location.href, window.location.href);
                url.search = new URLSearchParams(
                    [...new FormData(formulario).entries()].filter(([, valor]) => typeof valor === 'string')
                ).toString();
                if (!esBandeja(url)) return;
                evento.preventDefault();
                actualizarPanel(url.href);
            });

            // El selector de repartidor emite este evento para evitar window.location.assign().
            window.addEventListener('aquavida:planificacion-cambio', (evento) => {
                if (typeof evento.detail === 'string') actualizarPanel(evento.detail);
            });

            window.addEventListener('popstate', (evento) => {
                actualizarPanel(window.location.href, {
                    historial: false,
                    estado: evento.state
                });
            });
        })();
    </script>
    @endunless

    @endif

</x-app-layout>