<x-app-layout>
    <div class="p-8 max-w-4xl mx-auto">

        <div class="mb-6">
            <a href="{{ route('roles.index') }}" class="text-blue-600 hover:text-blue-700 font-medium flex items-center gap-1 mb-2">
                ← Volver a la lista
            </a>
            <h1 class="text-3xl font-bold text-gray-800">Crear Nuevo Rol</h1>
        </div>

        @if(session('warning'))
            <div class="mb-5 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm font-semibold text-amber-800" role="alert">{{ session('warning') }}</div>
        @endif
        @if($errors->any())
            <div class="mb-5 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-bold text-rose-800" role="alert">{{ $errors->first() }}</div>
        @endif

        <div class="bg-white rounded-2xl shadow-md p-6 border border-gray-100">
            {{-- 🚀 PUNTO CRÍTICO 1: La ruta debe ser roles.store y el método POST --}}
            <form action="{{ route('roles.store') }}" method="POST">
                @csrf

                <div class="mb-6">
                    <label for="name" class="block text-sm font-bold text-gray-700 mb-2">
                        Nombre del Rol
                    </label>
                    {{-- 🚀 PUNTO CRÍTICO 2: El atributo debe ser estrictamente name="name" --}}
                    <input type="text" id="name" name="name" value="{{ old('name') }}" required placeholder="Ej: Supervisor de reparto"
                        class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-blue-500 focus:ring focus:ring-blue-200 focus:ring-opacity-50 transition duration-200">
                    @error('name')
                        <p class="mt-2 text-sm font-medium text-rose-600">{{ $message }}</p>
                    @enderror
                    <p class="mt-2 text-xs text-slate-500">
                        Los nombres reservados del sistema ({{ implode(', ', array_keys($systemRoles)) }}) no se pueden usar.
                        Los roles personalizados solo los puede asignar el SuperAdmin.
                    </p>
                </div>

                <div class="mb-6">
                    <label for="nombre_visible" class="block text-sm font-bold text-gray-700 mb-2">
                        Nombre visible <span class="font-normal text-slate-400">(opcional)</span>
                    </label>
                    <input type="text" id="nombre_visible" name="nombre_visible" value="{{ old('nombre_visible') }}" placeholder="Ej: Supervisor de reparto"
                        class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-blue-500 focus:ring focus:ring-blue-200 focus:ring-opacity-50 transition duration-200">
                    @error('nombre_visible')
                        <p class="mt-2 text-sm font-medium text-rose-600">{{ $message }}</p>
                    @enderror
                    <p class="mt-2 text-xs text-slate-500">Es el nombre que verá la empresa en los formularios. La clave interna seguirá siendo «{{ old('name') ?: 'la del rol' }}» y no cambia.</p>
                </div>

                <div class="mb-8">
                    <div class="mb-3">
                        <h2 class="text-base font-bold text-slate-800">Permisos del sistema</h2>
                        <p class="mt-1 text-sm text-slate-500">Los nombres coinciden con el menú actual. Una autorización puede habilitar varias opciones relacionadas.</p>
                    </div>

                    @include('roles.partials.permission-selector', [
                        'selectedPermissions' => old('permisos', []),
                    ])
                </div>

                <div class="flex justify-end gap-3 border-t pt-5">
                    <a href="{{ route('roles.index') }}"
                        class="bg-gray-100 hover:bg-gray-200 text-gray-600 px-5 py-3 rounded-xl font-semibold transition">
                        Cancelar
                    </a>
                    {{-- 🚀 PUNTO CRÍTICO 4: El botón DEBE ser type="submit" --}}
                    <button type="submit"
                        class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-3 rounded-xl font-semibold shadow-md shadow-blue-100 transition">
                        Guardar Rol
                    </button>
                </div>
            </form>
        </div>

    </div>
</x-app-layout>
