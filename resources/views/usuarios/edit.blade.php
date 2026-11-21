<x-app-layout>
    <div class="max-w-4xl mx-auto space-y-6">

        <div>
            <h1 class="text-2xl font-bold text-gray-800">Editar Usuario: {{ $usuario->usuario }}</h1>
            <p class="text-gray-500 mt-1">Actualiza la información personal, estado o rol en el sistema</p>
        </div>

        @php
        $zonasSeleccionadas = collect(old('zonas_reparto', $usuario->zonasReparto->pluck('id')->all()))->map(fn ($id) => (string) $id)->values();
        $zonaPrincipal = (string) old('zona_principal_id', optional($usuario->zonasReparto->firstWhere('pivot.prioridad', 'PRINCIPAL'))->id);
        @endphp
        <form action="{{ route('usuarios.update', $usuario->id) }}" method="POST"
            x-data="{ rol: @js(old('rol', $usuario->roles->first()?->name ?? '')), sede: @js((string) old('sede_id', $usuario->sede_id ?? '')), principal: @js($zonaPrincipal), zonas: @js($zonasSeleccionadas) }"
            class="bg-white rounded-2xl p-6 shadow-sm border border-gray-100 space-y-6">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                {{-- Nombre de Usuario --}}
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Nombre de Usuario</label>
                    <input type="text" name="usuario" value="{{ old('usuario', $usuario->usuario) }}" required
                        class="w-full px-4 py-3 bg-gray-50 border @error('usuario') border-red-500 @else border-gray-200 @enderror rounded-xl text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none transition-all">
                    @error('usuario') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                </div>

                {{-- Email --}}
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Correo Electrónico</label>
                    <input type="email" name="email" value="{{ old('email', $usuario->email) }}" required
                        class="w-full px-4 py-3 bg-gray-50 border @error('email') border-red-500 @else border-gray-200 @enderror rounded-xl text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none transition-all">
                    @error('email') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                </div>

                {{-- DNI --}}
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Número de DNI</label>
                    <input type="text"
                        name="dni"
                        id="dni"
                        {{-- 👇 AQUÍ ESTÁ EL TRUCO: Si no hay error de validación previa, carga el DNI del usuario --}}
                        value="{{ old('dni', $usuario->dni) }}"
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
                    <input type="text" name="telefono" value="{{ old('telefono', $usuario->telefono) }}" inputmode="numeric" maxlength="9"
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
                        <option value="{{ $role->name }}" {{ old('rol', $usuario->roles->first()?->name) == $role->name ? 'selected' : '' }}>
                            {{ \App\Support\SystemRoles::visibleName($role) }}
                        </option>
                        @endforeach
                    </select>
                </div>

                {{-- Contraseña (Opcional en Edición) --}}
                <div class="col-span-1 mt-2 grid grid-cols-1 gap-4 rounded-2xl border border-sky-100 bg-gradient-to-br from-sky-50/80 to-white p-5 sm:col-span-2 sm:grid-cols-2">
                    <div class="col-span-1 sm:col-span-2">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-blue-700">Modificar Contraseña (Opcional)</h4>
                        <p class="mt-0.5 text-xs text-gray-500">Deja estos campos vacíos si deseas conservar la contraseña actual.</p>
                    </div>
                    <div>
                        <label class="mb-2 block text-sm font-semibold text-gray-700">Nueva Contraseña</label>
                        <input type="password" name="password"
                            class="w-full rounded-xl border @error('password') border-red-500 @else border-gray-200 @enderror bg-white px-4 py-3 text-sm transition-all focus:ring-2 focus:ring-blue-500 focus:outline-none">
                        @error('password') <span class="mt-1 block text-xs text-red-500">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="mb-2 block text-sm font-semibold text-gray-700">Confirmar Nueva Contraseña</label>
                        <input type="password" name="password_confirmation"
                            class="w-full rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm transition-all focus:ring-2 focus:ring-blue-500 focus:outline-none">
                    </div>
                </div>
            </div>

            @include('usuarios.partials.sede-operativa')
            @include('usuarios.partials.repartidor-logistica')

            {{-- Estado Activo Switch --}}
            <div class="flex items-center space-x-3 pt-4 border-t border-gray-100">
                <input type="checkbox" name="estado" id="estado" value="1" {{ $usuario->estado ? 'checked' : '' }} class="w-5 h-5 text-blue-600 border-gray-300 rounded focus:ring-blue-500">
                <label for="estado" class="text-sm font-medium text-gray-700 cursor-pointer">Usuario habilitado / activo</label>
            </div>

            {{-- Botones de acción --}}
            <div class="flex items-center justify-end space-x-3 pt-4">
                <a href="{{ route('usuarios.index') }}" class="px-5 py-2.5 bg-gray-100 text-gray-700 font-medium rounded-xl hover:bg-gray-200 transition-colors">
                    Cancelar
                </a>
                <button type="submit" class="px-5 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white font-medium rounded-xl shadow-md hover:from-blue-700 hover:to-blue-800 transition-all">
                    Actualizar Usuario
                </button>
            </div>
        </form>
    </div>
</x-app-layout>