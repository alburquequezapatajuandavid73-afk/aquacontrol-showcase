@php($maximoMensual = max(1, $ventasMensuales->max('total')))
<x-app-layout>
    <div class="min-h-screen bg-slate-50/70 py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <header class="flex flex-col gap-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm md:flex-row md:items-center md:justify-between">
                <div>
                    <p class="text-xs font-black uppercase tracking-[0.2em] text-sky-700">Plataforma</p>
                    <h1 class="mt-1 text-2xl font-black text-slate-900">Hola, {{ auth()->user()->usuario }}</h1>
                    <p class="mt-1 text-sm text-slate-500">Estado de todas las empresas al {{ now('America/Lima')->locale('es')->translatedFormat('j \d\e F \d\e Y') }}. Para operar con los datos de una empresa, entra a ella.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('plataforma.empresas.create') }}" class="btn-primary justify-center">+ Nueva empresa</a>
                    <a href="{{ route('plataforma.empresas.index') }}" class="btn-secondary justify-center">Ver empresas</a>
                </div>
            </header>

            <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <x-erp.metric-card label="Empresas activas" :value="$kpis['empresas_activas'].' de '.$kpis['empresas_total']" tone="violet" />
                <x-erp.metric-card label="Sucursales activas" :value="$kpis['sucursales']" tone="sky" />
                <x-erp.metric-card label="Ventas del mes (todas)" :value="'S/ '.number_format($kpis['ventas_mes'], 2)" tone="emerald" />
                <x-erp.metric-card label="Pedidos de hoy" :value="$kpis['pedidos_hoy']" :detail="$kpis['usuarios'].' usuarios · '.$kpis['clientes'].' clientes'" tone="amber" />
            </section>

            <div class="grid gap-6 lg:grid-cols-[1.4fr_1fr]">
                <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 class="text-sm font-black uppercase tracking-wider text-slate-700">Ventas de la plataforma</h2>
                    <p class="text-xs text-slate-500">Últimos 6 meses, sin ventas anuladas.</p>
                    <div class="mt-6 flex h-48 items-end gap-3" role="img" aria-label="Ventas mensuales de los últimos 6 meses">
                        @foreach($ventasMensuales as $mes)
                            <div class="flex h-full flex-1 flex-col items-center justify-end gap-2">
                                <span class="text-[11px] font-bold text-slate-500">{{ $mes['total'] > 0 ? 'S/ '.number_format($mes['total'], 0) : '' }}</span>
                                <div class="w-full rounded-t-lg bg-sky-600" style="height: {{ max(2, round($mes['total'] / $maximoMensual * 100)) }}%"></div>
                                <span class="text-xs font-semibold text-slate-600">{{ $mes['etiqueta'] }}</span>
                            </div>
                        @endforeach
                    </div>
                </section>

                <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 class="text-sm font-black uppercase tracking-wider text-slate-700">Requieren atención</h2>
                    <ul class="mt-4 space-y-2">
                        @forelse($atencion as $alerta)
                            @php($tonos = ['rose' => 'border-rose-200 bg-rose-50 text-rose-800', 'amber' => 'border-amber-200 bg-amber-50 text-amber-900', 'slate' => 'border-slate-200 bg-slate-50 text-slate-600'])
                            <li class="flex items-center justify-between gap-3 rounded-xl border px-3 py-2 text-xs font-semibold {{ $tonos[$alerta['tono']] }}">
                                <span>{{ $alerta['mensaje'] }}</span>
                                @if($alerta['empresa']->activo)
                                    <form method="POST" action="{{ route('plataforma.empresas.entrar', $alerta['empresa']) }}">@csrf
                                        <button class="shrink-0 font-black underline underline-offset-2">Revisar</button>
                                    </form>
                                @endif
                            </li>
                        @empty
                            <li class="rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-800">Todas las empresas activas tienen personal y ventas recientes.</li>
                        @endforelse
                    </ul>
                </section>
            </div>

            <div class="grid gap-6 lg:grid-cols-[1.4fr_1fr]">
                <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 p-6">
                        <h2 class="text-sm font-black uppercase tracking-wider text-slate-700">Empresas por ventas del mes</h2>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[560px] text-left text-sm">
                            <thead class="text-[10px] font-black uppercase tracking-wider text-slate-500">
                                <tr><th class="p-4">Empresa</th><th class="p-4 text-right">Ventas del mes</th><th class="p-4 text-right">Pedidos hoy</th><th class="p-4 text-right">Usuarios</th><th class="p-4"></th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse($ranking as $fila)
                                    <tr>
                                        <td class="p-4">
                                            <p class="font-black text-slate-900">{{ $fila['empresa']->nombre_comercial ?: $fila['empresa']->razon_social }}</p>
                                            <p class="text-xs text-slate-500">Última venta: {{ $fila['ultima_venta']?->locale('es')->diffForHumans() ?? 'sin ventas' }}</p>
                                        </td>
                                        <td class="p-4 text-right font-black text-slate-900">S/ {{ number_format($fila['ventas_mes'], 2) }}</td>
                                        <td class="p-4 text-right font-bold text-slate-700">{{ $fila['pedidos_hoy'] }}</td>
                                        <td class="p-4 text-right font-bold text-slate-700">{{ $fila['usuarios'] }}</td>
                                        <td class="p-4 text-right">
                                            <form method="POST" action="{{ route('plataforma.empresas.entrar', $fila['empresa']) }}">@csrf
                                                <button class="rounded-xl bg-sky-700 px-3 py-2 text-xs font-black text-white hover:bg-sky-800">Entrar</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="p-8 text-center text-sm text-slate-500">Aún no hay empresas activas.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 class="text-sm font-black uppercase tracking-wider text-slate-700">Actividad de plataforma</h2>
                    <ul class="mt-4 space-y-3">
                        @forelse($actividad as $evento)
                            <li class="border-l-2 border-sky-300 pl-3">
                                <p class="text-sm font-bold text-slate-800">{{ $evento->titulo }} · <span class="font-semibold text-slate-500">{{ $evento->empresa?->nombre_comercial ?: $evento->empresa?->razon_social }}</span></p>
                                <p class="text-xs text-slate-500">{{ $evento->descripcion }}</p>
                                <p class="text-[11px] text-slate-400">{{ $evento->created_at?->locale('es')->diffForHumans() }}</p>
                            </li>
                        @empty
                            <li class="text-sm text-slate-500">Sin actividad registrada todavía.</li>
                        @endforelse
                    </ul>
                </section>
            </div>
        </div>
    </div>
</x-app-layout>
