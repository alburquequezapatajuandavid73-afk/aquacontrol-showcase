@php
    $payloadSede = [
        'id' => $sede->id, 'action' => route('empresa.sedes.update', $sede), 'codigo' => $sede->codigo,
        'nombre' => $sede->nombre, 'direccion' => $sede->direccion, 'distrito' => $sede->distrito,
        'latitud' => $sede->latitud, 'longitud' => $sede->longitud, 'es_principal' => $sede->es_principal,
    ];
    $payloadZonas = $zonas->map(fn ($zona) => [
        'id' => $zona->id, 'action' => route('empresa.zonas.update', $zona), 'sede_id' => $zona->sede_id,
        'codigo' => $zona->codigo, 'nombre' => $zona->nombre, 'distrito' => $zona->distrito, 'sector' => $zona->sector,
        'prioridad_operativa' => $zona->prioridad_operativa, 'latitud' => $zona->latitud,
        'longitud' => $zona->longitud, 'radio_cobertura_km' => $zona->radio_cobertura_km,
    ])->values();
    $esSuperAdmin = auth()->user() instanceof \App\Models\User && auth()->user()->tieneAlcanceGlobal();
    $puedeVerEmpresa = auth()->user()?->can('modulo empresa') ?? false;
@endphp

<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold text-slate-800">Zonas de {{ $sede->nombre }}</h2></x-slot>

    <div class="min-h-screen bg-slate-50 py-6"
         x-data="territorioConfiguracion(@js(['sedeStore' => route('empresa.sedes.store'), 'zonaStore' => route('empresa.zonas.store'), 'sedes' => [$payloadSede], 'zonas' => $payloadZonas, 'sedeSeleccionada' => $sede->id]), @js(old('form_context')), @js(old()))"
         x-init="inicializar()">
        <div class="mx-auto max-w-[1500px] space-y-5 px-4 sm:px-6 lg:px-8">
            <nav class="flex flex-wrap items-center gap-2 text-xs font-bold text-slate-500" aria-label="Navegación de sucursal">
                @if($puedeVerEmpresa)
                    <a href="{{ route('empresa.edit') }}" class="hover:text-sky-700">Empresa</a><span>›</span>
                @endif
                <a href="{{ route('empresa.sedes.index') }}" class="hover:text-sky-700">Sucursales y zonas</a><span>›</span>
                <span class="text-slate-800">{{ $sede->nombre }}</span>
            </nav>

            <header class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div class="flex items-start gap-4">
                        <span class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl {{ $sede->es_principal ? 'bg-sky-100 text-sky-700' : 'bg-slate-100 text-slate-600' }} text-xl">⌂</span>
                        <div><div class="flex flex-wrap items-center gap-2"><h1 class="text-2xl font-black text-slate-900">{{ $sede->nombre }}</h1>@if($sede->es_principal)<span class="rounded-full bg-sky-100 px-2.5 py-1 text-[10px] font-black text-sky-700">SUCURSAL PRINCIPAL</span>@endif<span class="rounded-full px-2.5 py-1 text-[10px] font-black {{ $sede->activo ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ $sede->activo ? 'ACTIVA' : 'INACTIVA' }}</span></div><p class="mt-1 text-sm font-semibold text-slate-700">{{ $sede->direccion }}</p><p class="text-xs text-slate-500">{{ $sede->distrito }} · {{ $sede->codigo }}</p></div>
                    </div>
                    <div class="flex flex-col gap-2 sm:flex-row"><a href="{{ route('empresa.sedes.index') }}" class="btn-secondary justify-center">← Todas las sucursales</a><button type="button" class="btn-secondary justify-center" x-on:click="abrirSede(@js($payloadSede))">Editar sucursal</button><button type="button" class="btn-primary justify-center" @click="abrirZona(null, {{ $sede->id }})" @disabled(!$sede->activo)>+ Nueva zona</button></div>
                </div>

                @if($sedeOperativa?->id === $sede->id)
                    <div class="mt-4 flex flex-col gap-2 rounded-2xl border border-emerald-200 bg-emerald-50 p-3 text-xs font-bold text-emerald-800 sm:flex-row sm:items-center sm:justify-between">
                        <span>Estás operando en esta sucursal: caja, ventas, pedidos y cobranzas usan sus datos.</span>
                        <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-[10px] font-black">SEDE OPERATIVA ACTUAL</span>
                    </div>
                @elseif($esSuperAdmin)
                    <form method="POST" action="{{ route('contexto.sede.update') }}" class="mt-4 flex flex-col gap-2 rounded-2xl border border-sky-200 bg-sky-50 p-3 sm:flex-row sm:items-center sm:justify-between">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="sede_id" value="{{ $sede->id }}">
                        <span class="text-xs font-bold text-sky-900">Los módulos de operación (caja, ventas, pedidos y cobranzas) muestran los datos de la sucursal operativa seleccionada.</span>
                        <button class="btn-secondary justify-center whitespace-nowrap" @disabled(!$sede->activo)>Operar en esta sucursal</button>
                    </form>
                @else
                    <div class="mt-4 rounded-2xl border border-slate-200 bg-slate-50 p-3 text-xs font-semibold text-slate-600">
                        Caja, ventas, pedidos y cobranzas trabajan con la sucursal asignada a tu cuenta.
                    </div>
                @endif
            </header>

            @if($errors->any())<div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-bold text-rose-800" role="alert"><p class="mb-1">No se pudo completar la acción:</p>@foreach($errors->all() as $error)<p>• {{ $error }}</p>@endforeach</div>@endif

            <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <div class="rounded-2xl border border-slate-200 bg-white p-4"><p class="text-xs font-bold uppercase tracking-wider text-slate-500">Zonas registradas</p><p class="mt-1 text-2xl font-black text-slate-900">{{ $sede->zonas_count }}</p></div>
                <div class="rounded-2xl border border-slate-200 bg-white p-4"><p class="text-xs font-bold uppercase tracking-wider text-slate-500">Usuarios activos</p><p class="mt-1 text-2xl font-black text-slate-900">{{ $sede->usuarios_activos_count }}</p></div>
                <div class="rounded-2xl border border-slate-200 bg-white p-4"><p class="text-xs font-bold uppercase tracking-wider text-slate-500">Repartidores activos</p><p class="mt-1 text-2xl font-black text-slate-900">{{ $sede->repartidores_activos_count }}</p></div>
                <div class="rounded-2xl border border-slate-200 bg-white p-4"><p class="text-xs font-bold uppercase tracking-wider text-slate-500">Pedidos abiertos</p><p class="mt-1 text-2xl font-black {{ $sede->pedidos_activos_count ? 'text-amber-700' : 'text-slate-900' }}">{{ $sede->pedidos_activos_count }}</p></div>
                <div class="rounded-2xl border border-slate-200 bg-white p-4"><p class="text-xs font-bold uppercase tracking-wider text-slate-500">Rutas activas</p><p class="mt-1 text-2xl font-black {{ $sede->rutas_activas_count ? 'text-sky-700' : 'text-slate-900' }}">{{ $sede->rutas_activas_count }}</p></div>
            </section>

            <section class="rounded-3xl border border-slate-200 bg-white p-4 shadow-sm">
                <p class="text-[10px] font-black uppercase tracking-[.16em] text-slate-400">Módulos de esta sucursal</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    @can('modulo ventas')
                        <a href="{{ route('ventas.index') }}" class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-black text-slate-600 hover:border-sky-300 hover:text-sky-700">Ventas y caja</a>
                        <a href="{{ route('cobranzas.index') }}" class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-black text-slate-600 hover:border-sky-300 hover:text-sky-700">Cobranzas</a>
                    @endcan
                    @can('modulo delivery')
                        <a href="{{ route('pedidos.index', ['sede_id' => $sede->id]) }}" class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-black text-slate-600 hover:border-sky-300 hover:text-sky-700">Pedidos y reparto</a>
                    @endcan
                    @can('modulo clientes')
                        <a href="{{ route('clientes.index') }}" class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-black text-slate-600 hover:border-sky-300 hover:text-sky-700">Clientes</a>
                    @endcan
                    @can('modulo usuarios')
                        <a href="{{ route('usuarios.index', ['vista' => 'sede', 'sede_id' => $sede->id]) }}" class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-black text-slate-600 hover:border-sky-300 hover:text-sky-700">Usuarios de la sucursal</a>
                        <a href="{{ route('usuarios.index', ['vista' => 'sede', 'sede_id' => $sede->id, 'rol' => 'Repartidor']) }}" class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-black text-slate-600 hover:border-sky-300 hover:text-sky-700">Repartidores y cobertura</a>
                    @endcan
                    @can('modulo empresa')
                        <a href="{{ route('apariencia.sucursal.edit', $sede) }}" class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-black text-slate-600 hover:border-sky-300 hover:text-sky-700">Apariencia</a>
                    @endcan
                </div>
            </section>

            <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 p-4 sm:p-5">
                    <form method="GET" action="{{ route('empresa.sedes.zonas', $sede) }}" class="flex flex-col gap-3 md:flex-row md:items-end">
                        <div class="flex-1"><label for="buscar-zona" class="mb-1 block text-xs font-black uppercase tracking-wider text-slate-500">Buscar zona</label><input id="buscar-zona" name="q" value="{{ $busqueda }}" class="w-full" placeholder="Nombre, código, distrito o sector"></div>
                        <div class="md:w-48"><label for="estado-zona" class="mb-1 block text-xs font-black uppercase tracking-wider text-slate-500">Estado</label><select id="estado-zona" name="estado" class="w-full"><option value="todas" @selected($estado === 'todas')>Todas</option><option value="activas" @selected($estado === 'activas')>Activas</option><option value="inactivas" @selected($estado === 'inactivas')>Inactivas</option></select></div>
                        <button class="btn-secondary justify-center">Filtrar</button>@if($busqueda !== '' || $estado !== 'todas')<a href="{{ route('empresa.sedes.zonas', $sede) }}" class="px-3 py-2 text-center text-sm font-bold text-slate-500">Limpiar</a>@endif
                    </form>
                </div>
                <div class="overflow-x-auto"><table class="w-full min-w-[1000px] text-left"><thead class="bg-slate-50 text-[11px] font-black uppercase tracking-wider text-slate-500"><tr><th class="px-5 py-3">Zona</th><th class="px-4 py-3">Distrito y sector</th><th class="px-4 py-3">Cobertura</th><th class="px-4 py-3 text-center">Repartidores</th><th class="px-4 py-3 text-center">Pedidos abiertos</th><th class="px-4 py-3">Prioridad</th><th class="px-4 py-3">Estado</th><th class="px-5 py-3 text-right">Acciones</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                    @forelse($zonas as $zona)
                        <tr class="hover:bg-slate-50">
                            <td class="px-5 py-4"><p class="font-black text-slate-900">{{ $zona->nombre }}</p><p class="text-[11px] font-bold text-slate-400">{{ $zona->codigo }}</p></td>
                            <td class="px-4 py-4"><p class="text-sm font-semibold text-slate-700">{{ $zona->distrito }}</p><p class="text-xs text-slate-500">{{ $zona->sector }}</p></td>
                            <td class="px-4 py-4 text-xs text-slate-600">@if($zona->latitud !== null)<span class="font-bold text-emerald-700">Ubicada</span>{{ $zona->radio_cobertura_km ? ' · '.$zona->radio_cobertura_km.' km' : '' }}@else<span class="font-bold text-amber-700">Pendiente de ubicar</span>@endif</td>
                            <td class="px-4 py-4 text-center text-sm font-black text-slate-700">{{ $zona->repartidores_activos_count }}</td>
                            <td class="px-4 py-4 text-center text-sm font-black {{ $zona->pedidos_pendientes_count ? 'text-amber-700' : 'text-slate-500' }}">{{ $zona->pedidos_pendientes_count }}</td>
                            <td class="px-4 py-4"><span class="rounded-full px-2.5 py-1 text-[10px] font-black {{ $zona->prioridad_operativa === 'ALTA' ? 'bg-rose-100 text-rose-700' : ($zona->prioridad_operativa === 'BAJA' ? 'bg-slate-100 text-slate-600' : 'bg-sky-100 text-sky-700') }}">{{ $zona->prioridad_operativa }}</span></td>
                            <td class="px-4 py-4"><span class="rounded-full px-2.5 py-1 text-[10px] font-black {{ $zona->activo ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ $zona->activo ? 'ACTIVA' : 'INACTIVA' }}</span></td>
                            <td class="px-5 py-4"><div class="flex justify-end gap-2">
                                <button type="button" class="rounded-xl bg-slate-100 px-3 py-2 text-xs font-black text-slate-700 hover:bg-slate-200" x-on:click="abrirZona(@js($payloadZonas->firstWhere('id', $zona->id)))">Editar</button>
                                <form action="{{ route('empresa.zonas.estado', $zona) }}" method="POST" data-confirm-territory data-name="{{ $zona->nombre }}" data-action-label="{{ $zona->activo ? 'desactivar' : 'activar' }}">@csrf @method('PATCH')<button class="rounded-xl px-3 py-2 text-xs font-black {{ $zona->activo ? 'text-rose-600 hover:bg-rose-50' : 'text-emerald-700 hover:bg-emerald-50' }}">{{ $zona->activo ? 'Desactivar' : 'Activar' }}</button></form>
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-6 py-12 text-center"><p class="font-black text-slate-700">Esta sucursal todavía no tiene zonas</p><p class="mt-1 text-sm text-slate-500">Crea la primera zona para que la app y el reparto puedan asignar cobertura.</p></td></tr>
                    @endforelse
                    </tbody>
                </table></div>
                <div class="flex flex-col gap-3 border-t border-slate-100 bg-slate-50 px-5 py-4 sm:flex-row sm:items-center sm:justify-between"><p class="text-xs text-slate-500">Desactivar conserva toda la trazabilidad; el sistema bloqueará la acción si existen operaciones activas.</p><form action="{{ route('empresa.sedes.estado', $sede) }}" method="POST" data-confirm-territory data-name="{{ $sede->nombre }}" data-action-label="{{ $sede->activo ? 'desactivar' : 'activar' }}">@csrf @method('PATCH')<button class="text-xs font-black {{ $sede->activo ? 'text-rose-600' : 'text-emerald-700' }}">{{ $sede->activo ? 'Desactivar sucursal' : 'Activar sucursal' }}</button></form></div>
            </section>
        </div>

        <div x-cloak x-show="sedeModal" class="fixed inset-0 z-[1000] grid place-items-center bg-slate-950/55 p-4" @keydown.escape.window="cerrarSede()">
            <div class="max-h-[94vh] w-full max-w-4xl overflow-y-auto rounded-3xl bg-white shadow-2xl" @click.outside="cerrarSede()"><form :action="sedeForm.action" method="POST">@csrf<input type="hidden" name="_method" value="PUT"><input type="hidden" name="form_context" :value="`sede:${sedeForm.id}`"><div class="flex items-start justify-between border-b border-slate-200 p-5"><div><p class="text-xs font-black uppercase tracking-wider text-sky-600">Editar sucursal</p><h2 class="text-xl font-black text-slate-900" x-text="sedeForm.nombre"></h2></div><button type="button" class="text-2xl text-slate-400" @click="cerrarSede()">×</button></div>
                <div class="grid gap-5 p-5 lg:grid-cols-[.9fr_1.1fr]"><div class="space-y-3"><div class="grid gap-3 sm:grid-cols-2"><label class="text-xs font-black text-slate-600">Código<input name="codigo" x-model="sedeForm.codigo" required maxlength="30" class="mt-1 w-full uppercase"></label><label class="text-xs font-black text-slate-600">Nombre<input name="nombre" x-model="sedeForm.nombre" required maxlength="120" class="mt-1 w-full"></label></div><label class="block text-xs font-black text-slate-600">Dirección de despacho<input name="direccion" x-model="sedeForm.direccion" required maxlength="255" class="mt-1 w-full"></label><label class="block text-xs font-black text-slate-600">Distrito<input name="distrito" x-model="sedeForm.distrito" required maxlength="100" class="mt-1 w-full"></label><label class="flex items-start gap-3 rounded-2xl border border-slate-200 p-3"><input type="hidden" name="es_principal" value="0"><input type="checkbox" name="es_principal" value="1" x-model="sedeForm.es_principal" class="mt-0.5 rounded border-slate-300"><span><strong class="block text-sm text-slate-800">Sucursal principal</strong><span class="text-xs text-slate-500">Será el punto de despacho predeterminado.</span></span></label></div>
                    <div><p class="text-xs font-black text-slate-600">Ubicación en el mapa <span class="font-normal text-slate-400">(opcional)</span></p><p class="mb-2 text-xs text-slate-500">Haz clic en el punto exacto o utiliza la ubicación del dispositivo.</p><div id="sede-picker" data-territory-picker data-lat-input="sede-latitud" data-lng-input="sede-longitud" class="h-72 overflow-hidden rounded-2xl border border-slate-200 bg-slate-100"></div><div class="mt-2 flex items-center justify-between gap-2"><p class="text-[11px] text-slate-500" data-territory-coordinates="sede-picker">Sin ubicación seleccionada</p><button type="button" class="text-xs font-black text-sky-700" data-territory-geolocate="sede-picker">Usar mi ubicación</button></div><input id="sede-latitud" type="hidden" name="latitud" x-model="sedeForm.latitud"><input id="sede-longitud" type="hidden" name="longitud" x-model="sedeForm.longitud"></div></div>
                <div class="flex justify-end gap-2 border-t border-slate-200 bg-slate-50 p-4"><button type="button" class="btn-secondary" @click="cerrarSede()">Cancelar</button><button class="btn-primary">Guardar cambios</button></div></form></div>
        </div>

        <div x-cloak x-show="zonaModal" class="fixed inset-0 z-[1000] grid place-items-center bg-slate-950/55 p-4" @keydown.escape.window="cerrarZona()">
            <div class="max-h-[94vh] w-full max-w-5xl overflow-y-auto rounded-3xl bg-white shadow-2xl" @click.outside="cerrarZona()"><form :action="zonaForm.action" method="POST">@csrf<template x-if="zonaForm.id"><input type="hidden" name="_method" value="PUT"></template><input type="hidden" name="form_context" :value="`zona:${zonaForm.id || 'new'}`"><div class="flex items-start justify-between border-b border-slate-200 p-5"><div><p class="text-xs font-black uppercase tracking-wider text-sky-600" x-text="zonaForm.id ? 'Editar zona' : 'Nueva zona'"></p><h2 class="text-xl font-black text-slate-900" x-text="zonaForm.id ? zonaForm.nombre : 'Definir cobertura operativa'"></h2></div><button type="button" class="text-2xl text-slate-400" @click="cerrarZona()">×</button></div>
                <div class="grid gap-5 p-5 lg:grid-cols-2"><div class="space-y-3">
                    <label class="block text-xs font-black text-slate-600">Sucursal responsable<select name="sede_id" x-model.number="zonaForm.sede_id" required class="mt-1 w-full">@foreach($sedesActivas as $opcion)<option value="{{ $opcion->id }}">{{ $opcion->nombre }}</option>@endforeach</select></label>
                    <div class="grid gap-3 sm:grid-cols-2"><label class="text-xs font-black text-slate-600">Código<input name="codigo" x-model="zonaForm.codigo" required maxlength="40" class="mt-1 w-full uppercase" placeholder="ZONA-CENTRO"></label><label class="text-xs font-black text-slate-600">Nombre<input name="nombre" x-model="zonaForm.nombre" required maxlength="120" class="mt-1 w-full"></label></div>
                    <div class="grid gap-3 sm:grid-cols-2"><label class="text-xs font-black text-slate-600">Distrito<input name="distrito" x-model="zonaForm.distrito" required maxlength="100" class="mt-1 w-full"></label><label class="text-xs font-black text-slate-600">Sector o urbanización<input name="sector" x-model="zonaForm.sector" required maxlength="150" class="mt-1 w-full"></label></div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="text-xs font-black text-slate-600">Prioridad operativa<select name="prioridad_operativa" x-model="zonaForm.prioridad_operativa" required class="mt-1 w-full"><option value="ALTA">Alta</option><option value="NORMAL">Normal</option><option value="BAJA">Baja</option></select></label>
                        <label class="text-xs font-black text-slate-600">Radio de cobertura (km)<input type="number" step="0.10" min="0.10" max="100" name="radio_cobertura_km" x-model="zonaForm.radio_cobertura_km" class="mt-1 w-full" placeholder="3.50"></label>
                    </div>
                    <p class="rounded-2xl border border-sky-100 bg-sky-50 p-3 text-xs text-sky-900">La zona permite a la app validar cobertura y al reparto proponer al repartidor con prioridad sobre ese sector.</p>
                </div>
                <div><p class="text-xs font-black text-slate-600">Ubicación de la zona <span class="font-normal text-slate-400">(opcional)</span></p><p class="mb-2 text-xs text-slate-500">Marca el centro de la zona para calcular la cobertura.</p><div id="zona-picker" data-territory-picker data-lat-input="zona-latitud" data-lng-input="zona-longitud" class="h-72 overflow-hidden rounded-2xl border border-slate-200 bg-slate-100"></div><div class="mt-2 flex items-center justify-between gap-2"><p class="text-[11px] text-slate-500" data-territory-coordinates="zona-picker">Sin ubicación seleccionada</p><button type="button" class="text-xs font-black text-sky-700" data-territory-geolocate="zona-picker">Usar mi ubicación</button></div><input id="zona-latitud" type="hidden" name="latitud" x-model="zonaForm.latitud"><input id="zona-longitud" type="hidden" name="longitud" x-model="zonaForm.longitud"></div></div>
                <div class="flex justify-end gap-2 border-t border-slate-200 bg-slate-50 p-4"><button type="button" class="btn-secondary" @click="cerrarZona()">Cancelar</button><button class="btn-primary" x-text="zonaForm.id ? 'Guardar cambios' : 'Crear zona'"></button></div></form></div>
        </div>
    </div>
</x-app-layout>
