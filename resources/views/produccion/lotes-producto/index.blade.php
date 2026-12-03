<x-app-layout>
    <div class="min-h-screen bg-slate-50/70 py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <header class="flex flex-col gap-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm md:flex-row md:items-center md:justify-between">
                <div>
                    <a href="{{ route('produccion.index') }}" class="text-xs font-black text-sky-700">← Producción</a>
                    <h1 class="mt-2 text-2xl font-black text-slate-900">Lotes de producto terminado</h1>
                    <p class="text-sm text-slate-500">Saldos, vencimientos, conciliación con stock y trazabilidad hacia pedidos, ventas y mermas.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('produccion.materiaprima') }}" class="btn-secondary justify-center">Insumos</a>
                    <a href="{{ route('inventarios.historial') }}" class="btn-secondary justify-center">Kardex</a>
                </div>
            </header>

            <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <x-erp.metric-card label="Saldo trazado en lotes" :value="number_format($saldoLotes, 3)" tone="emerald" :detail="$totalLotes.' lote(s) registrados'" />
                <x-erp.metric-card label="Stock total de productos" :value="number_format($stockProductos, 3)" tone="sky" detail="Autoridad de disponibilidad: productos.stock" />
                <x-erp.metric-card label="Lotes vencidos" :value="$lotesVencidos" tone="rose" :detail="$productosConVidaUtil === 0 ? 'Sin vencimiento configurado' : 'Con saldo y fecha anterior a hoy'" />
                <x-erp.metric-card label="Por vencer" :value="$lotesPorVencer" tone="amber" :detail="$productosConVidaUtil === 0 ? 'Sin vencimiento configurado' : 'Próximos '.$diasAlerta.' día(s)'" />
            </section>

            @if($productosConVidaUtil === 0)
                <div class="rounded-2xl border border-slate-200 bg-white px-4 py-3 text-xs font-semibold text-slate-600">
                    <i class="fas fa-circle-info mr-1 text-sky-600"></i>
                    Ningún producto tiene vida útil configurada. Asígnala en la ficha del producto (Editar producto → Vida útil) y los nuevos lotes nacerán con fecha de vencimiento.
                </div>
            @endif

            @if(abs($stockProductos - $saldoLotes) > 0.001)
                <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm font-bold text-amber-900">
                    Diferencia global de {{ number_format($stockProductos - $saldoLotes, 3) }} entre stock de productos y saldo de lotes.
                    Es esperable mientras exista stock histórico sin lote. Para regularizarlo, ejecuta
                    <code class="rounded bg-white/70 px-1.5 py-0.5 text-[11px]">php artisan inventario:saldo-inicial-producto --apply</code>
                    y se creará el lote virtual SALDO INICIAL por producto.
                </div>
            @endif

            <form method="GET" class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 md:grid-cols-2 xl:grid-cols-6">
                <label class="text-xs font-bold text-slate-600 xl:col-span-2">Buscar
                    <input type="search" name="search" value="{{ $filtros['search'] ?? '' }}" placeholder="Código de lote o producto" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                </label>
                <label class="text-xs font-bold text-slate-600">Producto
                    <select name="producto_id" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                        <option value="">Todos</option>
                        @foreach($productos as $producto)
                            <option value="{{ $producto->id }}" @selected((string) ($filtros['producto_id'] ?? '') === (string) $producto->id)>{{ $producto->nombreProducto }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-xs font-bold text-slate-600">Estado
                    <select name="estado" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                        <option value="">Todos</option>
                        @foreach(['DISPONIBLE', 'AGOTADO', 'VENCIDO', 'ANULADO'] as $opcion)
                            <option value="{{ $opcion }}" @selected(($filtros['estado'] ?? '') === $opcion)>{{ $opcion }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-xs font-bold text-slate-600">Origen
                    <select name="origen" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                        <option value="">Todos</option>
                        @foreach(['PRODUCCION' => 'Producción', 'SALDO_INICIAL' => 'Saldo inicial', 'AJUSTE' => 'Ajuste'] as $valor => $etiqueta)
                            <option value="{{ $valor }}" @selected(($filtros['origen'] ?? '') === $valor)>{{ $etiqueta }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-xs font-bold text-slate-600">Vencimiento
                    <select name="vencimiento" class="mt-1 w-full rounded-xl border-slate-300 text-sm">
                        <option value="">Todos</option>
                        <option value="vigentes" @selected(($filtros['vencimiento'] ?? '') === 'vigentes')>Vigentes</option>
                        <option value="por_vencer" @selected(($filtros['vencimiento'] ?? '') === 'por_vencer')>Por vencer</option>
                        <option value="vencidos" @selected(($filtros['vencimiento'] ?? '') === 'vencidos')>Vencidos</option>
                        <option value="sin_vencimiento" @selected(($filtros['vencimiento'] ?? '') === 'sin_vencimiento')>Sin vencimiento</option>
                    </select>
                </label>
                <div class="flex items-end gap-2 xl:col-span-2">
                    <button class="btn-primary justify-center">Filtrar</button>
                    <a href="{{ route('produccion.lotesProducto.index') }}" class="btn-secondary justify-center">Limpiar</a>
                </div>
            </form>

            <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1150px] text-left text-sm">
                        <thead class="bg-slate-900 text-[10px] font-black uppercase tracking-wider text-slate-300">
                            <tr>
                                <th class="p-4">Lote</th>
                                <th class="p-4">Producto</th>
                                <th class="p-4">Origen</th>
                                <th class="p-4">Producción</th>
                                <th class="p-4">Vencimiento</th>
                                <th class="p-4 text-right">Inicial</th>
                                <th class="p-4 text-right">Saldo</th>
                                <th class="p-4 text-right">Costo unit.</th>
                                <th class="p-4 text-center">Trazabilidad</th>
                                <th class="p-4">Estado</th>
                                <th class="p-4"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($lotes as $lote)
                                @php
                                    $saldo = (float) $lote->saldo_actual;
                                    $estaVencido = $saldo > 0 && $lote->fecha_vencimiento?->isPast();
                                    $porVencer = ! $estaVencido && $saldo > 0 && $lote->fecha_vencimiento !== null
                                        && $lote->fecha_vencimiento->between(today(), today()->addDays($diasAlerta));
                                    $estadoVisual = $estaVencido ? 'VENCIDO' : $lote->estado;
                                @endphp
                                <tr class="hover:bg-slate-50/70">
                                    <td class="p-4 font-black text-slate-900">{{ $lote->codigo_lote }}</td>
                                    <td class="p-4">
                                        <strong class="block text-slate-800">{{ $lote->producto?->nombreProducto ?? 'Producto inexistente' }}</strong>
                                        <span class="text-xs text-slate-500">Stock actual: {{ number_format((float) ($lote->producto?->stock ?? 0), 3) }} {{ $lote->producto?->unidad_medida }}</span>
                                    </td>
                                    <td class="p-4 font-semibold text-slate-600">{{ $lote->origen }}</td>
                                    <td class="p-4">
                                        <span class="block text-xs font-semibold text-slate-700">{{ $lote->fecha_produccion?->format('d/m/Y') ?? '—' }}</span>
                                        <span class="text-[11px] text-slate-500">{{ $lote->produccion?->lote_codigo ?? 'Sin corrida asociada' }}</span>
                                    </td>
                                    <td class="p-4">
                                        <span class="font-semibold {{ $estaVencido ? 'text-rose-700' : ($porVencer ? 'text-amber-700' : 'text-slate-700') }}">
                                            {{ $lote->fecha_vencimiento?->format('d/m/Y') ?? 'Sin vencimiento' }}
                                        </span>
                                        @if($porVencer)
                                            <span class="block text-[11px] font-bold text-amber-700">Por vencer</span>
                                        @endif
                                    </td>
                                    <td class="p-4 text-right font-bold">{{ number_format((float) $lote->cantidad_inicial, 3) }}</td>
                                    <td class="p-4 text-right font-black">{{ number_format($saldo, 3) }}</td>
                                    <td class="p-4 text-right font-bold">S/ {{ number_format((float) $lote->costo_unitario, 4) }}</td>
                                    <td class="p-4 text-center text-[11px] font-semibold text-slate-600">
                                        <span class="block">{{ $lote->pedido_detalles_count }} pedido(s)</span>
                                        <span class="block">{{ $lote->detalle_ventas_count }} venta(s)</span>
                                        <span class="block">{{ $lote->mermas_count }} merma(s)</span>
                                    </td>
                                    <td class="p-4"><x-erp.status-badge :status="strtolower($estadoVisual)" :label="$estadoVisual" /></td>
                                    <td class="p-4 text-right">
                                        <a href="{{ route('produccion.lotesProducto.show', $lote) }}" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50">Ver trazabilidad</a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="11" class="p-12 text-center text-sm text-slate-500">No hay lotes de producto con los filtros seleccionados.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-slate-100 p-4">{{ $lotes->links() }}</div>
            </section>

            <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 p-6">
                    <h2 class="font-black text-slate-900">Conciliación stock vs. lotes</h2>
                    <p class="text-xs text-slate-500">Solo se listan productos cuya suma de lotes no coincide con su stock físico.</p>
                </div>
                @if($conciliacion->isEmpty())
                    <div class="p-8 text-center text-sm font-semibold text-emerald-700">Todo el stock de productos está respaldado por lotes.</div>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[700px] text-left text-sm">
                            <thead class="bg-slate-50 text-[10px] font-black uppercase text-slate-500">
                                <tr>
                                    <th class="p-4">Producto</th>
                                    <th class="p-4 text-right">Stock físico</th>
                                    <th class="p-4 text-right">Saldo en lotes</th>
                                    <th class="p-4 text-right">Diferencia</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($conciliacion as $producto)
                                    <tr>
                                        <td class="p-4">
                                            <strong class="block text-slate-800">{{ $producto->nombreProducto }}</strong>
                                            <span class="text-xs text-slate-500">{{ $producto->unidad_medida }}</span>
                                        </td>
                                        <td class="p-4 text-right font-bold">{{ number_format((float) $producto->stock, 3) }}</td>
                                        <td class="p-4 text-right font-bold">{{ number_format((float) $producto->saldo_lotes, 3) }}</td>
                                        <td class="p-4 text-right font-black {{ (float) $producto->diferencia < 0 ? 'text-rose-700' : 'text-amber-700' }}">{{ number_format((float) $producto->diferencia, 3) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>
    </div>
</x-app-layout>
