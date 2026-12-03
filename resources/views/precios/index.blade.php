<x-app-layout>
    <div
        id="modulo-tarifas"
        class="min-h-screen bg-slate-50/70 py-8"
        x-data="tarifasUI()"
        x-effect="document.body.classList.toggle('overflow-hidden', modalNueva || modalBorrador || modalDetalle || confirmarPublicacion || confirmarDescarte)"
    >
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <header class="surface flex flex-col gap-4 p-6 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <p class="page-kicker">Administración comercial</p>
                    <h1 class="page-title">Tarifas de productos</h1>
                    <p class="page-subtitle">Prepara cambios sin interrumpir los precios que usan POS y Flutter.</p>
                </div>

                @if($borrador)
                    <button type="button" @click="abrirEditor()" class="btn-primary justify-center">Continuar borrador</button>
                @else
                    <button type="button" @click="modalNueva=true" class="btn-primary justify-center">+ Nueva versión</button>
                @endif
            </header>


            @if($errors->any())
                <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-bold text-rose-800">
                    <p>Revisa la configuración:</p>
                    <ul class="mt-1 list-disc pl-5">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if($pendientes->isNotEmpty())
                <section class="flex flex-col gap-4 rounded-2xl border border-amber-200 bg-amber-50 p-5 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="text-xs font-black uppercase tracking-wider text-amber-700">{{ $pendientes->count() }} producto(s) sin precio vigente</p>
                        <h2 class="mt-1 font-black text-slate-900">Completa solamente los productos nuevos</h2>
                        <p class="mt-1 text-sm text-slate-600">{{ $pendientes->pluck('nombreProducto')->implode(', ') }}. Permanecen ocultos para venta hasta publicar una versión completa.</p>
                    </div>

                    @if($borrador)
                        <button type="button" @click="abrirEditor()" class="rounded-xl bg-amber-500 px-5 py-2.5 text-sm font-black text-slate-950">Abrir borrador</button>
                    @else
                        <form method="POST" action="{{ route('precios.borradores.store') }}">
                            @csrf
                            <input type="hidden" name="nombre_version" value="Actualización {{ now()->format('d/m/Y') }}">
                            <button class="rounded-xl bg-amber-500 px-5 py-2.5 text-sm font-black text-slate-950">Completar precios pendientes</button>
                        </form>
                    @endif
                </section>
            @endif

            @if($tarifaProgramada)
                <section class="flex flex-col gap-3 rounded-2xl border border-blue-200 bg-blue-50 p-5 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="text-xs font-black uppercase tracking-wider text-blue-700">Próxima tarifa programada</p>
                        <h2 class="mt-1 font-black text-slate-900">{{ $tarifaProgramada->nombre_version }}</h2>
                        <p class="mt-1 text-sm text-slate-600">Entrará en vigencia automáticamente el {{ $tarifaProgramada->fecha_inicio?->format('d/m/Y') }}.</p>
                    </div>
                    <span class="status-pill w-fit bg-blue-100 text-blue-700">PROGRAMADA</span>
                </section>
            @endif

            @if($tarifaActiva)
                <section class="overflow-hidden rounded-2xl border border-emerald-100 bg-white shadow-sm">
                    <div class="tarifa-hero flex flex-col gap-3 p-5 text-white sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <span class="rounded-full bg-white/20 px-2.5 py-1 text-[10px] font-black uppercase tracking-wider">En uso ahora</span>
                            <h2 class="mt-2 text-xl font-black">{{ $tarifaActiva->nombre_version }}</h2>
                            <p class="mt-1 text-xs tarifa-hero-muted">Precio regular hasta {{ $tarifaActiva->limite_unidades }} unidades · mayorista desde {{ $tarifaActiva->limite_unidades + 1 }}.</p>
                        </div>
                        <p class="rounded-xl bg-white/10 px-3 py-2 text-xs font-bold">{{ $tarifaActiva->fecha_inicio?->format('d/m/Y') ?? 'Inicio inmediato' }} → {{ $tarifaActiva->fecha_fin?->format('d/m/Y') ?? 'Sin vencimiento' }}</p>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="data-table w-full min-w-[850px]">
                            <thead>
                                <tr>
                                    <th rowspan="2" class="align-bottom">Producto</th>
                                    <th colspan="2" class="text-center">Precio regular</th>
                                    <th colspan="2" class="border-l border-slate-200 text-center">Precio mayorista</th>
                                </tr>
                                <tr>
                                    <th class="text-right">Planta</th>
                                    <th class="text-right">Reparto</th>
                                    <th class="border-l border-slate-200 text-right">Planta</th>
                                    <th class="text-right">Reparto</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($tarifaActiva->detalles->sortBy('producto_nombre') as $detalle)
                                    <tr>
                                        <td class="font-semibold text-slate-800">{{ $detalle->producto?->nombreProducto ?? $detalle->producto_nombre }}</td>
                                        <td class="text-right tabular-nums">S/ {{ number_format((float) $detalle->precio_planta, 2) }}</td>
                                        <td class="text-right tabular-nums">S/ {{ number_format((float) $detalle->precio_delivery, 2) }}</td>
                                        <td class="border-l border-slate-200 text-right tabular-nums">S/ {{ number_format((float) $detalle->precio_mayor_planta, 2) }}</td>
                                        <td class="text-right tabular-nums">S/ {{ number_format((float) $detalle->precio_mayor_delivery, 2) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="py-10 text-center text-slate-500">La tarifa activa no contiene productos.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            @else
                <section class="rounded-2xl border border-rose-200 bg-rose-50 p-5 text-sm text-rose-800">
                    <strong>No existe una tarifa activa y vigente.</strong> POS y Flutter no ofrecerán productos hasta publicar una versión completa.
                </section>
            @endif

            <section class="surface overflow-hidden" id="historial-tarifas">
                <div class="flex flex-col gap-2 border-b border-slate-100 p-5 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p class="page-kicker">Trazabilidad comercial</p>
                        <h2 class="text-lg font-black text-slate-900">Historial de tarifas</h2>
                        <p class="mt-1 text-sm text-slate-500">Consulta todas las versiones publicadas. Las históricas se reutilizan creando un borrador, sin alterar sus precios originales.</p>
                    </div>
                    <span class="status-pill w-fit bg-slate-100 text-slate-600">{{ $historial->total() }} versión(es)</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="data-table min-w-[900px]">
                        <thead>
                            <tr>
                                <th>Versión</th>
                                <th>Vigencia</th>
                                <th>Productos</th>
                                <th>Estado</th>
                                <th>Responsable</th>
                                <th class="text-right">Acción</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($historial as $version)
                                @php
                                    $versionParaVisor = [
                                        'nombre_version' => $version->nombre_version,
                                        'estado' => $version->estado === 'ACTIVA' ? 'EN USO' : $version->estado,
                                        'limite_unidades' => $version->limite_unidades,
                                        'detalles' => $version->detalles->sortBy('producto_nombre')->map(fn ($detalle) => [
                                            'producto' => $detalle->producto?->nombreProducto ?? $detalle->producto_nombre ?? 'Producto no disponible',
                                            'precio_planta' => (float) $detalle->precio_planta,
                                            'precio_delivery' => (float) $detalle->precio_delivery,
                                            'precio_mayor_planta' => (float) $detalle->precio_mayor_planta,
                                            'precio_mayor_delivery' => (float) $detalle->precio_mayor_delivery,
                                        ])->values(),
                                    ];
                                @endphp

                                <tr class="{{ $version->estado === 'ACTIVA' ? 'bg-emerald-50/40' : '' }}">
                                    <td>
                                        <strong class="text-slate-800">{{ $version->nombre_version }}</strong>
                                        <small class="block text-slate-400">Publicada {{ $version->publicado_at?->format('d/m/Y H:i') ?? $version->created_at->format('d/m/Y H:i') }}</small>
                                    </td>
                                    <td>{{ $version->fecha_inicio?->format('d/m/Y') ?? 'Inicio inmediato' }} <span class="text-slate-300">→</span> {{ $version->fecha_fin?->format('d/m/Y') ?? 'Sin fecha final' }}</td>
                                    <td><strong>{{ $version->detalles_count }}</strong><small class="ml-1 text-slate-400">producto(s)</small></td>
                                    <td>
                                        <span class="status-pill {{ $version->estado === 'ACTIVA' ? 'bg-emerald-100 text-emerald-700' : ($version->estado === 'PROGRAMADA' ? 'bg-blue-50 text-blue-700' : 'bg-slate-100 text-slate-600') }}">
                                            {{ $version->estado === 'ACTIVA' ? 'EN USO' : $version->estado }}
                                        </span>
                                    </td>
                                    <td>{{ $version->publicadoPor?->usuario ?? $version->creadoPor?->usuario ?? 'Sistema' }}</td>
                                    <td>
                                        <div class="flex justify-end gap-2">
                                            <button type="button" @click="abrirDetalle({{ Illuminate\Support\Js::from($versionParaVisor) }})" class="rounded-lg border border-blue-100 bg-blue-50 px-3 py-1.5 text-xs font-black text-blue-700 transition hover:bg-blue-100">Ver precios</button>
                                            @if($version->estado === 'HISTORICA')
                                                @if($borrador)
                                                    <button type="button" @click="abrirEditor()" class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-400" title="Finaliza el borrador actual antes de crear otro">Borrador pendiente</button>
                                                @else
                                                    <form method="POST" action="{{ route('precios.activar', $version->id) }}">
                                                        @csrf
                                                        <button class="btn-secondary text-xs">Usar como base</button>
                                                    </form>
                                                @endif
                                            @else
                                                <span class="self-center text-xs font-bold text-slate-400">{{ $version->estado === 'ACTIVA' ? 'Vigente' : 'Activación automática' }}</span>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="py-10 text-center">
                                        <strong class="block text-slate-600">Todavía no existe historial</strong>
                                        <span class="text-sm text-slate-400">Las próximas versiones publicadas aparecerán aquí automáticamente.</span>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($historial->hasPages())
                    <div class="border-t border-slate-100 p-4">{{ $historial->links() }}</div>
                @endif
            </section>

            @if($borrador)
                @php
                    $camposPrecio = ['precio_planta', 'precio_delivery', 'precio_mayor_planta', 'precio_mayor_delivery'];
                    $faltantesBorrador = $productos->filter(fn ($producto) => !($borradorPorProducto->get($producto->id)?->estaCompleta() ?? false))->count();
                @endphp

                <section class="surface flex flex-col gap-4 border-l-4 border-l-violet-500 p-5 sm:flex-row sm:items-center sm:justify-between" id="borrador-tarifa">
                    <div class="flex items-start gap-3">
                        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-violet-100 font-black text-violet-700">✎</div>
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="status-pill bg-violet-50 text-violet-700">BORRADOR</span>
                                <strong class="text-slate-900">{{ $borrador->nombre_version }}</strong>
                            </div>
                            <p class="mt-1 text-sm text-slate-500">
                                @if($borrador->origen?->nombre_version)
                                    Basado en {{ $borrador->origen->nombre_version }}.
                                @endif
                                {{ $faltantesBorrador ? $faltantesBorrador.' producto(s) pendiente(s).' : 'Listo para revisión.' }} La tarifa vigente no cambia hasta publicarlo.
                            </p>
                        </div>
                    </div>
                    <div class="flex flex-col gap-2 sm:flex-row">
                        <button type="button" @click="confirmarDescarte=true" class="btn-secondary justify-center text-rose-600">Descartar</button>
                        <button type="button" @click="abrirEditor()" class="btn-primary justify-center">Abrir editor de precios</button>
                    </div>
                </section>

                {{-- MODAL DE EDICIÓN DEL BORRADOR EN DOS PASOS --}}
                <div
                    x-cloak
                    x-show="modalBorrador"
                    x-transition.opacity
                    class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/65 p-3 backdrop-blur-sm sm:p-6"
                    @keydown.escape.window="if (!confirmarPublicacion) modalBorrador=false"
                >
                    <div class="flex min-h-full items-center justify-center" @click.self="modalBorrador=false">
                        <div
                            x-show="modalBorrador"
                            x-transition
                            class="relative flex max-h-[94vh] w-full max-w-7xl flex-col overflow-hidden rounded-3xl border border-white/20 bg-white shadow-2xl"
                        >
                            <div class="absolute inset-x-0 top-0 z-10 h-1.5 bg-gradient-to-r from-blue-600 via-cyan-400 to-amber-400"></div>

                            <form
                                id="form-borrador"
                                x-ref="formBorrador"
                                method="POST"
                                action="{{ route('precios.borradores.update', $borrador) }}"
                                class="flex min-h-0 flex-1 flex-col"
                            >
                                @csrf
                                @method('PUT')

                                {{-- ENCABEZADO Y PROGRESO --}}
                                <header class="shrink-0 border-b border-slate-100 px-5 py-5 sm:px-7">
                                    <div class="flex items-start justify-between gap-4">
                                        <div class="min-w-0">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="rounded-full bg-blue-50 px-2.5 py-1 text-[10px] font-black uppercase tracking-wider text-blue-700">Paso <span x-text="paso"></span> de 2</span>
                                                <span class="rounded-full bg-violet-50 px-2.5 py-1 text-[10px] font-black uppercase text-violet-700">Borrador</span>
                                            </div>

                                            <h2 class="mt-2 text-xl font-black text-slate-900 sm:text-2xl">Configurar matriz de precios</h2>
                                            <p class="mt-1 text-xs leading-5 text-slate-500 sm:text-sm">
                                                <span x-show="paso===1">Define las condiciones y la vigencia de esta versión.</span>
                                                <span x-show="paso===2">Modifica los precios de los productos antes de publicar.</span>
                                            </p>
                                        </div>

                                        <button type="button" @click="modalBorrador=false" class="shrink-0 rounded-full p-2 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700" aria-label="Cerrar">✕</button>
                                    </div>

                                    <div class="mt-5 grid grid-cols-2 gap-2">
                                        <div class="h-1.5 rounded-full transition-colors" :class="paso >= 1 ? 'bg-blue-600' : 'bg-slate-200'"></div>
                                        <div class="h-1.5 rounded-full transition-colors" :class="paso >= 2 ? 'bg-blue-600' : 'bg-slate-200'"></div>
                                    </div>

                                    <div class="mt-2 grid grid-cols-2 text-[10px] font-bold">
                                        <span :class="paso===1 ? 'text-blue-700' : 'text-slate-400'">1. Configuración principal</span>
                                        <span class="text-right" :class="paso===2 ? 'text-blue-700' : 'text-slate-400'">2. Modificación de precios</span>
                                    </div>
                                </header>

                                @if(session('success'))
                                    <div class="mx-5 mt-4 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm font-bold text-emerald-800">{{ session('success') }}</div>
                                @endif

                                {{-- CONTENIDO DESPLAZABLE --}}
                                <div class="min-h-0 flex-1 overflow-y-auto">
                                    {{-- PASO 1: CONFIGURACIÓN PRINCIPAL --}}
                                    <section x-show="paso===1" data-paso="1" class="space-y-6 p-5 sm:p-7">
                                        <div>
                                            
                                            <h3 class="mt-3 text-lg font-black text-slate-900">Información de la versión</h3>
                                            <p class="mt-1 text-sm text-slate-500">Configura los datos que identificarán esta matriz comercial.</p>
                                        </div>

                                        <div class="grid gap-4 md:grid-cols-2">
                                            <label class="block text-xs font-black uppercase tracking-wide text-slate-600">
                                                Nombre de la versión
                                                <input
                                                    type="text"
                                                    name="nombre_version"
                                                    value="{{ old('nombre_version', $borrador->nombre_version) }}"
                                                    required
                                                    maxlength="100"
                                                    placeholder="Ej. Tarifas noviembre 2026"
                                                    class="mt-2 w-full rounded-xl border-slate-200 bg-white py-3 text-sm font-semibold normal-case focus:border-blue-500 focus:ring-blue-500"
                                                >
                                            </label>

                                            <label class="block text-xs font-black uppercase tracking-wide text-slate-600">
                                                Precio regular hasta
                                                <div class="relative mt-2">
                                                    <input
                                                        type="number"
                                                        name="limite_unidades"
                                                        value="{{ old('limite_unidades', $borrador->limite_unidades) }}"
                                                        min="1"
                                                        step="1"
                                                        required
                                                        class="w-full rounded-xl border-slate-200 bg-white py-3 pr-20 text-sm font-semibold focus:border-blue-500 focus:ring-blue-500"
                                                    >
                                                    <span class="absolute right-3 top-3.5 text-xs font-bold text-slate-400">unidades</span>
                                                </div>
                                                <small class="mt-1 block font-medium normal-case text-slate-400">El precio mayorista comienza desde la unidad siguiente.</small>
                                            </label>
                                        </div>

                                        {{-- VIGENCIA --}}
                                        <div class="rounded-2xl border border-slate-200 p-4 sm:p-5">
                                            <div class="flex items-start gap-3">
                                                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-indigo-50 text-indigo-700"><i class="fas fa-calendar-alt"></i></span>
                                                <div>
                                                    <h4 class="text-sm font-black text-slate-900">Vigencia de la tarifa</h4>
                                                    <p class="mt-1 text-xs text-slate-500">Decide cuándo comenzarán a utilizarse los nuevos precios.</p>
                                                </div>
                                            </div>

                                            <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                                                <button
                                                    type="button"
                                                    @click="modoVigencia='inmediata'"
                                                    :class="modoVigencia==='inmediata' ? 'border-blue-500 bg-blue-50 text-blue-700 ring-2 ring-blue-100' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'"
                                                    class="flex items-center gap-3 rounded-xl border p-4 text-left transition"
                                                >
                                                    <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-emerald-100 text-emerald-700"><i class="fas fa-bolt"></i></span>
                                                    <span><strong class="block text-sm font-black">Al publicar</strong><small class="text-xs opacity-70">Activación inmediata</small></span>
                                                    <i class="fas fa-check-circle ml-auto" x-show="modoVigencia==='inmediata'"></i>
                                                </button>

                                                <button
                                                    type="button"
                                                    @click="modoVigencia='programada'"
                                                    :class="modoVigencia==='programada' ? 'border-blue-500 bg-blue-50 text-blue-700 ring-2 ring-blue-100' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'"
                                                    class="flex items-center gap-3 rounded-xl border p-4 text-left transition"
                                                >
                                                    <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-blue-100 text-blue-700"><i class="fas fa-calendar-check"></i></span>
                                                    <span><strong class="block text-sm font-black">Programar</strong><small class="text-xs opacity-70">Activación en otra fecha</small></span>
                                                    <i class="fas fa-check-circle ml-auto" x-show="modoVigencia==='programada'"></i>
                                                </button>
                                            </div>

                                            <div x-show="modoVigencia==='programada'" x-transition class="mt-4 rounded-xl border border-blue-100 bg-blue-50/60 p-4">
                                                <label class="block text-xs font-black uppercase text-blue-800">
                                                    Fecha de activación
                                                    <input
                                                        type="date"
                                                        name="fecha_inicio"
                                                        value="{{ old('fecha_inicio', $borrador->fecha_inicio?->format('Y-m-d')) }}"
                                                        min="{{ today()->toDateString() }}"
                                                        :disabled="modoVigencia!=='programada'"
                                                        :required="modoVigencia==='programada'"
                                                        class="mt-2 w-full rounded-xl border-blue-200 bg-white py-3 text-sm font-semibold text-slate-700"
                                                    >
                                                </label>
                                            </div>
                                        </div>

                                        {{-- FECHA FINAL --}}
                                        <div class="rounded-2xl border border-slate-200 p-4 sm:p-5">
                                            <label class="flex cursor-pointer items-center gap-3">
                                                <input type="checkbox" x-model="usarFechaFin" class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                                                <span>
                                                    <strong class="block text-sm font-bold text-slate-800">Definir fecha final</strong>
                                                    <small class="text-xs text-slate-500">Opcional. Permite establecer el último día de vigencia.</small>
                                                </span>
                                            </label>

                                            <div x-show="usarFechaFin" x-transition class="mt-4 border-t border-slate-100 pt-4">
                                                <label class="block text-xs font-black uppercase text-slate-600">
                                                    Último día de vigencia
                                                    <input
                                                        type="date"
                                                        name="fecha_fin"
                                                        value="{{ old('fecha_fin', $borrador->fecha_fin?->format('Y-m-d')) }}"
                                                        :disabled="!usarFechaFin"
                                                        class="mt-2 w-full rounded-xl border-slate-200 py-3 text-sm font-semibold"
                                                    >
                                                </label>
                                            </div>
                                        </div>

                                        {{-- MOTIVO --}}
                                        <label class="block text-xs font-black uppercase tracking-wide text-slate-600">
                                            Motivo de la actualización
                                            <textarea
                                                name="motivo"
                                                rows="3"
                                                maxlength="1000"
                                                placeholder="Ej. Actualización de costos o incorporación de productos."
                                                class="mt-2 w-full rounded-xl border-slate-200 bg-white text-sm font-medium normal-case"
                                            >{{ old('motivo', $borrador->motivo) }}</textarea>
                                        </label>

                                        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs leading-5 text-amber-900">
                                            <strong>Importante:</strong> guardar esta configuración no modifica los precios que actualmente utilizan POS y Flutter. Los cambios entrarán en vigor únicamente después de publicar la nueva versión o alcanzar su fecha programada.
                                        </div>
                                    </section>

                                    {{-- PASO 2: MODIFICACIÓN DE PRECIOS --}}
                                    <section x-show="paso===2" data-paso="2" class="space-y-5 p-4 sm:p-6">
                                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                            <div>
                                                <h3 class="text-lg font-black text-slate-900">Matriz de precios</h3>
                                                <p class="mt-1 text-xs leading-5 text-slate-500">Revisa los cuatro precios de cada producto. Puedes conservar los valores heredados o modificarlos.</p>
                                            </div>
                                            <span class="w-fit rounded-full bg-slate-100 px-3 py-1.5 text-[10px] font-black text-slate-600">{{ $productos->count() }} productos</span>
                                        </div>

                                        {{-- FILTROS --}}
                                        <div class="grid gap-3 rounded-2xl border border-slate-200 bg-slate-50 p-4 lg:grid-cols-2">
                                            <input x-model="buscar" type="search" placeholder="Buscar producto..." class="min-w-0 rounded-xl border-slate-200 bg-white text-sm">

                                            <select x-model="filtro" class="rounded-xl border-slate-200 bg-white text-sm">
                                                <option value="todos">Todos los productos</option>
                                                <option value="pendiente">Solo pendientes</option>
                                                <option value="modificado">Solo modificados</option>
                                            </select>

                                            <select x-model="categoria" class="rounded-xl border-slate-200 bg-white text-sm">
                                                <option value="todas">Todas las categorías</option>
                                                @foreach($productos->pluck('categoria')->filter()->unique('id')->sortBy('nombre') as $categoriaProducto)
                                                    <option value="{{ $categoriaProducto->id }}">{{ $categoriaProducto->nombre }}</option>
                                                @endforeach
                                            </select>

                                            <div class="grid grid-cols-[1fr_90px_auto] gap-2">
                                                <select x-model="canalPorcentaje" class="min-w-0 rounded-xl border-slate-200 bg-white text-xs">
                                                    <option value="todos">Todos los precios</option>
                                                    <option value="planta">Solo planta</option>
                                                    <option value="delivery">Solo reparto</option>
                                                    <option value="regular">Solo regular</option>
                                                    <option value="mayor">Solo mayorista</option>
                                                </select>
                                                <input x-model="porcentaje" type="number" step="0.1" placeholder="%" class="min-w-0 rounded-xl border-slate-200 bg-white text-sm">
                                                <button type="button" @click="aplicarPorcentaje()" class="rounded-xl border border-blue-200 bg-blue-50 px-3 text-xs font-black text-blue-700 transition hover:bg-blue-100">Aplicar</button>
                                            </div>
                                        </div>

                                        {{-- TABLA DE PRECIOS --}}
                                        <div class="overflow-hidden rounded-2xl border border-slate-200">
                                            <div class="flex flex-wrap items-center justify-between gap-2 bg-white px-4 py-3">
                                                <span class="text-xs font-black uppercase tracking-wide text-slate-700">Detalle por producto</span>
                                                <span class="text-[10px] text-slate-400">Importes expresados en soles (S/)</span>
                                            </div>

                                            <div class="max-h-[52vh] overflow-auto">
                                                <table class="data-table min-w-[1050px]">
                                                    <thead class="sticky top-0 z-10">
                                                        <tr>
                                                            <th>Producto</th>
                                                            <th>Estado</th>
                                                            <th>Planta regular</th>
                                                            <th>Reparto regular</th>
                                                            <th>Planta mayor.</th>
                                                            <th>Reparto mayor.</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        @foreach($productos as $index => $producto)
                                                            @php
                                                                $actual = $activosPorProducto->get($producto->id);
                                                                $edicion = $borradorPorProducto->get($producto->id);
                                                                $completo = $edicion?->estaCompleta() ?? false;
                                                                $modificado = $actual && $edicion && collect($camposPrecio)->contains(
                                                                    fn ($campo) => (float) $actual->{$campo} !== (float) $edicion->{$campo}
                                                                );
                                                            @endphp

                                                            <tr
                                                                data-price-row
                                                                x-show="coincide(
                                                                    @js(mb_strtolower($producto->nombreProducto)),
                                                                    '{{ $completo ? ($modificado ? 'modificado' : 'configurado') : 'pendiente' }}',
                                                                    '{{ $producto->categoria_id ?? 'sin-categoria' }}'
                                                                )"
                                                                class="{{ $completo ? '' : 'bg-amber-50/50' }}"
                                                            >
                                                                <td>
                                                                    <strong class="block text-slate-800">{{ $producto->nombreProducto }}</strong>
                                                                    <small class="text-slate-400">{{ $producto->categoria?->nombre ?? 'Sin categoría' }}</small>
                                                                    <input type="hidden" name="precios[{{ $index }}][producto_id]" value="{{ $producto->id }}">
                                                                </td>

                                                                <td>
                                                                    @if(!$completo)
                                                                        <span class="status-pill bg-amber-100 text-amber-800">Sin precio</span>
                                                                    @elseif($modificado)
                                                                        <span class="status-pill bg-blue-50 text-blue-700">Modificado</span>
                                                                    @else
                                                                        <span class="status-pill bg-emerald-50 text-emerald-700">Heredado</span>
                                                                    @endif
                                                                </td>

                                                                @foreach($camposPrecio as $campo)
                                                                    <td>
                                                                        <div class="relative">
                                                                            <span class="absolute left-2 top-2 text-xs text-slate-400">S/</span>
                                                                            <input
                                                                                data-price
                                                                                data-campo="{{ $campo }}"
                                                                                data-original="{{ $actual ? data_get($actual, $campo) : '' }}"
                                                                                type="number"
                                                                                min="0.01"
                                                                                step="0.01"
                                                                                name="precios[{{ $index }}][{{ $campo }}]"
                                                                                value="{{ old('precios.'.$index.'.'.$campo, data_get($edicion, $campo)) }}"
                                                                                class="w-28 rounded-lg border-slate-200 py-1.5 pl-7 pr-2 text-right text-sm font-bold"
                                                                            >
                                                                        </div>
                                                                        @if($actual)
                                                                            <small class="text-[10px] text-slate-400">Actual {{ number_format((float) data_get($actual, $campo), 2) }}</small>
                                                                        @endif
                                                                    </td>
                                                                @endforeach
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>

                                        {{-- ESTADO DE COMPLETITUD --}}
                                        <div class="flex flex-col gap-2 rounded-xl border p-4 {{ $faltantesBorrador ? 'border-amber-200 bg-amber-50' : 'border-emerald-200 bg-emerald-50' }}">
                                            <div class="flex items-center gap-2">
                                                <span class="{{ $faltantesBorrador ? 'text-amber-700' : 'text-emerald-700' }}">
                                                    <i class="fas {{ $faltantesBorrador ? 'fa-exclamation-circle' : 'fa-check-circle' }}"></i>
                                                </span>
                                                <strong class="text-xs {{ $faltantesBorrador ? 'text-amber-800' : 'text-emerald-800' }}">
                                                    {{ $faltantesBorrador ? $faltantesBorrador.' producto(s) pendiente(s)' : 'Matriz completa' }}
                                                </strong>
                                            </div>
                                            <p class="text-xs leading-5 {{ $faltantesBorrador ? 'text-amber-800' : 'text-emerald-800' }}">
                                                {{ $faltantesBorrador ? 'Completa los cuatro precios de cada producto antes de publicar la versión.' : 'Todos los productos cuentan con los cuatro precios configurados.' }}
                                            </p>
                                        </div>
                                    </section>
                                </div>

                                {{-- BOTONES INFERIORES --}}
                                <footer class="shrink-0 border-t border-slate-100 bg-slate-50 px-5 py-4 sm:px-7">
                                    <div x-show="paso===1" class="flex items-center justify-between gap-3">
                                        <button type="button" @click="modalBorrador=false" class="btn-secondary justify-center">Cancelar</button>
                                        <button type="button" @click="siguiente()" class="btn-primary justify-center">Continuar a precios <i class="fas fa-arrow-right ml-2"></i></button>
                                    </div>

                                    <div x-show="paso===2" class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                        <button type="button" @click="volver()" class="btn-secondary justify-center"><i class="fas fa-arrow-left mr-2"></i> Atrás</button>
                                        <div class="flex flex-col gap-2 sm:flex-row">
                                            <button type="submit" class="btn-secondary justify-center"><i class="fas fa-save mr-2"></i> Guardar borrador</button>
                                            <button type="button" @click="prepararPublicacion()" class="btn-primary justify-center">Revisar cambios <i class="fas fa-arrow-right ml-2"></i></button>
                                        </div>
                                    </div>
                                </footer>
                            </form>
                        </div>
                    </div>
                </div>
            @endif
        </div>

        {{-- MODAL: NUEVA VERSIÓN --}}
        <div x-cloak x-show="modalNueva" x-transition.opacity class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/65 p-4 backdrop-blur-sm" @keydown.escape.window="modalNueva=false">
            <div class="flex min-h-full items-center justify-center" @click.self="modalNueva=false">
                <div x-show="modalNueva" x-transition class="relative w-full max-w-xl overflow-hidden rounded-3xl bg-white shadow-2xl">
                    <div class="h-1.5 bg-gradient-to-r from-blue-600 via-cyan-400 to-amber-400"></div>
                    <div class="p-6 sm:p-8">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <p class="page-kicker">Nueva matriz comercial</p>
                                <h2 class="text-xl font-black text-slate-900">Crear versión de precios</h2>
                                <p class="mt-1 text-sm text-slate-500">Copiaremos todos los precios vigentes. En el siguiente paso definirás la fecha y modificarás solamente lo necesario.</p>
                            </div>
                            <button type="button" @click="modalNueva=false" class="rounded-full p-2 text-slate-400 hover:bg-slate-100" aria-label="Cerrar">✕</button>
                        </div>

                        <form method="POST" action="{{ route('precios.borradores.store') }}" class="mt-6 space-y-4">
                            @csrf
                            <label class="block text-xs font-black uppercase text-slate-600">
                                Nombre de la versión
                                <input name="nombre_version" value="{{ old('nombre_version') }}" required maxlength="100" placeholder="Ej. Tarifas noviembre 2026" class="mt-1 w-full rounded-xl border-slate-200">
                            </label>
                            <label class="block text-xs font-black uppercase text-slate-600">
                                Motivo opcional
                                <input name="motivo" value="{{ old('motivo') }}" maxlength="1000" placeholder="Ej. Nuevo producto o actualización de costos" class="mt-1 w-full rounded-xl border-slate-200">
                            </label>
                            <div class="grid grid-cols-2 gap-3 pt-2">
                                <button type="button" @click="modalNueva=false" class="btn-secondary justify-center">Cancelar</button>
                                <button class="btn-primary justify-center">Crear y editar</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        {{-- MODAL: CONSULTA DE PRECIOS HISTÓRICOS --}}
        <div x-cloak x-show="modalDetalle" x-transition.opacity class="fixed inset-0 z-[60] overflow-y-auto bg-slate-950/65 p-4 backdrop-blur-sm" @keydown.escape.window="modalDetalle=false">
            <div class="flex min-h-full items-center justify-center" @click.self="modalDetalle=false">
                <div x-show="modalDetalle" x-transition class="relative w-full max-w-4xl overflow-hidden rounded-3xl bg-white shadow-2xl">
                    <div class="flex items-start justify-between gap-4 border-b border-slate-100 p-6">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="status-pill bg-slate-100 text-slate-600" x-text="tarifaSeleccionada.estado"></span>
                                <span class="text-xs font-bold text-slate-400" x-text="'Regular hasta ' + tarifaSeleccionada.limite_unidades + ' unidades'"></span>
                            </div>
                            <h2 class="mt-2 text-xl font-black text-slate-900" x-text="tarifaSeleccionada.nombre_version"></h2>
                            <p class="mt-1 text-sm text-slate-500">Lectura histórica: estos valores no pueden modificarse.</p>
                        </div>
                        <button type="button" @click="modalDetalle=false" class="rounded-full p-2 text-slate-400 hover:bg-slate-100" aria-label="Cerrar">✕</button>
                    </div>

                    <div class="max-h-[65vh] overflow-auto">
                        <table class="data-table w-full min-w-[780px]">
                            <thead class="sticky top-0 z-10">
                                <tr>
                                    <th rowspan="2" class="align-bottom">Producto</th>
                                    <th colspan="2" class="text-center">Precio regular</th>
                                    <th colspan="2" class="border-l border-slate-200 text-center">Precio mayorista</th>
                                </tr>
                                <tr>
                                    <th class="text-right">Planta</th>
                                    <th class="text-right">Reparto</th>
                                    <th class="border-l border-slate-200 text-right">Planta</th>
                                    <th class="text-right">Reparto</th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="(detalle, indice) in tarifaSeleccionada.detalles" :key="indice">
                                    <tr>
                                        <td class="font-semibold text-slate-800" x-text="detalle.producto"></td>
                                        <td class="text-right tabular-nums" x-text="moneda(detalle.precio_planta)"></td>
                                        <td class="text-right tabular-nums" x-text="moneda(detalle.precio_delivery)"></td>
                                        <td class="border-l border-slate-200 text-right tabular-nums" x-text="moneda(detalle.precio_mayor_planta)"></td>
                                        <td class="text-right tabular-nums" x-text="moneda(detalle.precio_mayor_delivery)"></td>
                                    </tr>
                                </template>
                                <tr x-show="!tarifaSeleccionada.detalles.length">
                                    <td colspan="5" class="py-10 text-center text-slate-400">Esta versión no contiene productos.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="border-t border-slate-100 p-4 text-right">
                        <button type="button" @click="modalDetalle=false" class="btn-primary justify-center">Cerrar visor</button>
                    </div>
                </div>
            </div>
        </div>

        @if($borrador)
            {{-- MODAL: CONFIRMACIÓN DE PUBLICACIÓN --}}
            <div x-cloak x-show="confirmarPublicacion" x-transition.opacity class="fixed inset-0 z-[70] flex items-center justify-center bg-slate-950/70 p-4">
                <div @click.outside="confirmarPublicacion=false" class="w-full max-w-lg rounded-3xl bg-white p-6 shadow-2xl">
                    <div class="text-center">
                        <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-blue-50 text-xl text-blue-700">✓</div>
                        <h2 class="mt-4 text-lg font-black text-slate-900" x-text="modoVigencia==='programada' ? 'Programar versión' : 'Publicar versión ahora'"></h2>
                        <p class="mt-1 text-sm text-slate-500">Revisa el resumen. Al confirmar se guardarán primero todos los valores del editor.</p>
                    </div>

                    <dl class="mt-5 divide-y divide-slate-100 rounded-2xl border border-slate-100 bg-slate-50 px-4 text-sm">
                        <div class="flex justify-between gap-4 py-3">
                            <dt class="text-slate-500">Versión</dt>
                            <dd class="text-right font-bold text-slate-800" x-text="resumen.nombre"></dd>
                        </div>
                        <div class="flex justify-between gap-4 py-3">
                            <dt class="text-slate-500">Activación</dt>
                            <dd class="text-right font-bold text-slate-800" x-text="resumen.activacion"></dd>
                        </div>
                        <div class="flex justify-between gap-4 py-3">
                            <dt class="text-slate-500">Finalización</dt>
                            <dd class="text-right font-bold text-slate-800" x-text="resumen.fin"></dd>
                        </div>
                        <div class="flex justify-between gap-4 py-3">
                            <dt class="text-slate-500">Productos modificados</dt>
                            <dd class="font-black text-blue-700" x-text="resumen.modificados"></dd>
                        </div>
                    </dl>

                    <div x-show="resumen.pendientes>0" class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm font-bold text-amber-800" x-text="resumen.pendientes + ' producto(s) todavía tienen precios incompletos.'"></div>
                    <div x-show="modoVigencia==='programada' && !resumen.fechaInicio" class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm font-bold text-amber-800">Selecciona la fecha de activación antes de programar.</div>

                    <div class="mt-5 grid grid-cols-2 gap-3">
                        <button type="button" @click="confirmarPublicacion=false" class="btn-secondary justify-center">Volver a editar</button>
                        <button type="submit" form="form-borrador" name="accion" value="publicar" :disabled="!puedePublicar()" class="btn-primary justify-center disabled:cursor-not-allowed disabled:opacity-50" x-text="modoVigencia==='programada' ? 'Guardar y programar' : 'Guardar y publicar'"></button>
                    </div>
                </div>
            </div>

            {{-- MODAL: CONFIRMACIÓN DE DESCARTE --}}
            <div x-cloak x-show="confirmarDescarte" x-transition.opacity class="fixed inset-0 z-[70] flex items-center justify-center bg-slate-950/70 p-4">
                <div @click.outside="confirmarDescarte=false" class="w-full max-w-md rounded-3xl bg-white p-6 text-center shadow-2xl">
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-rose-50 text-xl text-rose-600">!</div>
                    <h2 class="mt-4 text-lg font-black text-slate-900">Descartar este borrador</h2>
                    <p class="mt-2 text-sm text-slate-600">Se conservará como registro descartado, pero dejará de aparecer en el flujo de trabajo. La tarifa vigente no cambiará.</p>
                    <div class="mt-5 grid grid-cols-2 gap-3">
                        <button type="button" @click="confirmarDescarte=false" class="btn-secondary justify-center">Cancelar</button>
                        <form method="POST" action="{{ route('precios.borradores.destroy', $borrador) }}">
                            @csrf
                            @method('DELETE')
                            <button class="w-full rounded-xl bg-rose-600 px-4 py-2.5 text-sm font-black text-white hover:bg-rose-700">Descartar</button>
                        </form>
                    </div>
                </div>
            </div>
        @endif
    </div>

    
</x-app-layout>

{{-- Estilos del módulo de tarifas: refuerzan el modo oscuro sin alterar la lógica.
     Se encapsulan bajo #modulo-tarifas porque las utilidades @apply de .surface,
     .btn-secondary y .data-table se compilan a blanco fijo y no heredan la paleta. --}}
<style>
    #modulo-tarifas .tarifa-hero {
        background-image: linear-gradient(to right, #059669, #0d9488);
    }
    #modulo-tarifas .tarifa-hero-muted { color: #d1fae5; }

    :root[data-oscuro] #modulo-tarifas .surface,
    :root[data-oscuro] #modulo-tarifas .btn-secondary,
    :root[data-oscuro] #modulo-tarifas .data-table tbody {
        background-color: rgb(var(--ac-superficie));
    }
    :root[data-oscuro] #modulo-tarifas .btn-secondary {
        border-color: rgb(var(--ac-neutro-300));
        color: rgb(var(--ac-neutro-700));
    }
    :root[data-oscuro] #modulo-tarifas .btn-secondary:hover {
        background-color: rgb(var(--ac-neutro-100));
        border-color: rgb(var(--ac-neutro-400));
    }
    :root[data-oscuro] #modulo-tarifas .data-table tbody tr:hover {
        background-color: rgb(var(--ac-primario-900));
    }

    /* Degradado del bloque "En uso ahora": en oscuro se mantiene profundo para
       conservar el contraste del texto blanco. */
    :root[data-oscuro] #modulo-tarifas .tarifa-hero {
        background-image: linear-gradient(to right, #065f46, #115e59);
    }
    :root[data-oscuro] #modulo-tarifas .tarifa-hero .bg-white\/20 {
        background-color: rgb(255 255 255 / .15);
    }
    :root[data-oscuro] #modulo-tarifas .tarifa-hero .bg-white\/10 {
        background-color: rgb(255 255 255 / .1);
    }

    /* Los botones ámbar llevan texto slate-950; en oscuro esa escala se invierte a
       casi blanco y queda ilegible sobre el ámbar. Se fija un tono oscuro legible. */
    :root[data-oscuro] #modulo-tarifas .bg-amber-500.text-slate-950 {
        color: #0f172a;
    }

    /* Velo de los modales: bg-slate-950/xx no recibe la inversión de la escala. */
    :root[data-oscuro] #modulo-tarifas .bg-slate-950\/65,
    :root[data-oscuro] #modulo-tarifas .bg-slate-950\/70 {
        background-color: rgb(2 6 23 / .7);
    }

    /* Fondos azules: las reglas globales los mapean a --ac-neutro-800/700, que en
       oscuro están invertidos y resultan claros. Se fuerzan superficies oscuras. */
    :root[data-oscuro] #modulo-tarifas .bg-blue-50,
    :root[data-oscuro] #modulo-tarifas .bg-blue-50\/40,
    :root[data-oscuro] #modulo-tarifas .bg-blue-50\/50,
    :root[data-oscuro] #modulo-tarifas .bg-blue-50\/60,
    :root[data-oscuro] #modulo-tarifas .hover\:bg-blue-50:hover {
        background-color: rgb(var(--ac-neutro-100));
    }
    :root[data-oscuro] #modulo-tarifas .bg-blue-100,
    :root[data-oscuro] #modulo-tarifas .hover\:bg-blue-100:hover {
        background-color: rgb(var(--ac-neutro-200));
    }

    /* Bordes y anillos azules tenues para que no destaquen como líneas claras. */
    :root[data-oscuro] #modulo-tarifas .border-blue-100,
    :root[data-oscuro] #modulo-tarifas .border-blue-200 {
        border-color: rgb(var(--ac-neutro-600));
    }
    :root[data-oscuro] #modulo-tarifas .ring-blue-100 {
        --tw-ring-color: rgb(var(--ac-neutro-600));
    }
</style>
<script>
        function tarifasUI() {
            return {
                modalNueva: @js(!$borrador && $errors->any()),
                modalBorrador: @js((bool) $borrador && (session('abrir_borrador') || $errors->any())),
                modalDetalle: false,
                confirmarPublicacion: false,
                confirmarDescarte: false,

                paso: @js((int) old('paso', 1)),

                modoVigencia: @js(
                    old(
                        'modo_vigencia',
                        ($borrador?->fecha_inicio && $borrador->fecha_inicio->isFuture())
                            ? 'programada'
                            : 'inmediata'
                    )
                ),

                usarFechaFin: @js(
                    old('usar_fecha_fin', null) !== null
                        ? old('usar_fecha_fin') === '1'
                        : (bool) ($borrador?->fecha_fin)
                ),

                tarifaSeleccionada: {
                    nombre_version: '',
                    estado: '',
                    limite_unidades: 0,
                    detalles: []
                },

                resumen: {
                    nombre: '',
                    activacion: '',
                    fin: '',
                    fechaInicio: '',
                    modificados: 0,
                    pendientes: 0
                },

                buscar: '',
                filtro: 'todos',
                categoria: 'todas',
                canalPorcentaje: 'todos',
                porcentaje: '',

                abrirEditor() {
                    this.paso = 1;
                    this.modalBorrador = true;
                    this.confirmarPublicacion = false;
                },

                siguiente() {
                    if (!this.validarPasoUno()) return;
                    this.paso = 2;
                },

                volver() {
                    this.paso = 1;
                    this.confirmarPublicacion = false;
                },

                validarPasoUno() {
                    const formulario = this.$refs.formBorrador;
                    const seccion = formulario?.querySelector('[data-paso="1"]');
                    if (!seccion) return false;

                    const campos = [...seccion.querySelectorAll('input, select, textarea')]
                        .filter(campo => !campo.disabled);
                    const invalido = campos.find(campo => !campo.checkValidity());

                    if (invalido) {
                        this.paso = 1;
                        this.$nextTick(() => invalido.reportValidity());
                        return false;
                    }

                    return true;
                },

                abrirDetalle(tarifa) {
                    this.tarifaSeleccionada = tarifa;
                    this.modalDetalle = true;
                },

                moneda(valor) {
                    const numero = Number(valor);
                    return Number.isFinite(numero) ? 'S/ ' + numero.toFixed(2) : '—';
                },

                fechaLegible(valor) {
                    if (!valor) return 'Sin fecha';
                    const [anio, mes, dia] = valor.split('-');
                    return `${dia}/${mes}/${anio}`;
                },

                prepararPublicacion() {
                    const formulario = this.$refs.formBorrador;
                    if (!formulario) return;

                    if (!this.validarPasoUno()) return;

                    let modificados = 0;
                    let pendientes = 0;

                    formulario.querySelectorAll('tr[data-price-row]').forEach(fila => {
                        const precios = [...fila.querySelectorAll('input[data-price]')];

                        const incompleto = precios.length !== 4 || precios.some(input => {
                            return input.value.trim() === ''
                                || !input.checkValidity()
                                || !Number.isFinite(Number(input.value))
                                || Number(input.value) <= 0;
                        });

                        if (incompleto) pendientes++;

                        if (precios.some(input => {
                            const actual = Number(input.value);
                            const original = input.dataset.original === '' ? null : Number(input.dataset.original);
                            return original === null ? actual > 0 : Math.abs(actual - original) > 0.0001;
                        })) {
                            modificados++;
                        }
                    });

                    const fechaInicio = formulario.querySelector('[name="fecha_inicio"]')?.value || '';
                    const fechaFin = formulario.querySelector('[name="fecha_fin"]')?.value || '';

                    this.resumen = {
                        nombre: formulario.querySelector('[name="nombre_version"]')?.value || '',
                        activacion: this.modoVigencia === 'programada'
                            ? this.fechaLegible(fechaInicio)
                            : 'Inmediatamente al confirmar',
                        fin: this.usarFechaFin ? this.fechaLegible(fechaFin) : 'Sin vencimiento',
                        fechaInicio,
                        modificados,
                        pendientes,
                    };

                    this.confirmarPublicacion = true;
                },

                puedePublicar() {
                    return this.resumen.pendientes === 0
                        && (this.modoVigencia !== 'programada' || this.resumen.fechaInicio !== '');
                },

                coincide(nombre, estado, categoriaId) {
                    return nombre.includes(this.buscar.toLowerCase().trim())
                        && (this.filtro === 'todos' || estado === this.filtro)
                        && (this.categoria === 'todas' || categoriaId === this.categoria);
                },

                aplicarPorcentaje() {
                    const porcentaje = parseFloat(this.porcentaje);
                    if (!Number.isFinite(porcentaje)) return;

                    document.querySelectorAll('#form-borrador tr[data-price-row]').forEach(fila => {
                        if (fila.style.display === 'none') return;

                        fila.querySelectorAll('input[data-price]').forEach(input => {
                            const campo = input.dataset.campo || '';
                            const canal = this.canalPorcentaje;

                            const aplica = canal === 'todos'
                                || (canal === 'planta' && campo.includes('planta'))
                                || (canal === 'delivery' && campo.includes('delivery'))
                                || (canal === 'regular' && !campo.includes('mayor'))
                                || (canal === 'mayor' && campo.includes('mayor'));

                            const valor = parseFloat(input.value);
                            if (aplica && Number.isFinite(valor) && valor > 0) {
                                input.value = (valor * (1 + porcentaje / 100)).toFixed(2);
                            }
                        });
                    });
                },
            };
        }
    </script>
