@php
    $disponible = old('disponible_reparto', isset($usuario) ? (int) $usuario->disponible_reparto : 1);
@endphp

<section x-cloak x-show="rol === 'Repartidor'" x-transition.opacity
    class="rounded-2xl border border-sky-100 bg-gradient-to-br from-sky-50/80 to-white p-5">
    <fieldset :disabled="rol !== 'Repartidor'">
        <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <p class="text-[10px] font-black uppercase tracking-[.2em] text-sky-600">Perfil operativo</p>
                <h3 class="text-lg font-black text-slate-900">Configuración logística del repartidor</h3>
                <p class="mt-1 max-w-2xl text-xs text-slate-500">Define qué zonas conoce dentro de la sede operativa seleccionada. Esto no registra asistencia ni modifica sus horas laborales.</p>
            </div>
            <label class="flex items-start gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3">
                <input type="checkbox" name="disponible_reparto" value="1" @checked((bool) $disponible)
                    class="mt-0.5 rounded border-emerald-300 text-emerald-600 focus:ring-emerald-500">
                <span><strong class="block text-xs text-emerald-900">Disponible para reparto</strong><small class="block text-[11px] leading-4 text-emerald-700">Puede recibir un nuevo lote si no tiene otro activo.</small></span>
            </label>
        </div>

        @if($sedes->isEmpty())
            <p class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs font-bold text-amber-800">Antes de crear un repartidor registra al menos una sede con una zona activa en Reparto → Sedes y zonas.</p>
        @else
            <div class="grid gap-4 md:grid-cols-2">
                <label class="block text-sm font-semibold text-slate-700">Placa o vehículo habitual <span class="font-normal text-slate-400">(opcional)</span>
                    <input name="vehiculo_placa_predeterminada" maxlength="15" value="{{ old('vehiculo_placa_predeterminada', $usuario->vehiculo_placa_predeterminada ?? '') }}" placeholder="ABC-123" class="mt-2 w-full rounded-xl border-slate-200 text-sm uppercase">
                    @error('vehiculo_placa_predeterminada')<span class="mt-1 block text-xs text-rose-600">{{ $message }}</span>@enderror
                </label>
                <label class="block text-sm font-semibold text-slate-700">Capacidad aproximada <span class="font-normal text-slate-400">(opcional)</span>
                    <div class="relative mt-2"><input type="number" name="capacidad_vehiculo_unidades" min="1" max="9999" step="1" value="{{ old('capacidad_vehiculo_unidades', $usuario->capacidad_vehiculo_unidades ?? '') }}" placeholder="Ej. 80" class="w-full rounded-xl border-slate-200 pr-24 text-sm"><span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-xs font-bold text-slate-400">unidades</span></div>
                    <small class="mt-1 block text-[11px] text-slate-500">Dato orientativo para planificar lotes; no altera inventario.</small>
                    @error('capacidad_vehiculo_unidades')<span class="mt-1 block text-xs text-rose-600">{{ $message }}</span>@enderror
                </label>
                <div class="rounded-2xl border border-slate-200 bg-white p-4 text-xs text-slate-600">
                    <strong class="block text-slate-800">Estados independientes</strong>
                    <span class="mt-1 block"><b>Usuario activo</b> permite iniciar sesión. <b>Disponible</b> permite asignar lotes. <b>Ocupado</b> y <b>sin conexión</b> se calculan automáticamente.</span>
                </div>
            </div>

            <div class="mt-5 space-y-3">
                @foreach($sedes as $sede)
                    <div x-show="sede === '{{ $sede->id }}'" x-transition class="rounded-2xl border border-slate-200 bg-white p-4">
                        <div class="mb-3"><p class="text-xs font-black uppercase tracking-wider text-slate-600">Cobertura en {{ $sede->nombre }}</p><p class="text-[11px] text-slate-500">Marca las zonas que puede atender y elige exactamente una como principal.</p></div>
                        <div class="grid gap-2 sm:grid-cols-2">
                            @forelse($sede->zonas as $zona)
                                <label class="flex items-center justify-between gap-3 rounded-xl border border-slate-100 bg-slate-50 p-3 text-xs font-bold text-slate-700 hover:border-sky-200">
                                    <span><input type="checkbox" name="zonas_reparto[]" value="{{ $zona->id }}" x-model="zonas" @change="if (!$event.target.checked && principal === '{{ $zona->id }}') principal = ''" class="mr-2 rounded border-slate-300 text-sky-600">{{ $zona->nombre }}</span>
                                    <span class="whitespace-nowrap text-[10px] uppercase text-sky-700"><input type="radio" name="zona_principal_id" value="{{ $zona->id }}" x-model="principal" @change="if (!zonas.includes('{{ $zona->id }}')) zonas.push('{{ $zona->id }}')" class="mr-1 border-slate-300 text-sky-600">Principal</span>
                                </label>
                            @empty
                                <p class="col-span-2 rounded-xl bg-amber-50 p-3 text-xs font-bold text-amber-700">Esta sede no tiene zonas activas. Crea una antes de guardar el repartidor.</p>
                            @endforelse
                        </div>
                    </div>
                @endforeach
                @error('zonas_reparto')<span class="block text-xs text-rose-600">{{ $message }}</span>@enderror
                @error('zona_principal_id')<span class="block text-xs text-rose-600">{{ $message }}</span>@enderror
            </div>
        @endif
    </fieldset>
</section>
