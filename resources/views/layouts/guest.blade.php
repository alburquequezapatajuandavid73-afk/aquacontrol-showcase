@php
    // Con varias empresas en la plataforma, el acceso muestra la marca de la plataforma.
    $marcaPublica = app(\App\Services\AparienciaService::class)->marcaPublica();
    $nombreEmpresa = $marcaPublica['nombre'];
    $iconoEmpresa = $marcaPublica['icono'] ? asset('storage/' . $marcaPublica['icono']) : null;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $nombreEmpresa }} | Acceso</title>
    <link rel="icon" href="{{ $iconoEmpresa ?: asset('favicon.ico') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <x-apariencia-head />
</head>
<body class="min-h-screen bg-slate-100 font-sans antialiased">
    <main class="grid min-h-screen lg:grid-cols-[1.05fr_.95fr]">
        <section class="relative hidden overflow-hidden bg-menu p-12 text-white lg:flex lg:flex-col lg:justify-between">
            <div class="absolute -right-28 top-24 h-80 w-80 rounded-full border border-cyan-300/15"></div>
            <div class="absolute -right-10 top-44 h-48 w-48 rounded-full border border-cyan-300/10"></div>
            <a href="{{ route('login') }}" class="relative flex items-center gap-3" aria-label="Ir al acceso de {{ $nombreEmpresa }}">
                <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-cyan-400 text-menu">
                    @if($iconoEmpresa)
                        <img src="{{ $iconoEmpresa }}" alt="" class="h-full w-full rounded-xl object-cover">
                    @else
                        <svg class="h-7 w-7" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2.2S5.1 9.4 5.1 14.4a6.9 6.9 0 0 0 13.8 0C18.9 9.4 12 2.2 12 2.2Zm0 16.4a4.2 4.2 0 0 1-4.18-3.8c1.1.73 2.42 1.15 3.84 1.15 1.7 0 3.27-.61 4.49-1.63v.08A4.2 4.2 0 0 1 12 18.6Z"/></svg>
                    @endif
                </span>
                <span><strong class="block text-lg">{{ $nombreEmpresa }}</strong><span class="text-xs uppercase tracking-[.18em] text-cyan-300">Gestión de planta</span></span>
            </a>

            <div class="relative max-w-xl">
                <p class="mb-4 text-sm font-bold uppercase tracking-[.18em] text-cyan-300">Operación integrada</p>
                <h1 class="text-4xl font-bold leading-tight tracking-tight xl:text-5xl">La planta, el inventario y la distribución en un solo lugar.</h1>
                <p class="mt-5 max-w-lg text-base leading-7 text-slate-300">Control seguro de producción, ventas, envases retornables y rutas de reparto.</p>
            </div>

            <p class="relative text-xs text-slate-400">Acceso exclusivo para personal autorizado</p>
        </section>

        <section class="flex items-center justify-center bg-white px-5 py-10 sm:px-10">
            <div class="w-full max-w-md">
                <div class="mb-8 flex items-center gap-3 lg:hidden">
                    <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-cyan-400 text-menu">
                        @if($iconoEmpresa)
                            <img src="{{ $iconoEmpresa }}" alt="" class="h-full w-full rounded-xl object-cover">
                        @else
                            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2.2S5.1 9.4 5.1 14.4a6.9 6.9 0 0 0 13.8 0C18.9 9.4 12 2.2 12 2.2Z"/></svg>
                        @endif
                    </span>
                    <strong class="text-lg text-slate-900">{{ $nombreEmpresa }}</strong>
                </div>
                {{ $slot }}
            </div>
        </section>
    </main>
</body>
</html>
