<section x-show="pasoActual === 4" x-cloak x-transition class="space-y-5">
    <div>
        <span class="text-[10px] font-black uppercase tracking-[.18em] text-indigo-700">Paso 4 · Pago y confirmación</span>
        <h3 class="mt-1 text-lg font-black text-slate-900" x-text="canalDespacho === 'planta' ? 'Cobro y despacho' : 'Condición de pago y planificación'"></h3>
        <p class="mt-1 text-xs font-semibold text-slate-500">Define el documento, su formato y el medio de pago antes de confirmar.</p>
    </div>
    <div class="space-y-4 rounded-2xl border border-blue-100 bg-blue-50/50 p-5 lg:col-span-2">
        <div>
            <label for="metodo_pago_pos" class="block text-[10px] font-black uppercase tracking-wider text-blue-700">Método de pago</label>
            <p class="mt-1 text-xs font-semibold text-slate-500" x-text="canalDespacho === 'planta' ? 'Se registrará junto con el movimiento de caja.' : 'Quedará asociado al pedido hasta completar la entrega.'"></p>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <select id="metodo_pago_pos" name="metodoPago" x-model="metodoPago" @change="if (metodoPago === 'EFECTIVO' || metodoPago === 'CREDITO') nroOperacionPago = ''" required class="w-full rounded-xl border-blue-100 bg-white px-4 py-3 text-sm font-bold text-slate-700 focus:border-blue-500 focus:ring-blue-100">
                <option value="EFECTIVO">Efectivo</option>
                <option value="YAPE">Yape</option>
                <option value="PLIN">Plin</option>
                <option value="TRANSFERENCIA">Transferencia bancaria</option>
                <option value="CREDITO">Crédito</option>
            </select>
            <div x-cloak x-show="['YAPE', 'PLIN', 'TRANSFERENCIA'].includes(metodoPago)" x-transition>
                <label for="nro_operacion_pago" class="mb-1 block text-[10px] font-black uppercase tracking-wider text-slate-500">Operación / referencia</label>
                <input id="nro_operacion_pago" name="nro_operacion_pago" type="text" minlength="3" maxlength="32" pattern="[A-Za-z0-9-]+"
                    x-model="nroOperacionPago"
                    @input="nroOperacionPago = $event.target.value.toUpperCase().replace(/[^A-Z0-9-]/g, '')"
                    :required="['YAPE', 'PLIN', 'TRANSFERENCIA'].includes(metodoPago)"
                    :disabled="metodoPago === 'EFECTIVO' || metodoPago === 'CREDITO'"
                    placeholder="Ej. OP-458712" class="w-full rounded-xl border-blue-100 bg-white px-4 py-3 text-sm font-bold text-slate-700 placeholder:text-slate-400 focus:border-blue-500 focus:ring-blue-100">
            </div>
        </div>
    </div>
    <div class="grid gap-5 lg:grid-cols-2">
        <div class="space-y-3 rounded-2xl border border-slate-200 bg-slate-50/70 p-5">
            <div>
                <span class="block text-[10px] font-black uppercase tracking-wider text-slate-500">Tipo de comprobante</span>
                <p class="mt-1 text-xs font-semibold text-slate-500">Documento solicitado por el cliente.</p>
            </div>
            <div class="grid gap-2">
                @foreach($tiposComprobante as $tipo)
                <button type="button"
                    @if($tipo['habilitado']) @click="tipoComprobante = @js($tipo['codigo'])" @else disabled @endif
                    class="flex items-center justify-between gap-3 rounded-xl border bg-white px-4 py-3 text-left transition disabled:cursor-not-allowed"
                    :class="tipoComprobante === @js($tipo['codigo'])
                            ? 'border-indigo-500 ring-2 ring-indigo-100'
                            : 'border-slate-200 opacity-70'">
                    <span>
                        <span class="block text-sm font-black text-slate-800">{{ $tipo['nombre'] }}</span>
                        <span class="mt-0.5 block text-[11px] font-semibold text-slate-500">{{ $tipo['descripcion'] }}</span>
                    </span>
                    <span class="shrink-0 rounded-full px-2 py-1 text-[9px] font-black uppercase {{ $tipo['habilitado'] ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">
                        {{ $tipo['habilitado'] ? 'Disponible' : 'Próximamente' }}
                    </span>
                </button>
                @endforeach
            </div>
            <input type="hidden" name="tipo_comprobante" :value="tipoComprobante">
        </div>

        <div class="space-y-3 rounded-2xl border border-slate-200 bg-slate-50/70 p-5">
            <div>
                <span class="block text-[10px] font-black uppercase tracking-wider text-slate-500">Formato de salida</span>
                <p class="mt-1 text-xs font-semibold text-slate-500">La presentación no cambia el tipo documental.</p>
            </div>
            <div class="grid gap-2">
                @foreach($formatosComprobante as $formato)
                <button type="button"
                    @if($formato['habilitado']) @click="formatoComprobante = @js($formato['codigo'])" @else disabled @endif
                    class="flex items-center justify-between gap-3 rounded-xl border bg-white px-4 py-3 text-left transition disabled:cursor-not-allowed"
                    :class="formatoComprobante === @js($formato['codigo'])
                            ? 'border-cyan-500 ring-2 ring-cyan-100'
                            : 'border-slate-200 opacity-70'">
                    <span>
                        <span class="block text-sm font-black text-slate-800">{{ $formato['nombre'] }}</span>
                        <span class="mt-0.5 block text-[11px] font-semibold text-slate-500">{{ $formato['descripcion'] }}</span>
                    </span>
                    <span class="shrink-0 rounded-full px-2 py-1 text-[9px] font-black uppercase {{ $formato['habilitado'] ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">
                        {{ $formato['habilitado'] ? 'Disponible' : 'Próximamente' }}
                    </span>
                </button>
                @endforeach
            </div>
            <input type="hidden" name="formato_comprobante" :value="formatoComprobante">
        </div>


    </div>
</section>