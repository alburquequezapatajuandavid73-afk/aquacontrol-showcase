<x-app-layout>
    @if ($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-800 p-4 rounded-xl mb-6 text-xs font-bold max-w-3xl mx-auto mt-6 sm:px-6 lg:px-8">
        <p class="uppercase tracking-wider mb-2">⚠️ Error de Validación:</p>
        <ul class="list-disc pl-4 space-y-1">
            @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <div class="py-12 bg-slate-50/50 min-h-screen">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8">

            <div class="bg-white rounded-3xl border border-slate-200 shadow-xl overflow-hidden">
                <div class="bg-slate-900 px-6 py-4 text-white flex justify-between items-center">
                    <div>
                        <h3 class="text-lg font-black tracking-tight">Editar Producto y Estructura de Receta</h3>
                        <p class="text-xs text-slate-400 font-bold uppercase tracking-wider mt-0.5">Modificando: {{ $producto->nombreProducto }}</p>
                    </div>

                    <a href="{{ route('produccion.recetas.index') }}" class="text-xs bg-slate-800 hover:bg-slate-700 text-white font-black uppercase px-4 py-2 rounded-xl transition-all">Volver</a>
                </div>

                {{-- IMPORTANTE: Se agregó enctype="multipart/form-data" para permitir subir la imagen --}}
                <form action="{{ route('produccion.recetas.update', $producto->id) }}" method="POST" enctype="multipart/form-data" class="p-6 space-y-6"
                    x-data="{ modalidad: '{{ old('modalidad_envase', $producto->modalidad_envase ?? 'SIN_ENVASE') }}' }">
                    @csrf
                    @method('PUT')

                    <div class="grid grid-cols-1 gap-4 rounded-2xl border border-emerald-100 bg-emerald-50/50 p-4 sm:grid-cols-3">
                        <label class="text-[10px] font-black uppercase tracking-wider text-slate-600">Modalidad de envase
                            <select name="modalidad_envase" x-model="modalidad" required class="mt-1 w-full rounded-xl border-slate-200 bg-white text-sm font-bold">
                                <option value="SIN_ENVASE">Sin envase retornable</option>
                                <option value="RECARGA_CAMBIO">Recarga / cambio de envase</option>
                                <option value="ENVASE_NUEVO">Entrega de envase nuevo</option>
                            </select>
                        </label>
                        <label class="text-[10px] font-black uppercase tracking-wider text-slate-600">Tipo de envase
                            <select name="tipo_envase_id" :disabled="modalidad === 'SIN_ENVASE'" :required="modalidad !== 'SIN_ENVASE'" class="mt-1 w-full rounded-xl border-slate-200 bg-white text-sm font-bold disabled:opacity-50">
                                <option value="">Seleccionar</option>
                                @foreach($tiposEnvase as $tipoEnvase)<option value="{{ $tipoEnvase->id }}" @selected((string) old('tipo_envase_id', $producto->tipo_envase_id) === (string) $tipoEnvase->id)>{{ $tipoEnvase->nombre }}</option>@endforeach
                            </select>
                        </label>
                        <label class="text-[10px] font-black uppercase tracking-wider text-slate-600">Envases por unidad
                            <input type="number" name="cantidad_envases" value="{{ old('cantidad_envases', max(1, (int) $producto->cantidad_envases)) }}" min="1" step="1" inputmode="numeric"
                                onkeydown="if (['.', ',', 'e', 'E', '+', '-'].includes(event.key)) event.preventDefault()"
                                oninput="this.value = this.value.replace(/[.,].*$/, '').replace(/[^0-9]/g, '')"
                                :disabled="modalidad === 'SIN_ENVASE'" :required="modalidad !== 'SIN_ENVASE'"
                                class="mt-1 w-full rounded-xl border-slate-200 bg-white text-sm font-bold disabled:opacity-50">
                        </label>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-[11px] font-black text-slate-500 uppercase tracking-wider mb-1.5">Nombre Comercial</label>
                            <input type="text" name="nombreProducto" value="{{ old('nombreProducto', $producto->nombreProducto) }}" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm font-semibold text-slate-800 focus:outline-none focus:border-blue-500">
                        </div>

                        <div>
                            <label class="block text-[11px] font-black text-slate-500 uppercase tracking-wider mb-1.5">Categoría</label>
                            <select name="categoria_id" required class="w-full bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-800 focus:outline-none focus:border-blue-500">
                                <option value="" disabled>Selecciona una categoría...</option>
                                @foreach($categorias as $categoria)
                                    <option value="{{ $categoria->id }}" {{ (old('categoria_id', $producto->categoria_id) == $categoria->id) ? 'selected' : '' }}>
                                        {{ $categoria->nombre }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        
                    </div>

                    
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 bg-slate-50/80 p-4 rounded-2xl border border-slate-200/60">

                        <div>
                            <label class="block text-[11px] font-black text-slate-500 uppercase tracking-wider mb-1.5">Tipo de Producto</label>
                            <select name="tipoProducto" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-bold text-slate-800 focus:outline-none focus:border-blue-500">
                                <option value="bidon_retornable" {{ $producto->tipoProducto == 'bidon_retornable' ? 'selected' : '' }}>Bidón Retornable (20L / 12L / Recargas)</option>
                                <option value="botella_descartable" {{ $producto->tipoProducto == 'botella_descartable' ? 'selected' : '' }}>Botella Descartable (7L / 3L / Pack Menor)</option>
                                <option value="dispensador" {{ $producto->tipoProducto == 'dispensador' ? 'selected' : '' }}>Dispensadores y Equipos</option>
                                <option value="accesorio" {{ $producto->tipoProducto == 'accesorio' ? 'selected' : '' }}>Accesorios y Repuestos</option>
                                <option value="garantia_envase" {{ $producto->tipoProducto == 'garantia_envase' ? 'selected' : '' }}>Garantía / Depósito de Envase</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-[11px] font-black text-slate-500 uppercase tracking-wider mb-1.5">Actualizar Imagen (Opcional)</label>
                            <input type="file" name="imagen" accept="image/jpeg,image/png,image/jpg,image/webp" class="w-full text-xs text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-black file:bg-sky-50 file:text-sky-700 hover:file:bg-sky-100 cursor-pointer">
                            
                            @if($producto->imagen)
                                <div class="flex items-center gap-2 mt-2">
                                    <span class="text-[10px] font-bold text-slate-400">Actual:</span>
                                    <img src="{{ asset('storage/' . $producto->imagen) }}" alt="Imagen actual" class="w-8 h-8 object-cover rounded-lg border border-slate-200">
                                </div>
                            @endif
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-3 bg-slate-100/60 p-4 rounded-2xl border border-slate-200">
    <div>
        <label class="block text-[10px] font-black text-slate-500 uppercase tracking-wider mb-1">Unidad de Medida</label>
        <select name="unidad_medida" class="w-full bg-white border border-slate-200 rounded-lg p-2 text-xs font-bold text-slate-800">
            <option value="Unidades" {{ $producto->unidad_medida == 'Unidades' ? 'selected' : '' }}>Unidades (Und)</option>
            <option value="Litros" {{ $producto->unidad_medida == 'Litros' ? 'selected' : '' }}>Litros (L)</option>
        </select>
    </div>
    <div>
        <label class="block text-[10px] font-black text-slate-500 uppercase tracking-wider mb-1">Alerta Stock Mínimo</label>
        <input type="number" name="stock_minimo" value="{{ old('stock_minimo', $producto->stock_minimo) }}" required class="w-full bg-white border border-slate-200 rounded-lg p-2 text-xs font-bold text-slate-900">
    </div>
    <div>
        <label class="block text-[10px] font-black text-slate-500 uppercase tracking-wider mb-1">Capacidad / stock máximo</label>
        <input type="number" name="stock_maximo" min="1" value="{{ old('stock_maximo', $producto->stock_maximo) }}" class="w-full bg-white border border-slate-200 rounded-lg p-2 text-xs font-bold text-slate-900">
    </div>
    <div>
        <label class="block text-[10px] font-black text-slate-500 uppercase tracking-wider mb-1">Stock Actual Planta</label>
        <input type="number" name="stock" value="{{ floatval(old('stock', $producto->stock ?? 0)) }}" readonly
            class="w-full bg-slate-100 border border-slate-200 rounded-lg p-2 text-xs font-bold text-slate-500 cursor-not-allowed">
        <p class="text-[9px] text-slate-400 mt-1">Para alterar este stock, usa el módulo de Llenado de Bidones.</p>
    </div>
    <div>
        <label class="block text-[10px] font-black text-slate-500 uppercase tracking-wider mb-1">Vida útil (días)</label>
        <input type="number" name="vida_util_dias" min="1" max="3650" step="1" inputmode="numeric"
            value="{{ old('vida_util_dias', $producto->vida_util_dias) }}" placeholder="Sin vencimiento"
            onkeydown="if (['.', ',', 'e', 'E', '+', '-'].includes(event.key)) event.preventDefault()"
            oninput="this.value = this.value.replace(/[^0-9]/g, '')"
            class="w-full bg-white border border-slate-200 rounded-lg p-2 text-xs font-bold text-slate-900">
        <p class="text-[9px] text-slate-400 mt-1">Vacío = no vence. Se aplica a nuevos lotes.</p>
    </div>
</div>

                    <div>
                        <label class="block text-[11px] font-black text-slate-500 uppercase tracking-wider mb-1.5">Descripción (Opcional)</label>
                        <textarea name="descripcion" rows="2" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2 text-sm font-semibold text-slate-800 resize-none">{{ old('descripcion', $producto->descripcion) }}</textarea>
                    </div>

                    <div class="border-t border-slate-100 pt-4 space-y-2">
                        <label class="block text-xs font-black text-blue-600 uppercase tracking-widest">⚙️ Configuración de Receta Actual</label>
                        <p class="text-[11px] text-slate-400 font-medium">Marca los insumos que componen este producto y define sus cantidades:</p>

                        <div class="space-y-2 bg-slate-50 p-3 rounded-2xl border border-slate-200/60">
                            @foreach($insumos as $insumo)
                            @php
                            $pivotData = $producto->insumos->firstWhere('id', $insumo->id);
                            $isAttached = !is_null($pivotData);
                            $cantidadConsumida = $isAttached ? $pivotData->pivot->cantidad_consumida : '';
                            @endphp

                            <div class="flex flex-col sm:flex-row sm:items-center justify-between bg-white p-3 rounded-xl border border-slate-100 shadow-sm gap-2"
                                x-data="{ activo: {{ $isAttached ? 'true' : 'false' }} }">

                                <div class="flex items-center space-x-3">
                                    <input type="checkbox"
                                        name="receta[{{ $insumo->id }}][insumo_id]"
                                        value="{{ $insumo->id }}"
                                        @change="activo = $el.checked"
                                        {{ $isAttached ? 'checked' : '' }}
                                        class="w-4 h-4 rounded text-blue-600 border-slate-300 cursor-pointer">
                                    <div>
                                        <span class="text-xs md:text-sm font-black text-slate-800 block leading-tight">{{ $insumo->nombre_insumo }}</span>
                                        <span class="text-[9px] text-slate-400 font-bold block uppercase tracking-wider mt-0.5">Base: {{ $insumo->unidad_medida }}</span>
                                    </div>
                                </div>

                                <div class="flex items-center justify-end space-x-2" x-show="activo" x-transition>
                                    <span class="text-[11px] font-bold text-slate-400">Consume:</span>
                                    <input type="number"
                                        name="receta[{{ $insumo->id }}][cantidad_consumida]"
                                        value="{{ $cantidadConsumida !== '' ? floatval($cantidadConsumida) : '' }}"
                                        step="0.001" min="0.001" placeholder="0.00"
                                        :disabled="!activo" :required="activo"
                                        class="w-20 bg-slate-50 border border-slate-200 text-center font-black text-slate-900 rounded-lg py-1 px-2 text-xs focus:ring-1 focus:ring-blue-500">
                                    <span class="text-[10px] font-black text-slate-500 uppercase w-8 truncate">{{ $insumo->unidad_medida }}</span>
                                </div>
                            </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="flex justify-end gap-3 pt-4 border-t border-slate-100">
                        <a href="{{ route('produccion.recetas.index') }}" class="bg-white hover:bg-slate-100 text-slate-500 border border-slate-200 font-black text-[11px] uppercase tracking-wider px-5 py-2.5 rounded-xl transition-all">Cancelar</a>
                        <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-black text-[11px] uppercase tracking-wider px-5 py-2.5 rounded-xl transition-all shadow-lg shadow-blue-500/10">Actualizar Producto</button>
                    </div>
                </form>
            </div>

        </div>
    </div>
</x-app-layout>
