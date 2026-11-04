@php
    /** @var \App\Models\Pedido $pedido */
    $pagoPorVerificar = $pedido->bloqueadoPorRevisionPago();
    $sinClasificar = $pedido->clasificacion_entrega !== \App\Models\ClienteDireccion::CLASIFICADA;
    $zona = $pedido->zonaReparto;
    $urlBandeja = route('pedidos.index', [
        'estado' => $pedido->estado_entrega,
        'buscar' => $pedido->codigo_comprobante,
    ]).'#pedidos-pendientes';
@endphp

<article class="group min-w-0 px-3 py-2.5 transition hover:bg-slate-50">
    <div class="flex min-w-0 items-start justify-between gap-2">
        <div class="min-w-0">
            <a href="{{ $urlBandeja }}"
               class="block truncate text-xs font-black text-slate-900 transition hover:text-sky-700">
                {{ $pedido->codigo_comprobante }}
            </a>

            <p class="mt-0.5 truncate text-[11px] font-semibold text-slate-600">
                {{ $pedido->cliente?->nombre ?? 'Cliente sin nombre' }}
            </p>
        </div>

        <span class="shrink-0 rounded-md bg-slate-100 px-1.5 py-0.5 text-[9px] font-black tabular-nums text-slate-600">
            S/ {{ number_format((float) $pedido->total, 2) }}
        </span>
    </div>

    <p class="mt-1.5 text-[10px] leading-4 text-slate-500">
        {{ $pedido->direccion_envio ?: 'Sin dirección registrada' }}@if($pedido->distrito_entrega) · {{ $pedido->distrito_entrega }}@endif
    </p>

    <div class="mt-2 flex min-w-0 flex-wrap gap-1">
        @if($sinClasificar)
            <span class="rounded-full bg-amber-100 px-1.5 py-0.5 text-[8px] font-black uppercase tracking-wide text-amber-800">Sin clasificar</span>
        @endif

        @if($pagoPorVerificar)
            <span class="rounded-full bg-violet-100 px-1.5 py-0.5 text-[8px] font-black uppercase tracking-wide text-violet-800">Pago por verificar</span>
        @endif

        @if($zona)
            <span class="max-w-full truncate rounded-full bg-slate-100 px-1.5 py-0.5 text-[8px] font-bold text-slate-600">{{ $zona->nombre }}</span>
        @endif

        @if($pedido->sede)
            <span class="max-w-full truncate rounded-full bg-sky-50 px-1.5 py-0.5 text-[8px] font-bold text-sky-700">{{ $pedido->sede->nombre }}</span>
        @endif
    </div>

    <div class="mt-2 flex min-w-0 items-center justify-between gap-2">
        <span class="min-w-0 truncate text-[9px] text-slate-400">
            {{ $pedido->delivery?->repartidor?->usuario ? 'Repartidor: '.$pedido->delivery->repartidor->usuario : 'Sin repartidor asignado' }}
        </span>

        <a href="{{ $urlBandeja }}"
           class="shrink-0 rounded-md border border-slate-200 bg-white px-1.5 py-0.5 text-[8px] font-black uppercase tracking-wide text-slate-600 transition hover:border-sky-300 hover:text-sky-700">
            Abrir
        </a>
    </div>
</article>
