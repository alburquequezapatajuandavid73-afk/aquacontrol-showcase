<x-app-layout>
    <div class="min-h-screen bg-slate-50/70 py-8">
        <div class="mx-auto max-w-6xl space-y-6 px-4 sm:px-6 lg:px-8">
            <header class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                <p class="text-xs font-black uppercase tracking-[0.2em] text-indigo-600">Plataforma</p>
                <h1 class="mt-1 text-2xl font-black text-slate-900">Marca y apariencia</h1>
                <p class="mt-1 text-sm text-slate-500">Formato del panel de plataforma y de la pantalla de acceso, y punto de partida de todas las empresas que no personalicen el suyo.</p>
            </header>

            @if($errors->any())
                <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-bold text-rose-800" role="alert">{{ $errors->first() }}</div>
            @endif

            <form method="POST" action="{{ route('plataforma.apariencia.update') }}" enctype="multipart/form-data" class="space-y-6">
                @csrf @method('PUT')

                <section class="grid gap-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm sm:grid-cols-[1fr_auto] sm:items-end">
                    <label class="block text-xs font-black uppercase text-slate-600">Nombre de la plataforma
                        <input name="nombre" value="{{ old('nombre', $plataforma->nombre) }}" required maxlength="80" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                    </label>
                    <div class="flex items-center gap-3">
                        <span class="flex h-12 w-12 items-center justify-center overflow-hidden rounded-xl bg-cyan-400 text-menu">
                            @if($plataforma->icono)
                                <img src="{{ asset('storage/'.$plataforma->icono) }}" alt="Ícono actual" class="h-full w-full object-cover">
                            @else
                                <svg class="h-7 w-7" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.2S5.1 9.4 5.1 14.4a6.9 6.9 0 0 0 13.8 0C18.9 9.4 12 2.2 12 2.2Z"/></svg>
                            @endif
                        </span>
                        <div class="space-y-1 text-xs">
                            <input type="file" name="icono" accept="image/png,image/jpeg,image/webp" class="block text-xs" aria-label="Ícono de la plataforma">
                            <span class="block text-slate-400">Cuadrado, mínimo 64 px, hasta 1 MB.</span>
                            @if($plataforma->icono)
                                <label class="flex items-center gap-1 font-semibold text-slate-500"><input type="checkbox" name="eliminar_icono" value="1" class="rounded border-slate-300"> Quitar ícono</label>
                            @endif
                        </div>
                    </div>
                </section>

                @include('apariencia._campos', ['capa' => $capa, 'heredado' => $heredado, 'origen' => 'el sistema'])
                <div class="flex justify-end"><button class="btn-primary justify-center">Guardar marca y apariencia</button></div>
            </form>

            <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 p-6">
                    <h2 class="text-sm font-black uppercase tracking-wider text-slate-700">¿Qué empresas usan este formato?</h2>
                    <p class="text-xs text-slate-500">Al entrar a una empresa en modo soporte verás sus propios colores. Las que personalizaron su apariencia no cambian al guardar aquí; puedes devolverlas al formato de la plataforma.</p>
                </div>
                <ul class="divide-y divide-slate-100">
                    @foreach($empresas as $empresa)
                        @php($personalizado = array_keys(array_filter($empresa->apariencia ?? [])))
                        <li class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p class="font-black text-slate-900">{{ $empresa->nombre_comercial ?: $empresa->razon_social }} @unless($empresa->activo)<span class="text-xs font-semibold text-slate-400">(desactivada)</span>@endunless</p>
                                <p class="text-xs text-slate-500">
                                    {{ $personalizado === []
                                        ? 'Sigue el formato de la plataforma'
                                        : 'Personalizó: '.collect($personalizado)->map(fn ($clave) => ['color_primario' => 'color principal', 'color_acento' => 'acento', 'color_menu' => 'menú', 'modo' => 'modo', 'tipografia' => 'tipografía', 'bordes' => 'bordes'][$clave] ?? $clave)->implode(', ') }}
                                </p>
                            </div>
                            @unless($personalizado === [])
                                <form method="POST" action="{{ route('plataforma.apariencia.empresa.restablecer', $empresa) }}"
                                    onsubmit="return confirm({{ Illuminate\Support\Js::from('¿Devolver '.($empresa->nombre_comercial ?: $empresa->razon_social).' al formato de la plataforma?') }})">
                                    @csrf @method('DELETE')
                                    <button class="rounded-xl bg-slate-100 px-3 py-2 text-xs font-black text-slate-700 hover:bg-slate-200">Usar formato de la plataforma</button>
                                </form>
                            @endunless
                        </li>
                    @endforeach
                </ul>
            </section>
        </div>
    </div>
</x-app-layout>
