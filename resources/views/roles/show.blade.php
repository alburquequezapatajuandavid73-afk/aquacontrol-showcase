<x-app-layout>
<div class="p-8 max-w-4xl mx-auto">

    <div class="mb-6 flex justify-between items-center">
        <div>
            <a href="{{ route('roles.index') }}" class="text-blue-600 hover:text-blue-700 font-medium flex items-center gap-1 mb-2">
                ← Volver al índice
            </a>
            <h1 class="text-3xl font-bold text-gray-800">Detalles del Rol</h1>
        </div>
        <a href="{{ route('roles.edit', $role) }}" class="bg-yellow-500 hover:bg-yellow-600 text-white px-5 py-2.5 rounded-xl font-semibold transition shadow-md shadow-yellow-100">
            Editar este Rol
        </a>
    </div>

    <div class="bg-white rounded-2xl shadow-md border border-gray-100 overflow-hidden">
        
        <div class="p-6 bg-gradient-to-r from-blue-500 via-blue-600 to-cyan-600 text-white">
            <p class="text-blue-100 uppercase text-xs font-bold tracking-widest">Nombre asignado</p>
            <h2 class="text-3xl font-black mt-1 uppercase tracking-wide">{{ $role->name }}</h2>
            
        </div>

        <div class="p-6 space-y-6">
            <div>
                <h3 class="text-gray-700 font-bold text-base mb-3 flex items-center gap-2">
                    <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path>
                    </svg>
                    Módulos y Permisos Habilitados
                </h3>

                @php
                    $permisosVisibles = $role->permissions->filter(
                        fn ($permiso) => ($permissionCatalog::find($permiso->name)['active'] ?? false)
                    );
                @endphp
                @if($permisosVisibles->count() > 0)
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                        @foreach($permisosVisibles as $permiso)
                        @php $permissionMeta = $permissionCatalog::find($permiso->name); @endphp
                        <div class="flex items-start gap-3 rounded-xl border border-slate-100 bg-slate-50 p-3">
                            <div class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-emerald-500"></div>
                            <span class="min-w-0">
                                <span class="block text-sm font-semibold text-gray-700">{{ $permissionCatalog::label($permiso->name) }}</span>
                                @if($permissionMeta)
                                    <span class="mt-0.5 block text-xs leading-5 text-slate-500">{{ $permissionMeta['description'] }}</span>
                                @endif
                            </span>
                        </div>
                        @endforeach
                    </div>
                @else
                    <div class="bg-yellow-50 border border-yellow-100 text-yellow-700 p-4 rounded-xl text-sm">
                        Este rol no tiene accesos visibles configurados en el sistema actual.
                    </div>
                @endif
            </div>

            <div class="border-t border-gray-100 pt-6">
                <h3 class="text-gray-700 font-bold text-base mb-2">Resumen Operativo</h3>
                <p class="text-sm text-gray-600">
                    Cualquier cambio realizado sobre las facultades de este rol impactará de forma inmediata en las sesiones de los operadores de planta que lo tengan asignado.
                </p>
            </div>
        </div>
    </div>

</div>
</x-app-layout>
