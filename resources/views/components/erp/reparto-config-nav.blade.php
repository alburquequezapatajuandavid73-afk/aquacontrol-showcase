@props([
    'active' => null,
    'sede' => null,
])

@php
    $sedeContexto = $sede ?? ($sedeOperativaGlobal ?? null);
    $base = 'inline-flex shrink-0 items-center gap-2 rounded-xl border px-3.5 py-2 text-xs font-black transition';
    $normal = 'border-slate-200 bg-white text-slate-600 hover:border-sky-300 hover:text-sky-700';
    $seleccionado = 'border-sky-600 bg-sky-600 text-white shadow-sm';
@endphp

<nav {{ $attributes->merge(['class' => 'flex items-center gap-2 overflow-x-auto pb-1']) }} aria-label="Configuración logística">
    <span class="shrink-0 pr-1 text-[10px] font-black uppercase tracking-[.16em] text-slate-400">Territorio de la empresa</span>
    <a href="{{ route('empresa.sedes.index') }}" class="{{ $base }} {{ $active === 'sedes' ? $seleccionado : $normal }}">
        <span aria-hidden="true">⌂</span> Sucursales
    </a>
    @if($sedeContexto)
        <a href="{{ route('empresa.sedes.zonas', $sedeContexto) }}" class="{{ $base }} {{ $active === 'zonas' ? $seleccionado : $normal }}">
            <span aria-hidden="true">⌖</span> Zonas
        </a>
    @else
        <span class="{{ $base }} cursor-not-allowed border-slate-100 bg-slate-50 text-slate-400" title="Selecciona una sede operativa para consultar sus zonas">
            <span aria-hidden="true">⌖</span> Zonas
        </span>
    @endif
    @can('modulo usuarios')
        <a href="{{ route('usuarios.index', array_filter(['vista' => $sedeContexto ? 'sede' : 'todas', 'sede_id' => $sedeContexto?->id, 'rol' => 'Repartidor'])) }}" class="{{ $base }} {{ $active === 'repartidores' ? $seleccionado : $normal }}">
            <span aria-hidden="true">♙</span> Cobertura de repartidores
        </a>
    @endcan
</nav>
