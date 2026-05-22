<x-app-layout>
    <div class="space-y-8">
        
        {{-- Tarjetas de estadísticas --}}
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-6">
            
            {{-- Ventas --}}
            <div class="group bg-gradient-to-br from-white to-blue-50 rounded-2xl p-6 shadow-premium-lg border border-blue-100 hover:shadow-2xl hover:shadow-blue-200 transition-all duration-500 hover:-translate-y-1">
                <div class="flex items-center justify-between mb-5">
                    <div class="w-16 h-16 bg-gradient-to-br from-blue-500 via-cyan-400 to-teal-400 rounded-2xl flex items-center justify-center shadow-lg shadow-blue-200 group-hover:scale-110 transition-transform duration-500">
                        <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z"></path>
                        </svg>
                    </div>
                    <span class="flex items-center text-sm font-bold text-emerald-600 bg-emerald-100 px-3 py-1.5 rounded-xl border border-emerald-200">
                        <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path>
                        </svg>
                        +12.5%
                    </span>
                </div>
                <h3 class="text-gray-500 text-sm font-semibold mb-1.5">Ventas del Día</h3>
                <p class="text-4xl font-extrabold bg-gradient-to-r from-blue-700 via-cyan-600 to-teal-600 bg-clip-text text-transparent">S/ 12,580</p>
            </div>

            {{-- Clientes --}}
            <div class="group bg-gradient-to-br from-white to-emerald-50 rounded-2xl p-6 shadow-premium-lg border border-emerald-100 hover:shadow-2xl hover:shadow-emerald-200 transition-all duration-500 hover:-translate-y-1">
                <div class="flex items-center justify-between mb-5">
                    <div class="w-16 h-16 bg-gradient-to-br from-emerald-500 via-teal-400 to-cyan-400 rounded-2xl flex items-center justify-center shadow-lg shadow-emerald-200 group-hover:scale-110 transition-transform duration-500">
                        <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.954 11.954 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z"></path>
                        </svg>
                    </div>
                    <span class="flex items-center text-sm font-bold text-emerald-600 bg-emerald-100 px-3 py-1.5 rounded-xl border border-emerald-200">
                        <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path>
                        </svg>
                        +8.2%
                    </span>
                </div>
                <h3 class="text-gray-500 text-sm font-semibold mb-1.5">Clientes Totales</h3>
                <p class="text-4xl font-extrabold bg-gradient-to-r from-emerald-700 via-teal-600 to-cyan-600 bg-clip-text text-transparent">1,248</p>
            </div>

            {{-- Inventario --}}
            <div class="group bg-gradient-to-br from-white to-amber-50 rounded-2xl p-6 shadow-premium-lg border border-amber-100 hover:shadow-2xl hover:shadow-amber-200 transition-all duration-500 hover:-translate-y-1">
                <div class="flex items-center justify-between mb-5">
                    <div class="w-16 h-16 bg-gradient-to-br from-amber-500 via-orange-400 to-yellow-400 rounded-2xl flex items-center justify-center shadow-lg shadow-amber-200 group-hover:scale-110 transition-transform duration-500">
                        <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"></path>
                        </svg>
                    </div>
                    <span class="flex items-center text-sm font-bold text-amber-700 bg-amber-100 px-3 py-1.5 rounded-xl border border-amber-200 animate-pulse-glow">
                        <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 12H4"></path>
                        </svg>
                        Stock Bajo
                    </span>
                </div>
                <h3 class="text-gray-500 text-sm font-semibold mb-1.5">Inventario</h3>
                <p class="text-4xl font-extrabold bg-gradient-to-r from-amber-700 via-orange-600 to-yellow-600 bg-clip-text text-transparent">3,420</p>
            </div>

            {{-- Producción --}}
            <div class="group bg-gradient-to-br from-white to-violet-50 rounded-2xl p-6 shadow-premium-lg border border-violet-100 hover:shadow-2xl hover:shadow-violet-200 transition-all duration-500 hover:-translate-y-1">
                <div class="flex items-center justify-between mb-5">
                    <div class="w-16 h-16 bg-gradient-to-br from-violet-500 via-purple-400 to-indigo-400 rounded-2xl flex items-center justify-center shadow-lg shadow-violet-200 group-hover:scale-110 transition-transform duration-500">
                        <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75"></path>
                        </svg>
                    </div>
                    <span class="flex items-center text-sm font-bold text-emerald-600 bg-emerald-100 px-3 py-1.5 rounded-xl border border-emerald-200">
                        <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path>
                        </svg>
                        +15.3%
                    </span>
                </div>
                <h3 class="text-gray-500 text-sm font-semibold mb-1.5">Producción Hoy</h3>
                <p class="text-4xl font-extrabold bg-gradient-to-r from-violet-700 via-purple-600 to-indigo-600 bg-clip-text text-transparent">2,850</p>
            </div>

            {{-- Delivery --}}
            <div class="group bg-gradient-to-br from-white to-rose-50 rounded-2xl p-6 shadow-premium-lg border border-rose-100 hover:shadow-2xl hover:shadow-rose-200 transition-all duration-500 hover:-translate-y-1">
                <div class="flex items-center justify-between mb-5">
                    <div class="w-16 h-16 bg-gradient-to-br from-rose-500 via-pink-400 to-red-400 rounded-2xl flex items-center justify-center shadow-lg shadow-rose-200 group-hover:scale-110 transition-transform duration-500">
                        <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.25 18.75a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 01-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 00-3.213-9.193 2.056 2.056 0 00-1.945-.895h-.75a1.125 1.125 0 00-1.125 1.125v3m6.75 0h6m-6 0a1.5 1.5 0 00-3 0m3 0h6.75a1.125 1.125 0 001.125-1.125v-3m0 0h-.75c-.69 0-1.355-.353-1.768-.954a18.006 18.006 0 00-3.213 9.193c-.039.62.049 1.124 1.09 1.124h1.125m-6.75 0h6"></path>
                        </svg>
                    </div>
                    <span class="flex items-center text-sm font-bold text-emerald-600 bg-emerald-100 px-3 py-1.5 rounded-xl border border-emerald-200">
                        <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path>
                        </svg>
                        +6.8%
                    </span>
                </div>
                <h3 class="text-gray-500 text-sm font-semibold mb-1.5">Deliveries Hoy</h3>
                <p class="text-4xl font-extrabold bg-gradient-to-r from-rose-700 via-pink-600 to-red-600 bg-clip-text text-transparent">156</p>
            </div>

        </div>

        {{-- Gráficos y actividad reciente --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            
            {{-- Gráfico de ventas --}}
            <div class="lg:col-span-2 bg-gradient-to-br from-white to-blue-50 rounded-2xl p-7 shadow-premium-lg border border-blue-100">
                <div class="flex items-center justify-between mb-7">
                    <div>
                        <h3 class="text-xl font-extrabold bg-gradient-to-r from-blue-700 via-cyan-600 to-teal-600 bg-clip-text text-transparent">Ventas Mensuales</h3>
                        <p class="text-gray-500 mt-1">Resumen de los últimos 6 meses</p>
                    </div>
                    <select class="bg-white border border-blue-200 text-gray-700 text-sm font-semibold rounded-xl px-4 py-2.5 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all shadow-md">
                        <option>Últimos 6 meses</option>
                        <option>Último año</option>
                    </select>
                </div>
                <div class="h-80 flex items-end justify-between space-x-5 px-5">
                    @php
                        $months = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun'];
                        $values = [65, 45, 75, 55, 85, 70];
                        $colors = ['from-blue-600 to-cyan-500', 'from-cyan-600 to-teal-500', 'from-teal-600 to-emerald-500', 'from-emerald-600 to-green-500', 'from-blue-700 to-cyan-600', 'from-cyan-700 to-teal-600'];
                    @endphp
                    @foreach($values as $index => $value)
                        <div class="flex flex-col items-center flex-1 group">
                            <div class="w-full bg-gradient-to-t {{ $colors[$index] }} rounded-t-2xl chart-bar-glow transition-all duration-700 group-hover:from-blue-700 group-hover:to-cyan-600 group-hover:shadow-xl shadow-blue-300 group-hover:scale-105" style="height: {{ $value * 3 }}px;">
                            </div>
                            <span class="mt-4 text-sm font-bold text-gray-700 group-hover:text-blue-700 transition-colors">{{ $months[$index] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Actividad reciente --}}
            <div class="bg-gradient-to-br from-white to-cyan-50 rounded-2xl p-7 shadow-premium-lg border border-cyan-100">
                <div class="flex items-center justify-between mb-7">
                    <h3 class="text-xl font-extrabold bg-gradient-to-r from-cyan-700 via-teal-600 to-blue-600 bg-clip-text text-transparent">Actividad Reciente</h3>
                    <button class="text-sm font-bold text-blue-600 hover:text-blue-700 hover:bg-blue-50 px-3 py-1.5 rounded-xl transition-all">Ver todo</button>
                </div>
                <div class="space-y-5 custom-scrollbar overflow-y-auto max-h-[400px]">
                    
                    <div class="flex items-start space-x-4 p-4 rounded-2xl bg-white hover:bg-blue-50 transition-all duration-300 border border-blue-100 hover:border-blue-200">
                        <div class="w-12 h-12 bg-gradient-to-br from-blue-100 to-cyan-100 rounded-2xl flex items-center justify-center flex-shrink-0">
                            <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                            </svg>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-bold text-gray-800">Nuevo cliente registrado</p>
                            <p class="text-xs text-cyan-600 mt-1">Juan Pérez se unió al sistema</p>
                            <p class="text-xs text-gray-400 mt-2">Hace 2 minutos</p>
                        </div>
                    </div>

                    <div class="flex items-start space-x-4 p-4 rounded-2xl bg-white hover:bg-emerald-50 transition-all duration-300 border border-emerald-100 hover:border-emerald-200">
                        <div class="w-12 h-12 bg-gradient-to-br from-emerald-100 to-teal-100 rounded-2xl flex items-center justify-center flex-shrink-0">
                            <svg class="w-6 h-6 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-bold text-gray-800">Venta completada</p>
                            <p class="text-xs text-emerald-600 mt-1">Pedido #1284 entregado exitosamente</p>
                            <p class="text-xs text-gray-400 mt-2">Hace 15 minutos</p>
                        </div>
                    </div>

                    <div class="flex items-start space-x-4 p-4 rounded-2xl bg-white hover:bg-amber-50 transition-all duration-300 border border-amber-100 hover:border-amber-200">
                        <div class="w-12 h-12 bg-gradient-to-br from-amber-100 to-orange-100 rounded-2xl flex items-center justify-center flex-shrink-0">
                            <svg class="w-6 h-6 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                            </svg>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-bold text-gray-800">Stock bajo</p>
                            <p class="text-xs text-amber-600 mt-1">Bidón 20L necesita reposición</p>
                            <p class="text-xs text-gray-400 mt-2">Hace 1 hora</p>
                        </div>
                    </div>

                    <div class="flex items-start space-x-4 p-4 rounded-2xl bg-white hover:bg-violet-50 transition-all duration-300 border border-violet-100 hover:border-violet-200">
                        <div class="w-12 h-12 bg-gradient-to-br from-violet-100 to-indigo-100 rounded-2xl flex items-center justify-center flex-shrink-0">
                            <svg class="w-6 h-6 text-violet-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75"></path>
                            </svg>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-bold text-gray-800">Producción iniciada</p>
                            <p class="text-xs text-violet-600 mt-1">Lote #456 en proceso</p>
                            <p class="text-xs text-gray-400 mt-2">Hace 2 horas</p>
                        </div>
                    </div>

                </div>
            </div>

        </div>

        {{-- Accesos rápidos --}}
        <div class="bg-gradient-to-br from-white via-blue-50 to-cyan-50 rounded-2xl p-7 shadow-premium-lg border border-blue-100">
            <h3 class="text-xl font-extrabold bg-gradient-to-r from-blue-700 via-cyan-600 to-teal-600 bg-clip-text text-transparent mb-7">Accesos Rápidos</h3>
            <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-5">
                <a href="#" class="group flex flex-col items-center p-6 rounded-2xl bg-white border-2 border-dashed border-blue-200 hover:border-blue-500 hover:bg-gradient-to-br from-blue-50 to-cyan-50 transition-all duration-500 hover:-translate-y-1 hover:shadow-xl shadow-blue-200">
                    <div class="w-14 h-14 bg-gradient-to-br from-blue-500 via-cyan-400 to-teal-400 rounded-2xl flex items-center justify-center mb-4 group-hover:scale-115 transition-transform duration-500 shadow-lg shadow-blue-200">
                        <svg class="w-7 h-7 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                        </svg>
                    </div>
                    <span class="text-sm font-bold text-gray-700 group-hover:text-blue-700">Nueva Venta</span>
                </a>
                
                <a href="#" class="group flex flex-col items-center p-6 rounded-2xl bg-white border-2 border-dashed border-emerald-200 hover:border-emerald-500 hover:bg-gradient-to-br from-emerald-50 to-teal-50 transition-all duration-500 hover:-translate-y-1 hover:shadow-xl shadow-emerald-200">
                    <div class="w-14 h-14 bg-gradient-to-br from-emerald-500 via-teal-400 to-cyan-400 rounded-2xl flex items-center justify-center mb-4 group-hover:scale-115 transition-transform duration-500 shadow-lg shadow-emerald-200">
                        <svg class="w-7 h-7 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.954 11.954 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z"></path>
                        </svg>
                    </div>
                    <span class="text-sm font-bold text-gray-700 group-hover:text-emerald-700">Nuevo Cliente</span>
                </a>

                <a href="#" class="group flex flex-col items-center p-6 rounded-2xl bg-white border-2 border-dashed border-violet-200 hover:border-violet-500 hover:bg-gradient-to-br from-violet-50 to-indigo-50 transition-all duration-500 hover:-translate-y-1 hover:shadow-xl shadow-violet-200">
                    <div class="w-14 h-14 bg-gradient-to-br from-violet-500 via-purple-400 to-indigo-400 rounded-2xl flex items-center justify-center mb-4 group-hover:scale-115 transition-transform duration-500 shadow-lg shadow-violet-200">
                        <svg class="w-7 h-7 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75"></path>
                        </svg>
                    </div>
                    <span class="text-sm font-bold text-gray-700 group-hover:text-violet-700">Nueva Producción</span>
                </a>

                <a href="#" class="group flex flex-col items-center p-6 rounded-2xl bg-white border-2 border-dashed border-rose-200 hover:border-rose-500 hover:bg-gradient-to-br from-rose-50 to-pink-50 transition-all duration-500 hover:-translate-y-1 hover:shadow-xl shadow-rose-200">
                    <div class="w-14 h-14 bg-gradient-to-br from-rose-500 via-pink-400 to-red-400 rounded-2xl flex items-center justify-center mb-4 group-hover:scale-115 transition-transform duration-500 shadow-lg shadow-rose-200">
                        <svg class="w-7 h-7 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.25 18.75a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 01-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 00-3.213-9.193 2.056 2.056 0 00-1.945-.895h-.75a1.125 1.125 0 00-1.125 1.125v3m6.75 0h6m-6 0a1.5 1.5 0 00-3 0m3 0h6.75a1.125 1.125 0 001.125-1.125v-3m0 0h-.75c-.69 0-1.355-.353-1.768-.954a18.006 18.006 0 00-3.213 9.193c-.039.62.049 1.124 1.09 1.124h1.125m-6.75 0h6"></path>
                        </svg>
                    </div>
                    <span class="text-sm font-bold text-gray-700 group-hover:text-rose-700">Nuevo Delivery</span>
                </a>

                <a href="#" class="group flex flex-col items-center p-6 rounded-2xl bg-white border-2 border-dashed border-amber-200 hover:border-amber-500 hover:bg-gradient-to-br from-amber-50 to-orange-50 transition-all duration-500 hover:-translate-y-1 hover:shadow-xl shadow-amber-200">
                    <div class="w-14 h-14 bg-gradient-to-br from-amber-500 via-orange-400 to-yellow-400 rounded-2xl flex items-center justify-center mb-4 group-hover:scale-115 transition-transform duration-500 shadow-lg shadow-amber-200">
                        <svg class="w-7 h-7 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                        </svg>
                    </div>
                    <span class="text-sm font-bold text-gray-700 group-hover:text-amber-700">Generar Reporte</span>
                </a>

                <a href="#" class="group flex flex-col items-center p-6 rounded-2xl bg-white border-2 border-dashed border-sky-200 hover:border-sky-500 hover:bg-gradient-to-br from-sky-50 to-blue-50 transition-all duration-500 hover:-translate-y-1 hover:shadow-xl shadow-sky-200">
                    <div class="w-14 h-14 bg-gradient-to-br from-sky-500 via-cyan-400 to-blue-400 rounded-2xl flex items-center justify-center mb-4 group-hover:scale-115 transition-transform duration-500 shadow-lg shadow-sky-200">
                        <svg class="w-7 h-7 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                    </div>
                    <span class="text-sm font-bold text-gray-700 group-hover:text-sky-700">Registrar Asistencia</span>
                </a>

            </div>
        </div>

    </div>
</x-app-layout>
