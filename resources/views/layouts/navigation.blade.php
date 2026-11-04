@php
    $routeName = request()->route()?->getName() ?? '';
    $section = match (true) {
        str_starts_with($routeName, 'ventas.') => 'Ventas y caja',
        str_starts_with($routeName, 'cobranzas.') => 'Cobranzas',
        str_starts_with($routeName, 'clientes.') => 'Clientes',
        str_starts_with($routeName, 'pedidos.') => 'Reparto',
        str_starts_with($routeName, 'reparto.') => 'Reparto',
        str_starts_with($routeName, 'compras.') => 'Compras',
        str_starts_with($routeName, 'proveedores.') => 'Proveedores',
        str_starts_with($routeName, 'inventarios.') => 'Inventario',
        str_starts_with($routeName, 'produccion.') => 'Producción',
        str_starts_with($routeName, 'precios.') => 'Tarifas',
        str_starts_with($routeName, 'empresa.') => 'Empresa',
        str_starts_with($routeName, 'asistencia') => 'Asistencia',
        str_starts_with($routeName, 'usuarios.') => 'Usuarios',
        str_starts_with($routeName, 'roles.') => 'Roles y permisos',
        $routeName === 'plataforma.dashboard' => 'Panel de plataforma',
        str_starts_with($routeName, 'plataforma.equipo.') => 'Equipo de soporte',
        str_starts_with($routeName, 'plataforma.apariencia.') => 'Marca y apariencia',
        str_starts_with($routeName, 'plataforma.') => 'Empresas',
        str_starts_with($routeName, 'apariencia.') => 'Apariencia',
        str_starts_with($routeName, 'profile.') => 'Mi perfil',
        default => 'Panel de control',
    };
@endphp

<header class="sticky top-0 z-30 border-b border-slate-200/90 bg-white/90 backdrop-blur-xl">
    @if($esPersonalPlataforma && ! $enModoPlataforma && $empresaGlobal)
        {{-- Modo soporte: deja claro con qué empresa se está operando antes de tocar datos. --}}
        <div class="flex flex-wrap items-center justify-between gap-2 bg-indigo-600 px-4 py-1.5 text-xs text-white sm:px-6 lg:px-8">
            <p class="min-w-0 truncate">
                <span class="font-black uppercase tracking-wider text-indigo-200">Modo soporte</span>
                · Operando en <strong>{{ $empresaGlobal->nombre_comercial ?: $empresaGlobal->razon_social }}</strong>
            </p>
            <div class="flex items-center gap-2" x-data="{ abierto: false }" @click.outside="abierto=false">
                <div class="relative">
                    <button type="button" @click="abierto=!abierto" class="rounded-lg bg-white/15 px-2.5 py-1 font-bold hover:bg-white/25">Cambiar empresa ⌄</button>
                    <div x-cloak x-show="abierto" x-transition class="absolute right-0 z-50 mt-2 max-h-80 w-72 overflow-y-auto rounded-2xl border border-slate-200 bg-white p-2 text-slate-700 shadow-xl">
                        @foreach($empresasPlataformaGlobal as $empresaOpcion)
                            <form method="POST" action="{{ route('plataforma.empresas.entrar', $empresaOpcion) }}">@csrf
                                <button class="flex w-full items-center justify-between rounded-xl px-3 py-2 text-left text-xs font-bold {{ $empresaGlobal->id === $empresaOpcion->id ? 'bg-indigo-50 text-indigo-800' : 'hover:bg-slate-50' }}">
                                    <span class="truncate">{{ $empresaOpcion->nombre_comercial ?: $empresaOpcion->razon_social }}</span>
                                    @if($empresaGlobal->id === $empresaOpcion->id)<span>✓</span>@endif
                                </button>
                            </form>
                        @endforeach
                    </div>
                </div>
                <form method="POST" action="{{ route('plataforma.contexto.salir') }}">@csrf @method('DELETE')
                    <button class="rounded-lg px-2.5 py-1 font-bold text-indigo-100 hover:bg-white/15">Volver a plataforma</button>
                </form>
            </div>
        </div>
    @endif
    <div class="flex h-16 items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
        <div class="flex min-w-0 items-center gap-3">
            <button @click="sidebarOpen = true" class="rounded-xl border border-slate-200 p-2.5 text-slate-600 shadow-sm hover:bg-slate-50 lg:hidden" aria-label="Abrir menú">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
            <div class="min-w-0">
                <p class="truncate text-sm font-semibold text-slate-900">{{ $section }}</p>
                <p class="hidden truncate text-xs text-slate-500 sm:block">
                    @if($enModoPlataforma && $empresaEnSoporte)
                        Panel de plataforma · empresa abierta en soporte: <strong class="text-slate-700">{{ $empresaEnSoporte->nombre_comercial ?: $empresaEnSoporte->razon_social }}</strong>
                    @elseif($enModoPlataforma)
                        Panel de plataforma · sin empresa seleccionada
                    @elseif($sedeOperativaGlobal)
                        Sede operativa: <strong class="text-slate-700">{{ $sedeOperativaGlobal->nombre }}</strong>
                    @else
                        Sede operativa pendiente
                    @endif
                </p>
            </div>
        </div>

        <div class="flex items-center gap-2">
            @if($enModoPlataforma)
                <div class="relative" x-data="{ abierto: false }" @click.outside="abierto=false">
                    <button type="button" @click="abierto=!abierto" class="inline-flex items-center gap-2 rounded-xl border border-sky-200 bg-sky-50 px-3 py-2 text-xs font-black text-sky-800">
                        Entrar a una empresa <span>⌄</span>
                    </button>
                    <div x-cloak x-show="abierto" x-transition class="absolute right-0 z-50 mt-2 max-h-80 w-72 overflow-y-auto rounded-2xl border border-slate-200 bg-white p-2 shadow-xl">
                        <p class="px-3 py-2 text-[10px] font-black uppercase tracking-wider text-slate-400">Operar como soporte en</p>
                        @forelse($empresasPlataformaGlobal as $empresaOpcion)
                            <form method="POST" action="{{ route('plataforma.empresas.entrar', $empresaOpcion) }}">@csrf
                                <button class="w-full truncate rounded-xl px-3 py-2 text-left text-xs font-bold text-slate-600 hover:bg-slate-50">{{ $empresaOpcion->nombre_comercial ?: $empresaOpcion->razon_social }}</button>
                            </form>
                        @empty
                            <p class="px-3 py-2 text-xs text-slate-500">No hay empresas activas.</p>
                        @endforelse
                    </div>
                </div>
            @elseif($puedeCambiarSedeOperativaGlobal && $sedesOperativasGlobal->isNotEmpty())
                <div class="relative" x-data="{ abierto: false }" @click.outside="abierto=false">
                    <button type="button" @click="abierto=!abierto" class="inline-flex max-w-36 items-center gap-2 rounded-xl border border-sky-200 bg-sky-50 px-3 py-2 text-xs font-black text-sky-800 sm:max-w-64">
                        <span class="h-2 w-2 shrink-0 rounded-full bg-sky-500"></span><span class="truncate">{{ $sedeOperativaGlobal?->nombre ?? 'Seleccionar sede' }}</span><span>⌄</span>
                    </button>
                    <div x-cloak x-show="abierto" x-transition class="absolute right-0 z-50 mt-2 w-72 overflow-hidden rounded-2xl border border-slate-200 bg-white p-2 shadow-xl">
                        <p class="px-3 py-2 text-[10px] font-black uppercase tracking-wider text-slate-400">Cambiar contexto operativo</p>
                        @foreach($sedesOperativasGlobal as $sedeContexto)
                            <form method="POST" action="{{ route('contexto.sede.update') }}">@csrf @method('PATCH')<input type="hidden" name="sede_id" value="{{ $sedeContexto->id }}"><button class="flex w-full items-center justify-between rounded-xl px-3 py-2 text-left text-xs font-bold {{ $sedeOperativaGlobal?->id === $sedeContexto->id ? 'bg-sky-50 text-sky-800' : 'text-slate-600 hover:bg-slate-50' }}"><span class="truncate">{{ $sedeContexto->nombre }}</span>@if($sedeOperativaGlobal?->id === $sedeContexto->id)<span>✓</span>@endif</button></form>
                        @endforeach
                        <form method="POST" action="{{ route('contexto.sede.destroy') }}" class="mt-1 border-t border-slate-100 pt-1">@csrf @method('DELETE')<button class="w-full rounded-xl px-3 py-2 text-left text-xs font-bold text-slate-500 hover:bg-slate-50">Restablecer sede habitual</button></form>
                    </div>
                </div>
            @else
                <span class="hidden items-center gap-2 rounded-full border px-3 py-1.5 text-xs font-semibold md:inline-flex {{ $sedeOperativaGlobal ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-amber-200 bg-amber-50 text-amber-700' }}"><span class="h-2 w-2 rounded-full {{ $sedeOperativaGlobal ? 'bg-emerald-500' : 'bg-amber-500' }}"></span>{{ $sedeOperativaGlobal?->nombre ?? 'Sin sede activa' }}</span>
            @endif
            <x-dropdown align="right" width="56">
                <x-slot name="trigger">
                    <button class="flex items-center gap-2 rounded-xl p-1.5 pr-2 text-left transition hover:bg-slate-100" aria-label="Abrir menú de usuario">
                        <span class="flex h-9 w-9 items-center justify-center rounded-full bg-menu text-sm font-bold text-white">{{ strtoupper(substr(Auth::user()->usuario ?? Auth::user()->name ?? 'U', 0, 1)) }}</span>
                        <span class="hidden max-w-32 truncate text-sm font-semibold text-slate-700 sm:block">{{ Auth::user()->usuario ?? Auth::user()->name }}</span>
                        <svg class="hidden h-4 w-4 text-slate-400 sm:block" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="2" d="m6 9 6 6 6-6"/></svg>
                    </button>
                </x-slot>
                <x-slot name="content">
                    <div class="border-b border-slate-100 px-4 py-3">
                        <p class="truncate text-sm font-semibold text-slate-900">{{ Auth::user()->usuario ?? Auth::user()->name }}</p>
                        <p class="truncate text-xs text-slate-500">{{ Auth::user()->email }}</p>
                    </div>
                    <x-dropdown-link :href="route('profile.edit')">Mi perfil</x-dropdown-link>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <x-dropdown-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">Cerrar sesión</x-dropdown-link>
                    </form>
                </x-slot>
            </x-dropdown>
        </div>
    </div>
</header>
