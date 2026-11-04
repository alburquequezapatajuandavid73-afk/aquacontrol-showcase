@php
    $etiquetas = ['color_primario' => 'color principal', 'color_acento' => 'acento', 'color_menu' => 'menú', 'modo' => 'modo', 'tipografia' => 'tipografía', 'bordes' => 'bordes'];
    $resumen = fn (?array $capa) => empty(array_filter($capa ?? []))
        ? null
        : collect(array_keys(array_filter($capa)))->map(fn ($clave) => $etiquetas[$clave] ?? $clave)->implode(', ');
@endphp
<x-app-layout>
    <div class="min-h-screen bg-slate-50/70 py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <header class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                <p class="text-xs font-black uppercase tracking-[0.2em] text-sky-700">Plataforma</p>
                <h1 class="mt-1 text-2xl font-black text-slate-900">Marca y apariencia</h1>
                <p class="mt-1 text-sm text-slate-500">Elige qué quieres personalizar: la plataforma, una empresa o una de sus sucursales. Cada nivel hereda del anterior lo que no cambie.</p>
            </header>

            <div class="grid gap-6 xl:grid-cols-[280px_1fr]">
                {{-- Ámbitos: plataforma → empresas → sucursales --}}
                <nav class="h-fit overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm xl:sticky xl:top-24" aria-label="Qué personalizar">
                    <a href="{{ route('plataforma.apariencia.edit') }}"
                        class="block border-b border-slate-100 px-4 py-3 {{ $ambito === 'plataforma' ? 'bg-sky-50' : 'hover:bg-slate-50' }}">
                        <span class="block text-sm font-black {{ $ambito === 'plataforma' ? 'text-sky-800' : 'text-slate-800' }}">Plataforma</span>
                        <span class="block text-[11px] text-slate-500">Tu panel, el acceso y la base de todas</span>
                    </a>
                    <p class="px-4 pb-1 pt-3 text-[10px] font-black uppercase tracking-wider text-slate-400">Empresas</p>
                    <ul class="max-h-64 overflow-y-auto pb-2 xl:max-h-[60vh]">
                        @foreach($empresas as $empresa)
                            @php($empresaActiva = $empresaSeleccionada?->id === $empresa->id)
                            <li>
                                <a href="{{ route('plataforma.apariencia.empresa.edit', $empresa) }}"
                                    class="block px-4 py-2 {{ $empresaActiva && $ambito === 'empresa' ? 'bg-sky-50' : 'hover:bg-slate-50' }}">
                                    <span class="block truncate text-sm font-bold {{ $empresaActiva && $ambito === 'empresa' ? 'text-sky-800' : 'text-slate-800' }}">
                                        {{ $empresa->nombre_comercial ?: $empresa->razon_social }}
                                        @unless($empresa->activo)<span class="text-[10px] font-semibold text-slate-400">· desactivada</span>@endunless
                                    </span>
                                    <span class="block truncate text-[11px] {{ $resumen($empresa->apariencia) ? 'text-amber-700' : 'text-slate-400' }}">
                                        {{ $resumen($empresa->apariencia) ? 'Personalizó: '.$resumen($empresa->apariencia) : 'Usa el formato de la plataforma' }}
                                    </span>
                                </a>
                                @if($empresaActiva && $empresa->sedes->isNotEmpty())
                                    <ul class="mb-1 ml-4 border-l border-slate-200">
                                        @foreach($empresa->sedes as $sucursal)
                                            @php($sucursalActiva = $sucursalSeleccionada?->id === $sucursal->id)
                                            <li>
                                                <a href="{{ route('plataforma.apariencia.sucursal.edit', [$empresa, $sucursal->id]) }}"
                                                    class="block px-3 py-1.5 {{ $sucursalActiva ? 'bg-sky-50' : 'hover:bg-slate-50' }}">
                                                    <span class="block truncate text-xs font-bold {{ $sucursalActiva ? 'text-sky-800' : 'text-slate-700' }}">{{ $sucursal->nombre }}</span>
                                                    <span class="block truncate text-[10px] {{ $resumen($sucursal->apariencia) ? 'text-amber-700' : 'text-slate-400' }}">
                                                        {{ $resumen($sucursal->apariencia) ? 'Personalizó: '.$resumen($sucursal->apariencia) : 'Sigue a la empresa' }}
                                                    </span>
                                                </a>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </nav>

                <div class="min-w-0 space-y-6">
                    <section class="flex flex-col gap-3 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm md:flex-row md:items-start md:justify-between">
                        <div>
                            <p class="text-[11px] font-black uppercase tracking-wider text-slate-400">
                                {{ ['plataforma' => 'Nivel 1 · Plataforma', 'empresa' => 'Nivel 2 · Empresa', 'sucursal' => 'Nivel 3 · Sucursal'][$ambito] }}
                            </p>
                            <h2 class="text-lg font-black text-slate-900">{{ $titulo }}</h2>
                            <p class="text-sm text-slate-500">{{ $descripcion }}</p>
                        </div>
                        <div class="flex shrink-0 flex-wrap gap-2">
                            @if($ambito === 'empresa')
                                <a href="{{ route('plataforma.empresas.edit', $empresaSeleccionada) }}" class="btn-secondary justify-center">Datos y nombre</a>
                            @endif
                            @if($restablecer)
                                <form method="POST" action="{{ $restablecer }}" onsubmit="return confirm('¿Quitar toda la personalización de este nivel?')">
                                    @csrf @method('DELETE')
                                    <button class="btn-secondary justify-center">{{ $ambito === 'empresa' ? 'Usar formato de la plataforma' : 'Seguir a la empresa' }}</button>
                                </form>
                            @endif
                        </div>
                    </section>

                    @if($errors->any())
                        <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-bold text-rose-800" role="alert">{{ $errors->first() }}</div>
                    @endif

                    <form method="POST" action="{{ $accion }}" @if($ambito === 'plataforma') enctype="multipart/form-data" @endif class="space-y-6">
                        @csrf @method('PUT')

                        @if($ambito === 'plataforma')
                            <section class="grid gap-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm md:grid-cols-[1fr_auto] md:items-end">
                                <label class="block text-xs font-black uppercase text-slate-600">Nombre de la plataforma
                                    <input name="nombre" value="{{ old('nombre', $plataforma->nombre) }}" required maxlength="80" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                                </label>
                                <div class="flex items-center gap-3">
                                    <span class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-cyan-400 text-menu">
                                        @if($plataforma->icono)
                                            <img src="{{ asset('storage/'.$plataforma->icono) }}" alt="Ícono actual" class="h-full w-full object-cover">
                                        @else
                                            <svg class="h-7 w-7" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.2S5.1 9.4 5.1 14.4a6.9 6.9 0 0 0 13.8 0C18.9 9.4 12 2.2 12 2.2Z"/></svg>
                                        @endif
                                    </span>
                                    <div class="min-w-0 space-y-1 text-xs">
                                        <input type="file" name="icono" accept="image/png,image/jpeg,image/webp" class="block w-full max-w-60 text-xs" aria-label="Ícono de la plataforma">
                                        <span class="block text-slate-400">Cuadrado, mínimo 64 px, hasta 1 MB.</span>
                                        @if($plataforma->icono)
                                            <label class="flex items-center gap-1 font-semibold text-slate-500"><input type="checkbox" name="eliminar_icono" value="1" class="rounded border-slate-300"> Quitar ícono</label>
                                        @endif
                                    </div>
                                </div>
                            </section>
                        @endif

                        @include('apariencia._campos', ['capa' => $capa, 'heredado' => $heredado, 'origen' => $origen])

                        <div class="flex justify-end">
                            <button class="btn-primary justify-center">Guardar {{ ['plataforma' => 'la plataforma', 'empresa' => 'la empresa', 'sucursal' => 'la sucursal'][$ambito] }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
