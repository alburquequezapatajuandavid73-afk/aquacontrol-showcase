@php
    /** @var \App\Models\Pedido $pedido */
    $origenPedido = $pedido->origen ?: \App\Models\Pedido::ORIGEN_APP_MOVIL;
    $esPos = $origenPedido === \App\Models\Pedido::ORIGEN_POS;

    $borde = $pagoPendiente
        ? 'border-violet-200'
        : ($zonaPrincipal
            ? 'border-emerald-200'
            : ($zonaApoyo
                ? 'border-sky-200'
                : ($otraSede
                    ? 'border-rose-200'
                    : ($mismaSede ? 'border-amber-200' : 'border-slate-200'))));
@endphp

<article
    data-pedido-card
    data-pedido-id="{{ $pedido->id }}"
    data-origen="{{ $origenPedido }}"
    x-cloak
    x-show="origenFiltro === 'todos' || origenes[{{ $pedido->id }}] === origenFiltro"
    class="group overflow-hidden rounded-2xl border bg-white shadow-sm transition hover:border-sky-300 hover:shadow-md {{ $borde }}"
>
    <div class="flex items-start gap-3 p-3 sm:p-4">
        <label
            data-pedido-selector
            class="mt-0.5 inline-flex shrink-0 cursor-pointer items-center justify-center rounded-xl border p-2 transition has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-40"
            :class="seleccionados.includes({{ $pedido->id }}) ? 'border-emerald-300 bg-emerald-50 text-emerald-700' : 'border-slate-200 bg-slate-50 text-slate-500 hover:border-sky-300'"
            title="Seleccionar pedido para el lote"
        >
            <input
                type="checkbox"
                value="{{ $pedido->id }}"
                x-model.number="seleccionados"
                :disabled="!seleccionados.includes({{ $pedido->id }}) && capacidad !== null && unidadesSeleccionadas() + {{ $unidadesPedido }} > capacidad"
                class="h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"
            >
            <span class="sr-only">Seleccionar {{ $pedido->codigo_comprobante }}</span>
        </label>

        <div class="min-w-0 flex-1">
            <div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
                <span class="font-black text-slate-900">{{ $pedido->codigo_comprobante }}</span>

                <span class="rounded-md px-1.5 py-0.5 text-[9px] font-black uppercase tracking-wide {{ $esPos ? 'bg-slate-200 text-slate-700' : 'bg-cyan-50 text-cyan-700 ring-1 ring-cyan-100' }}">
                    {{ $esPos ? 'POS' : 'App' }}
                </span>

                <span class="min-w-0 truncate text-sm font-bold text-slate-800">
                    {{ $pedido->cliente?->nombre ?? 'Cliente móvil' }}
                </span>

                @if($sinClasificar)
                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[9px] font-black uppercase tracking-wide text-amber-800">PENDIENTE DE CLASIFICACIÓN</span>
                @elseif($zonaPrincipal)
                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[9px] font-black uppercase tracking-wide text-emerald-700">ZONA PRINCIPAL</span>
                @elseif($zonaApoyo)
                    <span class="rounded-full bg-sky-100 px-2 py-0.5 text-[9px] font-black uppercase tracking-wide text-sky-700">ZONA DE APOYO</span>
                @elseif($mismaSede)
                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[9px] font-black uppercase tracking-wide text-amber-700">MISMA SEDE · FUERA DE COBERTURA</span>
                @elseif($otraSede)
                    <span class="rounded-full bg-rose-100 px-2 py-0.5 text-[9px] font-black uppercase tracking-wide text-rose-700">OTRA SEDE</span>
                @endif

                @if($pagoPendiente)
                    <span class="rounded-full bg-violet-100 px-2 py-0.5 text-[9px] font-black uppercase tracking-wide text-violet-800">PAGO DIGITAL POR VERIFICAR</span>
                @elseif($pagoVerificado)
                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[9px] font-black uppercase tracking-wide text-emerald-800">PAGO VERIFICADO</span>
                @endif

                @if($fueraRadio)
                    <span class="rounded-full bg-rose-100 px-2 py-0.5 text-[9px] font-black uppercase tracking-wide text-rose-700">FUERA DE RADIO</span>
                @elseif($cercaLimite)
                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[9px] font-black uppercase tracking-wide text-amber-800">CERCA DEL LÍMITE</span>
                @elseif($ubicacionCoherente)
                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[9px] font-black uppercase tracking-wide text-emerald-700">UBICACIÓN COHERENTE</span>
                @endif
            </div>

            <p class="mt-1.5 min-w-0 break-words text-sm font-semibold leading-5 text-slate-700">
                <span aria-hidden="true">📍</span>
                @if($pedido->direccion_alias)
                    <span class="font-black text-sky-700">{{ $pedido->direccion_alias }} · </span>
                @endif
                {{ $pedido->direccion_envio ?: 'Sin dirección registrada' }}
            </p>

            <p class="mt-0.5 min-w-0 break-words text-[11px] text-slate-500">
                {{ $pedido->sede_nombre_entrega ?? $pedido->sede?->nombre ?? 'Sin sede' }}
                · {{ $pedido->zona_nombre_entrega ?? $pedido->zonaReparto?->nombre ?? 'Sin zona' }}
                @if($pedido->sector_entrega) · {{ $pedido->sector_entrega }} @endif
            </p>

            @if($pedido->referencia_entrega)
                <p class="mt-0.5 min-w-0 break-words text-[11px] italic text-slate-400">Ref.: {{ $pedido->referencia_entrega }}</p>
            @endif

            <div class="mt-2 flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-slate-600">
                <span class="inline-flex items-center gap-1 font-bold">
                    <span class="text-slate-400">Unidades</span>
                    {{ $unidadesPedido }}
                </span>
                <span class="inline-flex items-center gap-1 font-bold">
                    <span class="text-slate-400">Total</span>
                    S/ {{ number_format((float) $pedido->total, 2) }}
                </span>
                <span class="inline-flex min-w-0 items-center gap-1 font-semibold text-slate-500">
                    <span class="text-slate-400">Pago</span>
                    <span class="truncate">{{ \App\Support\EtiquetaOperacion::de($pedido->pasarela_pago ?: $pedido->metodo_pago) }}</span>
                </span>
                @if($pedido->distancia_zona_entrega_km !== null)
                    <span class="font-semibold {{ $fueraRadio ? 'text-rose-700' : ($cercaLimite ? 'text-amber-700' : 'text-emerald-700') }}">
                        {{ number_format((float) $pedido->distancia_zona_entrega_km, 2) }} km
                    </span>
                @endif
            </div>

            @if($pagoPendiente || $sinClasificar || (!$compatible && $repartidorSeleccionado))
                <p class="mt-2 inline-flex items-center gap-1 rounded-lg bg-amber-50 px-2 py-1 text-[10px] font-black text-amber-800">
                    <span aria-hidden="true">!</span>
                    {{ $pagoPendiente ? 'Verificar pago antes de asignar' : ($sinClasificar ? 'Clasificar antes de asignar' : 'Requiere otro repartidor') }}
                </p>
            @endif
        </div>

        <div class="flex shrink-0 flex-col items-end gap-1">
            <div class="flex flex-wrap items-center justify-end gap-1">
                @if($telefonoLlamar)
                    <a href="tel:{{ $telefonoLlamar }}" class="grid h-8 w-8 place-items-center rounded-lg border border-slate-200 bg-white text-xs text-slate-600 transition hover:border-sky-300 hover:text-sky-700" title="Llamar al cliente" aria-label="Llamar a {{ $pedido->cliente?->nombre }}">
                        <span aria-hidden="true">📞</span>
                    </a>
                @endif

                @if($telefonoWhatsapp)
                    <a href="https://wa.me/{{ $telefonoWhatsapp }}?text={{ urlencode('Hola '.$pedido->cliente?->nombre.', le escribimos por su pedido '.$pedido->codigo_comprobante.'.') }}" target="_blank" rel="noopener" class="grid h-8 w-8 place-items-center rounded-lg border border-emerald-200 bg-emerald-50 text-xs text-emerald-700 transition hover:bg-emerald-100" title="Escribir por WhatsApp" aria-label="Escribir por WhatsApp">
                        <span aria-hidden="true">💬</span>
                    </a>
                @endif

                <a href="{{ $urlNavegacion }}" target="_blank" rel="noopener" class="grid h-8 w-8 place-items-center rounded-lg border border-sky-200 bg-sky-50 text-xs text-sky-700 transition hover:bg-sky-100" title="Cómo llegar en Google Maps" aria-label="Cómo llegar en Google Maps">
                    <span aria-hidden="true">🧭</span>
                </a>

                @if($datosComprobante)
                    <button type="button" @click="comprobante={{ Illuminate\Support\Js::from($datosComprobante) }}" class="grid h-8 w-8 place-items-center rounded-lg border border-violet-200 bg-violet-50 text-xs text-violet-700 transition hover:bg-violet-100" title="Ver comprobante de pago" aria-label="Ver comprobante de pago">
                        <span aria-hidden="true">◉</span>
                    </button>
                @endif

                <button type="button" @click="detalle={{ Illuminate\Support\Js::from($pedidoDetalle) }}" class="inline-flex h-8 items-center rounded-lg border border-slate-200 bg-white px-2.5 text-[10px] font-black text-slate-700 transition hover:border-sky-300 hover:text-sky-700">
                    Detalle
                </button>

                @if($asignable)
                    <button type="button" @click="cancelar={ codigo: {{ Illuminate\Support\Js::from($pedido->codigo_comprobante) }}, url: {{ Illuminate\Support\Js::from(route('pedidos.cancelar', $pedido)) }} }" class="grid h-8 w-8 place-items-center rounded-lg border border-rose-200 bg-rose-50 text-xs text-rose-700 transition hover:bg-rose-100" title="Descartar pedido" aria-label="Descartar pedido">
                        <span aria-hidden="true">✕</span>
                    </button>
                @endif
            </div>

            <x-erp.status-badge :status="$pedido->estado_entrega" :label="\App\Support\EtiquetaOperacion::de($pedido->estado_entrega)" />
        </div>
    </div>

    @if($sinClasificar || $fueraRadio)
        <details class="group/zona border-t border-slate-100 bg-slate-50/60">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-2 px-3 py-2 text-[10px] font-black uppercase tracking-wide text-slate-500 transition hover:text-sky-700 sm:px-4">
                <span>{{ $sinClasificar ? 'Clasificar destino' : 'Corregir zona' }}</span>
                <span class="text-slate-400 transition group-open/zona:rotate-180" aria-hidden="true">⌄</span>
            </summary>

            <form action="{{ route('pedidos.cobertura', $pedido) }}" method="POST" class="flex w-full min-w-0 flex-col gap-2 border-t border-slate-100 bg-white px-3 py-3 sm:flex-row sm:items-center sm:px-4">
                @csrf
                @method('PATCH')

                <select name="zona_reparto_id" required class="min-w-0 flex-1 rounded-xl border-slate-200 py-2 text-xs">
                    <option value="">Seleccionar zona</option>
                    @foreach($sedes as $sede)
                        <optgroup label="{{ $sede->nombre }}">
                            @foreach($sede->zonas as $zona)
                                <option value="{{ $zona->id }}" @selected($pedido->zona_reparto_id === $zona->id)>
                                    {{ $zona->nombre }}{{ $zona->distrito ? ' · '.$zona->distrito : '' }}
                                </option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>

                <button class="btn-secondary justify-center">
                    {{ $fueraRadio && $sinClasificar ? 'Confirmar zona' : 'Guardar zona' }}
                </button>
            </form>

            @if($fueraRadio && $sinClasificar)
                <p class="border-t border-rose-100 bg-rose-50 px-3 py-2 text-[10px] font-semibold text-rose-800 sm:px-4">
                    La ubicación está fuera del radio orientativo. Revisa el mapa; guardar una zona será la confirmación administrativa final.
                </p>
            @endif
        </details>
    @endif
</article>
