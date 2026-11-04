<x-app-layout>
    <div class="min-h-screen bg-slate-50/70 py-8">
        <div class="mx-auto max-w-6xl space-y-6 px-4 sm:px-6 lg:px-8">
            <header class="flex flex-col gap-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm md:flex-row md:items-center md:justify-between">
                <div>
                    <p class="text-xs font-black uppercase tracking-[0.2em] text-sky-700">Configuración</p>
                    <h1 class="mt-1 text-2xl font-black text-slate-900">Apariencia</h1>
                    <p class="mt-1 text-sm text-slate-500">Colores y estilo de {{ $empresa->nombre_comercial ?: $empresa->razon_social }}. Lo que no personalices sigue el formato de la plataforma.</p>
                </div>
                <a href="{{ route('empresa.edit') }}" class="btn-secondary justify-center">Logo, ícono y nombre</a>
            </header>

            @if($errors->any())
                <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-bold text-rose-800" role="alert">{{ $errors->first() }}</div>
            @endif

            <form method="POST" action="{{ route('apariencia.update') }}" class="space-y-6">
                @csrf @method('PUT')
                @include('apariencia._campos', ['capa' => $capa, 'heredado' => $heredado, 'origen' => 'la plataforma'])
                <div class="flex justify-end"><button class="btn-primary justify-center">Guardar apariencia de la empresa</button></div>
            </form>

            <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 p-6">
                    <h2 class="text-sm font-black uppercase tracking-wider text-slate-700">Sucursales</h2>
                    <p class="text-xs text-slate-500">Cada sucursal sigue el formato de la empresa o personaliza solo lo que necesite. Se aplica a quienes operan en esa sucursal.</p>
                </div>
                <ul class="divide-y divide-slate-100">
                    @forelse($sucursales as $sucursal)
                        <li class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p class="font-black text-slate-900">{{ $sucursal->nombre }} @if($sucursal->es_principal)<span class="ml-1 rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-black uppercase text-slate-500">Principal</span>@endif</p>
                                <p class="text-xs text-slate-500">
                                    @if(empty($sucursal->apariencia))
                                        Sigue el formato de la empresa
                                    @else
                                        Personalizada: {{ collect(array_keys($sucursal->apariencia))->map(fn ($clave) => str_replace(['color_', '_'], ['color ', ' '], $clave))->implode(', ') }}
                                    @endif
                                </p>
                            </div>
                            <div class="flex gap-2">
                                <a href="{{ route('apariencia.sucursal.edit', $sucursal) }}" class="rounded-xl bg-slate-100 px-3 py-2 text-xs font-black text-slate-700 hover:bg-slate-200">Personalizar</a>
                                @unless(empty($sucursal->apariencia))
                                    <form method="POST" action="{{ route('apariencia.sucursal.destroy', $sucursal) }}">@csrf @method('DELETE')
                                        <button class="rounded-xl px-3 py-2 text-xs font-black text-slate-500 hover:bg-slate-50">Seguir a la empresa</button>
                                    </form>
                                @endunless
                            </div>
                        </li>
                    @empty
                        <li class="p-6 text-sm text-slate-500">Aún no hay sucursales registradas.</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </div>
</x-app-layout>
