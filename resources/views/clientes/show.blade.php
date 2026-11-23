<x-app-layout>
    <div class="container mx-auto px-6 py-8" x-data="{
        direccionModal: false,
        direccionForm: {},
        abrirDireccion(item = null) {
            this.direccionForm = item || { id: null, alias: 'Casa', direccion: '', referencia: '', zona_reparto_id: '', latitud: '', longitud: '', es_predeterminada: false };
            const aliasActual = this.direccionForm.alias || 'Casa';
            this.direccionForm.alias_tipo = ['Casa', 'Negocio', 'Trabajo'].includes(aliasActual) ? aliasActual : 'Otro';
            this.direccionForm.alias_personalizado = this.direccionForm.alias_tipo === 'Otro' ? aliasActual : '';
            this.direccionForm.zona_sugerida = this.direccionForm.zona_reparto_id ? '' : (this.direccionForm.sector || '');
            this.direccionModal = true;
        },
        usarUbicacion() {
            if (!navigator.geolocation) return;
            navigator.geolocation.getCurrentPosition((pos) => {
                this.direccionForm.latitud = pos.coords.latitude.toFixed(7);
                this.direccionForm.longitud = pos.coords.longitude.toFixed(7);
            });
        }
    }">


        {{-- Navegación superior trasera --}}
        <div class="mb-6">
            <a href="{{ route('clientes.index') }}" class="inline-flex items-center text-sm font-black text-cyan-600 hover:text-cyan-700 transition-all group">
                <svg class="w-5 h-5 mr-1.5 stroke-[2.5] transform group-hover:-translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                </svg>
                Volver al listado general de clientes
            </a>
        </div>

        {{-- Encabezado Principal del Perfil (Estilo Celeste Hidro) --}}
        <div class="bg-gradient-to-br from-blue-600 via-cyan-500 to-teal-400 rounded-3xl p-8 border border-cyan-300/30 shadow-2xl flex flex-col md:flex-row justify-between items-start md:items-center gap-6 mb-8 relative overflow-hidden">
            {{-- Efecto decorativo de fondo simulando ondas de agua --}}
            <div class="absolute right-0 top-0 opacity-10 pointer-events-none translate-x-12 -translate-y-12">
                <svg class="w-80 h-80 text-white" fill="currentColor" viewBox="0 0 24 24">
                    <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 12 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-6h2v6zm0-8h-2V7h2v2z" />
                </svg>
            </div>

            <div class="flex items-center space-x-5 relative z-10">
                <div class="w-20 h-20 rounded-2xl bg-white/20 backdrop-blur-md flex items-center justify-center text-white border border-white/30 shadow-inner">
                    @if($cliente->tipo_cliente === 'Empresa')
                    <svg class="w-10 h-10 text-white stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                    </svg>
                    @else
                    <svg class="w-10 h-10 text-white stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                    </svg>
                    @endif
                </div>
                <div>
                    <span class="inline-flex items-center px-3 py-0.5 rounded-full text-xs font-black tracking-widest uppercase bg-white/20 text-white border border-white/30 mb-2">
                        {{ $cliente->tipo_cliente }}
                    </span>
                    <h1 class="text-2xl md:text-3xl font-black text-white tracking-tight block">{{ $cliente->nombre }}</h1>
                    <p class="text-sm text-cyan-50 font-mono font-bold mt-0.5">Identificador Fiscal: {{ $cliente->documento }}</p>
                </div>
            </div>
            <div class="flex items-center space-x-3 relative z-10">
                <span class="inline-flex items-center px-4 py-2 rounded-2xl text-xs font-black bg-white text-cyan-700 shadow-xl">
                    <span class="w-2.5 h-2.5 rounded-full {{ $cliente->estado ? 'bg-emerald-500 animate-pulse' : 'bg-rose-500' }} mr-2"></span>
                    {{ $cliente->estado ? 'CUENTA OPERATIVA' : 'CUENTA SUSPENDIDA' }}
                </span>
            </div>
        </div>

        <section class="mb-8 rounded-3xl border p-5 shadow-sm {{ $cliente->acceso_app_estado === \App\Models\Cliente::ACCESO_ACTIVO ? 'border-emerald-200 bg-emerald-50' : 'border-amber-200 bg-amber-50' }}">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="text-[10px] font-black uppercase tracking-[.2em] {{ $cliente->acceso_app_estado === \App\Models\Cliente::ACCESO_ACTIVO ? 'text-emerald-700' : 'text-amber-700' }}">Acceso a la aplicación móvil</p>
                    @if($cliente->acceso_app_estado === \App\Models\Cliente::ACCESO_ACTIVO)
                        <h2 class="mt-1 font-black text-slate-900">Cuenta activada</h2>
                        <p class="mt-1 text-xs text-slate-600">El cliente definió personalmente su contraseña{{ $cliente->acceso_app_activado_at ? ' · '. $cliente->acceso_app_activado_at->timezone('America/Lima')->format('d/m/Y H:i') : '' }}.</p>
                    @else
                        <h2 class="mt-1 font-black text-slate-900">Pendiente de activación</h2>
                        <p class="mt-1 text-xs text-slate-600">{{ $cliente->email ? 'El enlace se envía a '.$cliente->email.'.' : 'Registra un correo válido para enviar el enlace.' }} El documento nunca funciona como contraseña.</p>
                    @endif
                </div>
                @if($cliente->acceso_app_estado === \App\Models\Cliente::ACCESO_PENDIENTE)
                    <form method="POST" action="{{ route('clientes.activacion.reenviar', $cliente) }}">
                        @csrf
                        <button type="submit" class="btn-primary whitespace-nowrap" {{ $cliente->email ? '' : 'disabled' }}>Reenviar activación</button>
                    </form>
                @endif
            </div>
        </section>

        <section class="mb-8 overflow-hidden rounded-3xl border border-sky-100 bg-white shadow-xl shadow-sky-100/30">
            <div class="flex flex-col gap-3 border-b border-slate-100 p-6 sm:flex-row sm:items-center sm:justify-between">
                <div><p class="text-[10px] font-black uppercase tracking-[.2em] text-sky-600">Destinos del cliente</p><h2 class="text-xl font-black text-slate-900">Direcciones de entrega</h2><p class="mt-1 text-xs text-slate-500">La zona determina automáticamente la sede. Desactivar una dirección conserva todos sus pedidos anteriores.</p></div>
                <button type="button" class="btn-primary" @click="abrirDireccion()">+ Nueva dirección</button>
            </div>
            <div class="grid gap-4 p-6 md:grid-cols-2 xl:grid-cols-3">
                @forelse($cliente->direcciones as $direccion)
                    @php
                        $payloadDireccion = [
                            'id' => $direccion->id, 'alias' => $direccion->alias, 'direccion' => $direccion->direccion,
                            'referencia' => $direccion->referencia, 'sector' => $direccion->sector,
                            'zona_reparto_id' => (string) ($direccion->zona_reparto_id ?? ''), 'latitud' => $direccion->latitud,
                            'longitud' => $direccion->longitud, 'es_predeterminada' => (bool) $direccion->es_predeterminada,
                        ];
                    @endphp
                    <article class="rounded-2xl border p-4 {{ $direccion->activo ? 'border-slate-200' : 'border-slate-100 bg-slate-50 opacity-70' }}">
                        <div class="flex items-start justify-between gap-3"><div><div class="flex flex-wrap items-center gap-2"><h3 class="font-black text-slate-900">{{ $direccion->alias }}</h3>@if($direccion->es_predeterminada)<span class="rounded-full bg-sky-100 px-2 py-1 text-[9px] font-black text-sky-700">PREDETERMINADA</span>@endif</div><p class="mt-1 text-xs font-bold {{ $direccion->estado_clasificacion === 'CLASIFICADA' ? 'text-emerald-700' : 'text-amber-700' }}">{{ $direccion->estado_clasificacion === 'CLASIFICADA' ? 'Cobertura confirmada' : 'Sin clasificar' }}</p></div><span class="rounded-full px-2 py-1 text-[9px] font-black {{ $direccion->activo ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-200 text-slate-500' }}">{{ $direccion->activo ? 'ACTIVA' : 'INACTIVA' }}</span></div>
                        <p class="mt-3 text-sm font-bold text-slate-800">{{ $direccion->direccion }}</p>
                        @if($direccion->referencia)<p class="mt-1 text-xs italic text-slate-500">Ref.: {{ $direccion->referencia }}</p>@endif
                        <div class="mt-3 rounded-xl bg-slate-50 p-3 text-xs text-slate-600"><p><b>Zona:</b> {{ $direccion->zonaReparto?->nombre ?? 'Pendiente' }}</p><p class="mt-1"><b>Sede:</b> {{ $direccion->sede?->nombre ?? 'Pendiente' }}</p></div>
                        @if($direccion->latitud !== null && $direccion->longitud !== null)<a class="mt-3 inline-flex text-xs font-black text-sky-700 hover:underline" target="_blank" rel="noopener" href="https://www.google.com/maps?q={{ $direccion->latitud }},{{ $direccion->longitud }}">📍 Ver ubicación</a>@endif
                        @if($direccion->activo)<div class="mt-4 flex flex-wrap gap-2 border-t border-slate-100 pt-3"><button type="button" class="btn-secondary text-xs" @click="abrirDireccion(@js($payloadDireccion))">Editar</button>@if(!$direccion->es_predeterminada)<form method="POST" action="{{ route('clientes.direcciones.predeterminada', [$cliente, $direccion]) }}">@csrf @method('PATCH')<button class="rounded-xl px-3 py-2 text-xs font-black text-sky-700 hover:bg-sky-50">Usar por defecto</button></form>@endif<form method="POST" action="{{ route('clientes.direcciones.destroy', [$cliente, $direccion]) }}" onsubmit="return confirm('¿Desactivar esta dirección? Sus pedidos anteriores se conservarán.');">@csrf @method('DELETE')<button class="rounded-xl px-3 py-2 text-xs font-black text-rose-600 hover:bg-rose-50">Desactivar</button></form></div>@else<div class="mt-4 border-t border-slate-200 pt-3"><form method="POST" action="{{ route('clientes.direcciones.activar', [$cliente, $direccion]) }}">@csrf @method('PATCH')<button class="rounded-xl bg-emerald-50 px-3 py-2 text-xs font-black text-emerald-700 transition hover:bg-emerald-100">Reactivar dirección</button></form></div>@endif
                    </article>
                @empty
                    <div class="col-span-full rounded-2xl border border-dashed border-slate-300 p-8 text-center"><p class="font-black text-slate-700">Este cliente todavía no tiene direcciones reutilizables.</p><p class="mt-1 text-sm text-slate-500">Registra la primera para agilizar sus próximos pedidos.</p></div>
                @endforelse
            </div>
        </section>

        <div x-cloak x-show="direccionModal" class="fixed inset-0 z-[1000] grid place-items-center bg-slate-950/55 p-4" @keydown.escape.window="direccionModal=false">
            <div class="max-h-[94vh] w-full max-w-3xl overflow-y-auto rounded-3xl bg-white shadow-2xl" @click.outside="direccionModal=false">
                <form method="POST" :action="direccionForm.id ? '/clientes/{{ $cliente->id }}/direcciones/'+direccionForm.id : @js(route('clientes.direcciones.store', $cliente))">
                    @csrf <template x-if="direccionForm.id"><input type="hidden" name="_method" value="PUT"></template>
                    <div class="flex items-start justify-between border-b border-slate-200 p-5"><div><p class="text-xs font-black uppercase tracking-wider text-sky-600" x-text="direccionForm.id ? 'Editar destino' : 'Nuevo destino'"></p><h2 class="text-xl font-black text-slate-900">Dirección de entrega</h2></div><button type="button" class="text-2xl text-slate-400" @click="direccionModal=false">×</button></div>
                    <div class="grid gap-4 p-5 sm:grid-cols-2">
                        <label class="text-xs font-black text-slate-600">Alias *<select x-model="direccionForm.alias_tipo" required class="mt-1 w-full rounded-xl border-slate-200"><option value="Casa">Casa</option><option value="Negocio">Negocio</option><option value="Trabajo">Trabajo</option><option value="Otro">Otro</option></select><input type="hidden" name="alias" :value="direccionForm.alias_tipo === 'Otro' ? direccionForm.alias_personalizado : direccionForm.alias_tipo"><input x-cloak x-show="direccionForm.alias_tipo === 'Otro'" x-model="direccionForm.alias_personalizado" :required="direccionForm.alias_tipo === 'Otro'" maxlength="50" placeholder="Ej. Casa de mamá" class="mt-2 w-full rounded-xl border-slate-200"></label>
                        <label class="text-xs font-black text-slate-600">Zona de reparto<select name="zona_reparto_id" x-model="direccionForm.zona_reparto_id" class="mt-1 w-full rounded-xl border-slate-200"><option value="">No encuentro mi zona</option>@foreach($sedes as $sede)<optgroup label="{{ $sede->nombre }}">@foreach($sede->zonas as $zona)<option value="{{ $zona->id }}">{{ $zona->nombre }} · {{ $zona->distrito }}{{ $zona->sector ? ' / '.$zona->sector : '' }}</option>@endforeach</optgroup>@endforeach</select><span class="mt-1 block text-[10px] font-medium text-slate-400">Sede, distrito y sector se asignan automáticamente.</span><input x-cloak x-show="!direccionForm.zona_reparto_id" name="zona_sugerida" x-model="direccionForm.zona_sugerida" :required="!direccionForm.zona_reparto_id" maxlength="150" placeholder="Describe tu zona, sector o urbanización" class="mt-2 w-full rounded-xl border-amber-200 bg-amber-50"><span x-cloak x-show="!direccionForm.zona_reparto_id" class="mt-1 block text-[10px] font-semibold text-amber-700">La dirección quedará pendiente y no podrá usarse en pedidos hasta su clasificación.</span></label>
                        <label class="sm:col-span-2 text-xs font-black text-slate-600">Dirección exacta *<input name="direccion" x-model="direccionForm.direccion" required maxlength="500" class="mt-1 w-full rounded-xl border-slate-200"></label>
                        <label class="sm:col-span-2 text-xs font-black text-slate-600">Referencia<textarea name="referencia" x-model="direccionForm.referencia" maxlength="500" rows="2" class="mt-1 w-full rounded-xl border-slate-200"></textarea></label>
                        <div class="sm:col-span-2 rounded-2xl border border-slate-200 bg-slate-50 p-4"><div class="flex items-center justify-between gap-3"><div><p class="text-xs font-black text-slate-700">Ubicación opcional</p><p class="text-[11px] text-slate-500">Ayuda al repartidor a abrir el destino en el mapa.</p></div><button type="button" class="btn-secondary text-xs" @click="usarUbicacion()">Usar ubicación actual</button></div><div class="mt-3 grid gap-3 sm:grid-cols-2"><input name="latitud" x-model="direccionForm.latitud" type="number" step="0.0000001" min="-90" max="90" placeholder="Latitud" class="rounded-xl border-slate-200"><input name="longitud" x-model="direccionForm.longitud" type="number" step="0.0000001" min="-180" max="180" placeholder="Longitud" class="rounded-xl border-slate-200"></div></div>
                        <label class="sm:col-span-2 flex items-center gap-3 rounded-2xl border border-sky-100 bg-sky-50 p-4 text-xs font-bold text-sky-800"><input type="checkbox" name="es_predeterminada" value="1" x-model="direccionForm.es_predeterminada" class="rounded border-sky-300 text-sky-600">Usar como dirección predeterminada</label>
                    </div>
                    <div class="flex justify-end gap-2 border-t border-slate-200 bg-slate-50 p-4"><button type="button" class="btn-secondary" @click="direccionModal=false">Cancelar</button><button class="btn-primary" x-text="direccionForm.id ? 'Guardar cambios' : 'Registrar dirección'"></button></div>
                </form>
            </div>
        </div>

        {{-- Distribución de Módulos Centralizados (Estructura de Ingeniería) --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">

            {{-- Columna de Ficha Técnica Despachos --}}
            <div class="space-y-6">
                <div class="bg-white rounded-3xl border border-blue-50 shadow-xl shadow-blue-100/30 p-6">
                    <h3 class="text-xs font-black text-slate-400 uppercase tracking-widest border-b border-blue-50 pb-3 mb-4">Información de Enlace</h3>
                    <div class="space-y-4">
                        <div>
                            <span class="text-xs text-cyan-600 block font-black uppercase tracking-wider">Línea Telefónica</span>
                            <p class="text-slate-800 text-sm font-bold mt-0.5">{{ $cliente->telefono ?? 'Sin teléfono registrado' }}</p>
                        </div>
                        <div>
                            <span class="text-xs text-emerald-600 block font-black uppercase tracking-wider">WhatsApp</span>
                            <p class="text-slate-800 text-sm font-bold mt-0.5">
                                @if($cliente->telefonoParaWhatsapp())
                                    {{ $cliente->telefonoParaWhatsapp() }}
                                    @if(! $cliente->telefono_whatsapp)
                                        <span class="ml-1 text-[10px] font-semibold uppercase tracking-wide text-slate-400">(mismo número)</span>
                                    @endif
                                @else
                                    Sin WhatsApp registrado
                                @endif
                            </p>
                        </div>
                        <div>
                            <span class="text-xs text-cyan-600 block font-black uppercase tracking-wider">Correo Electrónico Corporativo</span>
                            <p class="text-slate-800 text-sm font-bold mt-0.5 lowercase">{{ $cliente->email ?? 'Sin correo asignado' }}</p>
                        </div>
                        <div>
                            <span class="text-xs text-cyan-600 block font-black uppercase tracking-wider">Dirección principal</span>
                            <p class="text-slate-800 text-sm font-bold mt-0.5">{{ $cliente->direccionPredeterminada?->alias ? $cliente->direccionPredeterminada->alias.' · ' : '' }}{{ $cliente->direccion ?? 'Sin dirección asignada' }}</p>
                        </div>

                        {{-- 📋 SECCIÓN MEJORADA: Indicaciones Especiales --}}
                        <div>
                            <span class="text-xs text-cyan-600 block font-black uppercase tracking-wider">Indicaciones especiales (reparto y facturación)</span>
                            <div class="mt-2 bg-gradient-to-br from-blue-50/50 to-cyan-50/40 p-4 rounded-2xl border border-blue-100 shadow-sm space-y-3">

                                {{-- Notas del Operador / Observaciones --}}
                                <p class="text-slate-700 text-xs leading-relaxed italic font-semibold">
                                    @if($cliente->observaciones)
                                    "{{ $cliente->observaciones }}"
                                    @else
                                    "Cliente con despacho regular en dirección registrada. Modalidad de pago establecida al <span class="lowercase">{{ $cliente->condicion_pago ?? 'Efectivo' }}</span> con documento solicitado <span class="lowercase">{{ $cliente->comprobante_predeterminado ?? 'Nota de venta interna' }}</span>."
                                    @endif
                                </p>

                                {{-- Ficha resumida de campos --}}
                                <div class="pt-2 border-t border-blue-100/70 grid grid-cols-2 gap-2 text-[11px]">
                                    <div>
                                        <span class="text-slate-400 block font-bold uppercase tracking-tight">Condición de Pago:</span>
                                        <span class="px-2 py-0.5 inline-block bg-blue-100 text-blue-800 font-black rounded-md mt-0.5 uppercase">{{ $cliente->condicion_pago ?? 'EFECTIVO' }}</span>
                                    </div>
                                    <div>
                                        <span class="text-slate-400 block font-bold uppercase tracking-tight">Comprobante:</span>
                                        <span class="px-2 py-0.5 inline-block bg-teal-100 text-teal-800 font-black rounded-md mt-0.5 uppercase">{{ $cliente->comprobante_predeterminado ?? 'NOTA' }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- 📋 HISTORIAL DETALLADO DE COMPRA / PRESTAMO DE ENVASES (LIMPIO) --}}
                <div class="mt-8 bg-white rounded-3xl p-6 shadow-xl border border-gray-100">
                    <div class="flex justify-between items-center mb-4">
                        <h3 class="text-lg font-black text-gray-800 flex items-center gap-2">
                            <svg class="w-5 h-5 text-cyan-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path>
                            </svg>
                            Historial de Movimientos de Envases
                        </h3>
                        <span class="bg-cyan-50 text-cyan-700 px-3 py-1 rounded-full text-xs font-bold">
                            Total en su poder: {{ $cliente->envases_en_poder ?? 0 }} un.
                        </span>
                    </div>

                    @if($cliente->envasesPorTipo->isNotEmpty())
                        <div class="mb-4 flex flex-wrap gap-2">
                            @foreach($cliente->envasesPorTipo as $saldo)
                                <span class="rounded-xl border border-cyan-100 bg-cyan-50 px-3 py-2 text-xs font-black text-cyan-800">{{ $saldo->tipoEnvase?->nombre ?? 'Presentación' }}: {{ $saldo->cantidad }} un.</span>
                            @endforeach
                        </div>
                    @endif

                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="border-b border-gray-100 text-xs font-bold text-gray-400 uppercase tracking-wider">
                                    <th class="pb-3">Fecha</th>
                                    <th class="pb-3">N° Venta</th>
                                    <th class="pb-3">Producto / Detalle</th>
                                    <th class="pb-3 text-right">Envases Afectados</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-50 text-sm">
                                @php $hayEnvases = false; @endphp

                                @forelse($historialDespachos as $venta)
                                    @foreach($venta->detalles as $detalle)
                                        @php
                                            $producto = $detalle->producto;
                                            // 🚀 AQUÍ LLAMAMOS A LA FUNCIÓN DEL MODELO PRODUCTO
                                            $infoEnvase = $producto ? $producto->envase_info : ['es_envase' => false, 'cantidad' => 1];
                                        @endphp

                                        @if($producto && $infoEnvase['es_envase'])
                                            @php 
                                                $hayEnvases = true;
                                                $totalAfectados = $detalle->cantidad * $infoEnvase['cantidad'];
                                            @endphp
                                            <tr>
                                                <td class="py-3 text-gray-600 font-medium">
                                                    {{ $venta->created_at ? $venta->created_at->format('d/m/Y H:i') : 'N/D' }}
                                                </td>
                                                <td class="py-3">
                                                    <span class="font-bold text-gray-800">#{{ $venta->id }}</span>
                                                    <span class="text-xs text-gray-400 block">{{ \App\Support\EtiquetaOperacion::de($venta->metodoPago) }}</span>
                                                </td>
                                                <td class="py-3 text-gray-700">
                                                    {{ $producto->nombreProducto }} <span class="text-xs text-gray-400">({{ $detalle->cantidad }} un.)</span>
                                                </td>
                                                <td class="py-3 text-right font-bold text-cyan-600">
                                                    +{{ $totalAfectados }} un.
                                                </td>
                                            </tr>
                                        @endif
                                    @endforeach
                                @empty
                                    <tr>
                                        <td colspan="4" class="py-4 text-center text-gray-400 text-sm">
                                            No hay registros de despachos para este cliente.
                                        </td>
                                    </tr>
                                @endforelse

                                @if(!$hayEnvases && $historialDespachos->count() > 0)
                                    <tr>
                                        <td colspan="4" class="py-4 text-center text-gray-400 text-sm">
                                            Ninguna de las ventas registradas incluye asignación o entrega de envases/bidones.
                                        </td>
                                    </tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- Columna Financiera y de Auditoría --}}
            <div class="lg:col-span-2 space-y-6">

                {{-- Bloques Financieros --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">

                    {{-- 💰 MODULO INTEGRACIÓN: DEUDAS --}}
                    <div class="bg-gradient-to-br {{ $montoMoraCliente > 0 ? 'from-white to-rose-50/50 border-rose-200' : 'from-white to-emerald-50/30 border-emerald-100' }} border rounded-3xl p-6 shadow-xl shadow-blue-100/20">
                        <div class="text-xs font-black {{ $montoMoraCliente > 0 ? 'text-rose-500' : 'text-emerald-600' }} uppercase tracking-widest mb-1">Monto en Mora Pendiente</div>
                        <div class="text-3xl font-black {{ $montoMoraCliente > 0 ? 'text-rose-700' : 'text-emerald-700' }}">
                            S/ {{ number_format($montoMoraCliente, 2) }}
                        </div>
                        <div class="mt-4 pt-4 border-t {{ $montoMoraCliente > 0 ? 'border-rose-100' : 'border-emerald-100' }} flex justify-between items-center text-xs font-black uppercase tracking-wider">
                            <span>
                                @if($montoMoraCliente > 0)
                                ⚠️ REQUIERE LIQUIDACIÓN
                                @else
                                ✅ Línea Financiera Sana
                                @endif
                            </span>
                            <span class="{{ $montoMoraCliente > 0 ? 'bg-rose-100 text-rose-800' : 'bg-emerald-100 text-emerald-800' }} px-2 py-0.5 rounded-md text-[10px]">Módulo Deudas</span>
                        </div>
                    </div>

                    {{-- 📈 MODULO INTEGRACIÓN: TOTAL COMPRAS (HISTORIAL) --}}
                    <div class="bg-gradient-to-br from-white to-emerald-50/30 border border-emerald-100 rounded-3xl p-6 shadow-xl shadow-emerald-100/30">
                        <div class="text-xs font-black text-emerald-600 uppercase tracking-widest mb-1">Volumen Comercial Acumulado</div>
                        <div class="text-3xl font-black text-emerald-700">
                            S/ {{ number_format($historialDespachos->whereIn('estadoVenta', ['COMPLETADA', 'CANCELADO'])->sum('total'), 2) }}
                        </div>
                        <div class="mt-4 pt-4 border-t border-emerald-100 flex justify-between items-center text-xs font-black text-emerald-600 uppercase tracking-wider">
                            <span>{{ $historialDespachos->whereIn('estadoVenta', ['COMPLETADA', 'CANCELADO'])->count() }} Despachos Completados</span>
                            <span class="bg-emerald-100/70 px-2 py-0.5 rounded-md text-[10px]">Módulo Ventas</span>
                        </div>
                    </div>
                </div>

                {{-- Historial de Despachos y Facturación --}}
                <div class="bg-white rounded-3xl border border-blue-50 shadow-xl shadow-blue-100/30 p-6">
                    <div class="flex justify-between items-center border-b border-blue-50 pb-4 mb-4">
                        <h3 class="text-sm font-black text-slate-800 uppercase tracking-wider">Registro Reciente de Pedidos e Historial</h3>
                        <span class="px-2.5 py-1 text-[10px] font-black bg-cyan-50 border border-cyan-100 text-cyan-700 rounded-lg uppercase tracking-widest">Integración de ventas, facturación y reparto</span>
                    </div>

                    @if($historialDespachos->isEmpty())
                    <div class="py-16 text-center text-slate-400 font-bold">
                        <div class="w-16 h-16 bg-gradient-to-br from-blue-50 to-cyan-50 text-cyan-500 rounded-2xl flex items-center justify-center mx-auto mb-4 border border-blue-100 shadow-inner">
                            <svg class="w-8 h-8 stroke-[1.5]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"></path>
                            </svg>
                        </div>
                        <p class="text-sm font-medium max-w-sm mx-auto text-slate-500">Este cliente aún no registra despachos en el sistema.</p>
                    </div>
                    @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="border-b border-slate-100 text-[11px] uppercase tracking-wider font-black text-slate-400">
                                    <th class="py-3">ID / Fecha</th>
                                    <th class="py-3">Canal / Entrega</th>
                                    <th class="py-3">Productos Despachados</th>
                                    <th class="py-3">Pago / Estado</th>
                                    <th class="py-3 text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-50 text-xs font-bold text-slate-700">
                                @foreach($historialDespachos as $orden)
                                <tr>
                                    <td class="py-4">
                                        <span class="text-slate-900 block font-black">#PED-{{ $orden->id }}</span>
                                        <span class="text-slate-400 text-[10px] font-mono">{{ \Carbon\Carbon::parse($orden->fechaVenta)->format('d/m/Y') }}</span>
                                    </td>
                                    <td class="py-4 uppercase">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-black {{ $orden->tipo_entrega === 'delivery' ? 'bg-amber-100 text-amber-800' : 'bg-blue-100 text-blue-800' }}">
                                            {{ \App\Support\EtiquetaOperacion::de($orden->tipo_entrega) }}
                                        </span>
                                    </td>
                                    <td class="py-4 max-w-xs">
                                        <div class="space-y-0.5">
                                            @foreach($orden->detalles as $detalle)
                                            <div class="text-[11px] text-slate-600">
                                                <span class="font-black text-cyan-600">{{ $detalle->cantidad }}x</span>
                                                {{ $detalle->producto->nombreProducto ?? 'Producto Eliminado' }}
                                            </div>
                                            @endforeach
                                        </div>
                                    </td>
                                    <td class="py-4">
                                        <span class="block text-slate-800 tracking-tight font-black">{{ \App\Support\EtiquetaOperacion::de($orden->metodoPago) }}</span>
                                        @if(in_array(strtoupper($orden->estadoVenta), ['COMPLETADA', 'PAGADA', 'CANCELADO'], true))
                                        <span class="inline-block text-[9px] px-1.5 py-0.5 rounded font-black mt-0.5 bg-emerald-100 text-emerald-800 uppercase">
                                            PAGADO
                                        </span>
                                        @else
                                        <span class="inline-block text-[9px] px-1.5 py-0.5 rounded font-black mt-0.5 bg-rose-100 text-rose-800 uppercase">
                                            POR PAGAR
                                        </span>
                                        @endif
                                    </td>
                                    <td class="py-4 text-right font-black text-slate-900 text-sm">
                                        S/ {{ number_format($orden->total, 2) }}
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @endif
                </div>

            </div>

        </div>
    </div>
</x-app-layout>
