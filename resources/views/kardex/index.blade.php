<x-app-layout>
    <div class="space-y-6" x-data="kardexMonitor({{ $ultimaSecuencia }}, '{{ route('kardex.feed') }}')" x-init="iniciar()">
        <header class="overflow-hidden rounded-3xl bg-menu text-white shadow-xl">
            <div class="relative px-6 py-7 sm:px-8">
                <div class="absolute -right-16 -top-20 h-60 w-60 rounded-full bg-cyan-400/10"></div>
                <div class="relative flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <div class="mb-2 flex items-center gap-2 text-xs font-bold uppercase tracking-[.2em] text-cyan-300">
                            <span class="h-2 w-2 rounded-full bg-emerald-400" :class="sincronizando ? 'animate-pulse' : ''"></span>
                            Centro de auditoría logística
                        </div>
                        <h1 class="text-2xl font-black tracking-tight sm:text-3xl">Kardex unificado de planta</h1>
                        <p class="mt-2 max-w-2xl text-sm text-slate-300">Entradas, salidas, mermas y ajustes físicos en una línea de tiempo inmutable y trazable.</p>
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <span class="inline-flex items-center gap-2 rounded-xl border px-4 py-2.5 text-xs font-bold {{ $integridadValida ? 'border-emerald-400/30 bg-emerald-400/10 text-emerald-200' : 'border-rose-400/30 bg-rose-400/10 text-rose-200' }}">
                            {{ $integridadValida ? '✓ Cadena íntegra' : '⚠ Revisar integridad' }}
                        </span>
                        <a href="{{ route('kardex.reportes.diario', ['fecha' => today()->toDateString()]) }}" class="inline-flex items-center rounded-xl bg-cyan-400 px-4 py-2.5 text-xs font-black text-menu transition hover:bg-cyan-300">PDF de hoy</a>
                    </div>
                </div>
            </div>
        </header>

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-erp.metric-card label="Movimientos hoy" :value="number_format($metricas['movimientos'])" detail="Asientos registrados" tone="sky"><x-slot:icon>↕</x-slot:icon></x-erp.metric-card>
            <x-erp.metric-card label="Entradas hoy" :value="number_format($metricas['entradas'], 2)" detail="Unidades / medidas recibidas" tone="emerald"><x-slot:icon>↓</x-slot:icon></x-erp.metric-card>
            <x-erp.metric-card label="Salidas hoy" :value="number_format($metricas['salidas'], 2)" detail="Unidades / medidas despachadas" tone="amber"><x-slot:icon>↑</x-slot:icon></x-erp.metric-card>
            <x-erp.metric-card label="Incidencias hoy" :value="number_format($metricas['incidencias'])" detail="Mermas y ajustes físicos" tone="rose"><x-slot:icon>!</x-slot:icon></x-erp.metric-card>
        </section>

        <nav class="flex gap-2 rounded-2xl border border-slate-200 bg-white p-2 shadow-sm" aria-label="Secciones del Kardex">
            <button type="button" @click="tab = 'movimientos'" :class="tab === 'movimientos' ? 'bg-menu text-white shadow' : 'text-slate-600 hover:bg-slate-100'" class="rounded-xl px-5 py-2.5 text-sm font-bold transition">Movimientos</button>
            @can('ajustar inventario')
                <button type="button" @click="tab = 'ajustes'" :class="tab === 'ajustes' ? 'bg-amber-500 text-slate-950 shadow' : 'text-slate-600 hover:bg-slate-100'" class="rounded-xl px-5 py-2.5 text-sm font-bold transition">Ajustes y toma física</button>
            @endcan
        </nav>

        <section x-show="tab === 'movimientos'" x-transition.opacity class="space-y-4">
            <form method="GET" action="{{ route('inventarios.historial') }}" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-6">
                    <label class="xl:col-span-2"><span class="mb-1.5 block text-xs font-bold text-slate-600">Buscar elemento, lote o concepto</span><input name="search" value="{{ $filtros['search'] ?? '' }}" placeholder="Ej. tapas, lote TAP-001..." class="w-full rounded-xl border-slate-300 text-sm focus:border-cyan-500 focus:ring-cyan-500"></label>
                    <label><span class="mb-1.5 block text-xs font-bold text-slate-600">Desde</span><input type="date" name="fecha_desde" value="{{ $filtros['fecha_desde'] ?? '' }}" class="w-full rounded-xl border-slate-300 text-sm"></label>
                    <label><span class="mb-1.5 block text-xs font-bold text-slate-600">Hasta</span><input type="date" name="fecha_hasta" value="{{ $filtros['fecha_hasta'] ?? '' }}" class="w-full rounded-xl border-slate-300 text-sm"></label>
                    <label><span class="mb-1.5 block text-xs font-bold text-slate-600">Movimiento</span><select name="categoria" class="w-full rounded-xl border-slate-300 text-sm"><option value="">Todos</option>@foreach(\App\Services\KardexService::CATEGORIAS as $categoria)<option value="{{ $categoria }}" @selected(($filtros['categoria'] ?? '') === $categoria)>{{ $categoria }}</option>@endforeach</select></label>
                    <label><span class="mb-1.5 block text-xs font-bold text-slate-600">Clase</span><select name="entidad" class="w-full rounded-xl border-slate-300 text-sm"><option value="">Todas</option><option value="insumo" @selected(($filtros['entidad'] ?? '') === 'insumo')>Materia prima</option><option value="producto" @selected(($filtros['entidad'] ?? '') === 'producto')>Producto terminado</option></select></label>
                </div>
                <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex gap-2"><button class="rounded-xl bg-menu px-5 py-2.5 text-xs font-bold text-white hover:bg-slate-700">Aplicar filtros</button><a href="{{ route('inventarios.historial') }}" class="rounded-xl border border-slate-300 px-5 py-2.5 text-xs font-bold text-slate-600 hover:bg-slate-50">Limpiar</a></div>
                    <div class="flex items-end gap-2"><label><span class="mb-1 block text-[10px] font-bold uppercase text-slate-500">Cierre técnico</span><input id="fecha-reporte" type="date" value="{{ today()->toDateString() }}" class="rounded-xl border-slate-300 py-2 text-xs"></label><button type="button" @click="descargarDiario()" class="rounded-xl bg-cyan-600 px-4 py-2.5 text-xs font-bold text-white hover:bg-cyan-700">Descargar consolidado</button></div>
                </div>
            </form>

            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                    <div><h2 class="font-black text-slate-900">Línea de tiempo operativa</h2><p class="text-xs text-slate-500">Actualización automática cada 6 segundos</p></div>
                    <span class="inline-flex items-center gap-2 text-xs font-bold text-emerald-700"><span class="h-2 w-2 rounded-full bg-emerald-500"></span><span x-text="estadoConexion"></span></span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1180px] text-left text-sm">
                        <thead class="bg-slate-50 text-[10px] font-black uppercase tracking-wider text-slate-500"><tr><th class="px-4 py-3">Secuencia / fecha</th><th class="px-4 py-3">Movimiento</th><th class="px-4 py-3">Elemento</th><th class="px-4 py-3 text-right">Anterior</th><th class="px-4 py-3 text-right">Cantidad</th><th class="px-4 py-3 text-right">Resultante</th><th class="px-4 py-3">Lote / concepto</th><th class="px-4 py-3">Responsable</th><th class="px-4 py-3 text-center">PDF</th></tr></thead>
                        <tbody id="kardex-body" class="divide-y divide-slate-100">
                            @forelse($movimientos as $item)
                                <tr id="mov-{{ $item->secuencia }}" class="hover:bg-slate-50">
                                    <td class="px-4 py-3"><span class="block font-black text-slate-800">#{{ str_pad((string) $item->secuencia, 6, '0', STR_PAD_LEFT) }}</span><span class="text-xs text-slate-500">{{ $item->created_at->format('d/m/Y H:i:s') }}</span></td>
                                    <td class="px-4 py-3"><x-erp.status-badge :status="$item->categoria_movimiento" /></td>
                                    <td class="px-4 py-3"><span class="block font-bold text-slate-800">{{ $item->nombre_elemento }}</span><span class="text-[11px] uppercase text-slate-500">{{ $item->tipo_entidad }}</span></td>
                                    <td class="px-4 py-3 text-right font-mono text-slate-600">{{ number_format((float) $item->stock_anterior, 2) }}</td>
                                    @php($delta = (float) $item->stock_posterior - (float) $item->stock_anterior)
                                    <td class="px-4 py-3 text-right font-mono font-black {{ $delta > 0 ? 'text-emerald-600' : 'text-orange-600' }}">{{ $delta > 0 ? '+' : '' }}{{ number_format($delta, 2) }}</td>
                                    <td class="px-4 py-3 text-right font-mono font-black text-slate-900">{{ number_format((float) $item->stock_posterior, 2) }}</td>
                                    <td class="max-w-[250px] px-4 py-3"><span class="block text-xs font-bold text-cyan-700">{{ $item->lote_codigo ?: 'Sin lote' }}</span><span class="block truncate text-xs text-slate-500" title="{{ $item->concepto }}">{{ $item->concepto }}</span></td>
                                    <td class="px-4 py-3"><span class="block font-bold text-slate-800">{{ $item->responsable_nombre }}</span><span class="text-[11px] text-slate-500">Operador #{{ $item->user_id }}</span></td>
                                    <td class="px-4 py-3 text-center"><a href="{{ route('kardex.movimientos.pdf', $item) }}" class="inline-flex rounded-lg border border-slate-300 p-2 text-slate-600 hover:border-cyan-500 hover:text-cyan-700" aria-label="Descargar PDF del movimiento {{ $item->secuencia }}">PDF</a></td>
                                </tr>
                            @empty
                                <tr id="kardex-empty"><td colspan="9" class="px-6 py-16 text-center"><p class="font-bold text-slate-700">No hay movimientos para los filtros seleccionados.</p><p class="mt-1 text-xs text-slate-500">El monitor seguirá atento a nuevos registros.</p></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if($movimientos->hasPages())<div class="border-t border-slate-200 px-5 py-4">{{ $movimientos->links() }}</div>@endif
            </div>
        </section>

        @can('ajustar inventario')
            <section x-cloak x-show="tab === 'ajustes'" x-transition.opacity class="grid gap-5 xl:grid-cols-[1fr_.7fr]">
                <form method="POST" action="{{ route('inventarios.ajustes.store') }}" @submit.prevent="confirmarAjuste($event)" class="rounded-2xl border border-amber-200 bg-white p-6 shadow-sm">
                    @csrf
                    <div class="mb-5"><p class="text-xs font-black uppercase tracking-widest text-amber-600">Toma física controlada</p><h2 class="mt-1 text-xl font-black text-slate-900">Registrar diferencia de inventario</h2><p class="mt-1 text-sm text-slate-500">El sistema calculará la diferencia y emitirá un asiento inmutable. No se permiten movimientos sin justificación.</p></div>
                    <div class="grid gap-4 sm:grid-cols-2" x-data="{ tipo: '{{ old('tipo_entidad', 'insumo') }}' }">
                        <label><span class="mb-1.5 block text-xs font-bold text-slate-700">Clase de elemento</span><select name="tipo_entidad" x-model="tipo" class="w-full rounded-xl border-slate-300" required><option value="insumo">Materia prima / insumo</option><option value="producto">Producto terminado</option></select></label>
                        <label><span class="mb-1.5 block text-xs font-bold text-slate-700">Elemento auditado</span><select x-show="tipo === 'insumo'" :disabled="tipo !== 'insumo'" name="entidad_id" class="w-full rounded-xl border-slate-300" required>@foreach($insumos as $item)<option value="{{ $item->id }}">{{ $item->nombre_insumo }} · Stock registrado: {{ number_format((float) $item->stock_actual, 2) }} {{ $item->unidad_medida }}</option>@endforeach</select><select x-cloak x-show="tipo === 'producto'" :disabled="tipo !== 'producto'" name="entidad_id" class="w-full rounded-xl border-slate-300" required>@foreach($productos as $item)<option value="{{ $item->id }}">{{ $item->nombreProducto }} · Stock registrado: {{ number_format((float) $item->stock, 2) }}</option>@endforeach</select></label>
                        <label><span class="mb-1.5 block text-xs font-bold text-slate-700">Stock físico contado</span><input type="number" min="0" step="0.01" name="stock_fisico" value="{{ old('stock_fisico') }}" class="w-full rounded-xl border-slate-300" required></label>
                        <label class="sm:col-span-2"><span class="mb-1.5 block text-xs font-bold text-slate-700">Justificación técnica obligatoria</span><textarea name="justificacion" minlength="10" maxlength="1000" rows="4" class="w-full rounded-xl border-slate-300" placeholder="Describa conteo, rotura, diferencia encontrada y acción tomada..." required>{{ old('justificacion') }}</textarea></label>
                    </div>
                    <button type="submit" class="mt-5 inline-flex w-full items-center justify-center rounded-xl bg-amber-500 px-5 py-3 text-sm font-black text-slate-950 shadow-lg shadow-amber-200 transition hover:bg-amber-400 disabled:opacity-60">Revisar y asentar ajuste</button>
                </form>
                <aside class="rounded-2xl bg-menu p-6 text-white shadow-sm"><h3 class="text-lg font-black">Protocolo de control físico</h3><ol class="mt-5 space-y-4 text-sm text-slate-300"><li class="flex gap-3"><span class="font-black text-cyan-300">01</span><span>Realice el conteo sin modificar existencias desde otra pantalla.</span></li><li class="flex gap-3"><span class="font-black text-cyan-300">02</span><span>Seleccione el elemento y escriba el saldo físico real observado.</span></li><li class="flex gap-3"><span class="font-black text-cyan-300">03</span><span>Documente la causa. Las roturas y pérdidas deben registrarse como merma desde Producción.</span></li><li class="flex gap-3"><span class="font-black text-cyan-300">04</span><span>Confirme una sola vez. El asiento no puede editarse ni eliminarse.</span></li></ol><div class="mt-6 rounded-xl border border-cyan-300/20 bg-cyan-300/10 p-4 text-xs text-cyan-100">El operador autenticado quedará asociado automáticamente al movimiento y a la bitácora forense.</div></aside>
            </section>
        @endcan
    </div>

    <script>
        function kardexMonitor(ultimaSecuencia, feedUrl) {
            return {
                tab: @js(isset($errors) && $errors->any() ? 'ajustes' : 'movimientos'), ultimaSecuencia, feedUrl,
                sincronizando: false, estadoConexion: 'En línea', temporizador: null,
                iniciar() {
                    this.temporizador = setInterval(() => this.sincronizar(), 30000);
                    @if(isset($errors) && $errors->any())
                        window.Swal.fire({ icon: 'error', title: 'Revise el ajuste', html: @js(implode('', $errors->all('<div>:message</div>'))), confirmButtonColor: '#0f2942' });
                    @endif
                },
                async sincronizar() {
                    if (document.hidden || this.sincronizando) return;
                    this.sincronizando = true;
                    try {
                        const respuesta = await fetch(`${this.feedUrl}?despues_de=${this.ultimaSecuencia}`, { headers: { 'Accept': 'application/json' } });
                        if (!respuesta.ok) throw new Error('No fue posible sincronizar');
                        const payload = await respuesta.json();
                        payload.data.forEach(item => this.insertarFila(item));
                        if (payload.data.length) {
                            this.ultimaSecuencia = Math.max(...payload.data.map(item => item.secuencia));
                            window.Swal.fire({ toast: true, position: 'top-end', icon: 'info', title: `${payload.data.length} movimiento(s) nuevo(s)`, showConfirmButton: false, timer: 2200 });
                        }
                        this.estadoConexion = 'En línea';
                    } catch (error) { this.estadoConexion = 'Reconectando…'; }
                    finally { this.sincronizando = false; }
                },
                insertarFila(item) {
                    if (document.getElementById(`mov-${item.secuencia}`)) return;
                    document.getElementById('kardex-empty')?.remove();
                    const tbody = document.getElementById('kardex-body');
                    const fila = document.createElement('tr');
                    fila.id = `mov-${item.secuencia}`;
                    fila.className = 'bg-cyan-50/70 transition-colors';
                    const signo = item.delta > 0 ? '+' : '';
                    const color = item.categoria === 'MERMA' ? 'text-rose-700' : (item.categoria === 'ENTREGA' ? 'text-emerald-700' : 'text-amber-700');
                    fila.innerHTML = `<td class="px-4 py-3"><b>#${String(item.secuencia).padStart(6, '0')}</b><span class="block text-xs text-slate-500">${this.esc(item.fecha)}</span></td><td class="px-4 py-3"><span class="status-pill status-neutral">${this.esc(item.categoria)}</span></td><td class="px-4 py-3"><b>${this.esc(item.elemento)}</b><span class="block text-[11px] uppercase text-slate-500">${this.esc(item.entidad)}</span></td><td class="px-4 py-3 text-right font-mono">${item.anterior.toFixed(2)}</td><td class="px-4 py-3 text-right font-mono font-black ${color}">${signo}${item.delta.toFixed(2)}</td><td class="px-4 py-3 text-right font-mono font-black">${item.posterior.toFixed(2)}</td><td class="max-w-[250px] px-4 py-3"><b class="block text-xs text-cyan-700">${this.esc(item.lote || 'Sin lote')}</b><span class="block truncate text-xs text-slate-500">${this.esc(item.concepto)}</span></td><td class="px-4 py-3"><b>${this.esc(item.responsable)}</b></td><td class="px-4 py-3 text-center"><a class="rounded-lg border border-slate-300 p-2 text-xs" href="${this.esc(item.pdf_url)}">PDF</a></td>`;
                    tbody.prepend(fila);
                    setTimeout(() => fila.classList.remove('bg-cyan-50/70'), 2500);
                },
                esc(valor) { const nodo = document.createElement('div'); nodo.textContent = valor ?? ''; return nodo.innerHTML; },
                async confirmarAjuste(evento) {
                    const formulario = evento.target;
                    const resultado = await window.Swal.fire({ icon: 'warning', title: '¿Asentar diferencia física?', text: 'El movimiento modificará el stock y quedará inmutable en el Kardex.', showCancelButton: true, confirmButtonText: 'Sí, registrar ajuste', cancelButtonText: 'Revisar datos', confirmButtonColor: '#f59e0b', cancelButtonColor: '#64748b', reverseButtons: true });
                    if (resultado.isConfirmed) { formulario.querySelector('button[type="submit"]').disabled = true; formulario.submit(); }
                },
                descargarDiario() {
                    const fecha = document.getElementById('fecha-reporte').value;
                    if (!fecha) return window.Swal.fire({ icon: 'warning', title: 'Seleccione una fecha' });
                    window.location.href = @js(route('kardex.reportes.diario')) + `?fecha=${fecha}`;
                }
            };
        }
    </script>
</x-app-layout>
