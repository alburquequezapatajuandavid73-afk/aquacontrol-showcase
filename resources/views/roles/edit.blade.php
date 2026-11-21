<x-app-layout>
    <div class="p-8 max-w-4xl mx-auto">

        <div class="mb-6">
            <a href="{{ route('roles.index') }}" class="text-blue-600 hover:text-blue-700 font-medium flex items-center gap-1 mb-2">
                ← Volver a la lista
            </a>
            <h1 class="text-3xl font-bold text-gray-800">Editar Rol: {{ $role->name }}</h1>
            @if($esSistema)
                <p class="mt-2 inline-flex rounded-full bg-slate-100 px-3 py-1 text-xs font-bold uppercase tracking-wide text-slate-600">Rol del sistema · Nombre y estado bloqueados</p>
            @endif
        </div>

        @if($esSistema)
            <div class="mb-5 rounded-2xl border border-sky-200 bg-sky-50 p-4 text-sm text-sky-900">
                Puedes ajustar los permisos de este rol. El nombre y el estado se mantienen bloqueados porque el sistema los usa para las reglas de acceso. Los cambios aplican de inmediato a las sesiones activas.
            </div>
        @endif

        @if(session('warning'))
            <div class="mb-5 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm font-semibold text-amber-800" role="alert">{{ session('warning') }}</div>
        @endif
        @if($errors->any())
            <div class="mb-5 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-bold text-rose-800" role="alert">{{ $errors->first() }}</div>
        @endif

        <div class="bg-white rounded-2xl shadow-md p-6 border border-gray-100">
            <form action="{{ route('roles.update', $role) }}" method="POST">
                @csrf
                @method('PUT')

                <div class="mb-6">
                    <label for="name" class="block text-sm font-bold text-gray-700 mb-2">
                        Clave interna del rol
                    </label>
                    <input type="text" id="name" name="name" value="{{ $role->name }}" required @readonly($esSistema)
                        class="w-full px-4 py-3 rounded-xl border border-gray-200 transition duration-200 {{ $esSistema ? 'cursor-not-allowed bg-slate-100 text-slate-500' : 'focus:border-blue-500 focus:ring focus:ring-blue-200 focus:ring-opacity-50' }}">
                    @error('name')
                        <p class="mt-2 text-sm font-medium text-rose-600">{{ $message }}</p>
                    @enderror
                    <p class="mt-2 text-xs text-slate-500">
                        @if($esSistema)
                            Esta clave es la que usa el sistema para las reglas de acceso y no se puede modificar. Para cambiar el nombre que ve la empresa, usa «Nombre visible».
                        @else
                            Clave interna del rol personalizado. Los cambios de permisos impactan de inmediato a las sesiones de los usuarios que lo tengan asignado.
                            Este rol solo lo puede asignar el SuperAdmin.
                        @endif
                    </p>
                </div>

                <div class="mb-6">
                    <label for="nombre_visible" class="block text-sm font-bold text-gray-700 mb-2">
                        Nombre visible <span class="font-normal text-slate-400">(opcional)</span>
                    </label>
                    <input type="text" id="nombre_visible" name="nombre_visible" value="{{ old('nombre_visible', $role->nombre_visible) }}" placeholder="{{ \App\Support\SystemRoles::visibleName($role) }}"
                        class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-blue-500 focus:ring focus:ring-blue-200 focus:ring-opacity-50 transition duration-200">
                    @error('nombre_visible')
                        <p class="mt-2 text-sm font-medium text-rose-600">{{ $message }}</p>
                    @enderror
                    <p class="mt-2 text-xs text-slate-500">Es el nombre que verá la empresa en los formularios. Si lo dejas vacío, se usa «{{ \App\Support\SystemRoles::visibleName($role) }}».</p>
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
