@php
    $payloadSedes = $todasLasSedes->map(fn ($sede) => [
        'id' => $sede->id, 'action' => route('empresa.sedes.update', $sede), 'codigo' => $sede->codigo,
        'nombre' => $sede->nombre, 'direccion' => $sede->direccion, 'distrito' => $sede->distrito,
        'latitud' => $sede->latitud, 'longitud' => $sede->longitud, 'es_principal' => $sede->es_principal,
    ])->values();
    $puedeVerEmpresa = auth()->user()?->can('modulo empresa') ?? false;
    $puedeCrearSedes = ! (auth()->user()?->can(\App\Services\SedeOperativaService::PERMISO_ALCANCE_SUCURSAL) ?? false);
@endphp

<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold text-slate-800">Sucursales y zonas de cobertura</h2></x-slot>

    <div class="min-h-screen bg-slate-50 py-6"
         x-data="territorioConfiguracion(@js(['sedeStore' => route('empresa.sedes.store'), 'zonaStore' => route('empresa.zonas.store'), 'sedes' => $payloadSedes, 'zonas' => [], 'sedeSeleccionada' => $sedeSeleccionada?->id]), @js(old('form_context')), @js(old()))"
         x-init="inicializar()">
        <div class="mx-auto max-w-[1500px] space-y-5 px-4 sm:px-6 lg:px-8">
            <nav class="flex flex-wrap items-center gap-2 text-xs font-bold text-slate-500" aria-label="Navegación de empresa">
                @if($puedeVerEmpresa)
                    <a href="{{ route('empresa.edit') }}" class="hover:text-sky-700">Empresa</a><span>›</span>
                @endif
                <span class="text-slate-800">Sucursales y zonas</span>
            </nav>

            <header class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <p class="text-xs font-black uppercase tracking-[.2em] text-sky-600">Empresa · Territorio operativo</p>
                        <h1 class="mt-1 text-2xl font-black text-slate-900">Sucursales y zonas de cobertura</h1>
                        <p class="mt-1 max-w-3xl text-sm text-slate-500">Cada sucursal opera con sus propios usuarios, caja, pedidos y repartidores. Las zonas definen la cobertura que usa la app y el reparto para asignar al repartidor correcto.</p>
                    </div>
                    <div class="flex flex-col gap-2 sm:flex-row">
                        @if($puedeVerEmpresa)
                            <a href="{{ route('empresa.edit') }}" class="btn-secondary justify-center">← Datos de la empresa</a>
                            <a href="{{ route('empresa.medios-cobro.edit') }}" class="btn-secondary justify-center">Medios de cobro</a>
                        @endif
                        @can('modulo usuarios')
                            <a href="{{ route('usuarios.index', ['vista' => 'todas', 'rol' => 'Repartidor']) }}" class="btn-secondary justify-center">Cobertura de repartidores</a>
                        @endcan
                        @if($puedeCrearSedes)
                            <button type="button" class="btn-primary justify-center" @click="abrirSede()">+ Nueva sucursal</button>
                        @endif
                    </div>
                </div>
            </header>

            @if($errors->any())
                <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-bold text-rose-800" role="alert"><p class="mb-1">Revisa la información indicada:</p>@foreach($errors->all() as $error)<p>• {{ $error }}</p>@endforeach</div>
            @endif

            <section class="grid gap-3 sm:grid-cols-3">
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"><p class="text-xs font-bold uppercase tracking-wider text-slate-500">Sucursales activas</p><p class="mt-1 text-2xl font-black text-slate-900">{{ $resumen['sedes_activas'] }}</p></div>
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"><p class="text-xs font-bold uppercase tracking-wider text-slate-500">Zonas activas</p><p class="mt-1 text-2xl font-black text-slate-900">{{ $resumen['zonas_activas'] }}</p></div>
                <div class="rounded-2xl border {{ $resumen['sin_coordenadas'] ? 'border-amber-200 bg-amber-50' : 'border-emerald-200 bg-emerald-50' }} p-4 shadow-sm"><p class="text-xs font-bold uppercase tracking-wider {{ $resumen['sin_coordenadas'] ? 'text-amber-700' : 'text-emerald-700' }}">Ubicaciones por completar</p><p class="mt-1 text-2xl font-black {{ $resumen['sin_coordenadas'] ? 'text-amber-900' : 'text-emerald-900' }}">{{ $resumen['sin_coordenadas'] }}</p></div>
            </section>

            <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 p-4 sm:p-5">
                    <form method="GET" action="{{ route('empresa.sedes.index') }}" class="flex flex-col gap-3 md:flex-row md:items-end">
                        <div class="flex-1"><label for="buscar-sede" class="mb-1 block text-xs font-black uppercase tracking-wider text-slate-500">Buscar sucursal</label><input id="buscar-sede" name="q" value="{{ $busqueda }}" placeholder="Nombre, código, distrito o dirección" class="w-full"></div>
                        <div class="md:w-48"><label for="estado-sede" class="mb-1 block text-xs font-black uppercase tracking-wider text-slate-500">Estado</label><select id="estado-sede" name="estado" class="w-full"><option value="activas" @selected($estado === 'activas')>Activas</option><option value="inactivas" @selected($estado === 'inactivas')>Inactivas</option><option value="todas" @selected($estado === 'todas')>Todas</option></select></div>
                        @if($sedeSeleccionada)<input type="hidden" name="sede" value="{{ $sedeSeleccionada->id }}">@endif
                        <button class="btn-secondary justify-center">Filtrar</button>
                        @if($busqueda !== '' || $estado !== 'activas')<a href="{{ route('empresa.sedes.index') }}" class="px-3 py-2 text-center text-sm font-bold text-slate-500">Limpiar</a>@endif
                    </form>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1050px] text-left">
                        <thead class="bg-slate-50 text-[11px] font-black uppercase tracking-wider text-slate-500"><tr><th class="px-5 py-3">Sucursal</th><th class="px-4 py-3">Dirección</th><th class="px-4 py-3 text-center">Zonas</th><th class="px-4 py-3 text-center">Repartidores</th><th class="px-4 py-3 text-center">Pedidos activos</th><th class="px-4 py-3 text-center">Rutas</th><th class="px-4 py-3">Estado</th><th class="px-5 py-3 text-right">Acciones</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($sedes as $sede)
                                <tr class="{{ $sedeSeleccionada?->id === $sede->id ? 'bg-sky-50/60' : 'hover:bg-slate-50' }}">
                                    <td class="px-5 py-4"><div class="flex items-center gap-3"><span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl {{ $sede->es_principal ? 'bg-sky-100 text-sky-700' : 'bg-slate-100 text-slate-600' }}">⌂</span><div><div class="flex items-center gap-2"><span class="font-black text-slate-900">{{ $sede->nombre }}</span>@if($sede->es_principal)<span class="rounded-full bg-sky-100 px-2 py-0.5 text-[9px] font-black text-sky-700">PRINCIPAL</span>@endif</div><p class="text-[11px] font-bold text-slate-400">{{ $sede->codigo }}</p></div></div></td>
                                    <td class="max-w-xs px-4 py-4"><p class="text-sm font-semibold text-slate-700">{{ $sede->direccion }}</p><p class="text-xs text-slate-500">{{ $sede->distrito }} · {{ $sede->latitud !== null ? 'Ubicada en mapa' : 'Ubicación pendiente' }}</p></td>
                                    <td class="px-4 py-4 text-center text-sm font-black text-slate-800">{{ $sede->zonas_count }}</td><td class="px-4 py-4 text-center text-sm font-black text-slate-800">{{ $sede->repartidores_activos_count }}</td><td class="px-4 py-4 text-center text-sm font-black {{ $sede->pedidos_activos_count ? 'text-amber-700' : 'text-slate-500' }}">{{ $sede->pedidos_activos_count }}</td><td class="px-4 py-4 text-center text-sm font-black {{ $sede->rutas_activas_count ? 'text-sky-700' : 'text-slate-500' }}">{{ $sede->rutas_activas_count }}</td>
                                    <td class="px-4 py-4"><span class="rounded-full px-2.5 py-1 text-[10px] font-black {{ $sede->activo ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ $sede->activo ? 'ACTIVA' : 'INACTIVA' }}</span></td>
                                    <td class="px-5 py-4"><div class="flex justify-end gap-2"><a href="{{ route('empresa.sedes.zonas', $sede) }}" class="rounded-xl border border-sky-200 bg-sky-50 px-3 py-2 text-xs font-black text-sky-700 hover:bg-sky-100">Ver zonas</a><button type="button" class="rounded-xl bg-slate-100 px-3 py-2 text-xs font-black text-slate-700" x-on:click="abrirSede(@js($payloadSedes->firstWhere('id', $sede->id)))">Editar</button><form action="{{ route('empresa.sedes.estado', $sede) }}" method="POST" data-confirm-territory data-name="{{ $sede->nombre }}" data-action-label="{{ $sede->activo ? 'desactivar' : 'activar' }}">@csrf @method('PATCH')<button class="rounded-xl px-3 py-2 text-xs font-black {{ $sede->activo ? 'text-rose-600 hover:bg-rose-50' : 'text-emerald-700 hover:bg-emerald-50' }}">{{ $sede->activo ? 'Desactivar' : 'Activar' }}</button></form></div></td>
                                </tr>
                            @empty<tr><td colspan="8" class="px-6 py-12 text-center"><p class="font-black text-slate-700">No se encontraron sucursales</p><p class="mt-1 text-sm text-slate-500">Ajusta los filtros o registra la primera sucursal de la empresa.</p></td></tr>@endforelse
                        </tbody>
                    </table>
                </div>
            </section>

        </div>

        <div x-cloak x-show="sedeModal" class="fixed inset-0 z-[1000] grid place-items-center bg-slate-950/55 p-4" @keydown.escape.window="cerrarSede()">
            <div class="max-h-[94vh] w-full max-w-4xl overflow-y-auto rounded-3xl bg-white shadow-2xl" @click.outside="cerrarSede()"><form :action="sedeForm.action" method="POST">@csrf<template x-if="sedeForm.id"><input type="hidden" name="_method" value="PUT"></template><input type="hidden" name="form_context" :value="`sede:${sedeForm.id || 'new'}`"><div class="flex items-start justify-between border-b border-slate-200 p-5"><div><p class="text-xs font-black uppercase tracking-wider text-sky-600" x-text="sedeForm.id ? 'Editar sucursal' : 'Nueva sucursal'"></p><h2 class="text-xl font-black text-slate-900" x-text="sedeForm.id ? sedeForm.nombre : 'Registrar sucursal'"></h2></div><button type="button" class="text-2xl text-slate-400" @click="cerrarSede()">×</button></div>
                    <div class="grid gap-5 p-5 lg:grid-cols-[.9fr_1.1fr]"><div class="space-y-3"><div class="grid gap-3 sm:grid-cols-2"><label class="text-xs font-black text-slate-600">Código<input name="codigo" x-model="sedeForm.codigo" required maxlength="30" class="mt-1 w-full uppercase" placeholder="SEDE-NORTE"></label><label class="text-xs font-black text-slate-600">Nombre<input name="nombre" x-model="sedeForm.nombre" required maxlength="120" class="mt-1 w-full" placeholder="Sucursal Norte"></label></div><label class="block text-xs font-black text-slate-600">Dirección de despacho<input name="direccion" x-model="sedeForm.direccion" required maxlength="255" class="mt-1 w-full" placeholder="Av. Principal 120"></label><label class="block text-xs font-black text-slate-600">Distrito<input name="distrito" x-model="sedeForm.distrito" required maxlength="100" class="mt-1 w-full" placeholder="San Pedro"></label><label class="flex items-start gap-3 rounded-2xl border border-slate-200 p-3"><input type="hidden" name="es_principal" value="0"><input type="checkbox" name="es_principal" value="1" x-model="sedeForm.es_principal" class="mt-0.5 rounded border-slate-300"><span><strong class="block text-sm text-slate-800">Sucursal principal</strong><span class="text-xs text-slate-500">Será el punto de despacho predeterminado. Solo puede existir una.</span></span></label></div>
                        <div><p class="text-xs font-black text-slate-600">Ubicación en el mapa <span class="font-normal text-slate-400">(opcional)</span></p><p class="mb-2 text-xs text-slate-500">Haz clic en el punto exacto o utiliza la ubicación del dispositivo.</p><div id="sede-picker" data-territory-picker data-lat-input="sede-latitud" data-lng-input="sede-longitud" class="h-72 overflow-hidden rounded-2xl border border-slate-200 bg-slate-100"></div><div class="mt-2 flex items-center justify-between gap-2"><p class="text-[11px] text-slate-500" data-territory-coordinates="sede-picker">Sin ubicación seleccionada</p><button type="button" class="text-xs font-black text-sky-700" data-territory-geolocate="sede-picker">Usar mi ubicación</button></div><input id="sede-latitud" type="hidden" name="latitud" x-model="sedeForm.latitud"><input id="sede-longitud" type="hidden" name="longitud" x-model="sedeForm.longitud"></div></div>
                    <div class="flex justify-end gap-2 border-t border-slate-200 bg-slate-50 p-4"><button type="button" class="btn-secondary" @click="cerrarSede()">Cancelar</button><button class="btn-primary" x-text="sedeForm.id ? 'Guardar cambios' : 'Crear sucursal'"></button></div></form></div>
        </div>

    </div>
</x-app-layout>
