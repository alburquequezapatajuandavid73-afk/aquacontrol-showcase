<x-app-layout>
<div class="p-8 max-w-4xl mx-auto">

    @if(session('success'))
        <div class="mb-5 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-bold text-emerald-800" role="status">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="mb-5 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-bold text-rose-800" role="alert">{{ session('error') }}</div>
    @endif

    <div class="mb-6 flex flex-wrap justify-between items-center gap-3">
        <div>
            <a href="{{ route('roles.index') }}" class="text-blue-600 hover:text-blue-700 font-medium flex items-center gap-1 mb-2">
                ← Volver al índice
            </a>
            <h1 class="text-3xl font-bold text-gray-800">Detalles del Rol</h1>
        </div>
        @unless($role->name === \App\Support\SystemRoles::PLATAFORMA)
            <a href="{{ route('roles.edit', $role) }}" class="bg-yellow-500 hover:bg-yellow-600 text-white px-5 py-2.5 rounded-xl font-semibold transition shadow-md shadow-yellow-100">
                Editar permisos
            </a>
        @endunless
    </div>

    <div class="bg-white rounded-2xl shadow-md border border-gray-100 overflow-hidden">

        <div class="p-6 bg-gradient-to-r from-blue-500 via-blue-600 to-cyan-600 text-white">
            <div class="flex flex-wrap items-center gap-2">
                <p class="text-blue-100 uppercase text-xs font-bold tracking-widest">Nombre asignado</p>
                @if($systemRole)
                    <span class="rounded-full bg-white/20 px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide">Rol del sistema · Protegido</span>
                @else
                    <span class="rounded-full bg-white/20 px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide">Personalizado</span>
                @endif
            </div>
            <h2 class="text-3xl font-black mt-1 uppercase tracking-wide">{{ \App\Support\SystemRoles::visibleName($role) }}</h2>
            @if(\App\Support\SystemRoles::visibleName($role) !== $role->name)
                <p class="mt-1 text-xs font-semibold uppercase tracking-wide text-blue-100">Clave interna: {{ $role->name }}</p>
            @endif
            @if($systemRole)
                <p class="mt-2 max-w-2xl text-sm text-blue-50">{{ $systemRole['description'] }}</p>
            @endif
        </div>

        <div class="p-6 space-y-6">
            <div class="grid gap-3 sm:grid-cols-3">
                <div class="rounded-xl border border-slate-100 bg-slate-50 p-3">
                    <p class="text-[10px] font-bold uppercase tracking-wide text-slate-500">Tipo</p>
                    <p class="mt-1 text-sm font-bold text-slate-800">{{ $systemRole ? 'Sistema (automático)' : 'Personalizado' }}</p>
                </div>
                <div class="rounded-xl border border-slate-100 bg-slate-50 p-3">
                    <p class="text-[10px] font-bold uppercase tracking-wide text-slate-500">Alcance</p>
                    <p class="mt-1 text-sm font-bold text-slate-800">{{ $systemRole['scope'] ?? 'Definido por sus permisos' }}</p>
                </div>
                <div class="rounded-xl border border-slate-100 bg-slate-50 p-3">
                    <p class="text-[10px] font-bold uppercase tracking-wide text-slate-500">Asignable por</p>
                    <p class="mt-1 text-sm font-bold text-slate-800">{{ \App\Support\SystemRoles::assignableBy($role->name) }}</p>
                </div>
            </div>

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
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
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
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-gray-700 font-bold text-base">Usuarios activos con este rol</h3>
                    <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-700">{{ $usuarios->count() }}</span>
                </div>

                @if($usuarios->isEmpty())
                    <p class="mt-3 rounded-xl border border-slate-100 bg-slate-50 p-3 text-sm text-slate-500">Ningún usuario activo tiene este rol asignado.</p>
                @else
                    <ul class="mt-3 divide-y divide-slate-100 overflow-hidden rounded-xl border border-slate-100">
                        @foreach($usuarios as $usuario)
                            <li class="flex flex-wrap items-center justify-between gap-2 bg-white px-4 py-3">
                                <span class="min-w-0">
                                    <span class="block truncate text-sm font-bold text-slate-800">{{ $usuario->usuario }}</span>
                                    <span class="block text-xs text-slate-500">DNI {{ $usuario->dni ?: '—' }} · {{ $usuario->email ?: 'sin correo' }}</span>
                                </span>
                                <span class="text-right text-xs text-slate-500">
                                    <span class="block font-semibold text-slate-700">{{ $usuario->sede?->nombre ?? 'Sin sede' }}</span>
                                    <span class="block">{{ $usuario->empresa?->razon_social ?? 'Plataforma' }}</span>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            <div class="border-t border-gray-100 pt-6">
                <h3 class="text-gray-700 font-bold text-base mb-2">Resumen Operativo</h3>
                <p class="text-sm text-gray-600">
                    Cualquier cambio realizado sobre las facultades de este rol impactará de forma inmediata en las sesiones de los operadores que lo tengan asignado.
                </p>
                @if($systemRole)
                    <p class="mt-3 rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm text-slate-600">
                        @if($role->name === \App\Support\SystemRoles::PLATAFORMA)
                            Este es el rol raíz del sistema: es de solo lectura para evitar dejar la plataforma sin administración.
                        @else
                            Este es un rol del sistema. Su nombre y estado están bloqueados; el SuperAdmin puede ajustar sus permisos desde este módulo.
                        @endif
                    </p>
                @endif
            </div>
        </div>
    </div>

</div>
</x-app-layout>
