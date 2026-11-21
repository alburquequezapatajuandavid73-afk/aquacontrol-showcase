<x-app-layout>
    <div class="max-w-4xl mx-auto space-y-6">

        <div>
            <h1 class="text-2xl font-bold text-gray-800">Registrar Nuevo Usuario</h1>
            <p class="text-gray-500 mt-1">Ingresa las credenciales del nuevo operador o administrador</p>
        </div>

        @php
            $zonasSeleccionadas = collect(old('zonas_reparto', []))->map(fn ($id) => (string) $id)->values();
        @endphp
        <form action="{{ route('usuarios.store') }}" method="POST"
            x-data="{ rol: @js(old('rol', '')), sede: @js((string) old('sede_id', $sedePreseleccionadaId ?? $sedes->firstWhere('es_principal', true)?->id ?? '')), principal: @js((string) old('zona_principal_id', '')), zonas: @js($zonasSeleccionadas) }"
            class="bg-white rounded-2xl p-6 shadow-sm border border-gray-100 space-y-6" autocomplete="off">
            @csrf

            {{-- 🚀 CAMPOS SEÑUELO OCULTOS: El navegador los rellenará a ellos en silencio --}}
            <input type="text" style="display:none;" autocomplete="username" />
            <input type="password" style="display:none;" autocomplete="new-password" />

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">

                {{-- Nombre de Usuario --}}
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Nombre de Usuario</label>
                    <input type="text"
                        name="usuario"
                        value="{{ old('usuario') }}"
                        required
                        autocomplete="new-password" {{-- Trick extra para romper el autocompletado en Chrome --}}
                        data-lpignore="true" {{-- Bloquea administradores de contraseñas como LastPass o 1Password --}}
                        class="w-full px-4 py-3 bg-gray-50 border @error('usuario') border-red-500 @else border-gray-200 @enderror rounded-xl text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none transition-all">

                    @error('usuario')
                    <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span>
                    @enderror
                </div>

                {{-- Email --}}
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Correo Electrónico</label>
                    <input type="email" name="email" value="{{ old('email') }}" required autocomplete="new-password"
                        class="w-full px-4 py-3 bg-gray-50 border @error('email') border-red-500 @else border-gray-200 @enderror rounded-xl text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none transition-all" placeholder="usuario@gmail.com">
                    @error('email') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                </div>

                {{-- DNI --}}
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Número de DNI</label>
                    <input type="text"
                        name="dni"
                        id="dni"
                        value="{{ old('dni') }}"
                        maxlength="8"
                        oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                        class="w-full rounded-xl border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500"
                        placeholder="74859612"
                        required>
                    @error('dni') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                </div>

                {{-- Selección de Rol --}}
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Teléfono / Celular</label>
                    <input type="text" name="telefono" value="{{ old('telefono') }}" inputmode="numeric" maxlength="9"
                        oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                        class="w-full px-4 py-3 bg-gray-50 border @error('telefono') border-red-500 @else border-gray-200 @enderror rounded-xl text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none transition-all" placeholder="987654321">
                    @error('telefono') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                </div>

                {{-- Selección de Rol --}}
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Asignar Rol</label>
                    <select name="rol" x-model="rol" required
                        class="w-full px-4 py-3 bg-gray-50 border @error('rol') border-red-500 @else border-gray-200 @enderror rounded-xl text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none transition-all">
                        <option value="">Selecciona un rol...</option>
                        @foreach($roles as $role)
                        <option value="{{ $role->name }}" {{ old('rol') == $role->name ? 'selected' : '' }}>{{ \App\Support\SystemRoles::visibleName($role) }}</option>
                        @endforeach
                    </select>
                    @error('rol') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                </div>

                {{-- Contraseña --}}
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Contraseña</label>
                    <input type="password" name="password" required autocomplete="new-password"
                        class="w-full px-4 py-3 bg-gray-50 border @error('password') border-red-500 @else border-gray-200 @enderror rounded-xl text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none transition-all">
                    @error('password') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                </div>

                {{-- Confirmar Contraseña --}}
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Confirmar Contraseña</label>
                    <input type="password" name="password_confirmation" required autocomplete="new-password"
                        class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none transition-all">
                </div>
            </div>

            @include('usuarios.partials.sede-operativa')
            @include('usuarios.partials.repartidor-logistica')

            {{-- Estado Activo Switch --}}
            <div class="flex items-center space-x-3 pt-4 border-t border-gray-100">
                <input type="checkbox" name="estado" id="estado" value="1" checked class="w-5 h-5 text-blue-600 border-gray-300 rounded focus:ring-blue-500">
                <label for="estado" class="text-sm font-medium text-gray-700 cursor-pointer">Usuario habilitado / activo de inmediato</label>
            </div>

            {{-- Botones de acción --}}
            <div class="flex items-center justify-end space-x-3 pt-4">
                <a href="{{ route('usuarios.index') }}" class="px-5 py-2.5 bg-gray-100 text-gray-700 font-medium rounded-xl hover:bg-gray-200 transition-colors">
                    Cancelar
                </a>
                <button type="submit" class="px-5 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white font-medium rounded-xl shadow-md hover:from-blue-700 hover:to-blue-800 transition-all">
                    Guardar Usuario
                </button>
            </div>
        </form>
    </div>
</x-app-layout>
