<x-app-layout>
    <div class="p-8 max-w-4xl mx-auto">

        <div class="mb-6">
            <a href="{{ route('roles.index') }}" class="text-blue-600 hover:text-blue-700 font-medium flex items-center gap-1 mb-2">
                ← Volver a la lista
            </a>
            <h1 class="text-3xl font-bold text-gray-800">Editar Rol: {{ $role->name }}</h1>
        </div>

        <div class="bg-white rounded-2xl shadow-md p-6 border border-gray-100">
            <form action="{{ route('roles.update', $role) }}" method="POST">
                @csrf
                @method('PUT')

                <div class="mb-6">
                    <label for="name" class="block text-sm font-bold text-gray-700 mb-2">
                        Nombre del Rol
                    </label>
                    <input type="text" id="name" name="name" value="{{ $role->name }}" required
                        class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-blue-500 focus:ring focus:ring-blue-200 focus:ring-opacity-50 transition duration-200">
                </div>

                <div class="mb-8">
                    <div class="mb-3">
                        <h2 class="text-base font-bold text-slate-800">Permisos del sistema</h2>
                        <p class="mt-1 text-sm text-slate-500">Los nombres coinciden con el menú actual. Revisa especialmente las acciones sensibles.</p>
                    </div>

                    @include('roles.partials.permission-selector', [
                        'selectedPermissions' => old('permisos', $role->permissions->pluck('name')->all()),
                    ])
                </div>

                <div class="flex justify-end gap-3 border-t pt-5">
                    <a href="{{ route('roles.index') }}"
                        class="bg-gray-100 hover:bg-gray-200 text-gray-600 px-5 py-3 rounded-xl font-semibold transition">
                        Cancelar
                    </a>
                    <button type="submit"
                        class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-3 rounded-xl font-semibold shadow-md shadow-blue-100 transition">
                        Actualizar Cambios
                    </button>
                </div>
            </form>
        </div>

    </div>
</x-app-layout>
