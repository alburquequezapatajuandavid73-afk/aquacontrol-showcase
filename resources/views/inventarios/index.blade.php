<x-app-layout>
    <div class="py-6"><div class="mx-auto max-w-7xl space-y-5 px-4 sm:px-6 lg:px-8">
        @php($alertas = $alertas ?? [])
        <div id="banner-notificaciones" class="hidden overflow-hidden rounded-2xl border border-amber-200 bg-white shadow-sm">
            <div class="flex items-center gap-2 border-b border-amber-100 bg-amber-50/80 px-4 py-2">
                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-amber-100 text-[11px] text-amber-700"><i class="fas fa-triangle-exclamation"></i></span>
                <p class="text-[11px] font-black uppercase tracking-[.14em] text-amber-800">Alertas de inventario</p>
                <span id="alertas-total" class="rounded-full bg-amber-600 px-2 py-0.5 text-[10px] font-black leading-none text-white">0</span>
                <span class="ml-auto hidden text-[10px] font-semibold text-amber-700 sm:block">Haz clic para revisar</span>
            </div>
            <div id="alertas-lista" class="grid gap-0.5 p-1.5 sm:grid-cols-2"></div>
        </div>
        <header class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><div><p class="text-xs font-bold uppercase tracking-widest text-cyan-600">Inventario de racks</p><h1 class="text-2xl font-black text-slate-900">Productos terminados</h1><p class="mt-1 text-sm text-slate-500">Existencias listas para venta y reparto, ordenadas por prioridad.</p></div><div class="flex flex-wrap gap-2"><a href="{{ route('produccion.recetas.index') }}" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-50">Gestionar catálogo</a><a href="{{ route('produccion.index') }}" class="rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-bold text-white">Registrar producción</a></div></header>
        <section class="grid gap-3 sm:grid-cols-3"><div class="rounded-2xl border border-slate-200 bg-white p-4"><p class="text-xs font-bold uppercase text-slate-400">Presentaciones</p><p class="mt-1 text-2xl font-black text-slate-900">{{ $resumen['productos'] }}</p></div><div class="rounded-2xl border border-cyan-200 bg-cyan-50 p-4"><p class="text-xs font-bold uppercase text-cyan-600">Unidades disponibles</p><p class="mt-1 text-2xl font-black text-cyan-800">{{ number_format($resumen['unidades']) }}</p></div><div class="rounded-2xl border {{ $resumen['criticos'] ? 'border-amber-200 bg-amber-50' : 'border-emerald-200 bg-emerald-50' }} p-4"><p class="text-xs font-bold uppercase {{ $resumen['criticos'] ? 'text-amber-600' : 'text-emerald-600' }}">Requieren atención</p><p class="mt-1 text-2xl font-black {{ $resumen['criticos'] ? 'text-amber-800' : 'text-emerald-800' }}">{{ $resumen['criticos'] }}</p></div></section>

        <form method="GET" class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm md:grid-cols-[1fr_220px_180px_auto]">
            <label class="relative"><span class="sr-only">Buscar producto</span><i class="fas fa-search absolute left-3 top-3.5 text-slate-400"></i><input name="buscar" value="{{ $filtros['buscar'] ?? '' }}" placeholder="Buscar producto en racks" class="w-full rounded-xl border-slate-200 pl-9 text-sm focus:border-cyan-500 focus:ring-cyan-500"></label>
            <select name="categoria" class="rounded-xl border-slate-200 text-sm"><option value="">Todas las categorías</option>@foreach($categorias as $categoria)<option value="{{ $categoria->id }}" @selected((string)($filtros['categoria'] ?? '')===(string)$categoria->id)>{{ $categoria->nombre }}</option>@endforeach</select>
            <select name="nivel" class="rounded-xl border-slate-200 text-sm"><option value="">Todos los niveles</option><option value="critico" @selected(($filtros['nivel'] ?? '')==='critico')>Stock crítico</option><option value="disponible" @selected(($filtros['nivel'] ?? '')==='disponible')>Disponible</option></select>
            <button class="rounded-xl bg-slate-900 px-5 py-2.5 text-sm font-bold text-white">Filtrar</button>
        </form>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="hidden overflow-x-auto md:block"><table class="min-w-full divide-y divide-slate-200 text-sm"><thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Producto</th><th class="px-5 py-3">Stock actual</th><th class="px-5 py-3">Nivel del rack</th><th class="px-5 py-3">Estado</th><th class="px-5 py-3 text-right">Acciones</th></tr></thead><tbody class="divide-y divide-slate-100">
                @forelse($productos as $producto)
                    @php($critico = $producto->stock <= $producto->stock_minimo)
                    @php($porcentaje = $producto->stock_maximo > 0 ? min(100, ($producto->stock / $producto->stock_maximo) * 100) : null)
                    <tr class="{{ $critico ? 'bg-amber-50/40' : 'hover:bg-slate-50/70' }}"><td class="px-5 py-3"><div class="flex items-center gap-3">@if($producto->imagen)<img src="{{ asset('storage/'.$producto->imagen) }}" alt="" class="h-12 w-12 rounded-xl border border-slate-200 object-cover">@else<div class="flex h-12 w-12 items-center justify-center rounded-xl bg-cyan-50 text-cyan-600"><i class="fas fa-box"></i></div>@endif<div><p class="font-bold text-slate-900">{{ $producto->nombreProducto }}</p><p class="text-xs text-slate-500">{{ $producto->categoria?->nombre ?: 'Sin categoría' }}</p></div></div></td><td class="px-5 py-3"><span class="text-xl font-black {{ $critico ? 'text-amber-700' : 'text-slate-900' }}">{{ number_format($producto->stock) }}</span><span class="ml-1 text-xs font-bold text-slate-400">{{ $producto->unidad_medida ?: 'und' }}</span></td><td class="px-5 py-3"><div class="w-52"><div class="mb-1 flex justify-between text-[11px] font-bold text-slate-500"><span>Mín. {{ $producto->stock_minimo }}</span><span>{{ $producto->stock_maximo ? 'Máx. '.$producto->stock_maximo : 'Sin máximo' }}</span></div><div class="h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full {{ $critico ? 'bg-amber-500' : 'bg-cyan-500' }}" style="width: {{ $porcentaje ?? 0 }}%"></div></div></div></td><td class="px-5 py-3"><span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-bold {{ $critico ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-700' }}"><span class="h-1.5 w-1.5 rounded-full {{ $critico ? 'bg-amber-500' : 'bg-emerald-500' }}"></span>{{ $critico ? 'Requiere producción' : 'Disponible' }}</span></td><td class="px-5 py-3"><div class="flex justify-end gap-2"><a href="{{ route('produccion.index') }}" class="rounded-lg bg-cyan-600 px-3 py-2 text-xs font-bold text-white">Producir</a><a href="{{ route('produccion.recetas.edit', $producto->id) }}" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-bold text-slate-700">Editar</a></div></td></tr>
                @empty<tr><td colspan="5" class="px-6 py-14 text-center text-slate-500"><i class="fas fa-warehouse mb-3 block text-3xl text-slate-300"></i>No se encontraron productos terminados.</td></tr>@endforelse
            </tbody></table></div>
            <div class="divide-y divide-slate-100 md:hidden">@forelse($productos as $producto)@php($critico = $producto->stock <= $producto->stock_minimo)@php($porcentaje = $producto->stock_maximo > 0 ? min(100, ($producto->stock / $producto->stock_maximo) * 100) : null)<article class="p-4 {{ $critico ? 'bg-amber-50/40' : '' }}"><div class="flex gap-3">@if($producto->imagen)<img src="{{ asset('storage/'.$producto->imagen) }}" alt="" class="h-14 w-14 rounded-xl object-cover">@else<div class="flex h-14 w-14 items-center justify-center rounded-xl bg-cyan-50 text-cyan-600"><i class="fas fa-box"></i></div>@endif<div class="min-w-0 flex-1"><div class="flex items-start justify-between gap-2"><h3 class="truncate font-black text-slate-900">{{ $producto->nombreProducto }}</h3><span class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold {{ $critico ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-700' }}">{{ $critico ? 'Crítico' : 'Disponible' }}</span></div><p class="text-xs text-slate-500">{{ $producto->categoria?->nombre ?: 'Sin categoría' }}</p><p class="mt-1 text-xl font-black text-slate-900">{{ number_format($producto->stock) }} <span class="text-xs text-slate-400">{{ $producto->unidad_medida ?: 'und' }}</span></p></div></div><div class="mt-3 h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-full {{ $critico ? 'bg-amber-500' : 'bg-cyan-500' }}" style="width:{{ $porcentaje ?? 0 }}%"></div></div><div class="mt-3 flex justify-between text-xs"><span class="font-semibold text-slate-500">Mín. {{ $producto->stock_minimo }} · {{ $producto->stock_maximo ? 'Máx. '.$producto->stock_maximo : 'Sin máximo' }}</span><a href="{{ route('produccion.index') }}" class="font-bold text-cyan-700">Producir →</a></div></article>@empty<div class="p-12 text-center text-sm text-slate-500">No se encontraron productos.</div>@endforelse</div>
            @if($productos->hasPages())<div class="border-t border-slate-200 px-5 py-4">{{ $productos->links() }}</div>@endif
        </section>
    </div></div>
</x-app-layout>

<script>
(function () {
    // Notificaciones en tiempo real de alertas de inventario (Bloque C):
    // cada 60s refleja el endpoint /inventarios/alertas; si cambian, suena y
    // pide permiso de Notificación.
    const ALERTAS_URL = '{{ route('inventarios.alertas') }}';
    const ALERTAS_INTERVAL_MS = 15000;
    const TONOS_ALERTA = {
        lote_vencido: { punto: 'bg-rose-500', chip: 'bg-rose-50 text-rose-700', accion: 'Dar de baja' },
        lote_por_vencer: { punto: 'bg-amber-500', chip: 'bg-amber-50 text-amber-700', accion: 'Revisar' },
        producto_lote_vencido: { punto: 'bg-rose-500', chip: 'bg-rose-50 text-rose-700', accion: 'Dar de baja' },
        producto_lote_por_vencer: { punto: 'bg-amber-500', chip: 'bg-amber-50 text-amber-700', accion: 'Revisar' },
        merma_producto_vencido: { punto: 'bg-rose-500', chip: 'bg-rose-50 text-rose-700', accion: 'Ver merma' },
        sin_costo: { punto: 'bg-slate-400', chip: 'bg-slate-100 text-slate-600', accion: 'Completar' },
        reserva_activa: { punto: 'bg-sky-500', chip: 'bg-sky-50 text-sky-700', accion: 'Ver pedido' },
    };
    let ultimoHueco = null;
    const mensajesVistos = {};

    function sonarBeep() {
        try {
            const AC = window.AudioContext || window.webkitAudioContext;
            if (!AC) return;
            window.__alertaAudioCtx = window.__alertaAudioCtx || new AC();
            const ctx = window.__alertaAudioCtx;
            const play = () => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.connect(gain).connect(ctx.destination);
                osc.frequency.value = 880;
                gain.gain.setValueAtTime(0.3, ctx.currentTime);
                gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + 0.2);
                osc.start();
                osc.stop(ctx.currentTime + 0.2);
            };
            if (ctx.state === 'suspended') {
                ctx.resume().then(play).catch(() => {});
            } else {
                play();
            }
        } catch (e) { /* sin audio disponible */ }
    }

    // Navegadores exigen gesto para AudioContext/Notification.
    function unlockAudio() {
        try {
            const AC = window.AudioContext || window.webkitAudioContext;
            if (AC && !window.__alertaAudioCtx) window.__alertaAudioCtx = new AC();
            if (window.__alertaAudioCtx && window.__alertaAudioCtx.state === 'suspended') window.__alertaAudioCtx.resume();
        } catch (e) { /* noop */ }
    }
    ['click', 'keydown', 'touchstart', 'pointerdown'].forEach(ev => window.addEventListener(ev, unlockAudio, { passive: true }));

    async function refrescarAlertas() {
        try {
            const res = await fetch(ALERTAS_URL, { credentials: 'same-origin' });
            const data = await res.json();
            const items = data.items || [];
            const hueco = items.map(a => a.tipo + ':' + a.mensaje).join('|');
            const listaActual = document.getElementById('alertas-lista');
            const yaPintado = !!(listaActual && listaActual.childElementCount > 0);
            // Si el DOM está vacío (p. ej. restaurado por la caché de Turbo) se
            // repinta aunque el contenido no haya cambiado.
            if (hueco === ultimoHueco && yaPintado) {
                return;
            }
            ultimoHueco = hueco;
            const nuevas = items.filter(a => !(a.tipo + ':' + a.mensaje in mensajesVistos));
            items.forEach(a => { mensajesVistos[a.tipo + ':' + a.mensaje] = true; });

            const banner = document.getElementById('banner-notificaciones');
            const lista = document.getElementById('alertas-lista');
            const total = document.getElementById('alertas-total');
            if (banner && lista) {
                if (items.length === 0) {
                    banner.classList.add('hidden');
                } else {
                    banner.classList.remove('hidden');
                    if (total) {
                        total.textContent = String(items.length);
                    }
                    lista.textContent = '';
                    items.forEach(alerta => {
                        const tono = TONOS_ALERTA[alerta.tipo] || TONOS_ALERTA.sin_costo;

                        const enlace = document.createElement('a');
                        enlace.href = alerta.accion_url || alerta.url;
                        enlace.className = 'group flex min-w-0 items-center gap-2 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50';
                        enlace.title = alerta.mensaje;

                        const punto = document.createElement('span');
                        punto.className = `h-2 w-2 shrink-0 rounded-full ${tono.punto}`;

                        const texto = document.createElement('span');
                        texto.className = 'min-w-0 flex-1 truncate';
                        texto.textContent = alerta.mensaje;

                        const accion = document.createElement('span');
                        accion.className = `shrink-0 rounded-full px-2 py-0.5 text-[10px] font-black uppercase tracking-wide ${tono.chip}`;
                        accion.textContent = tono.accion;

                        enlace.append(punto, texto, accion);
                        lista.append(enlace);
                    });
                }
            }

            if (nuevas.length > 0) {
                sonarBeep();
                if ('Notification' in window) {
                    Notification.requestPermission().then(perm => {
                        if (perm === 'granted') {
                            const notif = new Notification('Alertas de inventario', {
                                body: nuevas[0].mensaje,
                                tag: 'inventario-alerta',
                            });
                            notif.onclick = () => window.focus();
                        }
                    });
                }
            }
        } catch (e) {
            console.warn('refrescarAlertas', e);
        }
    }

    // Expuesta para re-inicializar desde app.js tras Turbo/caché.
    window.refrescarAlertas = refrescarAlertas;

    // Turbo no re-dispara DOMContentLoaded al cambiar módulo; arranca en turbo:load.
    function startAlertas() {
        refrescarAlertas();
        if (!window.__alertasInventarioInterval) {
            window.__alertasInventarioInterval = setInterval(refrescarAlertas, ALERTAS_INTERVAL_MS);
        }
    }

    document.addEventListener('DOMContentLoaded', startAlertas);
    document.addEventListener('app:page-ready', startAlertas);
    document.addEventListener('turbo:load', startAlertas);
    document.addEventListener('turbo:render', () => { refrescarAlertas(); });
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') refrescarAlertas(); });
    if (document.getElementById('banner-notificaciones')) startAlertas();
})();
</script>
