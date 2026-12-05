<x-app-layout>
    
    @php($aperturasPendientes = $aperturasEnvase->where('habilitado', true))
    <div class="min-h-screen bg-slate-50/70 py-8" x-data="almacenUI()">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <header class="flex flex-col gap-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm md:flex-row md:items-center md:justify-between">
                <div><p class="text-xs font-black uppercase tracking-[0.2em] text-emerald-600">Operaciones · Almacén</p><h1 class="mt-1 text-2xl font-black text-slate-900">Insumos y suministros</h1><p class="mt-1 text-sm text-slate-500">Consulta existencias y ejecuta las tareas habituales del almacén.</p></div>
                <div data-testid="acciones-principales-almacen" class="flex w-full flex-col gap-2 sm:w-auto sm:flex-row sm:flex-wrap sm:justify-end">
                    <div class="relative" @click.outside="configuracionAbierta=false">
                        <button type="button" @click="configuracionAbierta=!configuracionAbierta" @keydown.escape.window="configuracionAbierta=false" :aria-expanded="configuracionAbierta" class="btn-secondary w-full justify-center sm:w-auto">
                            <i class="fas fa-cog text-slate-400"></i>
                            Configuración
                            <i class="fas fa-chevron-down text-[10px] text-slate-400 transition" :class="configuracionAbierta && 'rotate-180'"></i>
                        </button>
                        <div x-cloak x-show="configuracionAbierta" x-transition.origin.top.right data-testid="menu-configuracion-almacen" class="absolute left-0 z-30 mt-2 w-full min-w-72 overflow-hidden rounded-2xl border border-slate-200 bg-white p-2 shadow-xl sm:left-auto sm:right-0" role="menu">
                            <p class="px-3 pb-1 pt-2 text-[10px] font-black uppercase tracking-[.16em] text-slate-400">Catálogos del almacén</p>
                            <button type="button" @click="configuracionAbierta=false; abrirCategorias()" class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left hover:bg-slate-50" role="menuitem">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-violet-50 text-violet-700"><i class="fas fa-tags"></i></span>
                                <span><strong class="block text-sm text-slate-800">Categorías</strong><small class="text-xs text-slate-500">Organizar los artículos</small></span>
                            </button>
                            <button type="button" @click="configuracionAbierta=false; abrirTipos()" class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left hover:bg-slate-50" role="menuitem">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-sky-50 text-sky-700"><i class="fas fa-bottle-water"></i></span>
                                <span><strong class="block text-sm text-slate-800">Tipos de envase</strong><small class="text-xs text-slate-500">Capacidades y presentaciones</small></span>
                            </button>
                            @can('ajustar inventario')
                                <div class="my-2 border-t border-slate-100"></div>
                                <p class="px-3 pb-1 pt-1 text-[10px] font-black uppercase tracking-[.16em] text-slate-400">Puesta en marcha</p>
                                <button type="button" @click="configuracionAbierta=false; abrirApertura()" class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left hover:bg-amber-50" role="menuitem">
                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-800"><i class="fas fa-box-open"></i></span>
                                    <span class="min-w-0 flex-1"><strong class="block text-sm text-slate-800">Saldo inicial de envases</strong><small class="block text-xs text-slate-500">{{ $aperturasPendientes->count() > 0 ? $aperturasPendientes->count().' pendiente(s)' : 'Consultar estado de apertura' }}</small></span>
                                </button>
                            @endcan
                        </div>
                    </div>
                    <a href="{{ route('compras.create') }}" class="btn-primary justify-center"><i class="fas fa-cart-plus"></i> Registrar compra</a>
                    <button type="button" @click="nuevo" class="btn-secondary justify-center"><i class="fas fa-plus"></i>Nuevo artículo</button>
                </div>
            </header>

            @if(isset($errors) && $errors->any())<div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-bold text-rose-800">{{ $errors->first() }}</div>@endif

            @if(isset($insumosConLotesVencidos) && $insumosConLotesVencidos->isNotEmpty())
                <section data-testid="aviso-lotes-vencidos" class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3">
                    <div class="flex flex-wrap items-start gap-x-3 gap-y-2">
                        <span class="mt-0.5 inline-flex shrink-0 items-center gap-1.5 rounded-full bg-rose-100 px-2.5 py-1 text-[10px] font-black uppercase tracking-wide text-rose-700"><i class="fas fa-triangle-exclamation"></i> Vencidos</span>
                        <div class="min-w-0 flex-1">
                            <p class="text-[11px] font-semibold text-rose-700/80">No pueden consumirse en producción.</p>
                            <div class="mt-1 space-y-0.5">
                                @foreach($insumosConLotesVencidos as $insumoVencido)
                                    <p class="text-xs font-bold leading-5 text-rose-800">{{ $insumoVencido->nombre_insumo }}: {{ rtrim(rtrim(number_format((float) $insumoVencido->saldo_vencido, 3, '.', ','), '0'), '.') }} {{ $insumoVencido->unidad_medida }} vencidos pendientes de baja · <a href="{{ route('inventarios.lotes', ['inventario' => $insumoVencido, 'estado' => 'VENCIDO']) }}" class="underline decoration-rose-300 underline-offset-2">dar de baja</a>@if((int) $insumoVencido->lotes_disponibles_count === 0) <span class="ml-1 inline-flex rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-black uppercase tracking-wide text-rose-700">sin lotes vigentes</span>@endif</p>
                                @endforeach
                            </div>
                        </div>
                        <a href="{{ route('compras.create') }}" class="inline-flex shrink-0 items-center justify-center rounded-lg bg-rose-600 px-3 py-1.5 text-[11px] font-black text-white transition hover:bg-rose-500">Registrar compra</a>
                    </div>
                </section>
            @endif

            @can('ajustar inventario')
                @if($aperturasPendientes->isNotEmpty())
                    <section data-testid="aviso-saldo-inicial" class="flex flex-col gap-4 rounded-2xl border border-amber-200 bg-amber-50 p-4 sm:flex-row sm:items-center sm:justify-between">
                        <div class="flex min-w-0 items-start gap-3">
                            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-lg text-amber-800"><i class="fas fa-box-open"></i></span>
                            <div><p class="text-xs font-black uppercase tracking-[.14em] text-amber-700">Configuración inicial pendiente</p><h2 class="mt-0.5 font-black text-slate-900">¿La empresa ya tenía envases antes de usar AquaVida?</h2><p class="mt-1 text-sm text-slate-600">Registra una sola vez las existencias físicas iniciales, sin crear compras antiguas. Hay {{ $aperturasPendientes->count() }} {{ $aperturasPendientes->count() === 1 ? 'presentación disponible' : 'presentaciones disponibles' }}.</p></div>
                        </div>
                        <button type="button" @click="abrirApertura" class="inline-flex shrink-0 items-center justify-center rounded-xl bg-amber-500 px-4 py-2.5 text-sm font-black text-slate-950 transition hover:bg-amber-400">Registrar saldo inicial</button>
                    </section>
                @endif
            @endcan

            <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <x-erp.metric-card label="Envases en planta" :value="number_format($totalEnvasesPlanta, 0).' UND'" detail="Total físico: vacíos y llenos dentro de planta · todas las presentaciones" tone="sky">
                    <x-slot:icon><svg data-icon="envases-planta" aria-hidden="true" viewBox="0 0 24 24" fill="none" class="h-5 w-5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 4l9 6.5"/><path d="M5 9.5V20h14V9.5"/><path d="M8 20v-6h8v6"/><path d="M9 10h6"/></svg></x-slot:icon>
                </x-erp.metric-card>
                <x-erp.metric-card label="Envases en clientes" :value="number_format((float) $totalEnvasesClientes, 0).' UND'" tone="emerald">
                    <x-slot:icon><svg data-icon="envases-clientes" aria-hidden="true" viewBox="0 0 24 24" fill="none" class="h-5 w-5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6M16 11h6"/></svg></x-slot:icon>
                </x-erp.metric-card>
                <x-erp.metric-card label="Artículos visibles" :value="$insumos->count()" tone="violet">
                    <x-slot:icon><svg data-icon="articulos-visibles" aria-hidden="true" viewBox="0 0 24 24" fill="none" class="h-5 w-5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m21 8-9-5-9 5 9 5 9-5Z"/><path d="m3 8 9 5 9-5"/><path d="m3 12 9 5 9-5"/><path d="m3 16 9 5 9-5"/></svg></x-slot:icon>
                </x-erp.metric-card>
                <x-erp.metric-card label="Reponer ahora" :value="$alertasStock" detail="En mínimo o por debajo" tone="rose">
                    <x-slot:icon><svg data-icon="reponer-ahora" aria-hidden="true" viewBox="0 0 24 24" fill="none" class="h-5 w-5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M10.3 3.7 2.5 17.2A2 2 0 0 0 4.2 20h15.6a2 2 0 0 0 1.7-2.8L13.7 3.7a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg></x-slot:icon>
                </x-erp.metric-card>
            </section>

            <form method="GET" class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 md:grid-cols-5">
                <input name="search" value="{{ $filtros['search'] ?? '' }}" placeholder="Buscar artículo…" class="rounded-xl border-slate-200 text-sm md:col-span-2">
                <select name="categoria" class="rounded-xl border-slate-200 text-sm"><option value="">Todas las categorías</option>@foreach($categoriasInsumo as $categoria)<option value="{{ $categoria->id }}" @selected(($filtros['categoria'] ?? null) == $categoria->id)>{{ $categoria->nombre }}</option>@endforeach</select>
                <select name="estado_stock" class="rounded-xl border-slate-200 text-sm"><option value="">Cualquier stock</option><option value="critico" @selected(($filtros['estado_stock'] ?? '') === 'critico')>Reponer</option><option value="disponible" @selected(($filtros['estado_stock'] ?? '') === 'disponible')>Disponible</option></select>
                <div class="flex gap-2"><button class="btn-primary flex-1 justify-center">Filtrar</button><a href="{{ route('produccion.materiaprima') }}" class="btn-secondary justify-center">Limpiar</a></div>
            </form>

            <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-col gap-3 border-b border-slate-100 p-6 sm:flex-row sm:items-center sm:justify-between"><div><h2 class="font-black text-slate-900">Existencias operativas</h2><p class="text-xs text-slate-500">FEFO prioriza lo próximo a vencer; sin vencimiento se usa FIFO.</p></div><p class="inline-flex items-center gap-2 rounded-xl bg-sky-50 px-3 py-2 text-xs font-semibold text-sky-800"><i class="fas fa-circle-info"></i> Los ingresos valorizados se reciben desde Compras.</p></div>
                <div class="overflow-x-auto"><table class="w-full min-w-[980px] text-left text-sm">
                    <thead class="bg-slate-900 text-[10px] font-black uppercase tracking-wider text-slate-300"><tr><th class="p-4">Artículo</th><th class="p-4">Clasificación</th><th class="p-4 text-right">Stock</th><th class="p-4">Próximo lote</th><th class="p-4">Ubicación</th><th class="p-4 text-right">Acciones</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                    @forelse($insumos as $insumo)
                        @php($critico = (float) $insumo->stock_actual <= (float) $insumo->stock_minimo_alerta)
                        <tr class="hover:bg-slate-50/70">
                            <td class="p-4"><strong class="block text-slate-900">{{ $insumo->nombre_insumo }}</strong><span class="text-[10px] font-bold text-slate-400">INS-{{ str_pad((string)$insumo->id, 4, '0', STR_PAD_LEFT) }}</span>@if($insumo->tipoEnvase)<span class="ml-2 rounded bg-sky-50 px-2 py-0.5 text-[10px] font-black text-sky-700">{{ $insumo->tipoEnvase->nombre }}</span>@endif @if($insumo->naturaleza === 'ENVASE_NUEVO' || in_array($insumo->slug, ['envases_nuevos','envase_nuevo_20l'], true))<span class="mt-1 block text-[10px] font-black uppercase text-sky-700">Insumo de compra · incorporado a Envases en Planta</span>@endif</td>
                            <td class="p-4"><span class="rounded-full bg-violet-50 px-2.5 py-1 text-[10px] font-black text-violet-700">{{ $insumo->categoria?->nombre ?? 'Sin clasificar' }}</span><span class="mt-1 block text-[10px] text-slate-400">{{ str_replace('_', ' ', $insumo->naturaleza) }} · {{ $insumo->permite_receta ? 'USO EN RECETA' : 'USO INTERNO' }}</span></td>
                            <td class="p-4 text-right"><strong class="text-base {{ $critico ? 'text-rose-700' : 'text-slate-900' }}">{{ number_format((float)$insumo->stock_actual, 3) }} {{ $insumo->unidad_medida }}</strong><span class="block text-[10px] {{ $critico ? 'text-rose-600' : 'text-slate-400' }}">Mínimo: {{ number_format((float)$insumo->stock_minimo_alerta, 3) }}</span><span class="block text-[10px] font-bold text-slate-500">Costo prom.: S/ {{ number_format((float)$insumo->precio_unitario, 4) }}</span></td>
                            <td class="p-4">@if($insumo->siguienteLote)<strong class="text-xs">{{ $insumo->siguienteLote->codigo_lote }}</strong><span class="block text-[10px] text-slate-500">Saldo {{ number_format((float)$insumo->siguienteLote->saldo_actual, 3) }} · {{ $insumo->lotes_disponibles_count }} lote(s)</span>@else<span class="text-xs text-slate-400">Sin lote disponible</span>@endif</td>
                            <td class="p-4 text-xs font-semibold text-slate-600">{{ $insumo->ubicacion ?: 'Sin asignar' }}</td>
                            <td class="p-4"><div class="flex justify-end gap-2"><a href="{{ route('inventarios.lotes', $insumo) }}" class="rounded-xl bg-sky-50 px-3 py-2 text-xs font-black text-sky-700">Lotes</a><button type="button" @click="editar({{ Illuminate\Support\Js::from(['id'=>$insumo->id,'nombre_insumo'=>$insumo->nombre_insumo,'categoria_insumo_id'=>$insumo->categoria_insumo_id,'naturaleza'=>$insumo->naturaleza,'unidad_medida'=>$insumo->unidad_medida,'stock_minimo_alerta'=>(float)$insumo->stock_minimo_alerta,'tipo_envase_id'=>$insumo->tipo_envase_id,'ubicacion'=>$insumo->ubicacion,'es_reutilizable'=>$insumo->es_reutilizable,'controla_stock'=>$insumo->controla_stock,'permite_receta'=>$insumo->permite_receta,'requiere_lote'=>$insumo->requiere_lote,'requiere_vencimiento'=>$insumo->requiere_vencimiento]) }})" class="rounded-xl bg-slate-100 px-3 py-2 text-xs font-black text-slate-700">Editar</button></div></td>
                        </tr>
                    @empty<tr><td colspan="6" class="p-12 text-center font-bold text-slate-500">No hay artículos que coincidan con los filtros.</td></tr>@endforelse
                    </tbody>
                </table></div>
            </section>
        </div>

        @can('ajustar inventario')
        <div x-cloak x-show="modalApertura" class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/60 p-4" @keydown.escape.window="modalApertura=false">
            <div class="mx-auto my-8 max-w-4xl overflow-hidden rounded-3xl bg-white shadow-2xl" @click.outside="modalApertura=false">
                <div class="bg-gradient-to-r from-menu to-sky-800 px-6 py-5 text-white">
                    <div class="flex items-start justify-between gap-4"><div><p class="text-[10px] font-black uppercase tracking-[.2em] text-amber-300">Configuración de puesta en marcha</p><h2 class="mt-1 text-xl font-black">Saldo inicial de envases en planta</h2><p class="mt-1 max-w-2xl text-xs text-sky-100">Registra bidones que la empresa ya poseía antes de usar el sistema. No genera compra, deuda, caja ni comprobante.</p></div><button type="button" @click="modalApertura=false" class="text-2xl text-white/70 hover:text-white">×</button></div>
                </div>
                <div class="grid gap-6 p-6 lg:grid-cols-[1fr_.95fr]">
                    <section>
                        <h3 class="text-sm font-black text-slate-900">Estado por presentación</h3><p class="mb-3 text-xs text-slate-500">Una presentación deja de admitir apertura desde su primer movimiento operativo.</p>
                        <div class="max-h-[390px] space-y-2 overflow-y-auto pr-1">
                            @forelse($aperturasEnvase as $apertura)
                                <article class="rounded-2xl border p-4 {{ $apertura['habilitado'] ? 'border-emerald-200 bg-emerald-50/60' : 'border-slate-200 bg-slate-50' }}">
                                    <div class="flex items-start justify-between gap-3"><div><strong class="block text-sm text-slate-900">{{ $apertura['nombre'] }}</strong><span class="text-[10px] font-bold text-slate-400">{{ $apertura['codigo'] }} · {{ number_format($apertura['capacidad_litros'], 3) }} L</span></div><span class="rounded-full px-2.5 py-1 text-[10px] font-black {{ $apertura['habilitado'] ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' }}">{{ $apertura['habilitado'] ? 'DISPONIBLE' : 'YA OPERATIVA' }}</span></div>
                                    <div class="mt-2 flex items-end justify-between gap-3"><p class="text-[11px] {{ $apertura['habilitado'] ? 'text-emerald-700' : 'text-slate-500' }}">{{ $apertura['motivo'] }}</p><strong class="whitespace-nowrap text-xs text-slate-700">{{ number_format($apertura['stock_actual'], 0) }} UND</strong></div>
                                </article>
                            @empty
                                <div class="rounded-2xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">Primero crea un tipo de envase.</div>
                            @endforelse
                        </div>
                    </section>
                    <section class="rounded-2xl border border-amber-200 bg-amber-50/50 p-5">
                        @if($aperturasEnvase->contains('habilitado', true))
                            <div><p class="text-xs font-black uppercase tracking-wider text-amber-700">Asiento único y auditable</p><h3 class="mt-1 text-lg font-black text-slate-900">Registrar conteo de apertura</h3><p class="mt-1 text-xs text-slate-600">El costo es referencial y puede quedar en cero si ya no se conoce.</p></div>
                            <form method="POST" action="{{ route('inventarios.configurarStockInicial') }}" class="mt-5 space-y-4">@csrf<input type="hidden" name="_origen_formulario" value="saldo_apertura">
                                <label class="block text-xs font-black uppercase text-slate-700">Presentación<select name="tipo_envase_id" required class="mt-1 w-full rounded-xl border-amber-200 bg-white text-sm"><option value="">Seleccionar</option>@foreach($aperturasEnvase->where('habilitado', true) as $apertura)<option value="{{ $apertura['id'] }}" @selected(old('tipo_envase_id') == $apertura['id'])>{{ $apertura['nombre'] }}</option>@endforeach</select></label>
                                <div class="grid gap-3 sm:grid-cols-2"><label class="text-xs font-black uppercase text-slate-700">Cantidad física<input type="number" name="cantidad" min="1" max="1000000" step="1" value="{{ old('cantidad') }}" required class="mt-1 w-full rounded-xl border-amber-200 bg-white text-sm" placeholder="Ej. 250"></label><label class="text-xs font-black uppercase text-slate-700">Costo histórico unitario<input type="number" name="costo_unitario" min="0" step="0.0001" value="{{ old('costo_unitario') }}" class="mt-1 w-full rounded-xl border-amber-200 bg-white text-sm" placeholder="Opcional"></label></div>
                                <label class="block text-xs font-black uppercase text-slate-700">Fecha del conteo<input type="date" name="fecha_inventario" max="{{ today()->toDateString() }}" value="{{ old('fecha_inventario', today()->toDateString()) }}" required class="mt-1 w-full rounded-xl border-amber-200 bg-white text-sm"></label>
                                <label class="block text-xs font-black uppercase text-slate-700">Justificación<textarea name="justificacion" minlength="10" maxlength="500" rows="3" required class="mt-1 w-full rounded-xl border-amber-200 bg-white text-sm" placeholder="Ej. Inventario físico existente antes de implementar el sistema">{{ old('justificacion') }}</textarea></label>
                                <label class="flex items-start gap-3 rounded-xl border border-amber-200 bg-white p-3 text-xs font-semibold text-slate-700"><input type="checkbox" name="confirmacion" value="1" required class="mt-0.5 rounded text-amber-600"><span>Confirmo que estas unidades existían antes del uso del sistema y que no corresponden a una compra actual.</span></label>
                                <div class="rounded-xl bg-white p-3 text-[11px] text-slate-600"><strong class="text-slate-800">Resultado:</strong> lote de apertura + Kardex `APERTURA`. No se modifican compras, caja ni cuentas por pagar.</div>
                                <button class="inline-flex w-full items-center justify-center rounded-xl bg-amber-500 px-5 py-3 text-sm font-black text-slate-950 shadow-lg shadow-amber-200 transition hover:bg-amber-400">Registrar saldo inicial</button>
                            </form>
                        @else
                            <div class="flex h-full min-h-64 flex-col items-center justify-center text-center"><div class="flex h-14 w-14 items-center justify-center rounded-2xl bg-emerald-100 text-2xl text-emerald-700">✓</div><h3 class="mt-4 text-lg font-black text-slate-900">Inventario ya operativo</h3><p class="mt-2 max-w-sm text-sm text-slate-600">Todas las presentaciones tienen movimientos. Esto es correcto si comenzaste registrando compras desde cero.</p><p class="mt-3 text-xs font-bold text-amber-800">Para diferencias posteriores utiliza Control y Kardex → Ajustes y toma física.</p></div>
                        @endif
                    </section>
                </div>
            </div>
        </div>
        @endcan

        <div x-cloak x-show="modalInsumo" class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/60 p-4" @keydown.escape.window="modalInsumo=false"><div class="mx-auto my-8 max-w-2xl rounded-3xl bg-white p-6 shadow-2xl" @click.outside="modalInsumo=false">
            <h2 class="text-xl font-black" x-text="form.id ? 'Editar artículo' : 'Crear artículo'"></h2><p class="text-xs text-slate-500">Clasificarlo correctamente evita que limpieza, EPP o mantenimiento aparezcan en recetas.</p>
            <form method="POST" :action="form.id ? `{{ url('/produccion/materia-prima/insumo') }}/${form.id}` : '{{ route('inventarios.storeInsumo') }}'" class="mt-5 space-y-4">@csrf<template x-if="form.id"><input type="hidden" name="_method" value="PUT"></template>
                <div class="grid gap-4 sm:grid-cols-2"><label class="text-xs font-black uppercase text-slate-600">Nombre<input name="nombre_insumo" x-model="form.nombre_insumo" required class="mt-1 w-full rounded-xl border-slate-300 text-sm"></label><label class="text-xs font-black uppercase text-slate-600">Categoría<select name="categoria_insumo_id" x-model="form.categoria_insumo_id" @change="normalizarOpciones" required class="mt-1 w-full rounded-xl border-slate-300 text-sm"><option value="">Seleccionar</option>@foreach($categoriasInsumo as $categoria)<option value="{{ $categoria->id }}">{{ $categoria->nombre }}</option>@endforeach</select></label></div>
                <div class="grid gap-4 sm:grid-cols-3"><label class="text-xs font-black uppercase text-slate-600">Naturaleza<select name="naturaleza" x-model="form.naturaleza" @change="limpiarDatosNaturaleza" required class="mt-1 w-full rounded-xl border-slate-300 text-sm"><option value="MATERIA_PRIMA">Materia prima</option><option value="EMPAQUE">Empaque</option><option value="ENVASE_NUEVO">Envase nuevo</option><option value="LIMPIEZA">Limpieza</option><option value="EPP">EPP</option><option value="MANTENIMIENTO">Mantenimiento</option><option value="ADMINISTRATIVO">Administrativo</option></select></label><label class="text-xs font-black uppercase text-slate-600">Unidad<select name="unidad_medida" x-model="form.unidad_medida" required class="mt-1 w-full rounded-xl border-slate-300 text-sm">@foreach(['UND','KG','G','MG','LTS','ML','GAL'] as $unidad)<option>{{ $unidad }}</option>@endforeach</select></label><label class="text-xs font-black uppercase text-slate-600">Stock mínimo<input type="number" min="0" step="0.001" name="stock_minimo_alerta" x-model="form.stock_minimo_alerta" required class="mt-1 w-full rounded-xl border-slate-300 text-sm"></label></div>
                <div class="grid gap-4 sm:grid-cols-2"><label class="text-xs font-black uppercase text-slate-600">Ubicación<input name="ubicacion" x-model="form.ubicacion" placeholder="Ej. Estante A-02" class="mt-1 w-full rounded-xl border-slate-300 text-sm"></label><label x-show="form.naturaleza==='ENVASE_NUEVO'" class="text-xs font-black uppercase text-slate-600">Tipo de envase<select name="tipo_envase_id" x-model="form.tipo_envase_id" :disabled="form.naturaleza!=='ENVASE_NUEVO'" :required="form.naturaleza==='ENVASE_NUEVO'" class="mt-1 w-full rounded-xl border-slate-300 text-sm"><option value="">Seleccionar</option>@foreach($tiposEnvase as $tipo)<option value="{{ $tipo->id }}">{{ $tipo->nombre }}</option>@endforeach</select></label></div>
                <template x-if="!form.id"><label class="block text-xs font-black uppercase text-slate-600">Stock de apertura<input type="number" min="0" step="0.001" name="stock_actual" x-model="form.stock_actual" required class="mt-1 w-full rounded-xl border-slate-300 text-sm"><span class="mt-1 block normal-case font-normal text-slate-400">Luego los ingresos se registran mediante Compras.</span></label></template>
                <div class="grid gap-2 sm:grid-cols-2"><template x-for="op in opciones"><label class="flex items-center gap-3 rounded-xl border border-slate-200 p-3 text-sm font-bold" :class="opcionDeshabilitada(op.nombre) ? 'cursor-not-allowed bg-slate-50 text-slate-400' : 'text-slate-700'"><input type="hidden" :name="op.nombre" value="0"><input type="checkbox" :name="op.nombre" value="1" x-model="form[op.nombre]" @change="normalizarOpciones" :disabled="opcionDeshabilitada(op.nombre)" class="rounded text-emerald-600 disabled:opacity-50"><span x-text="op.etiqueta"></span></label></template></div>
                <div class="rounded-xl border px-3 py-2 text-xs" :class="puedeParticiparEnReceta() ? 'border-emerald-100 bg-emerald-50 text-emerald-800' : 'border-amber-100 bg-amber-50 text-amber-800'">
                    <span x-show="puedeParticiparEnReceta()">Los componentes recuperables pueden reutilizarse en producción y reducir el consumo de material nuevo; esto no crea custodia de cliente.</span>
                    <span x-show="!puedeParticiparEnReceta()">Esta categoría o naturaleza es de uso interno y no puede participar en recetas ni registrar material recuperado.</span>
                </div>
                <div class="grid grid-cols-2 gap-3"><button type="button" @click="modalInsumo=false" class="btn-secondary justify-center">Cancelar</button><button class="btn-primary justify-center">Guardar artículo</button></div>
            </form>
        </div></div>

        <div x-cloak x-show="modalTipo" class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/60 p-4" @keydown.escape.window="modalTipo=false"><div class="mx-auto my-8 max-w-3xl rounded-3xl bg-white p-6 shadow-2xl" @click.outside="modalTipo=false">
            <div class="flex items-start justify-between"><div><h2 class="text-xl font-black text-slate-900">Tipos de envase</h2><p class="text-xs text-slate-500">Administra presentaciones por capacidad y material sin perder su historial.</p></div><button type="button" @click="modalTipo=false" class="text-2xl text-slate-400">×</button></div>
            <div class="mt-5 max-h-64 overflow-y-auto rounded-2xl border border-slate-200"><table class="w-full min-w-[640px] text-left text-xs"><thead class="sticky top-0 bg-slate-50 font-black uppercase text-slate-500"><tr><th class="p-3">Presentación</th><th class="p-3">Capacidad</th><th class="p-3">Condición</th><th class="p-3">Uso</th><th class="p-3 text-right">Acción</th></tr></thead><tbody class="divide-y divide-slate-100">
                @forelse($tiposEnvase as $tipo)
                    @php($usoTipo = $tipo->insumos_count + $tipo->productos_count + $tipo->movimientos_count + $tipo->saldos_clientes_count)
                    <tr><td class="p-3"><strong class="block text-slate-800">{{ $tipo->nombre }}</strong><span class="text-[10px] text-slate-400">{{ $tipo->codigo }} · {{ $tipo->material ?: 'Material no indicado' }}</span></td><td class="p-3 font-black text-sky-700">{{ number_format((float)$tipo->capacidad_litros, 3) }} L</td><td class="p-3"><span class="rounded-full px-2 py-1 font-black {{ $tipo->retornable ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">{{ $tipo->retornable ? 'Retornable' : 'No retornable' }}</span></td><td class="p-3"><span class="font-black text-slate-700">{{ $usoTipo }}</span><span class="block text-[10px] text-slate-400">vínculo(s)</span></td><td class="p-3 text-right"><button type="button" @click="editarTipo({{ Illuminate\Support\Js::from(['id'=>$tipo->id,'nombre'=>$tipo->nombre,'capacidad_litros'=>(float)$tipo->capacidad_litros,'material'=>$tipo->material,'retornable'=>$tipo->retornable,'en_uso'=>$usoTipo > 0]) }})" class="rounded-lg bg-slate-100 px-3 py-2 font-black text-slate-700">Editar</button></td></tr>
                @empty<tr><td colspan="5" class="p-8 text-center text-slate-400">Aún no hay presentaciones configuradas.</td></tr>@endforelse
            </tbody></table></div>
            <form method="POST" :action="tipoForm.id ? `{{ url('/produccion/tipos-envase') }}/${tipoForm.id}` : '{{ route('inventarios.tiposEnvase.store') }}'" class="mt-5 rounded-2xl border border-slate-200 bg-slate-50 p-4">@csrf<template x-if="tipoForm.id"><input type="hidden" name="_method" value="PUT"></template>
                <div class="mb-3 flex items-center justify-between"><div><h3 class="font-black text-slate-900" x-text="tipoForm.id ? 'Editar tipo de envase' : 'Nuevo tipo de envase'"></h3><p x-show="tipoForm.en_uso" class="text-[11px] text-amber-700">Ya tiene operaciones: capacidad y condición retornable están protegidas.</p></div><button type="button" x-show="tipoForm.id" @click="nuevoTipo" class="text-xs font-black text-sky-700">+ Crear otro</button></div>
                <div class="grid gap-3 sm:grid-cols-2"><label class="text-xs font-black uppercase text-slate-600 sm:col-span-2">Nombre<input name="nombre" x-model="tipoForm.nombre" required maxlength="100" placeholder="Ej. Bidón retornable 15 L" class="mt-1 w-full rounded-xl border-slate-300 text-sm"></label><label class="text-xs font-black uppercase text-slate-600">Capacidad (litros)<input type="number" name="capacidad_litros" x-model="tipoForm.capacidad_litros" :readonly="tipoForm.en_uso" min="0.001" step="0.001" required class="mt-1 w-full rounded-xl border-slate-300 text-sm read-only:bg-slate-100 read-only:text-slate-500"></label><label class="text-xs font-black uppercase text-slate-600">Material<input name="material" x-model="tipoForm.material" maxlength="60" placeholder="PET, policarbonato, vidrio…" class="mt-1 w-full rounded-xl border-slate-300 text-sm"></label></div>
                <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><label class="flex items-center gap-3 text-sm font-bold text-slate-700"><input type="hidden" name="retornable" :value="tipoForm.retornable ? 1 : 0"><input type="checkbox" x-model="tipoForm.retornable" :disabled="tipoForm.en_uso" class="rounded text-sky-600 disabled:opacity-50">Es un envase retornable</label><button class="btn-primary justify-center" x-text="tipoForm.id ? 'Guardar cambios' : 'Agregar presentación'"></button></div>
            </form>
        </div></div>

        <div x-cloak x-show="modalCategoria" class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/60 p-4" @keydown.escape.window="modalCategoria=false"><div class="mx-auto my-8 max-w-3xl rounded-3xl bg-white p-6 shadow-2xl" @click.outside="modalCategoria=false">
            <div class="flex items-start justify-between"><div><h2 class="text-xl font-black text-slate-900">Categorías de artículos</h2><p class="text-xs text-slate-500">Las categorías organizan el almacén; la naturaleza continúa controlada por el sistema.</p></div><button type="button" @click="modalCategoria=false" class="text-2xl text-slate-400">×</button></div>
            <div class="mt-5 max-h-64 overflow-y-auto rounded-2xl border border-slate-200"><table class="w-full min-w-[620px] text-left text-xs"><thead class="sticky top-0 bg-slate-50 font-black uppercase text-slate-500"><tr><th class="p-3">Categoría</th><th class="p-3">Uso</th><th class="p-3">Artículos</th><th class="p-3 text-right">Acciones</th></tr></thead><tbody class="divide-y divide-slate-100">
                @foreach($categoriasGestion as $categoria)
                    @php($esSistema = in_array($categoria->codigo, ['MATERIA_PRIMA','AGUA_TRATAMIENTO','EMPAQUE','ENVASE','LIMPIEZA','EPP','MANTENIMIENTO','ADMINISTRATIVO'], true))
                    <tr class="{{ $categoria->activo ? '' : 'bg-slate-50 opacity-70' }}"><td class="p-3"><strong class="block text-slate-800">{{ $categoria->nombre }}</strong><span class="text-[10px] text-slate-400">{{ $categoria->codigo }} @if($esSistema)· ESTRUCTURAL @endif</span></td><td class="p-3"><span class="rounded-full px-2 py-1 font-black {{ $categoria->permite_receta ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">{{ $categoria->permite_receta ? 'Puede usarse en recetas' : 'Uso interno' }}</span></td><td class="p-3 font-black text-slate-700">{{ $categoria->insumos_count }}</td><td class="p-3"><div class="flex justify-end gap-2"><button type="button" @click="editarCategoria({{ Illuminate\Support\Js::from(['id'=>$categoria->id,'nombre'=>$categoria->nombre,'descripcion'=>$categoria->descripcion,'permite_receta'=>$categoria->permite_receta,'sistema'=>$esSistema]) }})" class="rounded-lg bg-slate-100 px-3 py-2 font-black text-slate-700">Editar</button>@unless($esSistema)<form method="POST" action="{{ route('inventarios.categoriasInsumo.estado', $categoria) }}">@csrf @method('PATCH')<button class="rounded-lg px-3 py-2 font-black {{ $categoria->activo ? 'text-amber-700 hover:bg-amber-50' : 'text-emerald-700 hover:bg-emerald-50' }}">{{ $categoria->activo ? 'Deshabilitar' : 'Habilitar' }}</button></form>@endunless</div></td></tr>
                @endforeach
            </tbody></table></div>
            <form method="POST" :action="categoriaForm.id ? `{{ url('/produccion/categorias-insumo') }}/${categoriaForm.id}` : '{{ route('inventarios.categoriasInsumo.store') }}'" class="mt-5 rounded-2xl border border-slate-200 bg-slate-50 p-4">@csrf<template x-if="categoriaForm.id"><input type="hidden" name="_method" value="PUT"></template>
                <div class="mb-3 flex items-center justify-between"><div><h3 class="font-black text-slate-900" x-text="categoriaForm.id ? 'Editar categoría' : 'Nueva categoría'"></h3><p class="text-[11px] text-slate-500" x-show="categoriaForm.sistema">La categoría es estructural: su comportamiento no puede cambiar.</p></div><button type="button" x-show="categoriaForm.id" @click="nuevaCategoria" class="text-xs font-black text-cyan-700">+ Crear otra</button></div>
                <div class="grid gap-3 sm:grid-cols-2"><label class="text-xs font-black uppercase text-slate-600">Nombre<input name="nombre" x-model="categoriaForm.nombre" required maxlength="100" placeholder="Ej. Agua y tratamiento" class="mt-1 w-full rounded-xl border-slate-300 text-sm"></label><label class="text-xs font-black uppercase text-slate-600">Descripción<input name="descripcion" x-model="categoriaForm.descripcion" maxlength="500" placeholder="Qué artículos agrupa" class="mt-1 w-full rounded-xl border-slate-300 text-sm"></label></div>
                <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><label class="flex items-center gap-3 text-sm font-bold text-slate-700"><input type="hidden" name="permite_receta" value="0"><input type="checkbox" name="permite_receta" value="1" x-model="categoriaForm.permite_receta" :disabled="categoriaForm.sistema" class="rounded text-emerald-600">Puede contener artículos disponibles para recetas</label><button class="btn-primary justify-center" x-text="categoriaForm.id ? 'Guardar cambios' : 'Crear categoría'"></button></div>
            </form>
        </div></div>
    </div>
    <script>function almacenUI(){const vacio=()=>({id:null,nombre_insumo:'',categoria_insumo_id:'',naturaleza:'MATERIA_PRIMA',unidad_medida:'UND',stock_minimo_alerta:10,stock_actual:0,tipo_envase_id:'',ubicacion:'',es_reutilizable:false,controla_stock:true,permite_receta:true,requiere_lote:true,requiere_vencimiento:false});const categoriaVacia=()=>({id:null,nombre:'',descripcion:'',permite_receta:true,sistema:false});const tipoVacio=()=>({id:null,nombre:'',capacidad_litros:'',material:'',retornable:true,en_uso:false});return{configuracionAbierta:false,modalInsumo:false,modalTipo:false,modalCategoria:false,modalApertura:@js(old('_origen_formulario') === 'saldo_apertura'),form:vacio(),categoriaForm:categoriaVacia(),tipoForm:tipoVacio(),categoriasReceta:{{ Illuminate\Support\Js::from($categoriasInsumo->pluck('permite_receta','id')) }},opciones:[{nombre:'controla_stock',etiqueta:'Controlar existencias'},{nombre:'permite_receta',etiqueta:'Disponible para recetas'},{nombre:'requiere_lote',etiqueta:'Controlar por lote'},{nombre:'requiere_vencimiento',etiqueta:'Exigir vencimiento'},{nombre:'es_reutilizable',etiqueta:'Puede recuperarse y reutilizarse en producción'}],naturalezaProductiva(){return ['MATERIA_PRIMA','EMPAQUE','ENVASE_NUEVO'].includes(this.form.naturaleza)},puedeParticiparEnReceta(){return this.naturalezaProductiva()&&Boolean(this.categoriasReceta[String(this.form.categoria_insumo_id)])},opcionDeshabilitada(nombre){return nombre==='permite_receta'?!this.puedeParticiparEnReceta():nombre==='es_reutilizable'&&(!this.puedeParticiparEnReceta()||!this.form.permite_receta)},normalizarOpciones(){if(!this.puedeParticiparEnReceta()){this.form.permite_receta=false;this.form.es_reutilizable=false}else if(!this.form.permite_receta){this.form.es_reutilizable=false}},abrirApertura(){this.modalApertura=true},nuevo(){this.form=vacio();this.modalInsumo=true},editar(d){this.form=Object.assign(vacio(),d);this.limpiarDatosNaturaleza();this.modalInsumo=true},limpiarDatosNaturaleza(){if(this.form.naturaleza!=='ENVASE_NUEVO'){this.form.tipo_envase_id=''}this.normalizarOpciones()},abrirTipos(){this.tipoForm=tipoVacio();this.modalTipo=true},nuevoTipo(){this.tipoForm=tipoVacio()},editarTipo(d){this.tipoForm=Object.assign(tipoVacio(),d)},abrirCategorias(){this.categoriaForm=categoriaVacia();this.modalCategoria=true},nuevaCategoria(){this.categoriaForm=categoriaVacia()},editarCategoria(d){this.categoriaForm=Object.assign(categoriaVacia(),d)}}}</script>


<script data-turbo-eval="false">
// Fase: no refresh para insumos vencidos. Re-render solo <main> vía Turbo; sidebar persistente. No cambia lógica.
(function () {
    const INSUMOS_VENCIDOS_INTERVAL_MS = 15000;
    function startInsumosVencidos() {
        if (window.__insumosVencidosInterval) return;
        window.__insumosVencidosInterval = setInterval(function () {
            if (document.hidden) return;
            if (window.Turbo && typeof window.Turbo.visit === 'function') {
                window.Turbo.visit(window.location.href, { action: 'replace', frame: 'main' });
            }
        }, INSUMOS_VENCIDOS_INTERVAL_MS);
    }
    document.addEventListener('DOMContentLoaded', startInsumosVencidos);
    document.addEventListener('turbo:load', startInsumosVencidos);
})();
</script></x-app-layout>
