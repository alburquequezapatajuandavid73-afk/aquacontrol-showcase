<section class="rounded-2xl border border-indigo-100 bg-gradient-to-br from-indigo-50/80 to-white p-5">
    <div class="grid gap-4 md:grid-cols-[minmax(0,1fr)_minmax(280px,0.8fr)] md:items-end">
        <div>
            <p class="text-[10px] font-black uppercase tracking-[.2em] text-indigo-600">Asignación operativa</p>
            <h3 class="text-lg font-black text-slate-900">Sede habitual del usuario</h3>
            <p class="mt-1 max-w-2xl text-xs leading-5 text-slate-500">
                Determina desde qué establecimiento trabaja. No registra asistencia ni limita el alcance global de SuperAdmin.
            </p>
        </div>

        @if($sedes->isEmpty())
            <p class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs font-bold text-amber-800">
                Antes de guardar un usuario registra y activa una sede en Reparto → Sedes y zonas.
            </p>
        @else
            <label class="block text-sm font-semibold text-slate-700">
                Sede operativa <span class="text-rose-500">*</span>
                <select name="sede_id" x-model="sede" required
                    @change="principal = ''; zonas = []"
                    class="mt-2 w-full rounded-xl border-slate-200 bg-white text-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="">Seleccionar sede</option>
                    @foreach($sedes as $sede)
                        <option value="{{ $sede->id }}">
                            {{ $sede->nombre }}{{ $sede->distrito ? ' · '.$sede->distrito : '' }}{{ $sede->es_principal ? ' · Principal' : '' }}
                        </option>
                    @endforeach
                </select>
                @error('sede_id')<span class="mt-1 block text-xs text-rose-600">{{ $message }}</span>@enderror
            </label>
        @endif
    </div>

    <p x-cloak x-show="rol === 'SuperAdmin'" class="mt-4 rounded-xl border border-violet-100 bg-violet-50 px-4 py-3 text-xs text-violet-800">
        Esta será su sede habitual. El alcance global de SuperAdmin se conserva y se controlará mediante el contexto operativo del sistema.
    </p>
</section>
