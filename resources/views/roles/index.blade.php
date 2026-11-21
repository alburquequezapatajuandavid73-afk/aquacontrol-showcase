<x-app-layout>
    <div class="max-w-6xl mx-auto my-8 p-4 space-y-6">

        @if(session('success'))
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-bold text-emerald-800" role="status">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-bold text-rose-800" role="alert">{{ session('error') }}</div>
        @endif
        @if(session('warning'))
            <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm font-semibold text-amber-800" role="alert">{{ session('warning') }}</div>
        @endif

        {{-- Header con acciones unificado --}}
        <div class="flex flex-col md:flex-row md:items-center md:justify-between space-y-4 md:space-y-0">
            <div>
                <h1 class="text-2xl font-bold text-gray-800">Gestión de Roles y Accesos</h1>
                <p class="text-gray-500 mt-1">Administra los roles del sistema y sus permisos asignados</p>
            </div>
            <a href="{{ route('roles.create') }}"
                class="inline-flex items-center px-5 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white font-medium rounded-xl shadow-lg shadow-blue-500/30 hover:from-blue-700 hover:to-blue-800 transition-all duration-300 hover:shadow-xl hover:shadow-blue-500/40">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                </svg>
                Nuevo Rol
            </a>
        </div>

        {{-- Aviso de gobierno del catálogo --}}
        <div class="rounded-2xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900" role="note">
            <p class="font-bold">El SuperAdmin administra los permisos del sistema.</p>
            <p class="mt-1 text-blue-800">
                El catálogo de roles es compartido entre todas las empresas: los administradores de empresa y de
                sucursal solo asignan roles existentes a su equipo, nunca crean ni modifican permisos.
            </p>
        </div>

        {{-- Catálogo de módulos habilitables para roles personalizados --}}
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100">
                <h2 class="text-base font-bold text-slate-800">Catálogo de módulos</h2>
                <p class="mt-1 text-sm text-slate-500">Módulos habilitables para los roles personalizados. El rol SuperAdmin conserva el control total del catálogo compartido.</p>
            </div>
            <div class="grid grid-cols-1 gap-6 p-6 sm:grid-cols-2">
                @foreach($permissionCatalog::selectableGroups() as $groupName => $group)
                    <section class="rounded-2xl border border-slate-200 bg-slate-50/60 p-4">
                        <h3 class="text-sm font-extrabold text-slate-800">{{ $groupName }}</h3>
                        <ul class="mt-2 space-y-1.5">
                            @foreach($group['permissions'] as $permissionName => $permission)
                                <li class="text-sm text-slate-600">
                                    <span class="font-bold text-slate-800">{{ $permission['label'] }}</span>
                                    @if($permissionName === 'modulo roles')
                                        <span class="ml-2 inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-amber-800">Solo SuperAdmin</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>
        </div>

        {{-- Tabla de roles --}}
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gray-50">
                        <tr>
                            <th scope="col" class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider w-20">
                                N°
                            </th>
                            <th scope="col" class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                Rol
                            </th>
                            
                            
                            <th scope="col" class="px-6 py-4 text-center text-xs font-semibold text-gray-600 uppercase tracking-wider w-32">
                                Usuarios
                            </th>
                            <th scope="col" class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Estado</th>
                            <th scope="col" class="px-6 py-4 text-right text-xs font-semibold text-gray-600 uppercase tracking-wider w-40">
                                Acciones
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($roles as $rol)
                        @php
                            $systemRole = $systemRoles[$rol->name] ?? null;
                            $esRaiz = $rol->name === \App\Support\SystemRoles::PLATAFORMA;
                        @endphp
                        <tr class="hover:bg-gray-50 transition-colors duration-200">
                            <td class="px-6 py-4 whitespace-nowrap font-mono font-semibold text-sm text-gray-400">
                                {{ $loop->iteration }}
                            </td>

                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="flex items-center space-x-3">
                                    <div class="w-9 h-9 bg-gradient-to-br from-blue-500 to-indigo-600 rounded-xl flex items-center justify-center shadow-sm">
                                        <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path>
                                        </svg>
                                    </div>
                                    <span class="min-w-0">
                                        <span class="block font-semibold text-sm text-gray-800 uppercase tracking-wide">{{ \App\Support\SystemRoles::visibleName($rol) }}</span>
                                        @if(\App\Support\SystemRoles::visibleName($rol) !== $rol->name)
                                            <span class="mt-0.5 block text-[11px] text-slate-400">Clave interna: {{ $rol->name }}</span>
                                        @endif
                                        @if($systemRole)
                                            <span class="mt-1 inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-slate-600">
                                                Sistema · {{ $systemRole['scope'] }}
                                            </span>
                                        @else
                                            <span class="mt-1 inline-flex items-center gap-1 rounded-full bg-indigo-50 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-indigo-700">
                                                Personalizado · Solo SuperAdmin lo asigna
                                            </span>
                                        @endif
                                    </span>
                                </div>
                            </td>

                            

                            

                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-xl text-xs font-bold bg-gray-50 text-gray-700 border border-gray-200">
                                    {{ $rol->users_count }}
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if(($rol->estado ?? 1) == 1)
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700">
                                    <span class="w-2 h-2 mr-1.5 rounded-full bg-emerald-500"></span>
                                    Activo
                                </span>
                                @else
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-700">
                                    <span class="w-2 h-2 mr-1.5 rounded-full bg-red-500"></span>
                                    Inactivo
                                </span>
                                @endif
                            </td>

                            <td class="px-6 py-4 whitespace-nowrap text-right">
                                <div class="flex items-center justify-end space-x-2">
                                    {{-- Ver --}}
                                    <a href="{{ route('roles.show', $rol) }}" class="p-2 text-gray-500 hover:text-blue-600 hover:bg-blue-50 rounded-xl transition-all" title="Ver Detalles">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                        </svg>
                                    </a>

                                    {{-- Editar: disponible para roles personalizados y del sistema, salvo la raíz --}}
                                    @unless($esRaiz)
                                    <a href="{{ route('roles.edit', $rol) }}" class="p-2 text-gray-500 hover:text-amber-600 hover:bg-amber-50 rounded-xl transition-all" title="Editar Permisos">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                        </svg>
                                    </a>
                                    @endunless

                                    {{-- Habilitar / Deshabilitar Rol (solo roles personalizados) --}}
                                    @unless($systemRole)
                                    <form action="{{ route('roles.destroy', $rol) }}" method="POST" class="inline-block" onsubmit="return confirm('¿Estás seguro de modificar el estado operativo de este rol? Solo se permite si no tiene usuarios activos.');">
                                        @csrf
                                        @method('DELETE')

                                        <button type="submit"
                                            class="p-2 rounded-xl transition-all {{ ($rol->estado ?? 1) ? 'text-gray-500 hover:text-red-600 hover:bg-red-50' : 'text-gray-400 hover:text-emerald-600 hover:bg-emerald-50' }}"
                                            title="{{ ($rol->estado ?? 1) ? 'Deshabilitar Rol' : 'Habilitar Rol' }}">

                                            @if($rol->estado ?? 1)
                                            {{-- Icono de Bloquear Acceso --}}
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"></path>
                                            </svg>
                                            @else
                                            {{-- Icono de Activar Acceso --}}
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                            </svg>
                                            @endif
                                        </button>
                                    </form>
                                    @else
                                    <span class="inline-flex items-center rounded-xl bg-slate-50 px-2.5 py-1 text-[11px] font-bold text-slate-500" title="{{ $esRaiz ? 'Rol raíz: solo lectura' : 'El estado de los roles del sistema está bloqueado' }}">
                                        {{ $esRaiz ? 'Solo lectura' : 'Estado bloqueado' }}
                                    </span>
                                    @endunless
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
