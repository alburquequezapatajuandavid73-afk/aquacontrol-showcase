<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $empresaGlobal?->nombre_comercial ?: ($empresaGlobal?->razon_social ?: 'AquaControl') }}</title>
    <link rel="icon" href="{{ $empresaGlobal?->icono_marca ? asset('storage/' . $empresaGlobal->icono_marca) : asset('favicon.ico') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <x-apariencia-head />
    @stack('head')
    {{-- Navegación percibida como instantánea en navegadores compatibles.
         Solo precarga GET de la misma sesión; nunca formularios POST. --}}
    <script type="speculationrules">
    {
        "prefetch": [{
            "source": "document",
            "where": {
                "and": [
                    { "href_matches": "/*" },
                    { "not": { "href_matches": "/logout" } },
                    { "not": { "href_matches": "/api/*" } },
                    { "not": { "href_matches": "/storage/*" } },
                    { "not": { "href_matches": "/produccion/lotes-producto/*/baja" } }
                ]
            },
            "eagerness": "moderate"
        }]
    }
    </script>
</head>
<body x-data="{ sidebarOpen: false }" class="font-sans antialiased">
    <div class="app-shell">
        <div x-cloak x-show="sidebarOpen" @click="sidebarOpen = false"
            x-transition.opacity class="fixed inset-0 z-40 bg-slate-950/55 backdrop-blur-sm lg:hidden"
            aria-hidden="true"></div>

        @include('layouts.sidebar')

        <div class="app-main">
            @include('layouts.navigation')

            <turbo-frame id="main" class="block" target="_top">
            <main id="contenido-principal" class="page-container">
                <x-flash-messages />


                @if(isset($alertasStockCritico) && $alertasStockCritico->isNotEmpty())
                    <div class="mb-5 flex items-start justify-between gap-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">
                        <div class="flex gap-3">
                            <svg class="mt-0.5 h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z"/></svg>
                            <div><span class="font-semibold">Stock crítico:</span> {{ $alertasStockCritico->map(fn($item) => $item->nombre_insumo ?? $item->nombreProducto)->join(', ') }}</div>
                        </div>
                        @can('modulo compras')
                            <a href="{{ route('produccion.materiaprima') }}" class="shrink-0 font-semibold underline decoration-amber-400 underline-offset-4">Revisar</a>
                        @endcan
                    </div>
                    <br>
                @endif

                {{ $slot }}
            </main>
            </turbo-frame>
        </div>
    </div>
</body>
@stack('scripts')
</html>
