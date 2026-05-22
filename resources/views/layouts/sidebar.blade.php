<aside class="w-72 bg-gradient-to-br from-slate-50 via-blue-50 to-cyan-50 border-r border-blue-100 flex flex-col shadow-xl">

    {{-- Header del sidebar --}}
    <div class="h-32 flex flex-col items-center justify-center border-b border-blue-100 bg-gradient-to-r from-white via-blue-50 to-white px-6">
        <div class="flex items-center space-x-4 mb-3">
            <div class="w-16 h-16 bg-gradient-to-br from-blue-500 via-cyan-400 to-teal-400 rounded-2xl flex items-center justify-center shadow-xl shadow-blue-200">
                <svg class="w-9 h-9 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5.25 5.25a3 3 0 013 3m3.75 0a3 3 0 013 3m3.75 0a3 3 0 013 3v.75a.75.75 0 01-.75.75H5.25a.75.75 0 01-.75-.75v-.75a3 3 0 013-3z"></path>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v.008"></path>
                </svg>
            </div>
        </div>
        <div class="text-center">
            <h1 class="text-2xl font-extrabold bg-gradient-to-r from-blue-700 via-cyan-600 to-teal-600 bg-clip-text text-transparent tracking-wide">
                Planta Agua
            </h1>
            <p class="text-sm font-bold text-blue-600 uppercase tracking-widest mt-1">Sistema ERP</p>
        </div>
    </div>

    {{-- Menú de navegación --}}
    <nav class="flex-1 px-5 py-6 space-y-3 overflow-y-auto scrollbar-thin scrollbar-thumb-blue-300 scrollbar-track-transparent">
        
        {{-- Dashboard --}}
        <a href="{{ route('dashboard') }}"
           class="group flex items-center px-5 py-4.5 rounded-2xl bg-gradient-to-r from-white to-blue-50 border border-blue-100 shadow-md shadow-blue-100 transition-all duration-400 {{ request()->routeIs('dashboard') 
               ? 'bg-gradient-to-r from-blue-600 via-cyan-500 to-teal-500 border-transparent shadow-2xl shadow-blue-200 scale-[1.02]' 
               : 'hover:shadow-xl hover:shadow-blue-200 hover:border-blue-300 hover:-translate-y-1' }}">
            <div class="flex items-center space-x-4">
                <div class="w-12 h-12 rounded-2xl flex items-center justify-center transition-all duration-400 {{ request()->routeIs('dashboard') 
                    ? 'bg-white/25' 
                    : 'bg-gradient-to-br from-blue-100 to-cyan-100 group-hover:from-blue-200 group-hover:to-cyan-200' }}">
                    <svg class="w-6 h-6 {{ request()->routeIs('dashboard') ? 'text-white' : 'text-blue-600 group-hover:text-blue-700' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3.75 12a8.25 8.25 0 0116.5 0M3.75 12c0 4.142 3.358 7.5 7.5 7.5h.236m16.5-7.5c0-4.142-3.358-7.5-7.5-7.5h-.236M8.25 12h.008v.008H8.25V12zm7.5 0h.008v.008H15.75V12zm-3.75 0h.008v.008H12V12z"></path>
                    </svg>
                </div>
                <div class="flex-1">
                    <span class="font-bold text-base {{ request()->routeIs('dashboard') ? 'text-white' : 'text-gray-800' }}">Dashboard</span>
                    <p class="text-xs mt-0.5 {{ request()->routeIs('dashboard') ? 'text-blue-100' : 'text-blue-600' }}">Panel principal</p>
                </div>
                @if(request()->routeIs('dashboard'))
                    <div class="w-3 h-3 rounded-full bg-white shadow-lg"></div>
                @endif
            </div>
        </a>

        {{-- Usuarios --}}
        <a href="{{ route('usuarios.index') }}"
           class="group flex items-center px-5 py-4.5 rounded-2xl bg-gradient-to-r from-white to-blue-50 border border-blue-100 shadow-md shadow-blue-100 transition-all duration-400 {{ request()->routeIs('usuarios.*') 
               ? 'bg-gradient-to-r from-blue-600 via-cyan-500 to-teal-500 border-transparent shadow-2xl shadow-blue-200 scale-[1.02]' 
               : 'hover:shadow-xl hover:shadow-blue-200 hover:border-blue-300 hover:-translate-y-1' }}">
            <div class="flex items-center space-x-4">
                <div class="w-12 h-12 rounded-2xl flex items-center justify-center transition-all duration-400 {{ request()->routeIs('usuarios.*') 
                    ? 'bg-white/25' 
                    : 'bg-gradient-to-br from-blue-100 to-cyan-100 group-hover:from-blue-200 group-hover:to-cyan-200' }}">
                    <svg class="w-6 h-6 {{ request()->routeIs('usuarios.*') ? 'text-white' : 'text-blue-600 group-hover:text-blue-700' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.75a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z"></path>
                    </svg>
                </div>
                <div class="flex-1">
                    <span class="font-bold text-base {{ request()->routeIs('usuarios.*') ? 'text-white' : 'text-gray-800' }}">Usuarios</span>
                    <p class="text-xs mt-0.5 {{ request()->routeIs('usuarios.*') ? 'text-blue-100' : 'text-blue-600' }}">Gestión de usuarios</p>
                </div>
                @if(request()->routeIs('usuarios.*'))
                    <div class="w-3 h-3 rounded-full bg-white shadow-lg"></div>
                @endif
            </div>
        </a>

        {{-- Separador --}}
        <div class="pt-5 pb-3">
            <div class="flex items-center space-x-3 px-2">
                <div class="h-px flex-1 bg-gradient-to-r from-transparent via-blue-300 to-transparent"></div>
                <p class="text-xs font-black text-blue-700 uppercase tracking-widest">Gestión Operativa</p>
                <div class="h-px flex-1 bg-gradient-to-r from-transparent via-blue-300 to-transparent"></div>
            </div>
        </div>

        {{-- Clientes --}}
        <a href="#"
           class="group flex items-center px-5 py-4.5 rounded-2xl bg-gradient-to-r from-white to-blue-50 border border-blue-100 shadow-md shadow-blue-100 hover:shadow-xl hover:shadow-blue-200 hover:border-blue-300 hover:-translate-y-1 transition-all duration-400">
            <div class="flex items-center space-x-4">
                <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-blue-100 to-cyan-100 group-hover:from-blue-200 group-hover:to-cyan-200 flex items-center justify-center transition-all duration-400">
                    <svg class="w-6 h-6 text-blue-600 group-hover:text-blue-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.954 11.954 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z"></path>
                    </svg>
                </div>
                <div class="flex-1">
                    <span class="font-bold text-base text-gray-800">Clientes</span>
                    <p class="text-xs mt-0.5 text-cyan-600">Clientes y contactos</p>
                </div>
            </div>
        </a>

        {{-- Ventas --}}
        <a href="#"
           class="group flex items-center px-5 py-4.5 rounded-2xl bg-gradient-to-r from-white to-blue-50 border border-blue-100 shadow-md shadow-blue-100 hover:shadow-xl hover:shadow-blue-200 hover:border-blue-300 hover:-translate-y-1 transition-all duration-400">
            <div class="flex items-center space-x-4">
                <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-cyan-100 to-teal-100 group-hover:from-cyan-200 group-hover:to-teal-200 flex items-center justify-center transition-all duration-400">
                    <svg class="w-6 h-6 text-cyan-700 group-hover:text-cyan-800" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z"></path>
                    </svg>
                </div>
                <div class="flex-1">
                    <span class="font-bold text-base text-gray-800">Ventas</span>
                    <p class="text-xs mt-0.5 text-teal-600">Registro de ventas</p>
                </div>
            </div>
        </a>

        {{-- Inventario --}}
        <a href="#"
           class="group flex items-center px-5 py-4.5 rounded-2xl bg-gradient-to-r from-white to-blue-50 border border-blue-100 shadow-md shadow-blue-100 hover:shadow-xl hover:shadow-blue-200 hover:border-blue-300 hover:-translate-y-1 transition-all duration-400">
            <div class="flex items-center space-x-4">
                <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-teal-100 to-emerald-100 group-hover:from-teal-200 group-hover:to-emerald-200 flex items-center justify-center transition-all duration-400">
                    <svg class="w-6 h-6 text-teal-700 group-hover:text-teal-800" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"></path>
                    </svg>
                </div>
                <div class="flex-1">
                    <span class="font-bold text-base text-gray-800">Inventario</span>
                    <p class="text-xs mt-0.5 text-emerald-600">Stock y productos</p>
                </div>
            </div>
        </a>

        {{-- Producción --}}
        <a href="#"
           class="group flex items-center px-5 py-4.5 rounded-2xl bg-gradient-to-r from-white to-blue-50 border border-blue-100 shadow-md shadow-blue-100 hover:shadow-xl hover:shadow-blue-200 hover:border-blue-300 hover:-translate-y-1 transition-all duration-400">
            <div class="flex items-center space-x-4">
                <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-emerald-100 to-green-100 group-hover:from-emerald-200 group-hover:to-green-200 flex items-center justify-center transition-all duration-400">
                    <svg class="w-6 h-6 text-emerald-700 group-hover:text-emerald-800" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75"></path>
                    </svg>
                </div>
                <div class="flex-1">
                    <span class="font-bold text-base text-gray-800">Producción</span>
                    <p class="text-xs mt-0.5 text-green-600">Procesos y lotes</p>
                </div>
            </div>
        </a>

        {{-- Delivery --}}
        <a href="#"
           class="group flex items-center px-5 py-4.5 rounded-2xl bg-gradient-to-r from-white to-blue-50 border border-blue-100 shadow-md shadow-blue-100 hover:shadow-xl hover:shadow-blue-200 hover:border-blue-300 hover:-translate-y-1 transition-all duration-400">
            <div class="flex items-center space-x-4">
                <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-sky-100 to-blue-100 group-hover:from-sky-200 group-hover:to-blue-200 flex items-center justify-center transition-all duration-400">
                    <svg class="w-6 h-6 text-sky-700 group-hover:text-sky-800" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.25 18.75a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 01-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 00-3.213-9.193 2.056 2.056 0 00-1.945-.895h-.75a1.125 1.125 0 00-1.125 1.125v3m6.75 0h6m-6 0a1.5 1.5 0 00-3 0m3 0h6.75a1.125 1.125 0 001.125-1.125v-3m0 0h-.75c-.69 0-1.355-.353-1.768-.954a18.006 18.006 0 00-3.213 9.193c-.039.62.049 1.124 1.09 1.124h1.125m-6.75 0h6"></path>
                    </svg>
                </div>
                <div class="flex-1">
                    <span class="font-bold text-base text-gray-800">Delivery</span>
                    <p class="text-xs mt-0.5 text-sky-600">Rutas y entregas</p>
                </div>
            </div>
        </a>

        {{-- Separador --}}
        <div class="pt-5 pb-3">
            <div class="flex items-center space-x-3 px-2">
                <div class="h-px flex-1 bg-gradient-to-r from-transparent via-cyan-300 to-transparent"></div>
                <p class="text-xs font-black text-cyan-700 uppercase tracking-widest">Reportes y Control</p>
                <div class="h-px flex-1 bg-gradient-to-r from-transparent via-cyan-300 to-transparent"></div>
            </div>
        </div>

        {{-- Reportes --}}
        <a href="#"
           class="group flex items-center px-5 py-4.5 rounded-2xl bg-gradient-to-r from-white to-blue-50 border border-blue-100 shadow-md shadow-blue-100 hover:shadow-xl hover:shadow-blue-200 hover:border-blue-300 hover:-translate-y-1 transition-all duration-400">
            <div class="flex items-center space-x-4">
                <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-indigo-100 to-blue-100 group-hover:from-indigo-200 group-hover:to-blue-200 flex items-center justify-center transition-all duration-400">
                    <svg class="w-6 h-6 text-indigo-700 group-hover:text-indigo-800" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                    </svg>
                </div>
                <div class="flex-1">
                    <span class="font-bold text-base text-gray-800">Reportes</span>
                    <p class="text-xs mt-0.5 text-indigo-600">Estadísticas y análisis</p>
                </div>
            </div>
        </a>

        {{-- Asistencia --}}
        <a href="#"
           class="group flex items-center px-5 py-4.5 rounded-2xl bg-gradient-to-r from-white to-blue-50 border border-blue-100 shadow-md shadow-blue-100 hover:shadow-xl hover:shadow-blue-200 hover:border-blue-300 hover:-translate-y-1 transition-all duration-400">
            <div class="flex items-center space-x-4">
                <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-violet-100 to-indigo-100 group-hover:from-violet-200 group-hover:to-indigo-200 flex items-center justify-center transition-all duration-400">
                    <svg class="w-6 h-6 text-violet-700 group-hover:text-violet-800" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div class="flex-1">
                    <span class="font-bold text-base text-gray-800">Asistencia</span>
                    <p class="text-xs mt-0.5 text-violet-600">Control de personal</p>
                </div>
            </div>
        </a>

        {{-- Mantenimiento --}}
        <a href="#"
           class="group flex items-center px-5 py-4.5 rounded-2xl bg-gradient-to-r from-white to-blue-50 border border-blue-100 shadow-md shadow-blue-100 hover:shadow-xl hover:shadow-blue-200 hover:border-blue-300 hover:-translate-y-1 transition-all duration-400">
            <div class="flex items-center space-x-4">
                <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-orange-100 to-amber-100 group-hover:from-orange-200 group-hover:to-amber-200 flex items-center justify-center transition-all duration-400">
                    <svg class="w-6 h-6 text-orange-700 group-hover:text-orange-800" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11.42 15.17L17.25 21A2.652 2.652 0 0021 17.25l-5.877-5.877M11.42 15.17l2.496-3.03c.317-.384.74-.626 1.208-.766M11.42 15.17l-4.655 5.653a2.548 2.548 0 11-3.586-3.586l5.653-4.655m0 0h3.022"></path>
                    </svg>
                </div>
                <div class="flex-1">
                    <span class="font-bold text-base text-gray-800">Mantenimiento</span>
                    <p class="text-xs mt-0.5 text-orange-600">Equipos y preventivo</p>
                </div>
            </div>
        </a>

    </nav>

    {{-- Footer del sidebar --}}
    <div class="p-5 border-t border-blue-100 bg-gradient-to-r from-white via-blue-50 to-cyan-50">
        <div class="flex items-center space-x-4 px-4 py-4 rounded-2xl bg-gradient-to-r from-white to-blue-50 border border-blue-100 shadow-lg shadow-blue-100">
            <div class="w-16 h-16 rounded-2xl bg-gradient-to-br from-blue-500 via-cyan-400 to-teal-400 flex items-center justify-center shadow-xl shadow-blue-200">
                <span class="text-xl font-extrabold text-white">{{ strtoupper(substr(Auth::user()->name, 0, 2)) }}</span>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-base font-extrabold text-gray-800 truncate">{{ Auth::user()->name }}</p>
                <p class="text-sm text-blue-600 truncate">{{ Auth::user()->email }}</p>
                <span class="inline-flex items-center mt-2 px-3 py-1 rounded-full text-xs font-black bg-gradient-to-r from-blue-100 to-cyan-100 text-blue-700 border border-blue-200">
                    <span class="w-2 h-2 rounded-full bg-blue-500 mr-2"></span>
                    Administrador
                </span>
            </div>
        </div>
    </div>

</aside>
