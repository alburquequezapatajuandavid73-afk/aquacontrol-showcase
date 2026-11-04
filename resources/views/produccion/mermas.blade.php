<x-app-layout>
    <div class="container mx-auto px-6 py-8">

        {{-- Encabezado del Módulo --}}
        <div class="bg-gradient-to-br from-slate-800 via-slate-900 to-blue-950 rounded-3xl p-8 border border-slate-700 shadow-2xl flex flex-col md:flex-row justify-between items-start md:items-center gap-6 mb-8 relative overflow-hidden">
            <div class="relative z-10">
                <span class="inline-flex items-center px-3 py-0.5 rounded-full text-xs font-black tracking-widest uppercase bg-cyan-500/20 text-cyan-400 border border-cyan-500/30 mb-2">
                    Módulo de Planta
                </span>
                <h1 class="text-2xl md:text-3xl font-black text-white tracking-tight">Incidencias y mermas</h1>
                <p class="text-sm text-slate-400 font-medium mt-1">Registra pérdidas de insumos o productos terminados y actualiza stock, lotes y Kardex automáticamente.</p>
            </div>



        </div>


        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">

            {{-- Columna Izquierda: Formulario de Registro --}}
            <div class="bg-white rounded-3xl p-6 shadow-xl border border-blue-50">
                <h3 class="text-sm font-black text-slate-800 uppercase tracking-wider mb-4 border-b border-blue-50 pb-3">Registrar Nueva Merma</h3>

                <form action="{{ route('produccion.mermas.store') }}" method="POST" class="space-y-4" x-data="{ tipo: '{{ old('tipo_elemento', 'INSUMO') }}', productoConEnvase: false }">
                    @csrf

                    <div>
                        <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">¿Qué se perdió?</label>
                        <select name="tipo_elemento" x-model="tipo" required class="w-full mt-1 px-4 py-3 bg-slate-50 border border-slate-100 rounded-xl text-sm font-bold text-slate-700">
                            <option value="INSUMO">Insumo o suministro</option><option value="PRODUCTO">Producto terminado</option>
                        </select>
                    </div>
                    <div>
                        <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1" x-text="tipo === 'INSUMO' ? 'Insumo / material afectado' : 'Producto terminado afectado'"></label>
                        <select x-show="tipo === 'INSUMO'" name="inventario_id" :required="tipo === 'INSUMO'" class="w-full mt-1 px-4 py-3 bg-slate-50 border border-slate-100 rounded-xl text-sm font-bold text-slate-700 focus:bg-white focus:ring-4 focus:ring-blue-50 transition-all">
                            <option value="">Seleccione un insumo...</option>
                            @foreach($insumos as $insumo)
                            <option value="{{ $insumo->id }}">{{ $insumo->nombre_insumo }} (Stock: {{ $insumo->stock_actual }} {{ $insumo->unidad_medida }})</option>
                            @endforeach
                        </select>
                        <select x-show="tipo === 'PRODUCTO'" name="producto_id" :required="tipo === 'PRODUCTO'" @change="productoConEnvase = $event.target.selectedOptions[0]?.dataset.envase === '1'" class="w-full mt-1 px-4 py-3 bg-slate-50 border border-slate-100 rounded-xl text-sm font-bold text-slate-700">
                            <option value="">Seleccione un producto...</option>@foreach($productos as $producto)<option value="{{ $producto->id }}" data-envase="{{ $producto->tipo_envase_id ? 1 : 0 }}">{{ $producto->nombreProducto }} (Stock: {{ $producto->stock }})</option>@endforeach
                        </select>
                    </div>

                    <label x-show="tipo === 'PRODUCTO' && productoConEnvase" class="flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs font-bold text-amber-900"><input type="hidden" name="afecta_envase" value="0"><input type="checkbox" name="afecta_envase" value="1" class="mt-0.5 rounded text-amber-600">El envase también quedó inutilizable (dar de baja el envase físico)</label>

                    {{-- Categoría de Merma --}}
                    <div>
                        <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Categoría</label>
                        <select name="categoria" required class="w-full mt-1 px-4 py-3 bg-slate-50 border border-slate-100 rounded-xl text-sm font-bold text-slate-700 focus:bg-white focus:ring-4 focus:ring-blue-50 transition-all">
                            <option value="insumo">Insumo (Tapas, etiquetas, etc.)</option>
                            <option value="proceso">Proceso (Falla de máquina / Llenado)</option>
                            <option value="calidad">Calidad (Fuera de estándar)</option>
                        </select>
                    </div>

                    {{-- Cantidad --}}
                    <div>
                        <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Cantidad Perdida</label>
                        <input type="number" name="cantidad" min="0.001" step="0.001" required placeholder="Ej. 15" class="w-full mt-1 px-4 py-3 bg-slate-50 border border-slate-100 rounded-xl text-sm font-bold text-slate-700 focus:bg-white focus:ring-4 focus:ring-blue-50 transition-all">
                    </div>

                    {{-- Motivo --}}
                    <div>
                        <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Motivo Especifico</label>
                        <input type="text" name="motivo" required placeholder="Ej. Tapas dañadas por máquina" class="w-full mt-1 px-4 py-3 bg-slate-50 border border-slate-100 rounded-xl text-sm font-bold text-slate-700 focus:bg-white focus:ring-4 focus:ring-blue-50 transition-all">
                    </div>

                    {{-- Etapa de Proceso (Opcional) --}}
                    <div>
                        <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Etapa de Proceso (Opcional)</label>
                        <input type="text" name="etapa_proceso" placeholder="Ej. Soplado, Embotellado" class="w-full mt-1 px-4 py-3 bg-slate-50 border border-slate-100 rounded-xl text-sm font-bold text-slate-700 focus:bg-white focus:ring-4 focus:ring-blue-50 transition-all">
                    </div>

                    {{-- Observaciones --}}
                    <div>
                        <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Observaciones</label>
                        <textarea name="observaciones" rows="2" placeholder="Detalles adicionales..." class="w-full mt-1 px-4 py-3 bg-slate-50 border border-slate-100 rounded-xl text-sm font-bold text-slate-700 focus:bg-white focus:ring-4 focus:ring-blue-50 transition-all"></textarea>
                    </div>

                    <button type="submit" class="w-full py-3.5 bg-gradient-to-r from-cyan-600 to-blue-600 hover:from-cyan-500 hover:to-blue-500 text-white font-black rounded-xl shadow-lg shadow-cyan-500/25 transition-all text-sm uppercase tracking-wider">
                        Registrar y Descontar Stock
                    </button>
                </form>
            </div>

            {{-- Columna Derecha: Historial Reciente de Mermas --}}
            <div class="lg:col-span-2 bg-white rounded-3xl p-6 shadow-xl border border-blue-50">
                <h3 class="text-sm font-black text-slate-800 uppercase tracking-wider mb-4 border-b border-blue-50 pb-3">Historial de Mermas Registradas</h3>
                {{-- Barra de Filtros Automáticos --}}
                <form method="GET" action="{{ route('produccion.mermas') }}" class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6 bg-slate-50 p-4 rounded-2xl border border-slate-100">
                    <div>
                        <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Filtrar por Categoría</label>
                        <select name="categoria" onchange="this.form.submit()" class="w-full mt-1 px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-700">
                            <option value="">Todas las categorías</option>
                            <option value="insumo" {{ request('categoria') == 'insumo' ? 'selected' : '' }}>Insumo</option>
                            <option value="proceso" {{ request('categoria') == 'proceso' ? 'selected' : '' }}>Proceso</option>
                            <option value="calidad" {{ request('categoria') == 'calidad' ? 'selected' : '' }}>Calidad</option>
                        </select>
                    </div>

                    <div>
                        <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Filtrar por Insumo</label>
                        <select name="inventario_id" onchange="this.form.submit()" class="w-full mt-1 px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-700">
                            <option value="">Todos los insumos</option>
                            @foreach($insumos as $ins)
                            <option value="{{ $ins->id }}" {{ request('inventario_id') == $ins->id ? 'selected' : '' }}>{{ $ins->nombre_insumo }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="flex items-end">
                        @if(request('categoria') || request('inventario_id'))
                        <a href="{{ route('produccion.mermas') }}" class="w-full py-2 bg-slate-200 hover:bg-slate-300 text-slate-700 font-bold rounded-xl text-xs text-center transition-all">
                            Limpiar Filtros
                        </a>
                        @endif
                    </div>
                </form>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b border-slate-100 text-[11px] uppercase tracking-wider font-black text-slate-400">
                                <th class="py-3">Fecha / Reportó</th>
                                <th class="py-3">Insumo / Producto</th>
                                <th class="py-3">Categoría / Motivo</th>
                                <th class="py-3 text-center">Cantidad</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50 text-xs font-bold text-slate-700">
                            @forelse($mermas as $merma)
                            <tr>
                                <td class="py-4">
                                    <span class="text-slate-900 block font-black">{{ $merma->created_at->format('d/m/Y H:i') }}</span>
                                    <span class="text-slate-400 text-[10px]">{{ $merma->user->usuario ?? 'Sistema' }}</span>
                                </td>
                                <td class="py-4">
                                    <span class="text-cyan-700 block font-black">{{ $merma->inventario?->nombre_insumo ?? $merma->producto?->nombreProducto ?? 'Elemento no disponible' }}</span>
                                    <span class="text-slate-400 text-[10px] uppercase">{{ $merma->etapa_proceso ?? 'General' }}</span>
                                    @if($merma->pedido)
                                        <span class="block text-[10px] text-rose-500">{{ $merma->pedido->codigo_comprobante }}</span>
                                    @endif
                                </td>
                                <td class="py-4">
                                    <span class="inline-block px-2 py-0.5 rounded text-[10px] font-black uppercase mb-1 
                                        @if($merma->categoria == 'insumo') bg-blue-100 text-blue-800 
                                        @elseif($merma->categoria == 'proceso') bg-amber-100 text-amber-800 
                                        @else bg-rose-100 text-rose-800 @endif">
                                        {{ $merma->categoria }}
                                    </span>
                                    <p class="text-slate-600 font-normal">{{ $merma->motivo }}</p>
                                </td>
                                <td class="py-4 text-center font-black text-rose-600 text-sm">
                                    -{{ $merma->cantidad }}
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="4" class="py-12 text-center text-slate-400 font-bold">
                                    No hay registros de mermas todavía.
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{-- Paginación si la hay --}}
                <div class="mt-4">
                    {{ $mermas->links() }}
                </div>
            </div>

        </div>
    </div>
</x-app-layout>
