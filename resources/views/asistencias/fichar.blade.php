<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <h2 class="font-black text-2xl text-gray-900 tracking-tight flex items-center gap-3">
                    <span class="p-2.5 bg-gradient-to-br from-emerald-500 to-teal-600 rounded-2xl text-white shadow-xl shadow-emerald-200">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                    </span>
                    Terminal de Fichaje y Asistencia
                </h2>
                <p class="text-sm text-gray-500 mt-1">Registro rápido de turnos: marca tu entrada al comenzar y tu salida al finalizar la jornada.</p>
            </div>

            <!-- Hora Actual en Tiempo Real -->
            <div class="bg-white px-5 py-2.5 rounded-2xl shadow-sm border border-gray-100 flex items-center gap-3">
                <div class="w-3 h-3 rounded-full bg-emerald-500 animate-pulse"></div>
                <div class="text-right">
                    <span class="text-xs font-bold uppercase tracking-wider text-gray-400 block">Hora Actual</span>
                    <span id="relojActual" class="text-lg font-black text-gray-900">00:00:00 AM</span>
                </div>
            </div>
        </div>
    </x-slot>

    <div class="py-10 max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">

        <!-- 🏷️ Tarjeta Principal de Control de Fichaje -->
        <div class="bg-white rounded-3xl border border-gray-100 shadow-2xl p-8 sm:p-10 relative overflow-hidden">
            <div class="absolute top-0 right-0 w-64 h-64 bg-emerald-50 rounded-full blur-3xl -z-10 translate-x-20 -translate-y-20"></div>

            <div class="text-center max-w-xl mx-auto mb-8">
                <span class="px-4 py-1.5 rounded-full text-xs font-black bg-blue-50 text-blue-600 uppercase tracking-widest inline-block mb-3">Control Diario</span>
                <h3 class="text-2xl sm:text-3xl font-black text-gray-900">Selecciona tu perfil para fichar</h3>
                <p class="text-sm text-gray-500 mt-2">Busca tu nombre o tarjeta en la lista para habilitar el registro de tu turno de hoy.</p>
            </div>

            <!-- Selector de Colaborador -->
            <div class="space-y-6 max-w-lg mx-auto">
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-2">Colaborador / Trabajador</label>
                    <select id="selectTrabajador" class="w-full text-sm rounded-2xl border-gray-200 focus:border-emerald-500 focus:ring-emerald-500 bg-gray-50 py-3.5 px-4 font-semibold text-gray-700">
                        <option value="">-- Buscar o Seleccionar tu Nombre --</option>
                        <option value="1">Juan Alburqueque (Ingeniería de Software)</option>
                        <!-- Aquí cargarás el listado real con un bucle foreach de tus usuarios -->
                    </select>
                </div>

                <!-- ⚡ Botones de Acción Rápida (Entrada / Salida) -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2">
                    <button type="button" onclick="marcarAsistencia('entrada')" 
                            class="w-full py-4 px-6 bg-gradient-to-r from-emerald-600 to-teal-500 hover:from-emerald-700 hover:to-teal-600 text-white font-black text-base rounded-2xl transition-all shadow-lg shadow-emerald-200 flex items-center justify-center gap-3 active:scale-95">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"></path>
                        </svg>
                        Marcar Entrada
                    </button>

                    <button type="button" onclick="marcarAsistencia('salida')" 
                            class="w-full py-4 px-6 bg-gradient-to-r from-rose-600 to-pink-500 hover:from-rose-700 hover:to-pink-600 text-white font-black text-base rounded-2xl transition-all shadow-lg shadow-rose-200 flex items-center justify-center gap-3 active:scale-95">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
                        </svg>
                        Marcar Salida
                    </button>
                </div>
            </div>
        </div>

        <!-- 📌 Estado del Turno Actual de la Sesión -->
        <div class="bg-gradient-to-r from-gray-900 to-gray-800 rounded-3xl p-6 sm:p-8 text-white shadow-xl flex flex-col sm:flex-row justify-between items-center gap-6">
            <div class="flex items-center gap-4">
                <div class="w-12 h-12 rounded-2xl bg-white/10 flex items-center justify-center text-xl font-bold">📋</div>
                <div>
                    <h4 class="font-bold text-base">Estado de Turno Activo</h4>
                    <p class="text-xs text-gray-400 mt-0.5">Ningún colaborador seleccionado o turno pendiente de marcación.</p>
                </div>
            </div>
            <span class="px-4 py-2 rounded-xl text-xs font-bold bg-white/10 text-gray-300 border border-white/10">
                Esperando Registro
            </span>
        </div>

    </div>

    <!-- Script de Reloj en Tiempo Real y Lógica de Fichaje -->
    <script>
        // Actualizar Reloj en Vivo
        function actualizarReloj() {
            const ahora = new Date();
            let horas = ahora.getHours();
            let minutos = ahora.getMinutes();
            let segundos = ahora.getSeconds();
            let ampm = horas >= 12 ? 'PM' : 'AM';
            
            horas = horas % 12;
            horas = horas ? horas : 12; // la hora '0' debe ser '12'
            minutos = minutos < 10 ? '0' + minutos : minutos;
            segundos = segundos < 10 ? '0' + segundos : segundos;

            const horaFormateada = `${horas}:${minutos}:${segundos} ${ampm}`;
            document.getElementById('relojActual').innerText = horaFormateada;
        }
        setInterval(actualizarReloj, 1000);
        actualizarReloj();

        // Función simulada de fichaje (aquí conectarás tus rutas POST vía AJAX o Formulario)
        function marcarAsistencia(tipo) {
            const trabajador = document.getElementById('selectTrabajador').value;
            if(!trabajador) {
                alert("Por favor selecciona primero tu nombre de la lista.");
                return;
            }
            
            const accionTexto = tipo === 'entrada' ? 'ENTRADA' : 'SALIDA';
            alert(`¡Registro de ${accionTexto} guardado con éxito a las ${document.getElementById('relojActual').innerText}!`);
        }
    </script>
</x-app-layout>