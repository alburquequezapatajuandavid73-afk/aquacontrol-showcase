@php
    $editando = $compra->exists;
    $detallesIniciales = old('detalles', $editando
        ? $compra->detalles->map(fn ($detalle) => [
            'inventario_id' => (string) $detalle->inventario_id,
            'cantidad' => (float) $detalle->cantidad,
            'costo_total' => (float) $detalle->subtotal,
            'codigo_lote' => $detalle->codigo_lote,
            'fecha_fabricacion' => $detalle->fecha_fabricacion?->format('Y-m-d'),
            'fecha_vencimiento' => $detalle->fecha_vencimiento?->format('Y-m-d'),
        ])->values()->all()
        : [[
            'inventario_id' => '', 'cantidad' => 1, 'costo_total' => 0,
            'codigo_lote' => '', 'fecha_fabricacion' => '', 'fecha_vencimiento' => '',
        ]]);
@endphp

<x-app-layout>
    <div class="min-h-screen bg-slate-50/70 py-8" x-data="compraForm(@js($detallesIniciales))">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <header class="flex flex-col gap-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm md:flex-row md:items-center md:justify-between">
                <div>
                    <p class="text-xs font-black uppercase tracking-[0.2em] text-sky-600">Abastecimiento trazable</p>
                    <h1 class="mt-1 text-2xl font-black text-slate-900">{{ $editando ? 'Editar borrador de compra' : 'Registrar compra' }}</h1>
                    <p class="mt-1 text-sm text-slate-500">Una sola operación creará la compra, los lotes, el Kardex y el costo promedio.</p>
                </div>
                <a href="{{ route('compras.index') }}" class="btn-secondary justify-center">Volver al listado</a>
            </header>

            @if(isset($errors) && $errors->any())
                <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-semibold text-rose-800" role="alert">
                    <p class="font-black">Revisa la información ingresada:</p>
                    <ul class="mt-2 list-disc space-y-1 pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif

            <form method="POST" action="{{ $editando ? route('compras.update', $compra) : route('compras.store') }}" class="space-y-6" @submit="enviando = true">
                @csrf
                @if($editando) @method('PUT') @endif

                <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                    <div class="mb-5 flex items-center gap-3">
                        <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-sky-100 text-lg">🧾</span>
                        <div><h2 class="font-black text-slate-900">Documento y proveedor</h2><p class="text-xs text-slate-500">Identificación única de la adquisición.</p></div>
                    </div>
                    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        <label class="text-xs font-black uppercase tracking-wide text-slate-600">Proveedor
                            <select name="proveedor_id" required class="mt-2 w-full rounded-xl border-slate-300 text-sm" x-model="proveedorId">
                                <option value="">Selecciona un proveedor</option>
                                @foreach($proveedores as $proveedor)
                                    <option value="{{ $proveedor->id }}" @selected((string) old('proveedor_id', $compra->proveedor_id) === (string) $proveedor->id)>{{ $proveedor->razon_social }} · {{ $proveedor->ruc_dni }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="text-xs font-black uppercase tracking-wide text-slate-600">Comprobante
                            <select name="tipo_comprobante" class="mt-2 w-full rounded-xl border-slate-300 text-sm">
                                @foreach(['FACTURA','BOLETA','GUIA_REMISION'] as $tipo)<option @selected(old('tipo_comprobante', $compra->tipo_comprobante ?? 'FACTURA') === $tipo)>{{ $tipo }}</option>@endforeach
                            </select>
                        </label>
                        <label class="text-xs font-black uppercase tracking-wide text-slate-600">Serie y número
                            <input name="serie_numero" value="{{ old('serie_numero', $compra->serie_numero) }}" required maxlength="40" placeholder="F001-000123" class="mt-2 w-full rounded-xl border-slate-300 text-sm font-bold uppercase">
                        </label>
                        <label class="text-xs font-black uppercase tracking-wide text-slate-600">Fecha de compra
                            <input type="date" name="fecha_compra" value="{{ old('fecha_compra', $compra->fecha_compra?->format('Y-m-d') ?? now()->format('Y-m-d')) }}" required class="mt-2 w-full rounded-xl border-slate-300 text-sm">
                        </label>
                        <label class="text-xs font-black uppercase tracking-wide text-slate-600">Condición de pago
                            <select name="estado_pago" class="mt-2 w-full rounded-xl border-slate-300 text-sm">
                                <option @selected(old('estado_pago', $compra->estado_pago ?? 'PAGADO') === 'PAGADO')>PAGADO</option>
                                <option @selected(old('estado_pago', $compra->estado_pago) === 'CREDITO')>CREDITO</option>
                            </select>
                        </label>
                        <label class="text-xs font-black uppercase tracking-wide text-slate-600">IGV total (S/)
                            <input type="number" step="0.01" min="0" name="igv" x-model.number="igv" class="mt-2 w-full rounded-xl border-slate-300 text-sm text-right font-bold">
                        </label>
                    </div>
                </section>

                <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-col gap-3 border-b border-slate-100 p-6 sm:flex-row sm:items-center sm:justify-between">
                        <div><h2 class="font-black text-slate-900">Artículos y recepción</h2><p class="text-xs text-slate-500">Incluye materia prima, empaques, limpieza, EPP y mantenimiento. El lote se genera si no se informa.</p></div>
                        <button type="button" @click="agregar" class="btn-secondary justify-center">+ Agregar artículo</button>
                    </div>
                    <div class="space-y-4 p-4 sm:p-6">
                        <template x-for="(linea, indice) in lineas" :key="linea.key">
                            <article class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4">
                                <div class="mb-3 flex items-center justify-between"><span class="text-xs font-black uppercase text-slate-500">Línea <span x-text="indice + 1"></span></span><button type="button" @click="quitar(indice)" class="rounded-lg px-3 py-1 text-xs font-black text-rose-600 hover:bg-rose-50">Eliminar</button></div>
                                <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-6">
                                    <label class="text-xs font-bold text-slate-600 xl:col-span-2">Artículo
                                        <select :name="`detalles[${indice}][inventario_id]`" x-model="linea.inventario_id" required class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                                            <option value="">Selecciona</option>
                                            @foreach($insumos as $insumo)<option value="{{ $insumo->id }}" :disabled="!insumoPermitido('{{ $insumo->id }}')">{{ $insumo->categoria?->nombre ?? 'General' }} · {{ $insumo->nombre_insumo }} ({{ $insumo->unidad_medida }})</option>@endforeach
                                        </select>
                                    </label>
                                    <label class="text-xs font-bold text-slate-600">Cantidad
                                        <input type="number" min="0.001" step="0.001" :name="`detalles[${indice}][cantidad]`" x-model.number="linea.cantidad" required class="mt-1 w-full rounded-xl border-slate-300 text-right text-sm font-bold">
                                    </label>
                                    <label class="text-xs font-bold text-slate-600">Costo total sin IGV
                                        <input type="number" min="0" step="0.01" :name="`detalles[${indice}][costo_total]`" x-model.number="linea.costo_total" required class="mt-1 w-full rounded-xl border-slate-300 text-right text-sm font-bold" placeholder="0.00">
                                    </label>
                                    <label class="text-xs font-bold text-slate-600 xl:col-span-2">Código de lote del proveedor
                                        <input :name="`detalles[${indice}][codigo_lote]`" x-model="linea.codigo_lote" maxlength="80" placeholder="Opcional" class="mt-1 w-full rounded-xl border-slate-300 text-sm uppercase">
                                    </label>
                                    <label class="text-xs font-bold text-slate-600" x-show="requiereLote(linea)">Fabricación
                                        <input type="date" :name="`detalles[${indice}][fecha_fabricacion]`" x-model="linea.fecha_fabricacion" :disabled="!requiereLote(linea)" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                                    </label>
                                    <label class="text-xs font-bold text-slate-600" x-show="requiereLote(linea)">Vencimiento <span x-show="requiereVencimiento(linea)" class="text-rose-600">· obligatorio</span>
                                        <input type="date" :name="`detalles[${indice}][fecha_vencimiento]`" x-model="linea.fecha_vencimiento" :disabled="!requiereLote(linea)" :required="requiereVencimiento(linea)" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                                    </label>
                                    <div class="rounded-xl border border-sky-100 bg-sky-50 p-3 text-right xl:col-span-2"><span class="text-[10px] font-black uppercase text-sky-600">Costo por unidad</span><p class="text-lg font-black text-sky-900" x-text="monedaUnitaria(costoUnitario(linea))"></p></div>
                                    <div class="rounded-xl bg-white p-3 text-right xl:col-span-2"><span class="text-[10px] font-black uppercase text-slate-400">Importe de línea</span><p class="text-lg font-black text-slate-900" x-text="moneda(subtotalLinea(linea))"></p></div>
                                </div>
                            </article>
                        </template>
                    </div>
                </section>

                <section class="grid gap-6 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm lg:grid-cols-[1fr_320px]">
                    <label class="text-xs font-black uppercase tracking-wide text-slate-600">Observaciones
                        <textarea name="observaciones" rows="4" maxlength="1000" class="mt-2 w-full rounded-xl border-slate-300 text-sm" placeholder="Condiciones de entrega, guía o información adicional">{{ old('observaciones', $compra->observaciones) }}</textarea>
                    </label>
                    <div class="rounded-2xl bg-slate-900 p-5 text-white">
                        <div class="flex justify-between text-sm text-slate-300"><span>Subtotal</span><strong x-text="moneda(subtotal())"></strong></div>
                        <div class="mt-2 flex justify-between text-sm text-slate-300"><span>IGV</span><strong x-text="moneda(Number(igv) || 0)"></strong></div>
                        <div class="mt-4 flex justify-between border-t border-slate-700 pt-4 text-xl font-black"><span>Total</span><span x-text="moneda(total())"></span></div>
                    </div>
                </section>

                <div class="flex flex-col justify-end gap-3 sm:flex-row">
                    <button type="submit" name="estado_compra" value="BORRADOR" :disabled="enviando" class="btn-secondary justify-center px-6 py-3 disabled:opacity-60">Guardar borrador</button>
                    <button type="submit" name="estado_compra" value="RECIBIDA" :disabled="enviando" class="btn-primary justify-center px-6 py-3 disabled:opacity-60"><span x-text="enviando ? 'Procesando…' : 'Recibir y actualizar inventario'"></span></button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function compraForm(iniciales) {
            return {
                proveedorId: @js((string) old('proveedor_id', $compra->proveedor_id)),
                proveedorInsumos: @js($proveedores->mapWithKeys(fn ($proveedor) => [(string) $proveedor->id => $proveedor->insumos->pluck('id')->map(fn ($id) => (string) $id)->values()->all()])),
                metadatos: @js($insumos->mapWithKeys(fn ($insumo) => [(string) $insumo->id => ['requiere_lote' => (bool) $insumo->requiere_lote, 'requiere_vencimiento' => (bool) $insumo->requiere_vencimiento]])),
                igv: @js((float) old('igv', $compra->igv ?? 0)),
                enviando: false,
                lineas: iniciales.map((linea, indice) => ({
                    key: `${Date.now()}-${indice}`,
                    ...linea,
                    costo_total: linea.costo_total ?? ((Number(linea.cantidad) || 0) * (Number(linea.costo_unitario) || 0)),
                })),
                agregar() { this.lineas.push({ key: `${Date.now()}-${Math.random()}`, inventario_id: '', cantidad: 1, costo_total: 0, codigo_lote: '', fecha_fabricacion: '', fecha_vencimiento: '' }); },
                quitar(indice) { if (this.lineas.length > 1) this.lineas.splice(indice, 1); },
                insumoPermitido(insumoId) { const vinculados = this.proveedorInsumos[String(this.proveedorId)] || []; return vinculados.length === 0 || vinculados.includes(String(insumoId)); },
                requiereLote(linea) { return this.metadatos[String(linea.inventario_id)]?.requiere_lote ?? true; },
                requiereVencimiento(linea) { return this.metadatos[String(linea.inventario_id)]?.requiere_vencimiento ?? false; },
                subtotalLinea(linea) { return Number(linea.costo_total) || 0; },
                costoUnitario(linea) { const cantidad = Number(linea.cantidad) || 0; return cantidad > 0 ? this.subtotalLinea(linea) / cantidad : 0; },
                subtotal() { return this.lineas.reduce((total, linea) => total + this.subtotalLinea(linea), 0); },
                total() { return this.subtotal() + (Number(this.igv) || 0); },
                moneda(valor) { return `S/ ${Number(valor || 0).toFixed(2)}`; },
                monedaUnitaria(valor) { return `S/ ${Number(valor || 0).toFixed(4)}`; }
            };
        }
    </script>
</x-app-layout>
