<x-app-layout>
    <div class="min-h-screen bg-slate-50/70 py-8" x-data="proveedoresUI()">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <header class="flex flex-col gap-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm md:flex-row md:items-center md:justify-between">
                <div><p class="text-xs font-black uppercase tracking-[0.2em] text-violet-600">Red de abastecimiento</p><h1 class="mt-1 text-2xl font-black text-slate-900">Proveedores</h1><p class="mt-1 text-sm text-slate-500">Contactos, materiales, compras y exposición crediticia en una sola vista.</p></div>
                <button type="button" @click="nuevo" class="btn-primary justify-center">+ Nuevo proveedor</button>
            </header>

            @if(isset($errors) && $errors->any())<div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-bold text-rose-800">{{ $errors->first() }}</div>@endif

            <form method="GET" class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm lg:grid-cols-[1fr_190px_190px_auto]">
                <input name="search" value="{{ $search }}" placeholder="Nombre, DNI/RUC, teléfono o correo…" class="rounded-xl border-slate-300 text-sm">
                <select name="categoria" class="rounded-xl border-slate-300 text-sm"><option value="">Todas las categorías</option>@foreach(['materia_prima'=>'Materia prima','envases'=>'Envases','empaques'=>'Empaques','limpieza'=>'Limpieza','epp'=>'EPP','mantenimiento'=>'Mantenimiento','administrativo'=>'Administrativo','mixto'=>'Mixto'] as $valor=>$etiqueta)<option value="{{ $valor }}" @selected($categoria === $valor)>{{ $etiqueta }}</option>@endforeach</select>
                <select name="estado" class="rounded-xl border-slate-300 text-sm"><option value="">Todos los estados</option><option value="activo" @selected($estado === 'activo')>Activos</option><option value="inactivo" @selected($estado === 'inactivo')>Inactivos</option></select>
                <button class="btn-secondary justify-center">Buscar</button>
            </form>

            <div class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1100px] text-left text-sm">
                        <thead class="bg-slate-900 text-[10px] font-black uppercase tracking-wider text-slate-300"><tr><th class="p-4">Proveedor y contacto</th><th class="p-4">Especialidad</th><th class="p-4">Insumos vinculados</th><th class="p-4 text-right">Compras</th><th class="p-4 text-right">Total adquirido</th><th class="p-4 text-right">Crédito</th><th class="p-4">Última compra</th><th class="p-4 text-right">Acciones</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($proveedores as $proveedor)
                                <tr class="align-top transition hover:bg-slate-50/80">
                                    <td class="p-4"><div class="flex items-start gap-3"><span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-violet-100 font-black text-violet-700">{{ strtoupper(substr($proveedor->razon_social, 0, 1)) }}</span><div><a href="{{ route('proveedores.show', $proveedor) }}" class="font-black text-slate-900 hover:text-violet-700">{{ $proveedor->razon_social }}</a><p class="text-xs font-semibold text-slate-500">{{ $proveedor->ruc_dni }}</p><p class="mt-1 text-[11px] text-slate-500">{{ $proveedor->telefono ?: 'Sin teléfono' }} · {{ $proveedor->email ?: 'Sin correo' }}</p><span class="mt-2 inline-flex rounded-full px-2 py-0.5 text-[10px] font-black {{ $proveedor->estado ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' }}">{{ $proveedor->estado ? 'ACTIVO' : 'INACTIVO' }}</span></div></div></td>
                                    <td class="p-4 font-bold capitalize text-slate-700">{{ $proveedor->categoria_insumo }}</td>
                                    <td class="p-4"><div class="flex max-w-xs flex-wrap gap-1">@forelse($proveedor->insumos as $insumo)<span class="rounded-lg bg-sky-50 px-2 py-1 text-[10px] font-bold text-sky-800">{{ $insumo->nombre_insumo }}</span>@empty<span class="text-xs text-slate-400">Se vincularán al comprar</span>@endforelse</div></td>
                                    <td class="p-4 text-right font-black text-slate-800">{{ $proveedor->compras_recibidas_count }}</td>
                                    <td class="p-4 text-right font-black text-slate-900">S/ {{ number_format((float) ($proveedor->total_comprado ?? 0), 2) }}</td>
                                    <td class="p-4 text-right font-black {{ (float) $proveedor->credito_pendiente > 0 ? 'text-rose-700' : 'text-slate-400' }}">S/ {{ number_format((float) ($proveedor->credito_pendiente ?? 0), 2) }}</td>
                                    <td class="p-4 text-xs font-semibold text-slate-600">{{ $proveedor->ultima_compra ? \Illuminate\Support\Carbon::parse($proveedor->ultima_compra)->format('d/m/Y') : 'Sin compras' }}</td>
                                    <td class="p-4"><div class="flex justify-end gap-2"><a href="{{ route('proveedores.show', $proveedor) }}" class="rounded-xl bg-slate-100 px-3 py-2 text-xs font-black text-slate-700">Ver ficha</a><button type="button" @click="editar({{ Illuminate\Support\Js::from(['id' => $proveedor->id, 'ruc_dni' => $proveedor->ruc_dni, 'razon_social' => $proveedor->razon_social, 'direccion' => $proveedor->direccion, 'telefono' => $proveedor->telefono, 'email' => $proveedor->email, 'categoria_insumo' => $proveedor->categoria_insumo, 'estado' => $proveedor->estado, 'insumos' => $proveedor->insumos->pluck('id')->map(fn($id) => (string) $id)->all()]) }})" class="rounded-xl bg-violet-50 px-3 py-2 text-xs font-black text-violet-700">Editar</button></div></td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="p-12 text-center font-bold text-slate-500">No se encontraron proveedores.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            {{ $proveedores->links() }}
        </div>

        <div x-cloak x-show="modal" class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/60 p-4" @keydown.escape.window="modal = false">
            <div class="mx-auto my-8 max-w-2xl rounded-3xl bg-white p-6 shadow-2xl" @click.outside="modal = false">
                <div class="flex items-start justify-between"><div><h2 class="text-xl font-black text-slate-900" x-text="form.id ? 'Editar proveedor' : 'Nuevo proveedor'"></h2><p class="text-xs text-slate-500">Información comercial e insumos que puede suministrar.</p></div><button type="button" @click="modal = false" class="rounded-xl p-2 text-slate-400 hover:bg-slate-100">✕</button></div>
                <form method="POST" :action="form.id ? `{{ url('/proveedores') }}/${form.id}` : '{{ route('proveedores.store') }}'" class="mt-6 space-y-5">
                    @csrf
                    <template x-if="form.id"><input type="hidden" name="_method" value="PUT"></template>
                    <div class="grid gap-4 md:grid-cols-2">
                        <label class="text-xs font-black uppercase text-slate-600">RUC o DNI<input name="ruc_dni" x-model="form.ruc_dni" required pattern="[0-9]{8}|[0-9]{11}" class="mt-1 w-full rounded-xl border-slate-300 text-sm"></label>
                        <label class="text-xs font-black uppercase text-slate-600">Razón social<input name="razon_social" x-model="form.razon_social" required class="mt-1 w-full rounded-xl border-slate-300 text-sm"></label>
                        <label class="text-xs font-black uppercase text-slate-600">Teléfono<input name="telefono" x-model="form.telefono" maxlength="30" class="mt-1 w-full rounded-xl border-slate-300 text-sm"></label>
                        <label class="text-xs font-black uppercase text-slate-600">Correo<input type="email" name="email" x-model="form.email" class="mt-1 w-full rounded-xl border-slate-300 text-sm"></label>
                        <label class="text-xs font-black uppercase text-slate-600 md:col-span-2">Dirección<input name="direccion" x-model="form.direccion" maxlength="500" class="mt-1 w-full rounded-xl border-slate-300 text-sm"></label>
                        <label class="text-xs font-black uppercase text-slate-600">Especialidad principal<select name="categoria_insumo" x-model="form.categoria_insumo" required class="mt-1 w-full rounded-xl border-slate-300 text-sm">@foreach(['materia_prima'=>'Materia prima','envases'=>'Envases','empaques'=>'Empaques','limpieza'=>'Limpieza','epp'=>'EPP','mantenimiento'=>'Mantenimiento','administrativo'=>'Administrativo','mixto'=>'Mixto'] as $valor=>$etiqueta)<option value="{{ $valor }}">{{ $etiqueta }}</option>@endforeach</select></label>
                        <label class="flex items-center gap-3 rounded-xl border border-slate-200 p-3 text-sm font-bold text-slate-700"><input type="hidden" name="estado" value="0"><input type="checkbox" name="estado" value="1" x-model="form.estado" class="rounded border-slate-300 text-emerald-600">Proveedor activo</label>
                    </div>
                    <div><p class="text-xs font-black uppercase text-slate-600">Insumos suministrados</p><div class="mt-2 grid max-h-48 gap-2 overflow-y-auto rounded-2xl border border-slate-200 p-3 sm:grid-cols-2">@foreach($insumos as $insumo)<label class="flex items-center gap-2 rounded-xl p-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"><input type="checkbox" name="insumos[]" value="{{ $insumo->id }}" x-model="form.insumos" class="rounded border-slate-300 text-violet-600">{{ $insumo->nombre_insumo }} ({{ $insumo->unidad_medida }})</label>@endforeach</div></div>
                    <div class="grid grid-cols-2 gap-3"><button type="button" @click="modal = false" class="btn-secondary justify-center">Cancelar</button><button class="btn-primary justify-center">Guardar proveedor</button></div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function proveedoresUI() {
            const vacio = () => ({ id: null, ruc_dni: '', razon_social: '', direccion: '', telefono: '', email: '', categoria_insumo: 'mixto', estado: true, insumos: [] });
            return { modal: false, form: vacio(), nuevo() { this.form = vacio(); this.modal = true; }, editar(datos) { this.form = { ...vacio(), ...datos, insumos: (datos.insumos || []).map(String) }; this.modal = true; } };
        }
    </script>
</x-app-layout>
