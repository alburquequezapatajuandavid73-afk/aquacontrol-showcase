<x-app-layout>
    @if(empty($sedeOperativa))
        <div class="max-w-7xl mx-auto mb-5 rounded-2xl border border-rose-200 bg-rose-50 p-4">
            <p class="font-black text-rose-900">Sede operativa pendiente</p>
            <p class="text-xs font-bold text-rose-700">Tu cuenta necesita una sede activa antes de abrir o utilizar una caja.</p>
        </div>
    @elseif(empty($cajaAbierta))
        <form action="{{ route('ventas.abrirCaja') }}" method="POST" class="max-w-7xl mx-auto mb-5 p-4 rounded-2xl bg-amber-50 border border-amber-200 flex flex-wrap gap-3 items-end">@csrf
            <div class="mr-auto"><p class="font-black text-amber-900">Caja cerrada · {{ $sedeOperativa->nombre }}</p><p class="text-xs text-amber-700">La apertura habilitará una caja compartida para los usuarios autorizados de esta sede.</p></div>
            <label class="text-xs font-bold">Turno<select name="turno" class="block rounded-xl"><option value="mañana" @selected(now('America/Lima')->hour < 14)>Mañana</option><option value="tarde" @selected(now('America/Lima')->hour >= 14)>Tarde</option></select></label>
            <label class="text-xs font-bold">Monto inicial<input name="monto_inicial" type="number" step="0.01" min="0" value="0" class="block rounded-xl"></label>
            <button class="px-4 py-3 rounded-xl bg-amber-500 font-black">Abrir caja de sede</button>
        </form>
    @else
        <div class="max-w-7xl mx-auto mb-5 flex flex-wrap items-center gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 p-4">
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-500 text-lg text-white">✓</div>
            <div class="mr-auto">
                <p class="font-black text-emerald-900">Caja abierta · {{ $cajaAbierta->sede?->nombre ?? $sedeOperativa->nombre }} · {{ strtoupper($cajaAbierta->turno) }}</p>
                <p class="text-xs font-bold text-emerald-700">Abierta por {{ $cajaAbierta->usuario?->usuario ?? 'usuario no disponible' }} · Opera {{ auth()->user()->usuario }} · {{ optional($cajaAbierta->abierto_at)->timezone('America/Lima')->format('d/m/Y H:i') }}</p>
            </div>
            <span class="rounded-full border border-emerald-200 bg-white px-3 py-1 text-[10px] font-black uppercase tracking-wider text-emerald-700">Compartida por sede</span>
        </div>
    @endif
    <div class="max-w-7xl mx-auto my-10 px-4 sm:px-6 lg:px-8 space-y-8">



        @if(isset($errors) && $errors->any())
        <div class="p-4 bg-rose-50 border border-rose-200 rounded-2xl flex items-start space-x-3 shadow-sm">
            <div class="p-2 bg-rose-500 rounded-xl text-white mt-0.5">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                </svg>
            </div>
            <div class="space-y-1">
                <p class="text-sm font-black text-rose-800">Error en el Proceso</p>
                <ul class="list-disc list-inside text-xs text-rose-600 font-bold space-y-0.5">
                    @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
        @endif

        {{-- ENCABEZADO ESTRATÉGICO DE ALTÍSIMO NIVEL --}}
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-6 bg-white p-8 rounded-[2.5rem] border border-slate-100 shadow-xl shadow-slate-100/40">
            <div class="space-y-1">
                <div class="inline-flex items-center space-x-2 border border-cyan-500/40 bg-cyan-950/70 text-cyan-200 px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wider">
                    <span class="w-1.5 h-1.5 bg-blue-500 rounded-full animate-pulse"></span>
                    <span>Módulo de Distribución Activo</span>
                </div>
                <h2 class="text-3xl font-black text-slate-800 tracking-tight">Historial de Despachos</h2>
                <p class="text-xs text-slate-400 font-bold uppercase tracking-wider">Control centralizado de flujos financieros y salidas de planta terminada</p>
            </div>

            <div class="flex flex-wrap gap-3">
                {{-- Botón para abrir el Modal de Cierre de Caja --}}
                <button type="button" onclick="abrirModalCierre()" @disabled(!$cajaAbierta)
                    class="inline-flex items-center justify-center px-6 py-4 rounded-2xl font-black text-sm transition-all transform active:scale-95 text-center {{ $cajaAbierta ? 'bg-amber-500 text-slate-900 shadow-xl shadow-amber-500/20 hover:bg-amber-600' : 'bg-slate-200 text-slate-400 cursor-not-allowed' }}">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                    {{ $cajaAbierta ? 'Efectuar Cierre de Caja' : 'Abra una caja para cerrar' }}
                </button>

                <a href="{{ route('ventas.create') }}"
                    class="inline-flex items-center justify-center px-6 py-4 bg-slate-900 text-white rounded-2xl font-black text-sm shadow-xl shadow-slate-900/30 hover:bg-black transition-all transform active:scale-95 text-center group">
                    <svg class="w-5 h-5 mr-2 text-cyan-400 group-hover:rotate-90 transition-transform duration-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                    </svg>
                    Registrar Nuevo Despacho
                </a>
            </div>
        </div>

        {{-- BARRA DE FILTROS AVANZADOS LOGÍSTICOS --}}
        <form method="GET" action="{{ route('ventas.index') }}" class="grid grid-cols-1 md:grid-cols-4 gap-4 bg-white p-6 rounded-[2rem] border border-slate-100 shadow-lg shadow-slate-100/30">

            {{-- Filtro por Mes --}}
            <div>
                <label class="block text-[10px] font-black uppercase text-slate-400 mb-1">Filtrar por Mes</label>
                <input type="month" name="mes_filtro" value="{{ $mesFiltro ?? '' }}" class="w-full bg-slate-50 border-0 rounded-xl px-4 py-3 text-xs font-bold text-slate-700 focus:ring-2 focus:ring-blue-500 focus:outline-none" onchange="this.form.submit()">
            </div>

            {{-- Filtro por Día Específico --}}
            <div>
                <label class="block text-[10px] font-black uppercase text-slate-400 mb-1">Día Específico</label>
                <input type="date" name="dia_filtro" value="{{ $diaFiltro ?? '' }}" class="w-full bg-slate-50 border-0 rounded-xl px-4 py-3 text-xs font-bold text-slate-700 focus:ring-2 focus:ring-blue-500 focus:outline-none" onchange="this.form.submit()">
            </div>

            {{-- Filtro por Turno Logístico --}}
            <div>
                <label class="block text-[10px] font-black uppercase text-slate-400 mb-1">Turno Logístico</label>
                <select name="turno_filtro" class="w-full bg-slate-50 border-0 rounded-xl px-4 py-3 text-xs font-bold text-slate-700 focus:ring-2 focus:ring-blue-500 focus:outline-none" onchange="this.form.submit()">
                    <option value="" {{ ($valorSelect ?? '') === '' ? 'selected' : '' }}>
                        -- Todo el Día --
                    </option>
                    <option value="mañana" {{ ($valorSelect ?? '') === 'mañana' ? 'selected' : '' }}>
                        Mañana (00:00 AM - 02:00 PM)
                    </option>
                    <option value="tarde" {{ ($valorSelect ?? '') === 'tarde' ? 'selected' : '' }}>
                        Tarde (02:00 PM - 10:00 AM)
                    </option>
                </select>
            </div>

            {{-- Botón de Limpiar Filtros --}}
            <div class="flex items-end gap-2">
                <a href="{{ route('ventas.index') }}" class="flex-1 text-center bg-slate-100 hover:bg-slate-200 text-slate-600 font-black text-[10px] uppercase tracking-wider rounded-xl py-3.5 transition-colors">
                    Limpiar
                </a>
                <a href="{{ route('ventas.cierreDiarioPdf', ['fecha' => $diaFiltro]) }}" class="flex-1 text-center bg-blue-600 hover:bg-blue-700 text-white font-black text-[10px] uppercase tracking-wider rounded-xl py-3.5 transition-colors" title="Consolida los cierres finalizados de mañana y tarde">
                    PDF diario
                </a>
            </div>

        </form>

        {{-- ACUMULADOS RESUMIDOS DE LA CAJA ACTUAL --}}
        <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-4">
            {{-- Tarjeta 1: Efectivo Físico --}}
            <div class="bg-emerald-50/60 border border-emerald-100 p-5 rounded-3xl shadow-sm">
                <span class="block text-[10px] font-black text-emerald-600 uppercase tracking-wider">Efectivo Físico</span>
                <span class="text-2xl font-black text-emerald-800 tracking-tight">S/. {{ number_format($totalesPorMetodo['EFECTIVO'] ?? 0, 2) }}</span>
            </div>

            {{-- Tarjeta 2: Yape --}}
            <div class="bg-cyan-50/60 border border-cyan-100 p-5 rounded-3xl shadow-sm">
                <span class="block text-[10px] font-black text-cyan-600 uppercase tracking-wider">Yape</span>
                <span class="text-2xl font-black text-cyan-800 tracking-tight">S/. {{ number_format($totalesPorMetodo['YAPE'] ?? 0, 2) }}</span>
            </div>

            {{-- Tarjeta 3: Plin --}}
            <div class="bg-sky-50/60 border border-sky-100 p-5 rounded-3xl shadow-sm">
                <span class="block text-[10px] font-black text-sky-600 uppercase tracking-wider">Plin</span>
                <span class="text-2xl font-black text-sky-800 tracking-tight">S/. {{ number_format($totalesPorMetodo['PLIN'] ?? 0, 2) }}</span>
            </div>

            {{-- Tarjeta 4: Banco Transferencias --}}
            <div class="bg-purple-50/60 border border-purple-100 p-5 rounded-3xl shadow-sm">
                <span class="block text-[10px] font-black text-purple-600 uppercase tracking-wider">Banco (Transferencias)</span>
                <span class="text-2xl font-black text-purple-800 tracking-tight">S/. {{ number_format($totalesPorMetodo['TRANSFERENCIA'] ?? 0, 2) }}</span>
            </div>

            {{-- Tarjeta 5: Créditos / Deudas --}}
            <div class="bg-amber-50/60 border border-amber-100 p-5 rounded-3xl shadow-sm ">
                <span class="block text-[10px] font-black text-amber-600 uppercase tracking-wider">Ventas al Crédito</span>
                <span class="text-2xl font-black text-amber-800 tracking-tight">S/. {{ number_format($totalCreditoPeriodo, 2) }}</span>
            </div>

            {{-- Tarjeta 6: Total General de Ventas --}}
            <div class="bg-slate-900 p-5 rounded-3xl text-white shadow-lg">
                <span class="block text-[10px] font-black text-cyan-400 uppercase tracking-wider">Total Ventas (Inc. Crédito)</span>
                <span class="text-2xl font-black text-white tracking-tight">S/. {{ number_format($totalLiquidoPeriodo, 2) }}</span>
            </div>
        </div>

        {{-- TABLA DE AUDITORÍA OPERATIVA --}}
        <div class="bg-white border border-slate-100 rounded-[2.5rem] shadow-xl shadow-slate-100/40 overflow-hidden"
            x-data="{ anular: null, justificacion: '', enviando: false }">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse min-w-[1000px]">
                    <thead>
                        <tr class="bg-slate-50/75 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                            <th class="py-5 px-8">Código Operativo</th>
                            <th class="py-5 px-6">Cliente Receptor</th>
                            <th class="py-5 px-6">Ítems Despachados</th>
                            <th class="py-5 px-6 text-center">Logística / Modo</th>
                            <th class="py-5 px-6 text-center">Método / operación</th>
                            <th class="py-5 px-6 text-center">Estado Caja</th>
                            <th class="py-5 px-6 text-right">Monto Líquido</th>
                            <th class="py-5 px-8 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50 font-bold text-sm text-slate-600">
                        @forelse($ventas ?? [] as $venta)
                        <tr class="hover:bg-slate-50/40 transition-colors group">
                            <td class="py-5 px-8 font-black text-slate-800">
                                <span class="text-slate-900 bg-slate-100 px-2.5 py-1 rounded-lg text-xs tracking-wide">
                                    #OP-{{ str_pad($venta->id, 6, '0', STR_PAD_LEFT) }}
                                </span>
                                <span class="block text-[10px] text-slate-400 font-bold mt-2 ml-0.5">
                                    {{ \Carbon\Carbon::parse($venta->fechaVenta)->format('d/m/Y') }}
                                </span>
                            </td>
                            <td class="py-5 px-6">
                                <div class="text-slate-800 font-black tracking-tight">
                                    {{ $venta->cliente->nombre ?? 'Cliente General / Mostrador' }}
                                </div>
                                <span class="text-[10px] text-slate-400 font-bold uppercase tracking-wider block mt-0.5">
                                    Atendido por: {{ $venta->user->usuario ?? 'Responsable no identificado' }}
                                </span>
                                @if($venta->cobradoPor)
                                    <span class="text-[10px] text-emerald-600 font-bold uppercase tracking-wider block mt-0.5">
                                        Cobrado por: {{ $venta->cobradoPor->usuario }}
                                    </span>
                                @endif
                            </td>
                            <td class="py-5 px-6">
                                <div class="flex flex-wrap gap-1.5 max-w-xs">
                                    @forelse($venta->detalles ?? [] as $detalle)
                                    <span class="inline-flex items-center text-[11px] bg-slate-50 border border-slate-100 text-slate-700 px-2.5 py-1 rounded-xl font-bold shadow-sm">
                                        <strong class="text-blue-600 font-black mr-1">{{ $detalle->cantidad }}x</strong>
                                        {{ $detalle->producto->nombreProducto ?? 'Producto' }}
                                        <span class="text-[10px] text-slate-400 ml-1">c/u S/.{{ number_format($detalle->precio, 2) }}</span>
                                    </span>
                                    @empty
                                    <span class="text-xs text-slate-400 italic">Sin registros de productos</span>
                                    @endforelse
                                </div>
                            </td>
                            <td class="py-5 px-6 text-center">
                                @if(str_contains(strtoupper($venta->tipo_entrega ?? 'PLANTA'), 'PLANTA'))
                                <span class="px-3 py-1.5 rounded-xl text-[10px] font-black uppercase tracking-wider inline-flex items-center space-x-1 shadow-sm bg-blue-50 border border-blue-100 text-blue-700">
                                    <span>Planta</span>
                                </span>
                                @else
                                <span class="px-3 py-1.5 rounded-xl text-[10px] font-black uppercase tracking-wider inline-flex items-center space-x-1 shadow-sm bg-amber-50 border border-amber-100 text-amber-700">
                                    <span>Reparto</span>
                                </span>
                                @endif
                            </td>
                            <td class="py-5 px-6 text-center">
                                <span class="text-slate-600 bg-slate-50 border border-slate-100 text-[11px] font-black px-2.5 py-1 rounded-lg uppercase tracking-wide">
                                    {{ \App\Support\MetodoPago::descripcion($venta->metodoPago, $venta->pasarela_pago, $venta->nro_operacion_pago) }}
                                </span>
                            </td>
                            <td class="py-5 px-6 text-center">
                                <span class="px-3 py-1.5 rounded-xl text-[10px] font-black uppercase tracking-wider border shadow-sm
                                {{ in_array(($venta->estadoVenta ?? 'COMPLETADA'), ['COMPLETADA', 'CANCELADO'], true) ? 'bg-emerald-50 border-emerald-100 text-emerald-700' : (($venta->estadoVenta ?? '') === 'PENDIENTE' ? 'bg-amber-50 border-amber-100 text-amber-700' : 'bg-rose-50 border-rose-100 text-rose-700') }}">
                                    {{ \App\Support\EtiquetaOperacion::de($venta->estadoVenta ?? 'COMPLETADA') }}
                                </span>
                            </td>
                            <td class="py-5 px-6 text-right font-black text-slate-900 text-base">
                                <span class="text-xs font-bold text-slate-400 mr-0.5">S/.</span>{{ number_format($venta->total, 2) }}
                            </td>
                            <td class="py-5 px-8">
                                <div class="flex justify-end gap-2">
                                    <a href="{{ route('ventas.ticket', $venta->id) }}" target="_blank" rel="noopener" class="rounded-xl bg-slate-100 px-3 py-2 text-xs font-black text-slate-700 hover:bg-slate-200">Ticket</a>
                                    @if($venta->estadoVenta === \App\Models\Venta::ESTADO_ANULADO)
                                        <span class="rounded-xl px-3 py-2 text-xs font-bold text-slate-400" title="{{ $venta->motivo_anulacion }}">Anulada</span>
                                    @elsecan('anular ventas')
                                        <button type="button"
                                            @click="anular = {{ Illuminate\Support\Js::from(['id' => $venta->id, 'codigo' => '#OP-'.str_pad($venta->id, 6, '0', STR_PAD_LEFT), 'total' => number_format($venta->total, 2)]) }}; justificacion = ''"
                                            class="rounded-xl px-3 py-2 text-xs font-black text-rose-700 hover:bg-rose-50">Anular</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="8" class="py-16 text-center space-y-3">
                                <div class="w-12 h-12 bg-slate-50 border border-slate-100 rounded-2xl flex items-center justify-center mx-auto text-slate-400 shadow-inner">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"></path>
                                    </svg>
                                </div>
                                <div class="space-y-1">
                                    <p class="text-slate-500 text-base font-black tracking-tight">No hay registros comerciales en curso</p>
                                    <p class="text-xs text-slate-400 font-bold uppercase tracking-wider">Modifica los filtros o procesa una nueva carga</p>
                                </div>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @can('anular ventas')
            {{-- Confirmación de anulación: revierte stock, envases y deuda asociada. --}}
            <div x-cloak x-show="anular" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4" @keydown.escape.window="anular = null">
                <div class="w-full max-w-md rounded-3xl bg-white p-6 shadow-2xl" @click.outside="anular = null">
                    <h3 class="text-lg font-black text-slate-900">Anular venta <span x-text="anular?.codigo"></span></h3>
                    <p class="mt-1 text-sm text-slate-500">Se revertirán las existencias, los envases y la deuda pendiente de la venta por S/. <span x-text="anular?.total"></span>. Esta acción no se puede deshacer.</p>
                    <form method="POST" :action="`{{ url('/ventas') }}/${anular?.id}/anular`" class="mt-4 space-y-4" @submit="enviando = true">
                        @csrf
                        <label class="block text-xs font-black uppercase text-slate-600">Justificación
                            <textarea name="justificacion" x-model="justificacion" required minlength="10" maxlength="1000" rows="3" class="mt-1 w-full rounded-xl border-slate-300 text-sm" placeholder="Ej.: Error de digitación en la cantidad"></textarea>
                        </label>
                        <div class="grid grid-cols-2 gap-3">
                            <button type="button" @click="anular = null" class="btn-secondary justify-center">Cancelar</button>
                            <button :disabled="enviando || justificacion.trim().length < 10" class="rounded-xl bg-rose-600 px-4 py-2 text-sm font-black text-white disabled:opacity-60">Confirmar anulación</button>
                        </div>
                    </form>
                </div>
            </div>
            @endcan
        </div>

        {{-- REGISTRO HISTÓRICO DE AUDITORÍA DE CIERRES --}}
        @if(isset($cierresHistoricos) && count($cierresHistoricos) > 0)
        <div class="bg-white p-8 rounded-[2.5rem] border border-slate-100 shadow-xl shadow-slate-100/40 space-y-6">
            <h3 class="text-xl font-black text-slate-800 tracking-tight">Historial de Cierres de Caja Homologados</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs font-bold text-slate-600">
                    <thead>
                        <tr class="border-b border-slate-100 text-slate-400 uppercase tracking-wider">
                            <th class="pb-3">Fecha</th>
                            <th class="pb-3">Sede / turno</th>
                            <th class="pb-3">Responsables</th>
                            <th class="pb-3 text-right">Efectivo S/.</th>
                            <th class="pb-3 text-right">Sist. Total S/.</th>
                            <th class="pb-3 text-right">Físico Entregado S/.</th>
                            <th class="pb-3 text-center">Descuadre</th>
                            <th class="pb-3 text-center">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        @foreach($cierresHistoricos as $c)
                        <tr>
                            <td class="py-3">{{ \Carbon\Carbon::parse($c->fecha_cierre)->format('d/m/Y') }}</td>
                            <td class="py-3"><strong class="block text-slate-700">{{ $c->sede?->nombre ?? 'Sede histórica no disponible' }}</strong><span class="mt-1 inline-flex px-2 py-0.5 bg-slate-100 rounded-md uppercase text-[10px] font-black">{{ $c->turno }}</span></td>
                            <td class="py-3"><span class="block">Abrió: {{ $c->usuario?->usuario ?? 'No disponible' }}</span><span class="block text-[10px] text-slate-400">Cerró: {{ $c->cerradoPor?->usuario ?? 'No disponible' }}</span></td>
                            <td class="py-3 text-right">{{ number_format($c->total_efectivo, 2) }}</td>
                            <td class="py-3 text-right font-black">{{ number_format($c->total_sistema, 2) }}</td>
                            <td class="py-3 text-right font-black text-slate-800">{{ number_format($c->total_real_entregado, 2) }}</td>
                            <td class="py-3 text-center font-black {{ $c->descuadrado < 0 ? 'text-rose-600' : 'text-emerald-600' }}">
                                S/. {{ number_format($c->descuadrado, 2) }}
                            </td>
                            <td class="py-3 text-center">
                                <a href="{{ route('ventas.cierrePdf', $c->id) }}" class="inline-flex items-center px-3 py-1 bg-slate-900 text-white font-black text-[10px] uppercase rounded-lg hover:bg-black transition-all">
                                    Descargar comprobante
                                </a>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @endif

    </div>

    {{-- MODAL FLOTANTE COMPONENTE: FORMULARIO DE LIQUIDACIÓN DE TURNO --}}
    <div id="modalCierre" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4 hidden">
        <div class="bg-white rounded-[2rem] shadow-2xl max-w-2xl w-full p-8 border border-slate-100 space-y-6 transform transition-all scale-100 animate-fade-in max-h-[92vh] overflow-y-auto">
            <div class="flex items-center justify-between">
                <h3 class="text-xl font-black text-slate-800 tracking-tight">Liquidación Física de Turno</h3>
                <button type="button" onclick="cerrarModalCierre()" class="p-2 bg-slate-50 hover:bg-slate-100 rounded-full transition-colors" aria-label="Cerrar ventana">
                    <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                    </svg>
                </button>
            </div>

            <div id="cierreCargando" class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-xs font-bold text-slate-600">
                Actualizando operaciones vinculadas a la caja...
            </div>

            <form id="formCierreCaja" action="{{ route('ventas.cierreCaja') }}" method="POST" class="space-y-4 hidden">
                @csrf
                <input id="cajaIdPrevisualizada" type="hidden" name="caja_id_previsualizada">
                <input id="efectivoEsperadoPrevisualizado" type="hidden" name="efectivo_esperado_previsualizado">
                <div class="rounded-2xl border border-slate-200 bg-white p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-xs font-black text-slate-900">Caja #<span id="cierreCajaId">-</span> · <span id="cierreTurno">-</span></p>
                        <p class="text-[10px] font-bold text-slate-500">Corte: <span id="cierreActualizado">-</span></p>
                    </div>
                    <p class="mt-1 text-[10px] font-bold text-slate-500"><span id="cierreSede">Sede -</span> · Abierta por <span id="cierreAbiertaPor">-</span></p>
                    <p class="mt-1 text-[10px] font-bold text-slate-500">Fecha operativa: <span id="cierreFecha">-</span> · <span id="cierreOperaciones">0 ventas y 0 cobranzas</span></p>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 text-center">
                    <div class="rounded-xl bg-slate-50 p-3"><span class="block text-[9px] font-black uppercase text-slate-400">Fondo inicial</span><strong id="cierreInicial" class="text-slate-800">S/. 0.00</strong></div>
                    <div class="rounded-xl bg-emerald-50 p-3"><span class="block text-[9px] font-black uppercase text-emerald-600">Efectivo vendido</span><strong id="cierreEfectivo" class="text-emerald-800">S/. 0.00</strong></div>
                    <div class="rounded-xl bg-cyan-50 p-3"><span class="block text-[9px] font-black uppercase text-cyan-600">Yape</span><strong id="cierreYape" class="text-cyan-800">S/. 0.00</strong></div>
                    <div class="rounded-xl bg-sky-50 p-3"><span class="block text-[9px] font-black uppercase text-sky-600">Plin</span><strong id="cierrePlin" class="text-sky-800">S/. 0.00</strong></div>
                    <div class="rounded-xl bg-purple-50 p-3"><span class="block text-[9px] font-black uppercase text-purple-600">Transferencias</span><strong id="cierreTransferencia" class="text-purple-800">S/. 0.00</strong></div>
                    <div class="rounded-xl bg-amber-50 p-3"><span class="block text-[9px] font-black uppercase text-amber-600">Crédito</span><strong id="cierreCredito" class="text-amber-800">S/. 0.00</strong></div>
                    <div class="rounded-xl bg-blue-600 p-3 text-white"><span class="block text-[9px] font-black uppercase text-blue-100">Total operaciones</span><strong id="cierreTotal">S/. 0.00</strong></div>
                </div>

                <div class="rounded-2xl bg-slate-900 p-4 text-white flex items-center justify-between gap-4">
                    <div><span class="block text-[9px] font-black uppercase tracking-wider text-cyan-300">Efectivo esperado en gaveta</span><span class="text-[10px] text-slate-300">Fondo inicial + ventas/cobranzas en efectivo</span></div>
                    <strong id="cierreEsperado" class="text-2xl whitespace-nowrap">S/. 0.00</strong>
                </div>

                <div>
                    <label class="block text-[10px] font-black uppercase text-slate-400 mb-1">Efectivo Total Contado en Físico (S/.)</label>
                    <input id="efectivoContado" type="number" step="0.01" min="0" name="total_real_entregado" placeholder="Ingrese el conteo físico" required autocomplete="off" class="w-full bg-slate-50 border-0 rounded-xl px-4 py-3 text-sm font-black text-slate-800 focus:ring-2 focus:ring-blue-500">
                    <span class="block text-[9px] text-slate-400 font-bold mt-1">Suma todo el dinero en efectivo de la gaveta antes de procesar.</span>
                </div>

                <div id="cierreDiferencia" class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs font-black text-slate-700">Ingrese el efectivo contado para calcular la diferencia.</div>

                <div>
                    <label class="block text-[10px] font-black uppercase text-slate-400 mb-1">Observaciones / Novedades</label>
                    <textarea name="observaciones" rows="2" placeholder="Faltantes, billetes falsos, vales pendientes..." class="w-full bg-slate-50 border-0 rounded-xl px-4 py-3 text-xs font-bold text-slate-700 focus:ring-2 focus:ring-blue-500"></textarea>
                </div>

                <div class="pt-2 flex space-x-3">
                    <button type="button" onclick="cerrarModalCierre()" class="w-1/2 text-center bg-slate-100 hover:bg-slate-200 text-slate-600 font-black text-xs uppercase py-4 rounded-xl transition-colors">
                        Cancelar
                    </button>
                    <button id="botonConfirmarCierre" type="submit" class="w-1/2 text-center bg-amber-500 hover:bg-amber-600 text-slate-900 font-black text-xs uppercase py-4 rounded-xl transition-all shadow-lg shadow-amber-500/10 disabled:opacity-50 disabled:cursor-not-allowed">
                        Efectuar Cierre
                    </button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
<script>
    const formatoMoneda = new Intl.NumberFormat('es-PE', { style: 'currency', currency: 'PEN' });
    let efectivoEsperadoCierre = 0;

    function cerrarModalCierre() {
        document.getElementById('modalCierre').classList.add('hidden');
    }

    async function abrirModalCierre() {
        const modal = document.getElementById('modalCierre');
        const cargando = document.getElementById('cierreCargando');
        const formulario = document.getElementById('formCierreCaja');
        modal.classList.remove('hidden');
        cargando.classList.remove('hidden');
        formulario.classList.add('hidden');

        try {
            const respuesta = await fetch(@json(route('ventas.cajaActiva.resumen')), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            const resultado = await respuesta.json();
            if (!respuesta.ok || !resultado.success) {
                throw new Error(resultado.message || 'No se pudo consultar la caja activa.');
            }

            const datos = resultado.data;
            efectivoEsperadoCierre = Number(datos.efectivo_esperado);
            document.getElementById('cajaIdPrevisualizada').value = datos.caja_id;
            document.getElementById('efectivoEsperadoPrevisualizado').value = Number(datos.efectivo_esperado).toFixed(2);
            document.getElementById('cierreCajaId').textContent = datos.caja_id;
            document.getElementById('cierreTurno').textContent = String(datos.turno).toUpperCase();
            document.getElementById('cierreSede').textContent = datos.sede || 'Sede no disponible';
            document.getElementById('cierreAbiertaPor').textContent = datos.abierta_por || 'No disponible';
            document.getElementById('cierreFecha').textContent = datos.fecha_operativa;
            document.getElementById('cierreActualizado').textContent = datos.actualizado_at;
            document.getElementById('cierreOperaciones').textContent = `${datos.cantidad_ventas} ventas y ${datos.cantidad_cobranzas} cobranzas`;
            document.getElementById('cierreInicial').textContent = formatoMoneda.format(datos.monto_inicial);
            document.getElementById('cierreEfectivo').textContent = formatoMoneda.format(datos.efectivo);
            document.getElementById('cierreYape').textContent = formatoMoneda.format(datos.yape);
            document.getElementById('cierrePlin').textContent = formatoMoneda.format(datos.plin);
            document.getElementById('cierreTransferencia').textContent = formatoMoneda.format(datos.transferencia);
            document.getElementById('cierreCredito').textContent = formatoMoneda.format(datos.credito);
            document.getElementById('cierreTotal').textContent = formatoMoneda.format(datos.total_sistema);
            document.getElementById('cierreEsperado').textContent = formatoMoneda.format(datos.efectivo_esperado);
            document.getElementById('efectivoContado').value = '';
            actualizarDiferenciaCierre();
            cargando.classList.add('hidden');
            formulario.classList.remove('hidden');
            document.getElementById('efectivoContado').focus();
        } catch (error) {
            cerrarModalCierre();
            Swal.fire({ icon: 'error', title: 'No se pudo abrir el cierre', text: error.message, confirmButtonText: 'Entendido' });
        }
    }

    function actualizarDiferenciaCierre() {
        const campo = document.getElementById('efectivoContado');
        const aviso = document.getElementById('cierreDiferencia');
        if (campo.value === '') {
            aviso.className = 'rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs font-black text-slate-700';
            aviso.textContent = 'Ingrese el efectivo contado para calcular la diferencia.';
            return;
        }
        const diferencia = Math.round((Number(campo.value) - efectivoEsperadoCierre) * 100) / 100;
        aviso.className = diferencia === 0
            ? 'rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-black text-emerald-800'
            : 'rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-black text-rose-800';
        aviso.textContent = diferencia === 0
            ? 'Caja cuadrada: no existe diferencia.'
            : `${diferencia > 0 ? 'Sobrante' : 'Faltante'}: ${formatoMoneda.format(Math.abs(diferencia))}`;
    }

    document.addEventListener('DOMContentLoaded', () => {
        const campo = document.getElementById('efectivoContado');
        const formulario = document.getElementById('formCierreCaja');
        campo?.addEventListener('input', actualizarDiferenciaCierre);
        formulario?.addEventListener('submit', async (evento) => {
            evento.preventDefault();
            const diferencia = Math.round((Number(campo.value) - efectivoEsperadoCierre) * 100) / 100;
            const confirmacion = await Swal.fire({
                icon: diferencia === 0 ? 'question' : 'warning',
                title: '¿Confirmar cierre de caja?',
                html: `Efectivo esperado: <b>${formatoMoneda.format(efectivoEsperadoCierre)}</b><br>Efectivo contado: <b>${formatoMoneda.format(Number(campo.value))}</b><br>Diferencia: <b>${formatoMoneda.format(diferencia)}</b>`,
                showCancelButton: true,
                confirmButtonText: 'Sí, cerrar turno',
                cancelButtonText: 'Volver a revisar',
                confirmButtonColor: '#d97706',
            });
            if (!confirmacion.isConfirmed) return;
            const boton = document.getElementById('botonConfirmarCierre');
            boton.disabled = true;
            boton.textContent = 'Procesando...';
            formulario.submit();
        });
    });
</script>
@if(session('descargar_cierre_id'))
<script>
    document.addEventListener("DOMContentLoaded", function() {
        // Genera la URL dinámica hacia la ruta de descarga usando el ID del cierre en sesión
        const urlDescarga = @json(route('ventas.cierrePdf', session('descargar_cierre_id')));

        // Ejecuta la descarga en segundo plano
        window.location.href = urlDescarga;
    });
</script>
@endif
