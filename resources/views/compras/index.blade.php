<x-app-layout>
    <div class="min-h-screen bg-slate-50/70 py-8" x-data="{ anularId: null, motivo: '', enviando: false }">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <header class="flex flex-col gap-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm md:flex-row md:items-center md:justify-between">
                <div><p class="text-xs font-black uppercase tracking-[0.2em] text-sky-600">Abastecimiento</p><h1 class="mt-1 text-2xl font-black text-slate-900">Compras y recepción de lotes</h1><p class="mt-1 text-sm text-slate-500">La recepción es la única operación que incrementa materias primas.</p></div>
                <div class="flex flex-wrap gap-2"><a href="{{ route('proveedores.index') }}" class="btn-secondary justify-center">Gestionar proveedores</a><a href="{{ route('compras.create') }}" class="btn-primary justify-center">+ Nueva compra</a></div>
            </header>

            @if(isset($errors) && $errors->any())<div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-bold text-rose-800">{{ $errors->first() }}</div>@endif

            <form method="GET" class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm md:grid-cols-[1fr_220px_auto]">
                <input name="search" value="{{ $search }}" placeholder="Buscar proveedor, RUC/DNI o comprobante…" class="rounded-xl border-slate-300 text-sm">
                <select name="estado" class="rounded-xl border-slate-300 text-sm">
                    <option value="">Todos los estados</option>
                    @foreach(['BORRADOR','RECIBIDA','ANULADA'] as $opcion)<option value="{{ $opcion }}" @selected($estado === $opcion)>{{ $opcion }}</option>@endforeach
                </select>
                <button class="btn-secondary justify-center">Filtrar</button>
            </form>

            <div class="space-y-4">
                @forelse($compras as $compra)
                    @php
                        $color = match($compra->estado_compra) { 'RECIBIDA' => 'bg-emerald-100 text-emerald-800', 'ANULADA' => 'bg-rose-100 text-rose-800', default => 'bg-amber-100 text-amber-800' };
                    @endphp
                    <article class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
                        <div class="flex flex-col gap-5 xl:flex-row xl:items-start xl:justify-between">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2"><span class="rounded-full px-3 py-1 text-[10px] font-black {{ $color }}">{{ \App\Support\EtiquetaOperacion::de($compra->estado_compra) }}</span><span class="text-xs font-bold text-slate-400">#{{ $compra->id }} · {{ $compra->fecha_compra->format('d/m/Y') }}</span></div>
                                <h2 class="mt-2 text-lg font-black text-slate-900">{{ $compra->proveedor->razon_social }}</h2>
                                <p class="text-sm text-slate-500">{{ \App\Support\EtiquetaOperacion::de($compra->tipo_comprobante) }} {{ $compra->serie_numero }} · {{ \App\Support\EtiquetaOperacion::de($compra->estado_pago) }}</p>
                                <div class="mt-4 flex flex-wrap gap-2">
                                    @foreach($compra->detalles as $detalle)
                                        <span class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-700"><strong>{{ $detalle->inventario->nombre_insumo }}</strong> · {{ number_format((float) $detalle->cantidad, 3) }} {{ $detalle->inventario->unidad_medida }} @if($detalle->lote)<span class="block text-[10px] text-sky-700">Lote {{ $detalle->lote->codigo_lote }} · saldo {{ number_format((float) $detalle->lote->saldo_actual, 3) }}</span>@endif</span>
                                    @endforeach
                                </div>
                            </div>
                            <div class="w-full rounded-2xl bg-slate-50 p-4 xl:w-64">
                                <div class="flex justify-between text-xs text-slate-500"><span>Total</span><strong class="text-base text-slate-900">S/ {{ number_format((float) $compra->total, 2) }}</strong></div>
                                <p class="mt-2 text-[10px] font-semibold text-slate-500">Registró: {{ $compra->usuario?->usuario ?? 'Usuario no disponible' }}</p>
                                @if($compra->recibidoPor)<p class="text-[10px] font-semibold text-slate-500">Recibió: {{ $compra->recibidoPor->usuario }}</p>@endif
                                <div class="mt-4 grid gap-2">
                                    @if($compra->estado_compra === 'BORRADOR')
                                        <a href="{{ route('compras.edit', $compra) }}" class="btn-secondary justify-center text-xs">Editar</a>
                                        <form method="POST" action="{{ route('compras.recepcionar', $compra) }}" onsubmit="return confirm('¿Confirmas la recepción? Se crearán lotes y movimientos de Kardex.');">@csrf<button class="btn-primary w-full justify-center text-xs">Recibir compra</button></form>
                                    @endif
                                    @if($compra->estado_compra !== 'ANULADA')
                                        <button type="button" @click="anularId = {{ $compra->id }}; motivo = ''" class="rounded-xl px-3 py-2 text-xs font-black text-rose-700 hover:bg-rose-50">Anular</button>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="rounded-3xl border border-dashed border-slate-300 bg-white p-12 text-center"><p class="font-black text-slate-700">No hay compras para los filtros seleccionados.</p></div>
                @endforelse
            </div>
            {{ $compras->links() }}
        </div>

        <div x-cloak x-show="anularId" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4" @keydown.escape.window="anularId = null">
            <div class="w-full max-w-md rounded-3xl bg-white p-6 shadow-2xl" @click.outside="anularId = null">
                <h2 class="text-lg font-black text-slate-900">Anular compra</h2>
                <p class="mt-1 text-xs text-slate-500">Si fue recibida, solo se revertirá cuando ningún lote haya sido consumido.</p>
                <form method="POST" :action="`{{ url('/compras') }}/${anularId}/anular`" class="mt-4 space-y-4" @submit="enviando = true">
                    @csrf
                    <textarea name="motivo" x-model="motivo" minlength="10" maxlength="500" required rows="4" class="w-full rounded-xl border-slate-300 text-sm" placeholder="Justificación obligatoria (mínimo 10 caracteres)"></textarea>
                    <div class="grid grid-cols-2 gap-3"><button type="button" @click="anularId = null" class="btn-secondary justify-center">Cancelar</button><button :disabled="enviando" class="rounded-xl bg-rose-600 px-4 py-2 text-sm font-black text-white disabled:opacity-60">Confirmar anulación</button></div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
