<x-app-layout>
    <div class="py-6" x-data="categoriasUI()" @abrir-categoria.window="abrirNueva()">
        <div class="mx-auto max-w-7xl space-y-5 px-4 sm:px-6 lg:px-8">
            <header class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><div><p class="text-xs font-bold uppercase tracking-widest text-cyan-600">Catálogo maestro</p><h1 class="text-2xl font-black text-slate-900">Categorías</h1><p class="mt-1 text-sm text-slate-500">Organiza los productos sin mezclar esta tarea con la configuración de recetas.</p></div><button type="button" @click="$dispatch('abrir-categoria')" class="inline-flex items-center justify-center gap-2 rounded-xl bg-cyan-600 px-4 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-cyan-700"><i class="fas fa-plus"></i> Nueva categoría</button></header>

            <nav class="inline-flex rounded-xl border border-slate-200 bg-white p-1 shadow-sm" aria-label="Secciones del catálogo">
                <a href="{{ route('produccion.recetas.index') }}" class="rounded-lg px-4 py-2 text-sm font-bold text-slate-600 hover:bg-slate-50">Productos</a>
                <span class="rounded-lg bg-cyan-600 px-4 py-2 text-sm font-bold text-white">Categorías</span>
            </nav>

            <section class="grid gap-3 sm:grid-cols-3">
                <div class="rounded-2xl border border-slate-200 bg-white p-4"><p class="text-xs font-bold uppercase text-slate-400">Total</p><p class="mt-1 text-2xl font-black text-slate-900">{{ $resumen['total'] }}</p></div>
                <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4"><p class="text-xs font-bold uppercase text-emerald-600">Activas</p><p class="mt-1 text-2xl font-black text-emerald-800">{{ $resumen['activas'] }}</p></div>
                <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4"><p class="text-xs font-bold uppercase text-slate-500">Inactivas</p><p class="mt-1 text-2xl font-black text-slate-700">{{ $resumen['inactivas'] }}</p></div>
            </section>

            <form method="GET" class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-[1fr_190px_auto]">
                <label class="relative"><span class="sr-only">Buscar categoría</span><i class="fas fa-search absolute left-3 top-3.5 text-slate-400"></i><input name="buscar" value="{{ $filtros['buscar'] ?? '' }}" placeholder="Buscar por nombre o descripción" class="w-full rounded-xl border-slate-200 pl-9 text-sm focus:border-cyan-500 focus:ring-cyan-500"></label>
                <select name="estado" class="rounded-xl border-slate-200 text-sm focus:border-cyan-500 focus:ring-cyan-500">
                    <option value="">Todos los estados</option><option value="activa" @selected(($filtros['estado'] ?? '') === 'activa')>Activas</option><option value="inactiva" @selected(($filtros['estado'] ?? '') === 'inactiva')>Inactivas</option>
                </select>
                <button class="rounded-xl bg-slate-900 px-5 py-2.5 text-sm font-bold text-white">Filtrar</button>
            </form>

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Categoría</th><th class="px-5 py-3">Productos</th><th class="px-5 py-3">Estado</th><th class="px-5 py-3 text-right">Acciones</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($categorias as $categoria)
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-5 py-4"><p class="font-bold text-slate-900">{{ $categoria->nombre }}</p><p class="mt-0.5 max-w-xl truncate text-xs text-slate-500">{{ $categoria->descripcion ?: 'Sin descripción' }}</p></td>
                                    <td class="px-5 py-4"><span class="rounded-full bg-slate-100 px-2.5 py-1 font-bold text-slate-700">{{ $categoria->productos_count }}</span></td>
                                    <td class="px-5 py-4"><span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $categoria->estado ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600' }}">{{ $categoria->estado ? 'Activa' : 'Inactiva' }}</span></td>
                                    <td class="px-5 py-4"><div class="flex justify-end gap-2"><button type="button" @click='editar(@json(["id" => $categoria->id, "nombre" => $categoria->nombre, "descripcion" => $categoria->descripcion]))' class="rounded-lg border border-slate-200 px-3 py-2 font-bold text-slate-700 hover:bg-slate-50">Editar</button><form method="POST" action="{{ route('produccion.categorias.estado', $categoria->id) }}">@csrf @method('PATCH')<button class="rounded-lg px-3 py-2 font-bold {{ $categoria->estado ? 'text-amber-700 hover:bg-amber-50' : 'text-emerald-700 hover:bg-emerald-50' }}">{{ $categoria->estado ? 'Deshabilitar' : 'Habilitar' }}</button></form></div></td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="px-6 py-14 text-center text-slate-500"><i class="fas fa-layer-group mb-3 block text-3xl text-slate-300"></i>No se encontraron categorías.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if($categorias->hasPages())<div class="border-t border-slate-200 px-5 py-4">{{ $categorias->links() }}</div>@endif
            </section>
        </div>

        <div x-cloak x-show="modal" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4" @keydown.escape.window="modal=false">
            <div @click.outside="modal=false" class="w-full max-w-lg rounded-2xl bg-white shadow-2xl">
                <form :action="accion" method="POST">@csrf <template x-if="editando"><input type="hidden" name="_method" value="PUT"></template>
                    <div class="border-b border-slate-100 px-6 py-5"><h3 class="text-lg font-black text-slate-900" x-text="editando ? 'Editar categoría' : 'Nueva categoría'"></h3><p class="text-sm text-slate-500">Usa nombres breves y fáciles de reconocer.</p></div>
                    <div class="space-y-4 p-6"><label class="block text-sm font-bold text-slate-700">Nombre<input name="nombre" x-model="form.nombre" required maxlength="255" class="mt-1 w-full rounded-xl border-slate-200 focus:border-cyan-500 focus:ring-cyan-500"></label><label class="block text-sm font-bold text-slate-700">Descripción<textarea name="descripcion" x-model="form.descripcion" rows="3" maxlength="1000" class="mt-1 w-full rounded-xl border-slate-200 focus:border-cyan-500 focus:ring-cyan-500"></textarea></label></div>
                    <div class="flex justify-end gap-3 rounded-b-2xl bg-slate-50 px-6 py-4"><button type="button" @click="modal=false" class="rounded-xl px-4 py-2 text-sm font-bold text-slate-600">Cancelar</button><button class="rounded-xl bg-cyan-600 px-5 py-2 text-sm font-bold text-white" x-text="editando ? 'Guardar cambios' : 'Crear categoría'"></button></div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function categoriasUI() { return { modal: @js(isset($errors) && $errors->any()), editando: false, accion: @js(route('produccion.categorias.store')), form: { nombre: @js(old('nombre', '')), descripcion: @js(old('descripcion', '')) }, abrirNueva(){ this.editando=false; this.accion=@js(route('produccion.categorias.store')); this.form={nombre:'',descripcion:''}; this.modal=true; }, editar(c){ this.editando=true; this.accion=@js(url('/produccion/categorias'))+'/'+c.id; this.form={nombre:c.nombre,descripcion:c.descripcion || ''}; this.modal=true; } } }
    </script>
</x-app-layout>
