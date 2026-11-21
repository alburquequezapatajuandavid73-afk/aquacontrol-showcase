<x-app-layout>
    <div class="space-y-6">
        <header class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <p class="page-kicker">Administración · Personal interno</p>
                <h1 class="page-title">Usuarios</h1>
                <p class="page-subtitle">Administra las cuentas por sede sin mezclar su configuración logística.</p>
            </div>
            <a href="{{ route('usuarios.create', $sedeAlta ? ['sede_id' => $sedeAlta->id] : []) }}" class="btn-primary self-start lg:self-auto">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                Nuevo usuario
            </a>
        </header>

        @if($sedes->isEmpty())
            <section class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900">
                <p class="font-black">No existe una sede activa disponible.</p>
                <p class="mt-1">Los usuarios pendientes todavía pueden consultarse en “Sin sede”, pero debes activar una sede antes de asignarlos.</p>
            </section>
        @endif

        <section class="surface overflow-hidden">
            <form method="GET" action="{{ route('usuarios.index') }}" class="grid gap-4 p-5 lg:grid-cols-[minmax(230px,0.8fr)_180px_160px_minmax(260px,1.3fr)_auto] lg:items-end">
                <div>
                    <label for="sede_id" class="field-label">Sede</label>
                    <select id="sede_id" name="sede_id" class="w-full" onchange="this.form.submit()">
                        @if($esGlobal)<option value="todas" @selected($vistaActual === 'todas')>Todas las sedes activas</option>@endif
                        @foreach($sedes as $sede)
                            <option value="{{ $sede->id }}" @selected($sedeSeleccionada?->id === $sede->id)>{{ $sede->nombre }} · {{ $sede->usuarios_count }} usuario(s)</option>
                        @endforeach
                        @if($esGlobal && $vistaActual === 'sin_sede')<option value="" selected disabled>Vista: Sin sede</option>@endif
                        @if($esGlobal && $vistaActual === 'globales')<option value="" selected disabled>Vista: Globales</option>@endif
                    </select>
                </div>
                <div><label for="rol" class="field-label">Rol</label><select id="rol" name="rol" class="w-full"><option value="">Todos</option>@foreach($roles_lista as $rol)<option value="{{ $rol->name }}" @selected(request('rol') === $rol->name)>{{ \App\Support\SystemRoles::visibleName($rol) }}</option>@endforeach</select></div>
                <div><label for="estado" class="field-label">Estado</label><select id="estado" name="estado" class="w-full"><option value="">Todos</option><option value="1" @selected(request('estado') === '1')>Activos</option><option value="0" @selected(request('estado') === '0')>Inactivos</option></select></div>
                <div><label for="buscar" class="field-label">Buscar</label><div class="relative"><svg class="pointer-events-none absolute left-3.5 top-1/2 h-5 w-5 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-width="2" d="m21 21-4.35-4.35m2.1-5.4a7.5 7.5 0 1 1-15 0 7.5 7.5 0 0 1 15 0Z"/></svg><input id="buscar" name="buscar" type="search" value="{{ request('buscar') }}" maxlength="100" placeholder="Nombre, correo o DNI" class="w-full pl-11"></div></div>
                <div class="flex gap-2"><button class="btn-primary flex-1 justify-center">Filtrar</button>@if(request()->hasAny(['buscar', 'rol', 'estado']))<a href="{{ route('usuarios.index', $vistaActual === 'sede' && $sedeSeleccionada ? ['sede_id' => $sedeSeleccionada->id] : ['vista' => $vistaActual]) }}" class="btn-secondary" aria-label="Limpiar filtros">×</a>@endif</div>
            </form>
        </section>

        <nav class="flex gap-2 overflow-x-auto pb-1" aria-label="Resumen y accesos rápidos de usuarios">
            @if($esGlobal)
                <a href="{{ route('usuarios.index', ['vista' => 'todas']) }}" class="shrink-0 rounded-xl border px-3.5 py-2 text-xs font-black transition {{ $vistaActual === 'todas' ? 'border-sky-600 bg-sky-600 text-white' : 'border-slate-200 bg-white text-slate-600 hover:border-sky-300' }}">Todos <span class="ml-1 opacity-75">{{ $conteosResumen['todas'] }}</span></a>
            @endif
            @if(auth()->user()?->sede_id && auth()->user()?->sede?->activo)
                <a href="{{ route('usuarios.index', ['vista' => 'mi_sede']) }}" class="shrink-0 rounded-xl border px-3.5 py-2 text-xs font-black transition {{ $vistaActual === 'mi_sede' ? 'border-emerald-600 bg-emerald-600 text-white' : 'border-slate-200 bg-white text-slate-600 hover:border-emerald-300' }}">Mi sede</a>
            @endif
            @foreach($sedes as $sede)
                <a href="{{ route('usuarios.index', ['vista' => 'sede', 'sede_id' => $sede->id]) }}" class="shrink-0 rounded-xl border px-3.5 py-2 text-xs font-black transition {{ $vistaActual === 'sede' && $sedeSeleccionada?->id === $sede->id ? 'border-sky-600 bg-sky-600 text-white' : 'border-slate-200 bg-white text-slate-600 hover:border-sky-300' }}">{{ $sede->nombre }} <span class="ml-1 opacity-75">{{ $sede->usuarios_count }}</span></a>
            @endforeach
            @if($esGlobal)
                <a href="{{ route('usuarios.index', ['vista' => 'sin_sede']) }}" class="shrink-0 rounded-xl border px-3.5 py-2 text-xs font-black transition {{ $vistaActual === 'sin_sede' ? 'border-amber-500 bg-amber-500 text-white' : 'border-slate-200 bg-white text-slate-600 hover:border-amber-300' }}">Sin sede <span class="ml-1 opacity-75">{{ $conteosResumen['sin_sede'] }}</span></a>
                <a href="{{ route('usuarios.index', ['vista' => 'globales']) }}" class="shrink-0 rounded-xl border px-3.5 py-2 text-xs font-black transition {{ $vistaActual === 'globales' ? 'border-violet-600 bg-violet-600 text-white' : 'border-slate-200 bg-white text-slate-600 hover:border-violet-300' }}">Globales <span class="ml-1 opacity-75">{{ $conteosResumen['globales'] }}</span></a>
            @endif
        </nav>

        <section class="grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Resumen del alcance seleccionado">
            <article class="metric-card"><p class="metric-label">Usuarios</p><p class="metric-value">{{ $metricas['total'] }}</p><p class="mt-1 text-xs text-slate-500">En esta vista</p></article>
            <article class="metric-card"><p class="metric-label">Activos</p><p class="metric-value text-emerald-700">{{ $metricas['activos'] }}</p><p class="mt-1 text-xs text-slate-500">Con acceso habilitado</p></article>
            <article class="metric-card"><p class="metric-label">Inactivos</p><p class="metric-value text-slate-500">{{ $metricas['inactivos'] }}</p><p class="mt-1 text-xs text-slate-500">Sin acceso</p></article>
            <article class="metric-card"><p class="metric-label">Repartidores</p><p class="metric-value text-sky-700">{{ $metricas['repartidores'] }}</p><p class="mt-1 text-xs text-slate-500">Dentro del alcance</p></article>
        </section>

        <section class="surface overflow-hidden">
            <div class="surface-header"><div><h2 class="text-base font-black text-slate-900">Personal registrado</h2><p class="mt-1 text-xs text-slate-500">Los detalles de rutas, vehículo y capacidad permanecen en la ficha del repartidor.</p></div><span class="text-xs font-bold text-slate-500">{{ $usuarios->total() }} resultado(s)</span></div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[850px]">
                    <thead class="bg-slate-50"><tr class="text-left text-[11px] font-black uppercase tracking-wider text-slate-500"><th class="px-5 py-3.5">Usuario</th><th class="px-5 py-3.5">Rol</th><th class="px-5 py-3.5">Sede operativa</th><th class="px-5 py-3.5">Estado</th><th class="px-5 py-3.5">Último acceso</th><th class="px-5 py-3.5 text-right">Acciones</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($usuarios as $usuario)
                            <tr class="transition hover:bg-slate-50/80">
                                <td class="px-5 py-4"><div class="flex items-center gap-3"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-sky-100 text-sm font-black text-sky-700">{{ mb_strtoupper(mb_substr($usuario->usuario, 0, 1)) }}</span><div class="min-w-0"><p class="truncate text-sm font-black text-slate-900">{{ $usuario->usuario }}</p><p class="text-xs text-slate-500">DNI {{ $usuario->dni }} · {{ $usuario->email }}</p></div></div></td>
                                <td class="px-5 py-4"><span class="inline-flex rounded-full bg-violet-50 px-2.5 py-1 text-[11px] font-black uppercase tracking-wide text-violet-700">{{ $usuario->roles->first() ? \App\Support\SystemRoles::visibleName($usuario->roles->first()) : 'Sin rol' }}</span></td>
                                <td class="px-5 py-4">@if($usuario->sede && $usuario->sede->activo)<span class="status-pill status-info">{{ $usuario->sede->nombre }}</span>@elseif($usuario->sede)<span class="status-pill status-neutral">Sede inactiva</span>@else<span class="status-pill status-warning">Pendiente de sede</span>@endif</td>
                                <td class="px-5 py-4"><span class="status-pill {{ $usuario->estado ? 'status-success' : 'status-neutral' }}"><span class="h-1.5 w-1.5 rounded-full {{ $usuario->estado ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>{{ $usuario->estado ? 'Activo' : 'Inactivo' }}</span></td>
                                <td class="px-5 py-4">@if($usuario->ultimo_acceso_at)<p class="text-sm font-bold text-slate-700">{{ $usuario->ultimo_acceso_at->timezone('America/Lima')->format('d/m/Y') }}</p><p class="text-xs text-slate-500">{{ $usuario->ultimo_acceso_at->timezone('America/Lima')->format('h:i a') }}</p>@else<span class="text-xs font-semibold text-slate-400">Nunca ingresó</span>@endif</td>
                                <td class="px-5 py-4"><div class="flex items-center justify-end gap-2"><a href="{{ route('usuarios.edit', $usuario) }}" class="btn-secondary px-3 py-2 text-xs">Editar</a><form method="POST" action="{{ route('usuarios.destroy', $usuario) }}" onsubmit="return confirm('{{ $usuario->estado ? '¿Deshabilitar el acceso de este usuario?' : '¿Habilitar nuevamente este usuario?' }}')">@csrf @method('DELETE')<button class="rounded-xl border px-3 py-2 text-xs font-black transition {{ $usuario->estado ? 'border-rose-200 text-rose-700 hover:bg-rose-50' : 'border-emerald-200 text-emerald-700 hover:bg-emerald-50' }}">{{ $usuario->estado ? 'Deshabilitar' : 'Habilitar' }}</button></form></div></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-6 py-14 text-center"><div class="mx-auto max-w-md"><div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-xl">👥</div><h3 class="mt-4 font-black text-slate-800">No hay usuarios en esta vista</h3><p class="mt-1 text-sm text-slate-500">Cambia la sede o limpia los filtros para ampliar la búsqueda.</p></div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($usuarios->hasPages())<div class="border-t border-slate-100 px-5 py-4">{{ $usuarios->links() }}</div>@endif
        </section>
    </div>
</x-app-layout>
