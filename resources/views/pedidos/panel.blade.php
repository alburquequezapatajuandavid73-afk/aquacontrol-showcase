@php
    $accesos = [
        ['estado' => 'pendiente', 'nombre' => 'Pendientes', 'detalle' => 'Por planificar', 'icono' => '◷', 'chip' => 'bg-amber-100 text-amber-700'],
        ['estado' => 'asignado', 'nombre' => 'Asignados', 'detalle' => 'Esperando reparto', 'icono' => '▣', 'chip' => 'bg-violet-100 text-violet-700'],
        ['estado' => 'en_ruta', 'nombre' => 'En ruta', 'detalle' => 'En distribución', 'icono' => '➜', 'chip' => 'bg-sky-100 text-sky-700'],
        ['estado' => 'entregado', 'nombre' => 'Entregados', 'detalle' => 'Historial de entregas', 'icono' => '✓', 'chip' => 'bg-emerald-100 text-emerald-700'],
        ['estado' => 'reprogramacion_pendiente', 'nombre' => 'Reprogramar', 'detalle' => 'Entregas por reagendar', 'icono' => '↻', 'chip' => 'bg-rose-100 text-rose-700'],
        ['estado' => 'cancelado', 'nombre' => 'Incidencias', 'detalle' => 'Historial unificado', 'icono' => '!', 'chip' => 'bg-rose-100 text-rose-700'],
    ];

    $urlMapa = route('pedidos.index', ['estado' => 'en_ruta', 'vista' => 'mapa']);
@endphp

<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-slate-800">Centro de reparto</h2>
    </x-slot>

    <div class="min-h-screen bg-slate-50 py-10">
        <div class="mx-auto w-full max-w-4xl px-4 sm:px-6 lg:px-8">
            <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-col items-start gap-4 border-b border-slate-100 bg-slate-900 p-6 text-white sm:flex-row sm:items-center">
                    <span class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-cyan-400 text-lg font-black text-slate-950" aria-hidden="true">◈</span>

                    <div class="min-w-0">
                        <p class="text-[10px] font-black uppercase tracking-[.2em] text-cyan-300">Vista unificada</p>
                        <h1 class="mt-0.5 text-xl font-black tracking-tight sm:text-2xl">El panel consolidado ahora es el centro de reparto</h1>
                        <p class="mt-1 max-w-2xl text-sm text-slate-300">
                            Las bandejas ya no se muestran todas a la vez: elige una tarjeta del resumen y verás solo sus pedidos, sin cambiar de página.
                        </p>
                    </div>
                </div>

                <div class="grid gap-2 p-4 sm:grid-cols-2 sm:p-6">
                    @foreach($accesos as $acceso)
                        @php
                            $total = $acceso['estado'] === 'entregado'
                                ? (int) ($conteos['entregado_hoy'] ?? $conteos['entregado'] ?? 0)
                                : ($acceso['estado'] === 'cancelado'
                                    ? (int) ($resumenIncidencias['total_hoy'] ?? 0)
                                    : (int) ($conteos[$acceso['estado']] ?? 0));
                            $urlAcceso = $acceso['estado'] === 'cancelado'
                                ? route('pedidos.incidencias')
                                : route('pedidos.index', ['estado' => $acceso['estado']]);
                        @endphp

                        <a href="{{ $urlAcceso }}"
                           class="flex items-center gap-3 rounded-2xl border border-slate-200 px-3 py-2.5 transition hover:border-sky-300 hover:bg-sky-50/60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">
                            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl text-sm {{ $acceso['chip'] }}" aria-hidden="true">{{ $acceso['icono'] }}</span>

                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-black text-slate-900">{{ $acceso['nombre'] }}</span>
                                <span class="block truncate text-[10px] font-semibold text-slate-500">{{ $acceso['detalle'] }}</span>
                            </span>

                            <span class="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-xs font-black tabular-nums text-slate-700">{{ number_format($total) }}</span>
                            <span class="shrink-0 text-slate-300" aria-hidden="true">→</span>
                        </a>
                    @endforeach
                </div>

                <div class="flex flex-col gap-2 border-t border-slate-100 bg-slate-50 p-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                    <p class="text-[10px] font-semibold text-slate-500">
                        El historial unificado conserva incidencias de reparto y pedidos descartados: {{ number_format($resumenIncidencias['total_hoy'] ?? 0) }} evento(s) hoy.
                    </p>

                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('pedidos.index') }}" class="btn-primary justify-center whitespace-nowrap">
                            <span aria-hidden="true">←</span>
                            Ir al centro de reparto
                        </a>

                        <button type="button"
                                onclick="window.open('{{ $urlMapa }}', '_blank', 'noopener')"
                                class="btn-secondary justify-center whitespace-nowrap">
                            <span aria-hidden="true">◉</span>
                            Ver mapa
                        </button>
                    </div>
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
