<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <h2 class="font-black text-2xl text-gray-900 tracking-tight flex items-center gap-3">
                    <span class="p-2.5 bg-gradient-to-br from-indigo-600 via-blue-600 to-cyan-500 rounded-2xl text-white shadow-xl shadow-indigo-200">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012-2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"></path>
                        </svg>
                    </span>
                    Panel de Administración - Programación Semanal
                </h2>
                <p class="text-sm text-gray-500 mt-1">Control maestro de turnos, auditoría de asistencia y matriz de programación de Lunes a Domingo.</p>
            </div>

            <!-- Acciones Rápidas del Administrador -->
            <div class="flex items-center gap-3">
                <span class="px-4 py-2 bg-indigo-50 text-indigo-700 font-black text-xs uppercase tracking-wider rounded-2xl border border-indigo-100">
                    Semana 34 (Ago 24 - Ago 30)
                </span>
                <button type="button" class="px-5 py-2.5 bg-gradient-to-r from-indigo-600 to-blue-600 text-white text-sm font-bold rounded-2xl shadow-lg shadow-indigo-200">
                    + Asignar Turno Masivo
                </button>
            </div>
        </div>
    </x-slot>

    <div class="py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">

        <!-- 📊 Tarjetas de Métricas Globales (Auditoría Rápida) -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
            <div class="bg-white p-6 rounded-3xl border border-gray-100 shadow-xl flex items-center gap-4">
                <div class="w-14 h-14 rounded-2xl bg-indigo-50 text-indigo-600 flex items-center justify-center font-bold text-xl">👥</div>
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-gray-400">Total Programados</p>
                    <h3 class="text-2xl font-black text-gray-900 mt-0.5">24 Activos</h3>
                </div>
            </div>
            <div class="bg-white p-6 rounded-3xl border border-gray-100 shadow-xl flex items-center gap-4">
                <div class="w-14 h-14 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center font-bold text-xl">🛡️</div>
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-gray-400">Cumplimiento Global</p>
                    <h3 class="text-2xl font-black text-emerald-600 mt-0.5">96.5%</h3>
                </div>
            </div>
            <div class="bg-white p-6 rounded-3xl border border-gray-100 shadow-xl flex items-center gap-4">
                <div class="w-14 h-14 rounded-2xl bg-amber-50 text-amber-600 flex items-center justify-center font-bold text-xl">⚠️</div>
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-gray-400">Incidencias / Faltas</p>
                    <h3 class="text-2xl font-black text-amber-600 mt-0.5">3 Casos</h3>
                </div>
            </div>
            <div class="bg-white p-6 rounded-3xl border border-gray-100 shadow-xl flex items-center gap-4">
                <div class="w-14 h-14 rounded-2xl bg-purple-50 text-purple-600 flex items-center justify-center font-bold text-xl">⚙️</div>
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-gray-400">Estado del Sistema</p>
                    <h3 class="text-2xl font-black text-purple-600 mt-0.5">Sincronizado</h3>
                </div>
            </div>
        </div>

        <!-- 📅 MATRIZ DE CALENDARIO SEMANAL (LUNES A DOMINGO POR TRABAJADOR) -->
        <div class="bg-white rounded-3xl border border-gray-100 shadow-2xl overflow-hidden">
            
            <!-- Cabecera de la Tabla Matriz -->
            <div class="p-6 border-b border-gray-100 flex flex-col md:flex-row justify-between items-center gap-4 bg-gradient-to-r from-gray-50/80 to-white">
                <div>
                    <h3 class="font-black text-lg text-gray-900">Matriz de Turnos Semanales</h3>
                    <p class="text-xs text-gray-500">Asignación visual de horarios por colaborador de Lunes a Domingo.</p>
                </div>
                <div class="flex items-center gap-3 w-full md:w-auto">
                    <input type="text" placeholder="Filtrar colaborador..." class="text-sm rounded-2xl border-gray-200 px-4 py-2 bg-white shadow-sm w-full md:w-64">
                </div>
            </div>

            <!-- Tabla Estilo Calendario -->
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-gray-50 text-gray-400 text-xs font-extrabold uppercase tracking-wider border-b border-gray-100">
                            <th class="py-4 px-6 min-w-[220px]">Colaborador</th>
                            <th class="py-4 px-4 text-center">Lunes<br><span class="text-[10px] text-gray-400 font-normal">24 Ago</span></th>
                            <th class="py-4 px-4 text-center">Martes<br><span class="text-[10px] text-gray-400 font-normal">25 Ago</span></th>
                            <th class="py-4 px-4 text-center">Miércoles<br><span class="text-[10px] text-gray-400 font-normal">26 Ago</span></th>
                            <th class="py-4 px-4 text-center">Jueves<br><span class="text-[10px] text-gray-400 font-normal">27 Ago</span></th>
                            <th class="py-4 px-4 text-center">Viernes<br><span class="text-[10px] text-gray-400 font-normal">28 Ago</span></th>
                            <th class="py-4 px-4 text-center">Sábado<br><span class="text-[10px] text-gray-400 font-normal">29 Ago</span></th>
                            <th class="py-4 px-4 text-center">Domingo<br><span class="text-[10px] text-gray-400 font-normal">30 Ago</span></th>
                            <th class="py-4 px-4 text-center">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 text-sm font-medium text-gray-600">
                        
                        <!-- Fila de Trabajador 1 -->
                        <tr class="hover:bg-gray-50/50 transition-colors">
                            <td class="py-4 px-6 flex items-center gap-3">
                                <div class="w-10 h-10 rounded-2xl bg-gradient-to-tr from-blue-600 to-cyan-500 text-white font-bold flex items-center justify-center shadow-md shadow-blue-100">
                                    JA
                                </div>
                                <div>
                                    <span class="font-bold text-gray-900 block">Juan Alburqueque</span>
                                    <span class="text-xs text-gray-400">Ing. de Software</span>
                                </div>
                            </td>
                            <!-- Lunes -->
                            <td class="py-4 px-2 text-center">
                                <span class="inline-block px-2.5 py-1 rounded-xl text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-100">
                                    08:00 - 16:00
                                </span>
                            </td>
                            <!-- Martes -->
                            <td class="py-4 px-2 text-center">
                                <span class="inline-block px-2.5 py-1 rounded-xl text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-100">
                                    08:00 - 16:00
                                </span>
                            </td>
                            <!-- Miércoles -->
                            <td class="py-4 px-2 text-center">
                                <span class="inline-block px-2.5 py-1 rounded-xl text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-100">
                                    08:00 - 16:00
                                </span>
                            </td>
                            <!-- Jueves -->
                            <td class="py-4 px-2 text-center">
                                <span class="inline-block px-2.5 py-1 rounded-xl text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-100">
                                    08:00 - 16:00
                                </span>
                            </td>
                            <!-- Viernes -->
                            <td class="py-4 px-2 text-center">
                                <span class="inline-block px-2.5 py-1 rounded-xl text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-100">
                                    08:00 - 16:00
                                </span>
                            </td>
                            <!-- Sábado -->
                            <td class="py-4 px-2 text-center">
                                <span class="inline-block px-2.5 py-1 rounded-xl text-xs font-bold bg-gray-100 text-gray-400">
                                    Libre
                                </span>
                            </td>
                            <!-- Domingo -->
                            <td class="py-4 px-2 text-center">
                                <span class="inline-block px-2.5 py-1 rounded-xl text-xs font-bold bg-gray-100 text-gray-400">
                                    Libre
                                </span>
                            </td>
                            <td class="py-4 px-4 text-center">
                                <div class="flex items-center justify-center gap-1">
                                    <button class="p-2 bg-indigo-50 hover:bg-indigo-100 text-indigo-600 rounded-xl transition-all" title="Editar Turnos">✏️</button>
                                </div>
                            </td>
                        </tr>

                        <!-- Fila de Trabajador 2 -->
                        <tr class="hover:bg-gray-50/50 transition-colors">
                            <td class="py-4 px-6 flex items-center gap-3">
                                <div class="w-10 h-10 rounded-2xl bg-gradient-to-tr from-purple-600 to-indigo-500 text-white font-bold flex items-center justify-center shadow-md shadow-purple-100">
                                    MR
                                </div>
                                <div>
                                    <span class="font-bold text-gray-900 block">María Ramírez</span>
                                    <span class="text-xs text-gray-400">Sistemas / Operaciones</span>
                                </div>
                            </td>
                            <!-- Lunes -->
                            <td class="py-4 px-2 text-center">
                                <span class="inline-block px-2.5 py-1 rounded-xl text-xs font-bold bg-amber-50 text-amber-700 border border-amber-100">
                                    14:00 - 22:00
                                </span>
                            </td>
                            <!-- Martes -->
                            <td class="py-4 px-2 text-center">
                                <span class="inline-block px-2.5 py-1 rounded-xl text-xs font-bold bg-amber-50 text-amber-700 border border-amber-100">
                                    14:00 - 22:00
                                </span>
                            </td>
                            <!-- Miércoles -->
                            <td class="py-4 px-2 text-center">
                                <span class="inline-block px-2.5 py-1 rounded-xl text-xs font-bold bg-gray-100 text-gray-400">
                                    Libre
                                </span>
                            </td>
                            <!-- Jueves -->
                            <td class="py-4 px-2 text-center">
                                <span class="inline-block px-2.5 py-1 rounded-xl text-xs font-bold bg-amber-50 text-amber-700 border border-amber-100">
                                    14:00 - 22:00
                                </span>
                            </td>
                            <!-- Viernes -->
                            <td class="py-4 px-2 text-center">
                                <span class="inline-block px-2.5 py-1 rounded-xl text-xs font-bold bg-amber-50 text-amber-700 border border-amber-100">
                                    14:00 - 22:00
                                </span>
                            </td>
                            <!-- Sábado -->
                            <td class="py-4 px-2 text-center">
                                <span class="inline-block px-2.5 py-1 rounded-xl text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-100">
                                    08:00 - 14:00
                                </span>
                            </td>
                            <!-- Domingo -->
                            <td class="py-4 px-2 text-center">
                                <span class="inline-block px-2.5 py-1 rounded-xl text-xs font-bold bg-gray-100 text-gray-400">
                                    Libre
                                </span>
                            </td>
                            <td class="py-4 px-4 text-center">
                                <div class="flex items-center justify-center gap-1">
                                    <button class="p-2 bg-indigo-50 hover:bg-indigo-100 text-indigo-600 rounded-xl transition-all" title="Editar Turnos">✏️</button>
                                </div>
                            </td>
                        </tr>

                    </tbody>
                </table>
            </div>
        </div>

    </div>
</x-app-layout>