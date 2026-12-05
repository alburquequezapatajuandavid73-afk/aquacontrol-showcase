@php
    // En su propio panel, la plataforma muestra su marca; en el resto, la de la empresa en contexto.
    $enPanelPlataforma = $enModoPlataforma || request()->routeIs('plataforma.*');
    $plataformaSidebar = $enPanelPlataforma ? \App\Models\ConfiguracionPlataforma::actual() : null;
    $iconoSidebar = $enPanelPlataforma ? $plataformaSidebar->icono : $empresaGlobal?->icono_marca;
    $nombreSidebar = $enPanelPlataforma
        ? $plataformaSidebar->nombre
        : ($empresaGlobal?->nombre_comercial ?: ($empresaGlobal?->razon_social ?: 'AquaControl'));
@endphp
<aside id="sidebar" data-turbo-permanent
    :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
    class="fixed inset-y-0 left-0 z-50 flex w-64 flex-col bg-menu text-white shadow-2xl transition-transform duration-200 lg:translate-x-0 lg:shadow-none">
    <div class="flex h-20 shrink-0 items-center justify-between border-b border-white/10 px-5">
        <a href="{{ $enModoPlataforma ? route('plataforma.dashboard') : route('dashboard') }}" class="flex items-center gap-3" aria-label="Ir al panel principal">
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-cyan-400 text-menu shadow-lg shadow-cyan-950/20">
                @if($iconoSidebar)
                    <img src="{{ asset('storage/' . $iconoSidebar) }}" alt="" class="h-full w-full rounded-xl object-cover">
                @else
                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.2S5.1 9.4 5.1 14.4a6.9 6.9 0 0 0 13.8 0C18.9 9.4 12 2.2 12 2.2Zm0 16.4a4.2 4.2 0 0 1-4.18-3.8c1.1.73 2.42 1.15 3.84 1.15 1.7 0 3.27-.61 4.49-1.63v.08A4.2 4.2 0 0 1 12 18.6Z"/></svg>
                @endif
            </span>
            <span>
                <span class="block max-w-36 truncate text-base font-bold tracking-tight">{{ $nombreSidebar }}</span>
                <span class="block text-[11px] font-medium uppercase tracking-[.18em] text-cyan-300">{{ $enPanelPlataforma ? 'Plataforma' : 'Gestión de planta' }}</span>
            </span>
        </a>
        <button @click="sidebarOpen = false" class="rounded-lg p-2 text-slate-300 hover:bg-white/10 hover:text-white lg:hidden" aria-label="Cerrar menú">
            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="2" d="m6 6 12 12M18 6 6 18"/></svg>
        </button>
    </div>

    <nav class="custom-scrollbar flex-1 overflow-y-auto px-3 py-5" aria-label="Navegación principal">
        @if($esPersonalPlataforma)
            <p class="mb-2 px-3 text-[10px] font-bold uppercase tracking-[.18em] text-indigo-300">Plataforma</p>
            <div class="mb-6 space-y-1">
                <x-sidebar-link :href="route('plataforma.dashboard')" :active="request()->routeIs('plataforma.dashboard')" icon="home">Panel de plataforma</x-sidebar-link>
                <x-sidebar-link :href="route('plataforma.empresas.index')" :active="request()->routeIs('plataforma.empresas.*')" icon="globe">Empresas</x-sidebar-link>
                <x-sidebar-link :href="route('plataforma.equipo.index')" :active="request()->routeIs('plataforma.equipo.*')" icon="users">Equipo de soporte</x-sidebar-link>
                <x-sidebar-link :href="route('plataforma.apariencia.edit')" :active="request()->routeIs('plataforma.apariencia.*')" icon="palette">Marca y apariencia</x-sidebar-link>
                @can('modulo roles')
                    <x-sidebar-link :href="route('roles.index')" :active="request()->routeIs('roles.*')" icon="shield">Roles y permisos</x-sidebar-link>
                @endcan
            </div>
            @if($enModoPlataforma && $empresaEnSoporte)
                <div class="rounded-xl border border-white/10 bg-white/[.04] p-3 text-xs text-slate-300">
                    <p class="font-semibold text-white">Empresa abierta en soporte</p>
                    <p class="mt-1 truncate">{{ $empresaEnSoporte->nombre_comercial ?: $empresaEnSoporte->razon_social }}</p>
                    <a href="{{ route('dashboard') }}" class="mt-2 inline-block font-bold text-cyan-300 hover:text-cyan-200">Ir a sus módulos →</a>
                </div>
            @elseif($enModoPlataforma)
                <div class="rounded-xl border border-white/10 bg-white/[.04] p-3 text-xs text-slate-300">
                    <p class="font-semibold text-white">Sin empresa elegida</p>
                    <p class="mt-1">Los módulos de empresa abren la empresa activa más antigua. Usa «Entrar a una empresa» para cambiar de cliente.</p>
                    <a href="{{ route('plataforma.empresas.index') }}" class="mt-2 inline-block font-bold text-cyan-300 hover:text-cyan-200">Elegir empresa →</a>
                </div>
            @else
                <p class="mb-2 truncate px-3 text-[10px] font-bold uppercase tracking-[.18em] text-slate-500">Soporte · {{ $empresaGlobal?->nombre_comercial ?: $empresaGlobal?->razon_social }}</p>
            @endif
        @endif
        @if($enModoPlataforma)
            <p class="mb-2 mt-2 px-3 text-[10px] font-bold uppercase tracking-[.18em] text-indigo-300">Módulos de empresa</p>
        @endif
        <div class="space-y-1">
            @can('modulo dashboard')
                <x-sidebar-link :href="route('dashboard')" :active="request()->routeIs('dashboard')" icon="home">Resumen</x-sidebar-link>
            @endcan
        </div>

        @canany(['modulo ventas', 'modulo clientes', 'modulo delivery'])
            <p class="mb-2 mt-6 px-3 text-[10px] font-bold uppercase tracking-[.18em] text-slate-500">Comercial</p>
            <div class="space-y-1">
                @can('modulo ventas')
                    <x-sidebar-link :href="route('ventas.index')" :active="request()->routeIs('ventas.*') && !request()->routeIs('ventas.create')" icon="sale">Ventas y caja</x-sidebar-link>
                    <x-sidebar-link :href="route('ventas.create')" :active="request()->routeIs('ventas.create')" icon="cart">Punto de venta</x-sidebar-link>
                    <x-sidebar-link :href="route('cobranzas.index')" :active="request()->routeIs('cobranzas.*')" icon="tag">Cobranzas</x-sidebar-link>
                @endcan
                @can('modulo clientes')
                    <x-sidebar-link :href="route('clientes.index')" :active="request()->routeIs('clientes.*')" icon="users">Clientes</x-sidebar-link>
                @endcan
                @can('modulo delivery')
                    <x-sidebar-link :href="route('pedidos.index')" :active="request()->routeIs('pedidos.*')" icon="truck" data-turbo="false">Reparto</x-sidebar-link>
                @endcan
            </div>
        @endcanany

        @canany(['modulo compras', 'modulo inventario', 'modulo produccion'])
            <p class="mb-2 mt-6 px-3 text-[10px] font-bold uppercase tracking-[.18em] text-slate-500">Operaciones</p>
            <div class="space-y-1">
                @can('modulo compras')
                    <x-sidebar-link :href="route('compras.index')" :active="request()->routeIs('compras.*')" icon="cart">Abastecimiento</x-sidebar-link>
                    <x-sidebar-link :href="route('proveedores.index')" :active="request()->routeIs('proveedores.*')" icon="building">Proveedores</x-sidebar-link>
                    <x-sidebar-link :href="route('produccion.materiaprima')" :active="request()->routeIs('produccion.materiaprima') || request()->routeIs('inventarios.lotes')" icon="box">Insumos y suministros</x-sidebar-link>
                @endcan
                @can('modulo inventario')
                    <x-sidebar-link :href="route('inventarios.index')" :active="request()->routeIs('inventarios.index')" icon="box">Productos terminados</x-sidebar-link>
                    <x-sidebar-link :href="route('inventarios.historial')" :active="request()->routeIs('inventarios.historial') || request()->routeIs('kardex.*')" icon="clock">Control y Kardex</x-sidebar-link>
                @endcan
                @can('modulo produccion')
                <x-sidebar-link :href="route('produccion.recetas.index')" :active="request()->routeIs('produccion.recetas.*') || request()->routeIs('produccion.categorias.*')" icon="tag">Catálogo de productos</x-sidebar-link>
                    <x-sidebar-link :href="route('produccion.index')" :active="request()->routeIs('produccion.index')" icon="flask">Producción</x-sidebar-link>
                    <x-sidebar-link :href="route('produccion.lotesProducto.index')" :active="request()->routeIs('produccion.lotesProducto.*')" icon="box">Lotes de producto</x-sidebar-link>
                    <x-sidebar-link :href="route('produccion.mermas')" :active="request()->routeIs('produccion.mermas*')" icon="flask">Incidencias y mermas</x-sidebar-link>
                @endcan
            </div>
        @endcanany

        @canany(['modulo administrativo', 'modulo empresa', 'modulo usuarios'])
            <p class="mb-2 mt-6 px-3 text-[10px] font-bold uppercase tracking-[.18em] text-slate-500">Administración</p>
            <div class="space-y-1">
                @can('modulo administrativo')
                    <x-sidebar-link :href="route('precios.index')" :active="request()->routeIs('precios.*')" icon="tag">Tarifas</x-sidebar-link>
                @endcan
                @can('modulo empresa')
                    <x-sidebar-link :href="route('empresa.edit')" :active="request()->routeIs('empresa.edit', 'empresa.update')" icon="building">Empresa</x-sidebar-link>
                @endcan
                @if(Auth::user()?->puedeAdministrarTerritorio())
                    <x-sidebar-link :href="route('empresa.sedes.index')" :active="request()->routeIs('empresa.sedes.*', 'empresa.zonas.*')" icon="map">Sucursales y zonas</x-sidebar-link>
                @endif
                @can('modulo empresa')
                    <x-sidebar-link :href="route('apariencia.edit')" :active="request()->routeIs('apariencia.*')" icon="palette">Apariencia</x-sidebar-link>
                @endcan
                <!-- @can('modulo asistencia')
                    <x-sidebar-link :href="route('asistencias.index')" :active="request()->routeIs('asistencias.*')" icon="clock">Asistencias</x-sidebar-link>
                @endcan
                @can('modulo fichaje')
                    <x-sidebar-link :href="route('asistencia.fichar')" :active="request()->routeIs('asistencia.*')" icon="clock">Mi fichaje</x-sidebar-link>
                @endcan -->
                @can('modulo usuarios')
                    <x-sidebar-link :href="route('usuarios.index')" :active="request()->routeIs('usuarios.*')" icon="users">Usuarios</x-sidebar-link>
                    <x-sidebar-link :href="route('actividades.index')" :active="request()->routeIs('actividades.*')" icon="clock">Actividades</x-sidebar-link>
                @endcan
            </div>
        @endcanany
    </nav>

    <div class="shrink-0 border-t border-white/10 p-3">
        @php
            $nombreUsuarioSidebar = Auth::user()->usuario ?? Auth::user()->name ?? 'Usuario';
        @endphp
        <a href="{{ route('profile.edit') }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 transition hover:bg-white/[.07]">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-cyan-300 text-sm font-bold text-menu">{{ mb_strtoupper(mb_substr($nombreUsuarioSidebar, 0, 1)) }}</span>
            <span class="min-w-0 flex-1">
                <span class="block truncate text-sm font-semibold text-white">{{ $nombreUsuarioSidebar }}</span>
                <span class="block truncate text-xs text-slate-400">{{ Auth::user()?->roles?->first()?->name ?? 'Sin rol' }}</span>
            </span>
            <svg class="h-4 w-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m9 18 6-6-6-6"/></svg>
        </a>
    </div>
</aside>
