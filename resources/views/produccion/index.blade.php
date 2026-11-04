<x-app-layout>
    <div class="py-12 bg-slate-50/50 min-h-screen">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8">


            @if($errors->has('produccion') || $errors->has('error'))
            <div class="bg-amber-50 border border-amber-200 text-amber-800 p-4 rounded-2xl font-bold text-sm mb-6 flex items-center gap-2 shadow-sm">
                <span>⚠️</span> {{ $errors->first('produccion') ?: $errors->first('error') }}
            </div>
            @endif

            {{-- Terminal de Operaciones --}}
            <div class="bg-white border border-slate-200 rounded-[2.5rem] p-8 shadow-2xl shadow-slate-100/60 relative overflow-hidden">
                <div class="absolute top-0 left-0 right-0 h-2 bg-gradient-to-r from-cyan-500 to-blue-600"></div>

                <div class="space-y-6">
                    <div class="border-b border-slate-100 pb-4">
                        <h4 class="text-xl font-black text-slate-900 tracking-tight flex items-center gap-2">
                            ⚙️ Terminal de Control: Procesos y Mantenimiento de Productos
                        </h4>
                        <p class="text-xs text-slate-400 font-bold uppercase tracking-wider mt-1">
                            Abastecimiento de stock y registro de operaciones en planta por categorías
                        </p>
                    </div>

                    {{-- Formulario Conectado a 'inventarios.abastecer' --}}
                    <form action="{{ route('inventarios.abastecer') }}" method="POST" class="space-y-8">
                        @csrf

                        <span class="text-[10px] font-black uppercase text-slate-400 tracking-widest block">Distribución de productos por categoría y racks:</span>

                        {{-- Iteramos sobre las Categorías que contienen productos --}}
                        <div class="space-y-6">
                            @foreach($categorias as $categoria)
                                {{-- Validamos que la categoría tenga productos registrados para no mostrar bloques vacíos --}}
                                @if($categoria->productos->isNotEmpty())
                                <div class="bg-slate-50/70 border border-slate-200/80 rounded-3xl p-5 space-y-4 shadow-sm">
                                    
                                    {{-- Cabecera de la Categoría --}}
                                    <div class="flex items-center justify-between border-b border-slate-200/60 pb-3 px-1">
                                        <div class="flex items-center gap-2.5">
                                            <span class="px-2.5 py-1 bg-cyan-100 text-cyan-800 rounded-lg text-[10px] font-black uppercase tracking-wider">
                                                {{ $categoria->nombre }}
                                            </span>
                                            
                                        </div>
                                    </div>

                                    {{-- Productos de esta Categoría --}}
                                    <div class="space-y-3">
                                        @foreach($categoria->productos as $prod)
                                        @php
                                            $insumosReutilizables = $prod->insumos->where('es_reutilizable', true);
                                        @endphp

                                        <div class="bg-white p-4 rounded-2xl border border-slate-200/60 shadow-sm flex flex-col gap-3"
                                            x-data="{ cantidad: 0, tieneReutilizables: {{ $insumosReutilizables->isNotEmpty() ? 'true' : 'false' }} }">

                                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                                <div>
                                                    <h5 class="text-sm font-black text-slate-800">{{ $prod->nombreProducto }}</h5>
                                                    <p class="text-[10px] font-bold text-slate-400 uppercase mt-0.5">Stock actual en sistema: <span class="text-slate-600 font-black">{{ $prod->stock }}</span> {{ $prod->unidad_medida ?? 'und' }}</p>
                                                </div>

                                                {{-- Input numérico principal del Producto --}}
                                                <div class="w-full sm:w-36">
                                                    <input type="number"
                                                        name="productos[{{ $prod->id }}][cantidad]"
                                                        min="0"
                                                        x-model.number="cantidad"
                                                        class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-center text-sm font-black text-slate-800 focus:ring-2 focus:ring-cyan-500/20 focus:outline-none">
                                                </div>
                                            </div>

                                            {{-- Desglose por Insumo Reutilizable / Componente --}}
                                            <div x-show="tieneReutilizables && cantidad > 0" x-transition class="mt-2 space-y-2">
                                                <div class="p-3 bg-emerald-50/60 border border-emerald-100 rounded-xl space-y-3">
                                                    <div>
                                                        <span class="text-[11px] font-black text-emerald-800 uppercase block">♻️ Componentes / Materiales Recuperados o Reutilizados</span>
                                                        <span class="text-[9px] text-emerald-600 font-medium leading-tight block mt-0.5">
                                                            Indica la cantidad de piezas o insumos recuperados en este proceso:
                                                        </span>
                                                    </div>

                                                    <div class="space-y-2 divide-y divide-emerald-100/60">
                                                        @foreach($insumosReutilizables as $insumo)
                                                        <div class="pt-2 first:pt-0 flex flex-col sm:flex-row sm:items-center justify-between gap-2"
                                                            x-data="{ reutilizado: 0 }">
                                                            <div class="flex items-center gap-2">
                                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                                                <span class="text-xs font-bold text-slate-700">
                                                                    {{ $insumo->nombre_insumo }}
                                                                </span>
                                                            </div>

                                                            <div class="w-full sm:w-32 flex items-center gap-1">
                                                                <input type="number"
                                                                    name="productos[{{ $prod->id }}][insumos_reutilizados][{{ $insumo->id }}]"
                                                                    min="0"
                                                                    :max="cantidad"
                                                                    x-model.number="reutilizado"
                                                                    class="w-full bg-white border border-emerald-200 rounded-lg px-2 py-1 text-center text-xs font-bold text-slate-800 focus:ring-1 focus:ring-emerald-500 focus:outline-none">
                                                                <span class="text-[10px] font-bold text-emerald-700">und</span>
                                                            </div>
                                                        </div>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            </div>

                                            <details x-show="cantidad > 0" class="rounded-xl border border-rose-100 bg-rose-50/40 p-3">
                                                <summary class="cursor-pointer text-[11px] font-black text-rose-800">Registrar mermas de esta tirada</summary>
                                                <div class="mt-3 space-y-2">
                                                    @foreach($prod->insumos as $indice => $insumo)
                                                    <div class="grid grid-cols-12 gap-2 items-center">
                                                        <input type="hidden" name="productos[{{ $prod->id }}][mermas][{{ $indice }}][inventario_id]" value="{{ $insumo->id }}">
                                                        <span class="col-span-4 text-xs font-bold">{{ $insumo->nombre_insumo }}</span>
                                                        <input class="col-span-2 rounded-lg text-xs" type="number" min="0" step="0.01" value="0" name="productos[{{ $prod->id }}][mermas][{{ $indice }}][cantidad]" placeholder="Cant.">
                                                        <input class="col-span-6 rounded-lg text-xs" name="productos[{{ $prod->id }}][mermas][{{ $indice }}][motivo]" placeholder="Motivo (rotura, fisura, descarte…)">
                                                    </div>
                                                    @endforeach
                                                </div>
                                            </details>

                                        </div>
                                        @endforeach
                                    </div>

                                </div>
                                @endif
                            @endforeach
                        </div>

                        {{-- Campo de Observaciones Generales --}}
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3 rounded-2xl bg-cyan-50 p-4 border border-cyan-100">
                            <label class="text-xs font-black">pH medido<input type="number" step="0.01" min="0" max="14" name="ph_medido" class="mt-1 w-full rounded-xl"></label>
                            <label class="text-xs font-black">TDS (ppm)<input type="number" step="0.01" min="0" name="ppm_tds" class="mt-1 w-full rounded-xl"></label>
                            <label class="text-xs font-black">Turbidez (NTU)<input type="number" step="0.001" min="0" name="turbidez_ntu" class="mt-1 w-full rounded-xl"></label>
                        </div>

                        <div class="space-y-2 pt-2">
                            <label class="block text-xs font-black uppercase text-slate-700 tracking-wider">
                                Observaciones de la Operación / Mantenimiento (Opcional)
                            </label>
                            <textarea name="observaciones" rows="2" placeholder="Ej. Cambio de llaves, revisión de sellos, lote verificado..."
                                class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-3 text-xs text-slate-800 focus:ring-2 focus:ring-cyan-500/20 focus:outline-none resize-none"></textarea>
                        </div>

                        {{-- Panel Industrial --}}
                        <div class="bg-slate-900 border border-slate-950 p-4 rounded-2xl text-white">
                            <span class="text-[9px] font-black text-cyan-400 uppercase tracking-wider block">Auditoría Transaccional Activa</span>
                            <p class="text-xs text-slate-300 font-medium mt-1">Al procesar, se registrarán las existencias y los componentes descontados o recuperados conforme a los parámetros definidos.</p>
                        </div>

                        <div class="pt-4 border-t border-slate-100">
                            <button type="submit" class="w-full bg-gradient-to-r from-cyan-600 to-blue-600 hover:from-cyan-700 hover:to-blue-700 text-white font-black text-xs uppercase tracking-widest py-4 rounded-xl transition-all shadow-xl flex items-center justify-center gap-2 cursor-pointer">
                                Ejecutar Orden de Producción / Proceso
                            </button>
                        </div>
                    </form>
                </div>
            </div>

        </div>
    </div>
</x-app-layout>
