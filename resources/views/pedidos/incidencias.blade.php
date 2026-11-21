@php
    $urlDia = fn (string $dia): string => route('pedidos.incidencias', array_merge(
        request()->except(['page', 'dia']),
        ['dia' => $dia],
    ));
    $urlOrigen = fn (string $origen): string => route('pedidos.incidencias', array_merge(
        request()->except(['page', 'origen']),
        ['origen' => $origen],
    ));

    $dias = [
        'hoy' => 'Hoy',
        'anteriores' => 'Días anteriores',
        'todos' => 'Todo el historial',
    ];
    $origenes = [
        'todos' => 'Todo',
        'reparto' => 'Reparto',
        'cancelados' => 'Descartados',
    ];
    $tipos = ['todos' => 'Todos los motivos']
        + \App\Models\IncidenciaReparto::etiquetas()
        + \App\Models\Pedido::etiquetasCancelacion();
@endphp

<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-slate-800">Historial de incidencias</h2>
    </x-slot>

    <div class="min-h-screen bg-slate-50 py-10">
        <div class="mx-auto w-full max-w-6xl space-y-5 px-4 sm:px-6 lg:px-8">
            <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-col items-start gap-4 border-b border-slate-100 bg-slate-900 p-6 text-white sm:flex-row sm:items-center">
                    <span class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-cyan-400 text-lg font-black text-slate-950" aria-hidden="true">◈</span>

                    <div class="min-w-0">
                        <p class="text-[10px] font-black uppercase tracking-[.2em] text-cyan-300">Auditoría de última milla</p>
                        <h1 class="mt-0.5 text-xl font-black tracking-tight sm:text-2xl">Una sola línea de tiempo para reparto y descartes</h1>
                        <p class="mt-1 max-w-2xl text-sm text-slate-300">
                            Reportes en campo, rechazos en puerta, fraude de pago y territorios no autorizados. El pedido nunca se elimina: todo queda trazado aquí.
                        </p>
                    </div>
                </div>

                <div class="grid gap-2 p-4 sm:grid-cols-2 sm:p-6 lg:grid-cols-4">
                    <div class="rounded-2xl border border-slate-200 p-3">
                        <p class="text-[10px] font-black uppercase tracking-wider text-slate-500">Eventos hoy</p>
                        <p class="mt-1 text-2xl font-black tabular-nums text-slate-900">{{ number_format($resumen['total_hoy']) }}</p>
                    </div>
                    <div class="rounded-2xl border border-rose-200 bg-rose-50/60 p-3">
                        <p class="text-[10px] font-black uppercase tracking-wider text-rose-600">Incidencias de reparto</p>
                        <p class="mt-1 text-2xl font-black tabular-nums text-rose-700">{{ number_format($resumen['reparto_hoy']) }}</p>
                    </div>
                    <div class="rounded-2xl border border-amber-200 bg-amber-50/60 p-3">
                        <p class="text-[10px] font-black uppercase tracking-wider text-amber-700">Pago no verificado</p>
                        <p class="mt-1 text-2xl font-black tabular-nums text-amber-800">{{ number_format($resumen['pago_hoy']) }}</p>
                    </div>
                    <div class="rounded-2xl border border-violet-200 bg-violet-50/60 p-3">
                        <p class="text-[10px] font-black uppercase tracking-wider text-violet-700">Territorio no autorizado</p>
                        <p class="mt-1 text-2xl font-black tabular-nums text-violet-800">{{ number_format($resumen['territorio_hoy']) }}</p>
                    </div>
                </div>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex flex-wrap gap-1.5">
                        @foreach($dias as $valor => $etiqueta)
                            <a href="{{ $urlDia($valor) }}"
                               class="rounded-xl px-3 py-1.5 text-[11px] font-black transition {{ $filtros['dia'] === $valor ? 'bg-slate-900 text-white shadow-sm' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                                {{ $etiqueta }}
                            </a>
                        @endforeach
                    </div>

                    <div class="flex flex-wrap gap-1.5">
                        @foreach($origenes as $valor => $etiqueta)
                            <a href="{{ $urlOrigen($valor) }}"
                               class="rounded-xl px-3 py-1.5 text-[11px] font-black transition {{ $filtros['origen'] === $valor ? 'bg-cyan-500 text-slate-950 shadow-sm' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                                {{ $etiqueta }}
                            </a>
                        @endforeach
                    </div>
                </div>

                <form method="GET" action="{{ route('pedidos.incidencias') }}" class="mt-3 flex flex-col gap-2 border-t border-slate-100 pt-3 sm:flex-row sm:items-center sm:justify-between">
                    <input type="hidden" name="dia" value="{{ $filtros['dia'] }}">
                    <input type="hidden" name="origen" value="{{ $filtros['origen'] }}">

                    <label class="flex min-w-0 flex-1 items-center gap-2 text-[10px] font-black uppercase tracking-wider text-slate-500">
                        Motivo
                        <select name="tipo" class="w-full rounded-xl border-slate-200 text-xs font-semibold text-slate-700">
                            @foreach($tipos as $valor => $etiqueta)
                                <option value="{{ $valor }}" @selected($filtros['tipo'] === $valor)>{{ $etiqueta }}</option>
                            @endforeach
                        </select>
                    </label>

                    <div class="flex gap-2">
                        <a href="{{ route('pedidos.incidencias') }}" class="btn-secondary justify-center whitespace-nowrap text-xs">Limpiar</a>
                        <button type="submit" class="btn-primary justify-center whitespace-nowrap text-xs">Filtrar</button>
                    </div>
                </form>
            </section>

            <div class="flex items-center justify-between px-1">
                <p class="text-xs font-bold text-slate-500">
                    {{ number_format($eventos->total()) }} evento(s) · página {{ $eventos->currentPage() }} de {{ $eventos->lastPage() }}
                </p>
                <a href="{{ route('pedidos.panel') }}" class="text-xs font-black text-sky-700 hover:text-sky-900">← Volver al centro de reparto</a>
            </div>

            <div class="space-y-3">
                @forelse($eventos as $evento)
                    @php
                        $esReparto = $evento->origen === 'reparto';
                        $tipoEtiqueta = $esReparto
                            ? \App\Models\IncidenciaReparto::etiqueta((string) $evento->tipo)
                            : \App\Models\Pedido::etiquetaCancelacion($evento->tipo);
                        $icono = $esReparto
                            ? match ($evento->tipo) {
                                \App\Models\IncidenciaReparto::BIDON_ROTO => '⛓',
                                \App\Models\IncidenciaReparto::FUGA => '≈',
                                \App\Models\IncidenciaReparto::CLIENTE_AUSENTE => '⌂',
                                \App\Models\IncidenciaReparto::CLIENTE_REFUSO => '✕',
                                default => '!',
                            }
                            : match ($evento->tipo) {
                                \App\Models\Pedido::CANCELACION_PAGO => '⛔',
                                \App\Models\Pedido::CANCELACION_TERRITORIO => '⌖',
                                \App\Models\Pedido::CANCELACION_CLIENTE => '☎',
                                \App\Models\Pedido::CANCELACION_DUPLICADO => '⧉',
                                default => '•',
                            };
                        $chip = $esReparto
                            ? 'bg-rose-100 text-rose-700'
                            : match ($evento->tipo) {
                                \App\Models\Pedido::CANCELACION_PAGO => 'bg-amber-100 text-amber-800',
                                \App\Models\Pedido::CANCELACION_TERRITORIO => 'bg-violet-100 text-violet-700',
                                default => 'bg-slate-200 text-slate-700',
                            };
                        $estado = $evento->estado_entrega === 'cancelado'
                            ? ['Cancelado', 'bg-slate-200 text-slate-700']
                            : ['Reprogramación pendiente', 'bg-sky-100 text-sky-700'];
                        $urlPedido = $evento->estado_entrega === 'cancelado'
                            ? route('pedidos.index', ['estado' => 'cancelado', 'buscar' => $evento->codigo_comprobante])
                            : route('pedidos.index', ['estado' => 'reprogramacion_pendiente', 'buscar' => $evento->codigo_comprobante]);
                    @endphp

                    <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition hover:border-sky-200 hover:shadow-md">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div class="flex min-w-0 items-start gap-3">
                                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl text-sm font-black {{ $chip }}" aria-hidden="true">{{ $icono }}</span>

                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="text-sm font-black text-slate-900">{{ $tipoEtiqueta }}</p>
                                        <span class="rounded-full px-2 py-0.5 text-[9px] font-black uppercase tracking-wider {{ $esReparto ? 'bg-rose-50 text-rose-700' : 'bg-slate-100 text-slate-600' }}">
                                            {{ $esReparto ? 'Reparto' : 'Descarte' }}
                                        </span>
                                    </div>

                                    <p class="mt-1 text-xs font-semibold text-slate-500">
                                        {{ $evento->codigo_comprobante }} · {{ $evento->cliente_nombre ?? 'Cliente sin nombre' }}
                                        @if($evento->producto)
                                            · {{ $evento->cantidad }}x {{ $evento->producto }}
                                        @endif
                                    </p>

                                    @if(filled($evento->observacion))
                                        <p class="mt-2 rounded-xl bg-slate-50 px-3 py-2 text-xs leading-5 text-slate-600">{{ $evento->observacion }}</p>
                                    @endif

                                    <p class="mt-2 text-[10px] font-semibold text-slate-400">
                                        {{ \App\Services\HistorialIncidenciasService::fechaLegible($evento->fecha) }}
                                        @if($evento->reportado_por)
                                            · Reportado por {{ $evento->reportado_por }}
                                        @endif
                                        @if($evento->direccion)
                                            · {{ $evento->direccion }}
                                        @endif
                                    </p>
                                </div>
                            </div>

                            <div class="flex shrink-0 flex-wrap items-center gap-2 sm:flex-col sm:items-end">
                                <span class="rounded-full px-2.5 py-1 text-[10px] font-black {{ $estado[1] }}">{{ $estado[0] }}</span>
                                <a href="{{ $urlPedido }}" class="text-[10px] font-black text-sky-700 hover:text-sky-900">Ver pedido →</a>
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center">
                        <p class="text-4xl" aria-hidden="true">◌</p>
                        <p class="mt-3 text-sm font-black text-slate-700">Sin eventos para este filtro</p>
                        <p class="mt-1 text-xs text-slate-500">Prueba con “Todo el historial” o cambia el motivo seleccionado.</p>
                    </div>
                @endforelse
            </div>

            @if($eventos->hasPages())
                <div class="rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-sm">
                    {{ $eventos->links() }}
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
