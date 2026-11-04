<x-app-layout>
    <div class="space-y-6" x-data="cobranzasUI()">
        <header class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <p class="page-kicker">Ventas a crédito</p>
                <h1 class="page-title">Cuentas por cobrar</h1>
                <p class="page-subtitle">Localiza al cliente, registra el abono y actualiza su saldo en una sola operación.</p>
            </div>
            <div class="self-start rounded-2xl border px-4 py-3 lg:self-auto {{ $cajaAbierta ? 'border-emerald-200 bg-emerald-50' : 'border-amber-200 bg-amber-50' }}">
                @if($sedeOperativa)
                    <p class="text-xs font-black {{ $cajaAbierta ? 'text-emerald-800' : 'text-amber-800' }}">{{ $sedeOperativa->nombre }} · {{ $cajaAbierta ? 'Turno '.ucfirst($cajaAbierta->turno) : 'Caja cerrada' }}</p>
                    <p class="mt-1 text-[11px] font-semibold text-slate-600">@if($cajaAbierta)Abierta por {{ $cajaAbierta->usuario?->usuario ?? 'usuario no disponible' }} · Cobra {{ auth()->user()->usuario }}@elseLos cobros permanecerán bloqueados hasta abrir caja.@endif</p>
                @else
                    <p class="text-xs font-black text-amber-800">Sin sede operativa activa</p>
                @endif
            </div>
        </header>



        @if(isset($errors) && $errors->any())
            <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">
                <p class="font-semibold">Revisa los datos del cobro:</p>
                <ul class="mt-1 list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <section class="grid grid-cols-1 gap-4 sm:grid-cols-3" aria-label="Resumen de cobranzas filtradas">
            <article class="metric-card">
                <p class="metric-label">Saldo pendiente</p>
                <p class="metric-value text-rose-700">S/ {{ number_format($resumen['saldo_pendiente'], 2) }}</p>
            </article>
            <article class="metric-card">
                <p class="metric-label">Cuentas con saldo</p>
                <p class="metric-value">{{ number_format($resumen['cuentas_pendientes']) }}</p>
            </article>
            <article class="metric-card">
                <p class="metric-label">Cuentas vencidas</p>
                <p class="metric-value {{ $resumen['cuentas_vencidas'] > 0 ? 'text-amber-700' : 'text-emerald-700' }}">{{ number_format($resumen['cuentas_vencidas']) }}</p>
            </article>
        </section>

        <section class="surface p-4 sm:p-5">
            <form x-data="{ search: @js($search) }" x-ref="searchForm" method="GET"
                action="{{ route('cobranzas.index') }}"
                class="grid grid-cols-1 gap-3 md:grid-cols-[minmax(0,1fr)_220px_auto] md:items-end">
                <div>
                    <label for="search" class="field-label">Buscar cliente</label>
                    <div class="relative">
                        <svg class="pointer-events-none absolute left-3.5 top-1/2 h-5 w-5 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="2" d="m21 21-4.35-4.35m2.1-5.4a7.5 7.5 0 1 1-15 0 7.5 7.5 0 0 1 15 0Z"/></svg>
                        <input id="search" name="search" type="search" x-model="search"
                            @input.debounce.450ms="$refs.searchForm.requestSubmit()"
                            value="{{ $search }}" autocomplete="off"
                            placeholder="Nombre, DNI o RUC"
                            class="w-full py-2.5 pl-11 pr-10">
                        <button x-cloak x-show="search.length > 0" type="button"
                            @click="search = ''; $nextTick(() => $refs.searchForm.requestSubmit())"
                            class="absolute right-2 top-1/2 -translate-y-1/2 rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                            aria-label="Limpiar búsqueda">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="2" d="m6 6 12 12M18 6 6 18"/></svg>
                        </button>
                    </div>
                    <p class="field-help">La búsqueda se ejecuta automáticamente mientras escribes.</p>
                </div>

                <div>
                    <label for="estado" class="field-label">Estado de cuenta</label>
                    <select id="estado" name="estado" onchange="this.form.submit()" class="w-full py-2.5">
                        <option value="">Todos los estados</option>
                        <option value="PENDIENTE" @selected($estado === 'PENDIENTE')>Pendiente</option>
                        <option value="PARCIAL" @selected($estado === 'PARCIAL')>Pago parcial</option>
                        <option value="PAGADA" @selected($estado === 'PAGADA')>Pagada</option>
                        <option value="ANULADA" @selected($estado === 'ANULADA')>Anulada</option>
                    </select>
                </div>

                <button type="submit" class="btn-secondary">Buscar</button>
            </form>
        </section>

        <section class="space-y-3" aria-label="Resultados de cuentas por cobrar">
            @forelse($deudas as $deuda)
                @php
                    $tieneSaldo = (float) $deuda->saldo > 0;
                    $vencida = $tieneSaldo && $deuda->fecha_limite?->isPast();
                    $estadoClase = match($deuda->estado) {
                        'PAGADA' => 'status-success',
                        'PARCIAL' => 'status-warning',
                        'ANULADA' => 'status-neutral',
                        default => $vencida ? 'status-danger' : 'status-info',
                    };
                    $estadoEtiqueta = match($deuda->estado) {
                        'PAGADA' => 'Pagada',
                        'PARCIAL' => 'Pago parcial',
                        'ANULADA' => 'Anulada',
                        default => $vencida ? 'Vencida' : 'Pendiente',
                    };
                @endphp

                <article class="surface overflow-hidden" x-data="{ metodo: 'EFECTIVO' }">
                    <div class="grid grid-cols-1 gap-5 p-5 lg:grid-cols-[minmax(220px,1fr)_180px_minmax(420px,1.4fr)] lg:items-center">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="truncate text-base font-bold text-slate-900">{{ $deuda->cliente?->nombre ?? 'Cliente no disponible' }}</h2>
                                <x-erp.status-badge :status="$vencida ? 'vencida' : $deuda->estado" :label="$estadoEtiqueta" />
                            </div>
                            <p class="mt-1 font-mono text-sm text-slate-600">{{ $deuda->cliente?->documento ?? 'Sin documento' }}</p>
                            <p class="mt-2 text-xs text-slate-500">
                                Venta {{ $deuda->venta?->serie }}-{{ str_pad((string) ($deuda->venta?->correlativo ?? $deuda->venta_id), 5, '0', STR_PAD_LEFT) }}
                                <span class="mx-1 text-slate-300">•</span>
                                Vence {{ $deuda->fecha_limite?->format('d/m/Y') ?? 'sin fecha' }}
                            </p>
                            <div class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-[11px] text-slate-500">
                                <span>Canal: <strong class="text-slate-700">{{ \App\Support\EtiquetaOperacion::de($deuda->venta?->tipo_entrega) }}</strong></span>
                                <span>Crédito: <strong class="text-slate-700">{{ $deuda->venta?->user?->usuario ?? 'Responsable no identificado' }}</strong></span>
                                @if($deuda->venta?->cobradoPor)
                                    <span>Cancelado por: <strong class="text-slate-700">{{ $deuda->venta->cobradoPor->usuario }}</strong> · {{ \App\Support\EtiquetaOperacion::de($deuda->venta->metodoPago) }}</span>
                                @endif
                                @if($deuda->ultimoAbono)
                                    <span>Último cobro: <strong class="text-slate-700">{{ $deuda->ultimoAbono->usuario?->usuario ?? 'Responsable no identificado' }}</strong> · {{ \App\Support\EtiquetaOperacion::de($deuda->ultimoAbono->metodo_pago) }}</span>
                                @endif
                            </div>
                        </div>

                        <div class="rounded-xl bg-slate-50 px-4 py-3 lg:text-right">
                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Saldo actual</p>
                            <p class="mt-1 text-xl font-bold {{ $tieneSaldo ? 'text-rose-700' : 'text-emerald-700' }}">S/ {{ number_format($deuda->saldo, 2) }}</p>
                            <p class="mt-1 text-xs text-slate-400">de S/ {{ number_format($deuda->monto_original, 2) }}</p>
                        </div>

                        @if($tieneSaldo)
                            <form action="{{ route('ventas.deudas.abonos', $deuda) }}" method="POST"
                                @submit.prevent="solicitarConfirmacion($event, {{ Illuminate\Support\Js::from(['cliente' => $deuda->cliente?->nombre ?? 'Cliente no disponible', 'venta' => ($deuda->venta?->serie ?? 'VENTA').'-'.str_pad((string) ($deuda->venta?->correlativo ?? $deuda->venta_id), 5, '0', STR_PAD_LEFT), 'saldo' => (float) $deuda->saldo]) }})"
                                class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-[130px_165px_minmax(150px,1fr)_auto] lg:items-end">
                                @csrf
                                <div>
                                    <label for="monto-{{ $deuda->id }}" class="field-label">Monto</label>
                                    <input id="monto-{{ $deuda->id }}" name="monto" type="number" step="0.01" min="0.01" max="{{ $deuda->saldo }}" required value="{{ $deuda->saldo }}" class="w-full py-2.5 font-semibold">
                                </div>
                                <div>
                                    <label for="metodo-{{ $deuda->id }}" class="field-label">Forma de pago</label>
                                    <select id="metodo-{{ $deuda->id }}" name="metodo_pago" x-model="metodo" class="w-full py-2.5">
                                        <option>EFECTIVO</option><option>YAPE</option><option>PLIN</option><option>TRANSFERENCIA</option>
                                    </select>
                                </div>
                                <div>
                                    <label for="operacion-{{ $deuda->id }}" class="field-label">N.º operación <span class="font-normal text-slate-400">(opcional)</span></label>
                                    <input id="operacion-{{ $deuda->id }}" name="nro_operacion" type="text" minlength="3" maxlength="32" pattern="[A-Za-z0-9-]+" placeholder="Ej. OP-458712" class="w-full py-2.5" @input="$el.value = $el.value.toUpperCase().replace(/[^A-Z0-9-]/g, '')" :required="metodo !== 'EFECTIVO'" :disabled="metodo === 'EFECTIVO'">
                                </div>
                                <button type="submit" class="btn-primary justify-center text-xs px-2 py-2 ">Registrar cobro</button>
                            </form>
                        @else
                            <div class="flex items-center justify-end gap-2 text-sm font-semibold text-emerald-700">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="2" d="m5 12.75 4.5 4.5L19 7.5"/></svg>
                                Cuenta sin saldo pendiente
                            </div>
                        @endif
                    </div>
                </article>
            @empty
                <div class="surface px-6 py-14 text-center">
                    <svg class="mx-auto h-10 w-10 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="1.5" d="m21 21-4.35-4.35m2.1-5.4a7.5 7.5 0 1 1-15 0 7.5 7.5 0 0 1 15 0Z"/></svg>
                    <h2 class="mt-3 font-semibold text-slate-800">No encontramos cuentas</h2>
                    <p class="mt-1 text-sm text-slate-500">Prueba con otro nombre, DNI, RUC o estado.</p>
                </div>
            @endforelse
        </section>

        <div>{{ $deudas->links() }}</div>

        <div x-cloak x-show="modalConfirmacion" x-transition.opacity
            class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/65 p-4 backdrop-blur-sm"
            role="dialog" aria-modal="true" aria-labelledby="titulo-confirmar-cobro"
            @keydown.escape.window="cerrarConfirmacion" @click.self="cerrarConfirmacion">
            <section x-show="modalConfirmacion" x-transition
                class="w-full max-w-md overflow-hidden rounded-3xl border border-white/20 bg-white shadow-2xl">
                <div class="p-6 sm:p-7">
                    <div class="flex h-14 w-14 items-center justify-center rounded-2xl bg-emerald-100 text-emerald-700">
                        <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v12m3-9.5c-.65-.6-1.6-1-3-1-1.66 0-3 .9-3 2s1.34 2 3 2 3 .9 3 2-1.34 2-3 2c-1.4 0-2.35-.4-3-1"/></svg>
                    </div>
                    <h2 id="titulo-confirmar-cobro" class="mt-5 text-xl font-black text-slate-900">Confirmar registro del cobro</h2>
                    <p class="mt-1 text-sm text-slate-500">Verifica el importe y la forma de pago antes de actualizar la deuda y la caja.</p>

                    <dl class="mt-5 divide-y divide-slate-100 rounded-2xl border border-slate-200 bg-slate-50 px-4">
                        <div class="flex justify-between gap-4 py-3"><dt class="text-xs font-bold uppercase text-slate-400">Cliente</dt><dd class="text-right text-sm font-bold text-slate-800" x-text="confirmacion.cliente"></dd></div>
                        <div class="flex justify-between gap-4 py-3"><dt class="text-xs font-bold uppercase text-slate-400">Venta</dt><dd class="font-mono text-sm font-bold text-slate-700" x-text="confirmacion.venta"></dd></div>
                        <div class="flex justify-between gap-4 py-3"><dt class="text-xs font-bold uppercase text-slate-400">Forma de pago</dt><dd class="text-sm font-bold text-slate-800" x-text="confirmacion.metodo"></dd></div>
                        <div x-show="confirmacion.operacion" class="flex justify-between gap-4 py-3"><dt class="text-xs font-bold uppercase text-slate-400">N.º operación</dt><dd class="font-mono text-sm font-bold text-slate-800" x-text="confirmacion.operacion"></dd></div>
                        <div class="flex items-end justify-between gap-4 py-4"><dt class="text-sm font-bold text-slate-600">Importe a registrar</dt><dd class="text-2xl font-black text-emerald-700" x-text="moneda(confirmacion.monto)"></dd></div>
                    </dl>

                    <div x-show="confirmacion.cancelaTotal" class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">
                        Este pago cancelará completamente el saldo del crédito.
                    </div>
                </div>
                <footer class="grid grid-cols-2 gap-3 border-t border-slate-100 bg-slate-50 px-6 py-4">
                    <button type="button" @click="cerrarConfirmacion" :disabled="procesando" class="btn-secondary justify-center disabled:opacity-50">Volver</button>
                    <button x-ref="confirmarCobro" type="button" @click="confirmarCobro" :disabled="procesando" class="btn-primary justify-center disabled:cursor-wait disabled:opacity-70">
                        <span x-show="!procesando">Confirmar cobro</span><span x-show="procesando">Registrando…</span>
                    </button>
                </footer>
            </section>
        </div>
    </div>

    <script>
        function cobranzasUI() {
            return {
                modalConfirmacion: false,
                procesando: false,
                formulario: null,
                confirmacion: { cliente: '', venta: '', saldo: 0, monto: 0, metodo: '', operacion: '', cancelaTotal: false },
                solicitarConfirmacion(evento, contexto) {
                    const formulario = evento.currentTarget;
                    const datos = new FormData(formulario);
                    const monto = Number(datos.get('monto') || 0);
                    this.formulario = formulario;
                    this.confirmacion = {
                        ...contexto,
                        monto,
                        metodo: String(datos.get('metodo_pago') || ''),
                        operacion: String(datos.get('nro_operacion') || ''),
                        cancelaTotal: monto >= Number(contexto.saldo),
                    };
                    this.modalConfirmacion = true;
                    this.$nextTick(() => this.$refs.confirmarCobro?.focus());
                },
                cerrarConfirmacion() {
                    if (this.procesando) return;
                    this.modalConfirmacion = false;
                    this.formulario = null;
                },
                confirmarCobro() {
                    if (this.procesando || !this.formulario) return;
                    this.procesando = true;
                    this.formulario.submit();
                },
                moneda(valor) {
                    return new Intl.NumberFormat('es-PE', { style: 'currency', currency: 'PEN' }).format(Number(valor || 0));
                },
            };
        }
    </script>
</x-app-layout>
