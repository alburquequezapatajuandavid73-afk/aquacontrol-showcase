<x-app-layout>
    <div class="min-h-screen bg-slate-50/70 py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <header class="flex flex-col gap-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm md:flex-row md:items-center md:justify-between">
                <div>
                    <p class="text-xs font-black uppercase tracking-[0.2em] text-indigo-600">Plataforma</p>
                    <h1 class="mt-1 text-2xl font-black text-slate-900">Empresas</h1>
                    <p class="mt-1 text-sm text-slate-500">Alta, estado y soporte de cada planta que usa el sistema. Al entrar a una empresa, todo el panel opera con sus datos.</p>
                </div>
                <a href="{{ route('plataforma.empresas.create') }}" class="btn-primary justify-center">+ Nueva empresa</a>
            </header>

            <section class="grid gap-4 sm:grid-cols-3">
                <x-erp.metric-card label="Empresas activas" :value="$resumen['empresas_activas'].' de '.$empresas->count()" tone="violet" />
                <x-erp.metric-card label="Sucursales activas" :value="$resumen['sucursales']" tone="sky" />
                <x-erp.metric-card label="Usuarios activos" :value="$resumen['usuarios']" tone="emerald" />
            </section>

            <form method="GET" class="flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:flex-row">
                <input name="buscar" value="{{ $buscar }}" placeholder="Razón social, nombre comercial, RUC o código…" class="flex-1 rounded-xl border-slate-300 text-sm">
                <button class="btn-secondary justify-center">Buscar</button>
            </form>

            <div class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[960px] text-left text-sm">
                        <thead class="bg-slate-900 text-[10px] font-black uppercase tracking-wider text-slate-300">
                            <tr>
                                <th class="p-4">Empresa</th>
                                <th class="p-4">Código de acceso</th>
                                <th class="p-4 text-right">Sucursales</th>
                                <th class="p-4 text-right">Usuarios</th>
                                <th class="p-4 text-right">Clientes</th>
                                <th class="p-4 text-right">Ventas del mes</th>
                                <th class="p-4">Estado</th>
                                <th class="p-4 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($empresas as $empresa)
                                <tr class="align-top transition hover:bg-slate-50/80 {{ $empresa->activo ? '' : 'opacity-70' }}">
                                    <td class="p-4">
                                        <div class="flex items-start gap-3">
                                            <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-indigo-100 font-black text-indigo-700">
                                                @if($empresa->icono_marca)
                                                    <img src="{{ asset('storage/'.$empresa->icono_marca) }}" alt="" class="h-full w-full object-cover">
                                                @else
                                                    {{ mb_strtoupper(mb_substr($empresa->nombre_comercial ?: $empresa->razon_social, 0, 1)) }}
                                                @endif
                                            </span>
                                            <div>
                                                <p class="font-black text-slate-900">{{ $empresa->nombre_comercial ?: $empresa->razon_social }}</p>
                                                <p class="text-xs text-slate-500">{{ $empresa->razon_social }} · RUC {{ $empresa->ruc }}</p>
                                                @if($empresaEnContexto === $empresa->id)
                                                    <span class="mt-1 inline-flex rounded-lg bg-indigo-50 px-2 py-0.5 text-[10px] font-black uppercase text-indigo-700">Operando ahora</span>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td class="p-4"><code class="rounded-lg bg-slate-100 px-2 py-1 text-xs font-bold text-slate-700">{{ $empresa->codigo }}</code></td>
                                    <td class="p-4 text-right font-black text-slate-800">{{ $metricas['sucursales'][$empresa->id] ?? 0 }}</td>
                                    <td class="p-4 text-right font-black text-slate-800">{{ $metricas['usuarios'][$empresa->id] ?? 0 }}</td>
                                    <td class="p-4 text-right font-black text-slate-800">{{ $metricas['clientes'][$empresa->id] ?? 0 }}</td>
                                    <td class="p-4 text-right font-black text-slate-900">S/ {{ number_format((float) ($metricas['ventas_mes'][$empresa->id] ?? 0), 2) }}</td>
                                    <td class="p-4">
                                        <span class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[11px] font-bold {{ $empresa->activo ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-slate-200 bg-slate-100 text-slate-500' }}">
                                            <span class="h-1.5 w-1.5 rounded-full {{ $empresa->activo ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>{{ $empresa->activo ? 'Activa' : 'Desactivada' }}
                                        </span>
                                    </td>
                                    <td class="p-4">
                                        <div class="flex justify-end gap-2">
                                            @if($empresa->activo)
                                                <form method="POST" action="{{ route('plataforma.empresas.entrar', $empresa) }}">@csrf
                                                    <button class="rounded-xl bg-indigo-600 px-3 py-2 text-xs font-black text-white hover:bg-indigo-700">Entrar</button>
                                                </form>
                                            @endif
                                            <a href="{{ route('plataforma.empresas.edit', $empresa) }}" class="rounded-xl bg-slate-100 px-3 py-2 text-xs font-black text-slate-700 hover:bg-slate-200">Editar</a>
                                            <form method="POST" action="{{ route('plataforma.empresas.estado', $empresa) }}"
                                                @if($empresa->activo) onsubmit="return confirm({{ Illuminate\Support\Js::from('¿Desactivar '.$empresa->razon_social.'? Su personal y sus clientes no podrán ingresar.') }})" @endif>
                                                @csrf @method('PATCH')
                                                <button class="rounded-xl px-3 py-2 text-xs font-black {{ $empresa->activo ? 'text-rose-700 hover:bg-rose-50' : 'text-emerald-700 hover:bg-emerald-50' }}">{{ $empresa->activo ? 'Desactivar' : 'Reactivar' }}</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="p-12 text-center font-bold text-slate-500">No se encontraron empresas.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
