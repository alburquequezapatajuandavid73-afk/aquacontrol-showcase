<x-app-layout>
    <div class="space-y-6">
        <section class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="page-kicker">Vista general</p>
                <h1 class="page-title">Buen día, {{ explode(' ', trim(Auth::user()->usuario))[0] }}</h1>
                <p class="page-subtitle">Indicadores operativos de la planta al {{ now()->locale('es')->isoFormat('D [de] MMMM [de] YYYY') }}.</p>
            </div>
            @can('modulo ventas')
                <a href="{{ route('ventas.create') }}" class="btn-primary">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="2" d="M12 6v12m6-6H6"/></svg>
                    Nueva venta
                </a>
            @endcan
        </section>

        <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5" aria-label="Indicadores del día">
            <x-erp.metric-card label="Ventas de hoy" :value="'S/ '.number_format($ventasHoy, 2)" tone="sky" :detail="'Planta S/ '.number_format($ventasPorCanal['planta'], 2).' · Reparto S/ '.number_format($ventasPorCanal['delivery'], 2)">
                <x-slot:icon><svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="1.8" d="M12 6v12m3-9.75c-.75-.75-1.75-1.13-3-1.13S9.75 7.64 9.75 9c0 2.25 5.25 1.5 5.25 4.5 0 1.36-1.25 2.25-3 2.25s-2.75-.5-3.5-1.25"/></svg></x-slot:icon>
                <x-slot:badge><span class="status-pill {{ $porcentajeVentas >= 0 ? 'status-success' : 'status-danger' }}">{{ $porcentajeVentas >= 0 ? '+' : '' }}{{ number_format($porcentajeVentas, 1) }}%</span></x-slot:badge>
            </x-erp.metric-card>

            <x-erp.metric-card label="Cartera por cobrar" :value="'S/ '.number_format($cartera['total'], 2)" tone="rose" :detail="'Vigente S/ '.number_format($cartera['vigente'], 2).' · Vencida S/ '.number_format($cartera['vencida'], 2)">
                <x-slot:icon><svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="1.8" d="M9 12h6m-6 4h6M7.5 3.75h9A2.25 2.25 0 0 1 18.75 6v12A2.25 2.25 0 0 1 16.5 20.25h-9A2.25 2.25 0 0 1 5.25 18V6A2.25 2.25 0 0 1 7.5 3.75Z"/></svg></x-slot:icon>
                <x-slot:badge><x-erp.status-badge :status="$cartera['vencida'] > 0 ? 'vencida' : 'pagado'" :label="$cartera['vencida'] > 0 ? 'Con mora' : 'Al día'" /></x-slot:badge>
            </x-erp.metric-card>

            <x-erp.metric-card label="Productos terminados" :value="number_format($stockTotal)" tone="amber" :detail="$productosStockBajo->count().' producto(s) bajo mínimo'">
                <x-slot:icon><svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="1.8" d="m20.25 7.5-8.25-4.5-8.25 4.5M20.25 7.5 12 12m8.25-4.5V16.5L12 21m0-9L3.75 7.5M12 12v9M3.75 7.5v9L12 21"/></svg></x-slot:icon>
                <x-slot:badge><x-erp.status-badge :status="$productosStockBajo->isEmpty() ? 'completado' : 'pendiente'" :label="$productosStockBajo->isEmpty() ? 'Óptimo' : $productosStockBajo->count().' alertas'" /></x-slot:badge>
            </x-erp.metric-card>

            <x-erp.metric-card label="Unidades producidas hoy" :value="number_format($produccionHoy)" tone="violet">
                <x-slot:icon><svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="1.8" d="M9.75 3.75h4.5m-3.75 0v5.1L5.2 17.23A2.25 2.25 0 0 0 7.1 20.7h9.8a2.25 2.25 0 0 0 1.9-3.46l-5.3-8.39v-5.1M7.5 15h9"/></svg></x-slot:icon>
                <x-slot:badge><span class="status-pill {{ $porcentajeProduccion >= 0 ? 'status-success' : 'status-danger' }}">{{ $porcentajeProduccion >= 0 ? '+' : '' }}{{ number_format($porcentajeProduccion, 1) }}%</span></x-slot:badge>
            </x-erp.metric-card>

            <x-erp.metric-card label="Pedidos de hoy" :value="number_format($pedidosHoy)" tone="emerald" :detail="number_format($clientesTotales).' clientes registrados'">
                <x-slot:icon><svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="1.8" d="M3.75 16.5V6.75A2.25 2.25 0 0 1 6 4.5h9.75v12H3.75Zm12-7.5h2.1c.4 0 .78.22.98.57l1.27 2.22c.1.17.15.36.15.56v4.15h-4.5V9Z"/></svg></x-slot:icon>
            </x-erp.metric-card>
        </section>

        <section class="grid grid-cols-1 gap-6 lg:grid-cols-2" aria-label="Alertas de inventario">
            <article class="surface overflow-hidden">
                <header class="surface-header"><div><h2 class="font-bold text-slate-900">Materias primas críticas</h2><p class="mt-1 text-sm text-slate-500">Tapas, precintos, químicos y otros insumos bajo el mínimo.</p></div><x-erp.status-badge :status="$insumosStockBajo->isEmpty() ? 'completado' : 'vencida'" :label="$insumosStockBajo->count().' alertas'" /></header>
                <div class="divide-y divide-slate-100">
                    @forelse($insumosStockBajo->take(6) as $insumo)
                        <div class="flex items-center justify-between gap-4 px-5 py-3"><div><p class="text-sm font-semibold text-slate-800">{{ $insumo->nombre_insumo }}</p><p class="text-xs text-slate-500">Mínimo: {{ number_format($insumo->stock_minimo_alerta, 2) }} {{ $insumo->unidad_medida }}</p></div><span class="font-bold text-rose-700">{{ number_format($insumo->stock_actual, 2) }}</span></div>
                    @empty
                        <p class="px-5 py-8 text-center text-sm text-emerald-700">Todos los insumos están dentro de niveles operativos.</p>
                    @endforelse
                </div>
            </article>
            <article class="surface overflow-hidden">
                <header class="surface-header"><div><h2 class="font-bold text-slate-900">Productos terminados críticos</h2><p class="mt-1 text-sm text-slate-500">Bidones y botellas que requieren producción.</p></div><x-erp.status-badge :status="$productosStockBajo->isEmpty() ? 'completado' : 'pendiente'" :label="$productosStockBajo->count().' alertas'" /></header>
                <div class="divide-y divide-slate-100">
                    @forelse($productosStockBajo->take(6) as $producto)
                        <div class="flex items-center justify-between gap-4 px-5 py-3"><div><p class="text-sm font-semibold text-slate-800">{{ $producto->nombreProducto }}</p><p class="text-xs text-slate-500">Mínimo: {{ number_format($producto->stock_minimo) }} unidades</p></div><span class="font-bold text-amber-700">{{ number_format($producto->stock) }}</span></div>
                    @empty
                        <p class="px-5 py-8 text-center text-sm text-emerald-700">El stock terminado se encuentra saludable.</p>
                    @endforelse
                </div>
            </article>
        </section>

        <section class="grid grid-cols-1 gap-6 xl:grid-cols-3">
            <article class="surface xl:col-span-2">
                <header class="surface-header">
                    <div><h2 class="font-bold text-slate-900">Evolución de ventas</h2><p id="subtitulo-periodo" class="mt-1 text-sm text-slate-500">Facturación de los últimos 6 meses</p></div>
                    <label class="sr-only" for="select-periodo">Periodo del gráfico</label>
                    <select id="select-periodo" onchange="cargarGraficoVentas(this.value)" class="min-w-48 py-2 text-sm"><option value="6" selected>Últimos 6 meses</option><option value="12">Últimos 12 meses</option></select>
                </header>
                <div class="p-5 sm:p-6"><div id="contenedor-barras" class="flex h-72 items-end gap-2 sm:gap-4" aria-label="Gráfico de ventas mensuales"></div></div>
            </article>

            <article class="surface">
                <header class="surface-header">
                    <div><h2 class="font-bold text-slate-900">Actividad reciente</h2><p class="mt-1 text-sm text-slate-500">Movimientos registrados hoy</p></div>
                    <span class="status-pill status-neutral">{{ $actividadesHoy->count() }} eventos</span>
                </header>
                <div class="custom-scrollbar max-h-[360px] divide-y divide-slate-100 overflow-y-auto px-5">
                    @forelse($actividadesHoy as $act)
                        <div class="flex gap-3 py-4">
                            <span class="mt-1 h-2.5 w-2.5 shrink-0 rounded-full bg-sky-500 ring-4 ring-sky-50"></span>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold text-slate-800">{{ $act->titulo }}</p>
                                <p class="mt-1 line-clamp-2 text-xs leading-5 text-slate-500">{{ $act->descripcion }}</p>
                                <div class="mt-2 flex items-center justify-between gap-3 text-[11px] text-slate-400"><span>{{ $act->created_at->diffForHumans() }}</span>@if($act->user)<span class="truncate">{{ $act->user->usuario }}</span>@endif</div>
                            </div>
                        </div>
                    @empty
                        <div class="py-12 text-center"><svg class="mx-auto h-9 w-9 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="1.5" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg><p class="mt-3 text-sm text-slate-500">Aún no hay actividad hoy.</p></div>
                    @endforelse
                </div>
            </article>
        </section>

        <section class="surface p-5 sm:p-6">
            <div class="mb-5"><h2 class="font-bold text-slate-900">Acciones frecuentes</h2><p class="mt-1 text-sm text-slate-500">Atajos para las operaciones más utilizadas.</p></div>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                @can('modulo ventas')<a href="{{ route('ventas.create') }}" class="group rounded-xl border border-slate-200 p-4 transition hover:border-sky-300 hover:bg-sky-50/60"><span class="block text-sm font-semibold text-slate-800 group-hover:text-sky-800">Nueva venta</span><span class="mt-1 block text-xs text-slate-500">Abrir punto de venta</span></a>@endcan
                @can('modulo clientes')<a href="{{ route('clientes.index') }}" class="group rounded-xl border border-slate-200 p-4 transition hover:border-sky-300 hover:bg-sky-50/60"><span class="block text-sm font-semibold text-slate-800 group-hover:text-sky-800">Clientes</span><span class="mt-1 block text-xs text-slate-500">Directorio</span></a>@endcan
                @can('modulo produccion')<a href="{{ route('produccion.index') }}" class="group rounded-xl border border-slate-200 p-4 transition hover:border-sky-300 hover:bg-sky-50/60"><span class="block text-sm font-semibold text-slate-800 group-hover:text-sky-800">Producción</span><span class="mt-1 block text-xs text-slate-500">Nueva tirada</span></a>@endcan
                @can('modulo delivery')<a href="{{ route('pedidos.index') }}" class="group rounded-xl border border-slate-200 p-4 transition hover:border-sky-300 hover:bg-sky-50/60"><span class="block text-sm font-semibold text-slate-800 group-hover:text-sky-800">Reparto</span><span class="mt-1 block text-xs text-slate-500">Ver rutas</span></a>@endcan
                @can('modulo inventario')<a href="{{ route('inventarios.index') }}" class="group rounded-xl border border-slate-200 p-4 transition hover:border-sky-300 hover:bg-sky-50/60"><span class="block text-sm font-semibold text-slate-800 group-hover:text-sky-800">Inventario</span><span class="mt-1 block text-xs text-slate-500">Stock físico</span></a>@endcan
                @can('modulo compras')<a href="{{ route('compras.create') }}" class="group rounded-xl border border-slate-200 p-4 transition hover:border-sky-300 hover:bg-sky-50/60"><span class="block text-sm font-semibold text-slate-800 group-hover:text-sky-800">Nueva compra</span><span class="mt-1 block text-xs text-slate-500">Abastecer</span></a>@endcan
            </div>
        </section>
    </div>
</x-app-layout>

<script>
(function () {
    function startDashboardChart() { window.requestAnimationFrame(function(){ cargarGraficoVentas(6); }); }
    document.addEventListener('DOMContentLoaded', startDashboardChart);
    document.addEventListener('app:page-ready', startDashboardChart);
    document.addEventListener('turbo:load', startDashboardChart);
    document.addEventListener('turbo:render', startDashboardChart);
    document.addEventListener('turbo:frame-load', startDashboardChart);
    window.cargarGraficoVentas = cargarGraficoVentas;
    let chartRequest = 0;
    function cargarGraficoVentas(periodo) {
        const token = ++chartRequest;
        const subtitulo = document.getElementById('subtitulo-periodo');
        const contenedor = document.getElementById('contenedor-barras');
        if (!contenedor) return;
        if (subtitulo) subtitulo.textContent = periodo == 6 ? 'Facturación de los últimos 6 meses' : 'Facturación de los últimos 12 meses';
        contenedor.innerHTML = '<div class="m-auto text-sm text-slate-400">Cargando datos…</div>';
        fetch(`{{ route('ventas.grafico-mensual') }}?periodo=${periodo}`)
            .then(response => { if (!response.ok) throw new Error(); return response.json(); })
            .then(res => {
                const actual = document.getElementById('contenedor-barras');
                // Si Turbo ya reemplazó la vista o llegó una petición más nueva,
                // no pintar sobre un contenedor desconectado.
                if (token !== chartRequest || !actual || !actual.isConnected) return;
                actual.innerHTML = '';
                const maxMonto = Math.max(Number(res.max_monto) || 0, 1);
                (res.labels || []).forEach((label, index) => {
                    const monto = Number(res.data[index]) || 0;
                    const altura = monto === 0 ? 2 : Math.max(8, Math.round((monto / maxMonto) * 100));
                    const item = document.createElement('div');
                    item.className = 'group flex h-full min-w-0 flex-1 flex-col items-center justify-end';
                    item.innerHTML = `<span class="mb-2 whitespace-nowrap rounded-lg bg-slate-900 px-2 py-1 text-[10px] font-semibold text-white opacity-0 shadow-lg transition group-hover:opacity-100">S/ ${monto.toLocaleString('es-PE', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</span><div class="flex h-[85%] w-full items-end justify-center rounded-lg bg-slate-50 px-1.5"><div class="dashboard-bar w-full max-w-12 rounded-t-md bg-sky-600 transition-colors duration-300 group-hover:bg-sky-500" style="height: ${altura}%; animation-delay: ${index * 45}ms"></div></div><span class="mt-2 max-w-full truncate text-[10px] font-semibold uppercase tracking-wide text-slate-500 sm:text-xs">${label}</span>`;
                    actual.appendChild(item);
                });
            })
            .catch(() => {
                const actual = document.getElementById('contenedor-barras');
                if (actual && actual.isConnected) actual.innerHTML = '<div class="m-auto text-sm text-rose-600">No se pudo cargar la información.</div>';
            });
    }
    if (document.getElementById('contenedor-barras')) startDashboardChart();
})();
</script>
