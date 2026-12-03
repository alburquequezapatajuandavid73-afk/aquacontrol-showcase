<x-app-layout>
    <div class="min-h-screen bg-slate-50/70 py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            @php
                $saldo = (float) $lote->saldo_actual;
                $estaVencido = $saldo > 0 && $lote->fecha_vencimiento?->isPast();
                $estadoVisual = $estaVencido ? 'VENCIDO' : $lote->estado;
                $valorSaldo = $saldo * (float) $lote->costo_unitario;
            @endphp

            <header class="flex flex-col gap-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm md:flex-row md:items-center md:justify-between">
                <div>
                    <a href="{{ route('produccion.lotesProducto.index') }}" class="text-xs font-black text-sky-700">← Lotes de producto</a>
                    <h1 class="mt-2 text-2xl font-black text-slate-900">{{ $lote->codigo_lote }}</h1>
                    <p class="text-sm text-slate-500">{{ $lote->producto?->nombreProducto ?? 'Producto inexistente' }} · Origen {{ $lote->origen }}</p>
                </div>
                <x-erp.status-badge :status="strtolower($estadoVisual)" :label="$estadoVisual" />
            </header>

            <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <x-erp.metric-card label="Saldo del lote" :value="number_format($saldo, 3).' '.($lote->producto?->unidad_medida ?? '')" tone="emerald" />
                <x-erp.metric-card label="Cantidad inicial" :value="number_format((float) $lote->cantidad_inicial, 3)" tone="sky" />
                <x-erp.metric-card label="Costo unitario" :value="'S/ '.number_format((float) $lote->costo_unitario, 4)" tone="violet" />
                <x-erp.metric-card label="Valor del saldo" :value="'S/ '.number_format($valorSaldo, 2)" tone="amber" />
            </section>

            <section class="grid gap-4 md:grid-cols-2">
                <article class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 class="font-black text-slate-900">Datos del lote</h2>
                    <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                        <div><dt class="text-xs font-bold uppercase text-slate-400">Fecha de producción</dt><dd class="font-semibold text-slate-800">{{ $lote->fecha_produccion?->format('d/m/Y') ?? '—' }}</dd></div>
                        <div><dt class="text-xs font-bold uppercase text-slate-400">Vencimiento</dt><dd class="font-semibold {{ $estaVencido ? 'text-rose-700' : 'text-slate-800' }}">{{ $lote->fecha_vencimiento?->format('d/m/Y') ?? 'Sin vencimiento' }}</dd></div>
                        <div><dt class="text-xs font-bold uppercase text-slate-400">Stock actual del producto</dt><dd class="font-semibold text-slate-800">{{ number_format((float) ($lote->producto?->stock ?? 0), 3) }} {{ $lote->producto?->unidad_medida }}</dd></div>
                        <div><dt class="text-xs font-bold uppercase text-slate-400">Costo promedio del producto</dt><dd class="font-semibold text-slate-800">S/ {{ number_format((float) ($lote->producto?->costo_promedio ?? 0), 4) }}</dd></div>
                    </dl>
                </article>

                <article class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 class="font-black text-slate-900">Orden de producción</h2>
                    @if($lote->produccion)
                        <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                            <div><dt class="text-xs font-bold uppercase text-slate-400">Corrida</dt><dd class="font-semibold text-slate-800">{{ $lote->produccion->lote_codigo }}</dd></div>
                            <div><dt class="text-xs font-bold uppercase text-slate-400">Estado</dt><dd class="font-semibold text-slate-800">{{ $lote->produccion->estado }}</dd></div>
                            <div><dt class="text-xs font-bold uppercase text-slate-400">Producido</dt><dd class="font-semibold text-slate-800">{{ number_format((float) $lote->produccion->cantidad_producida, 3) }}</dd></div>
                            <div><dt class="text-xs font-bold uppercase text-slate-400">Costo total</dt><dd class="font-semibold text-slate-800">S/ {{ number_format((float) $lote->produccion->costo_total, 2) }}</dd></div>
                            <div><dt class="text-xs font-bold uppercase text-slate-400">Responsable</dt><dd class="font-semibold text-slate-800">{{ $lote->produccion->usuario?->usuario ?? 'No disponible' }}</dd></div>
                            <div><dt class="text-xs font-bold uppercase text-slate-400">Registrada</dt><dd class="font-semibold text-slate-800">{{ $lote->produccion->created_at?->format('d/m/Y H:i') ?? '—' }}</dd></div>
                        </dl>
                    @else
                        <p class="mt-4 text-sm text-slate-500">Este lote no proviene de una corrida de producción (saldo inicial o ajuste).</p>
                    @endif
                </article>
            </section>

            @if($lote->produccion?->detalles?->isNotEmpty())
                <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 p-6">
                        <h2 class="font-black text-slate-900">Insumos consumidos en la corrida</h2>
                        <p class="text-xs text-slate-500">Consumos que formaron el costo de este lote.</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[700px] text-left text-sm">
                            <thead class="bg-slate-50 text-[10px] font-black uppercase text-slate-500">
                                <tr>
                                    <th class="p-4">Insumo</th>
                                    <th class="p-4 text-right">Requerido</th>
                                    <th class="p-4 text-right">Consumido</th>
                                    <th class="p-4 text-right">Costo unit.</th>
                                    <th class="p-4 text-right">Costo total</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($lote->produccion->detalles as $detalle)
                                    <tr>
                                        <td class="p-4 font-semibold text-slate-800">{{ $detalle->inventario?->nombre_insumo ?? 'Insumo inexistente' }}</td>
                                        <td class="p-4 text-right">{{ number_format((float) $detalle->cantidad_requerida, 3) }} {{ $detalle->inventario?->unidad_medida }}</td>
                                        <td class="p-4 text-right">{{ number_format((float) $detalle->cantidad_consumida, 3) }}</td>
                                        <td class="p-4 text-right">S/ {{ number_format((float) $detalle->costo_unitario, 4) }}</td>
                                        <td class="p-4 text-right font-bold">S/ {{ number_format((float) $detalle->costo_total, 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif

            <section class="grid gap-6 xl:grid-cols-2">
                <article class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 p-6">
                        <h2 class="font-black text-slate-900">Pedidos despachados</h2>
                        <p class="text-xs text-slate-500">Líneas de pedido que consumieron este lote.</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[520px] text-left text-sm">
                            <thead class="bg-slate-50 text-[10px] font-black uppercase text-slate-500">
                                <tr><th class="p-4">Pedido</th><th class="p-4">Cliente</th><th class="p-4 text-right">Cantidad</th><th class="p-4">Estado</th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse($pedidos as $detalle)
                                    <tr>
                                        <td class="p-4 font-semibold text-slate-800">{{ $detalle->pedido?->codigo_comprobante ?? 'Pedido #'.$detalle->pedido_id }}</td>
                                        <td class="p-4 text-slate-600">{{ $detalle->pedido?->cliente?->nombre ?? '—' }}</td>
                                        <td class="p-4 text-right font-bold">{{ number_format((float) $detalle->cantidad, 3) }}</td>
                                        <td class="p-4 text-xs font-semibold text-slate-600">{{ $detalle->pedido?->estado_entrega ?? '—' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="p-8 text-center text-sm text-slate-500">Sin pedidos vinculados.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </article>

                <article class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 p-6">
                        <h2 class="font-black text-slate-900">Ventas cobradas</h2>
                        <p class="text-xs text-slate-500">Líneas de venta que consumieron este lote.</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[520px] text-left text-sm">
                            <thead class="bg-slate-50 text-[10px] font-black uppercase text-slate-500">
                                <tr><th class="p-4">Venta</th><th class="p-4">Cliente</th><th class="p-4 text-right">Cantidad</th><th class="p-4 text-right">Total venta</th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse($ventas as $detalle)
                                    <tr>
                                        <td class="p-4 font-semibold text-slate-800">#{{ $detalle->venta_id }}</td>
                                        <td class="p-4 text-slate-600">{{ $detalle->venta?->cliente?->nombre ?? '—' }}</td>
                                        <td class="p-4 text-right font-bold">{{ number_format((float) $detalle->cantidad, 3) }}</td>
                                        <td class="p-4 text-right font-bold">S/ {{ number_format((float) ($detalle->venta?->total ?? 0), 2) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="p-8 text-center text-sm text-slate-500">Sin ventas vinculadas.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </article>

                <article class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 p-6">
                        <h2 class="font-black text-slate-900">Mermas</h2>
                        <p class="text-xs text-slate-500">Pérdidas registradas contra este lote.</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[520px] text-left text-sm">
                            <thead class="bg-slate-50 text-[10px] font-black uppercase text-slate-500">
                                <tr><th class="p-4">Motivo</th><th class="p-4 text-right">Cantidad</th><th class="p-4 text-right">Costo</th><th class="p-4">Responsable</th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse($mermas as $merma)
                                    <tr>
                                        <td class="p-4 font-semibold text-slate-800">{{ $merma->motivo }}</td>
                                        <td class="p-4 text-right font-bold">{{ number_format((float) $merma->cantidad, 3) }}</td>
                                        <td class="p-4 text-right">S/ {{ number_format((float) $merma->costo_total, 2) }}</td>
                                        <td class="p-4 text-xs text-slate-600">{{ $merma->user?->usuario ?? '—' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="p-8 text-center text-sm text-slate-500">Sin mermas vinculadas.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </article>

                <article class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 p-6">
                        <h2 class="font-black text-slate-900">Movimientos de Kardex</h2>
                        <p class="text-xs text-slate-500">Asientos inmutables que tocaron este lote.</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[560px] text-left text-sm">
                            <thead class="bg-slate-50 text-[10px] font-black uppercase text-slate-500">
                                <tr><th class="p-4">Fecha</th><th class="p-4">Movimiento</th><th class="p-4 text-right">Cantidad</th><th class="p-4 text-right">Stock</th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse($movimientos as $movimiento)
                                    <tr>
                                        <td class="p-4 text-xs font-semibold text-slate-600">{{ $movimiento->created_at?->format('d/m/Y H:i') }}</td>
                                        <td class="p-4">
                                            <strong class="block text-xs uppercase text-slate-700">{{ $movimiento->tipo_movimiento }} · {{ $movimiento->categoria_movimiento }}</strong>
                                            <span class="text-xs text-slate-500">{{ $movimiento->concepto }}</span>
                                        </td>
                                        <td class="p-4 text-right font-bold">{{ number_format((float) $movimiento->cantidad, 3) }}</td>
                                        <td class="p-4 text-right text-xs">{{ number_format((float) $movimiento->stock_anterior, 3) }} → {{ number_format((float) $movimiento->stock_posterior, 3) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="p-8 text-center text-sm text-slate-500">Sin movimientos vinculados.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </article>
            </section>
        </div>
    </div>
</x-app-layout>
