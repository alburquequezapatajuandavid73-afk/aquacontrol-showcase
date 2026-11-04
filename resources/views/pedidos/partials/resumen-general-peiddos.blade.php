@php
    /**
     * Resumen general de reparto.
     *
     * Es la navegación principal del centro de reparto: cada tarjeta cambia
     * la bandeja visible sin salir de la misma pantalla.
     */
    $estadoActualResumen = $estadoActual ?? 'pendiente';

    $filtrosPersistidos = array_filter([
        'sede_id' => request()->query('sede_id'),
        'zona_id' => request()->query('zona_id'),
    ], static fn ($valor): bool => filled($valor));

    $hayFiltrosActivos = request()->filled('buscar')
        || filled(request()->query('sede_id'))
        || filled(request()->query('zona_id'));

    $urlEstado = static fn (string $estado): string => route('pedidos.index', ['estado' => $estado] + $filtrosPersistidos);

    $urlMapa = route('pedidos.index', ['estado' => 'en_ruta', 'vista' => 'mapa']);

    $tarjetas = [
        [
            'nombre' => 'Pendientes',
            'detalle' => 'Por planificar',
            'estado' => 'pendiente',
            'valor' => (int) ($conteos['pendiente'] ?? 0),
            'icono' => '◷',
            'color' => 'bg-amber-100 text-amber-700',
            'numero' => 'text-amber-700',
            'borde' => 'hover:border-amber-200 hover:bg-amber-50/60',
        ],
        [
            'nombre' => 'Asignados',
            'detalle' => 'Esperando reparto',
            'estado' => 'asignado',
            'valor' => (int) ($conteos['asignado'] ?? 0),
            'icono' => '▣',
            'color' => 'bg-violet-100 text-violet-700',
            'numero' => 'text-violet-700',
            'borde' => 'hover:border-violet-200 hover:bg-violet-50/60',
        ],
        [
            'nombre' => 'En ruta',
            'detalle' => 'En distribución',
            'estado' => 'en_ruta',
            'valor' => (int) ($conteos['en_ruta'] ?? 0),
            'icono' => '➜',
            'color' => 'bg-sky-100 text-sky-700',
            'numero' => 'text-sky-700',
            'borde' => 'hover:border-sky-200 hover:bg-sky-50/60',
        ],
        [
            'nombre' => 'Entregados',
            'detalle' => isset($conteos['entregado_hoy']) ? 'Entregas de hoy' : 'Entregas completadas',
            'estado' => 'entregado',
            'valor' => (int) ($conteos['entregado_hoy'] ?? $conteos['entregado'] ?? 0),
            'icono' => '✓',
            'color' => 'bg-emerald-100 text-emerald-700',
            'numero' => 'text-emerald-700',
            'borde' => 'hover:border-emerald-200 hover:bg-emerald-50/60',
        ],
        [
            'nombre' => 'Reprogramar',
            'detalle' => 'Por gestionar',
            'estado' => 'reprogramacion_pendiente',
            'valor' => (int) ($conteos['reprogramacion_pendiente'] ?? 0),
            'icono' => '↻',
            'color' => 'bg-rose-100 text-rose-700',
            'numero' => 'text-rose-700',
            'borde' => 'hover:border-rose-200 hover:bg-rose-50/60',
        ],
        [
            'nombre' => 'Descartados',
            'detalle' => 'Anulados y auditoría',
            'estado' => 'cancelado',
            'valor' => (int) ($conteos['cancelado'] ?? 0),
            'icono' => '✕',
            'color' => 'bg-slate-200 text-slate-700',
            'numero' => 'text-slate-700',
            'borde' => 'hover:border-slate-300 hover:bg-slate-50',
        ],
    ];

    $requierenRevision = (int) ($resumenOperativo['requieren_revision'] ?? 0);
    $sinClasificar = (int) ($resumenOperativo['sin_clasificar'] ?? 0);
    $pagosPorVerificar = (int) ($resumenOperativo['pagos_por_verificar'] ?? 0);
    $atencionTotal = $requierenRevision + $pagosPorVerificar;

    $activos = (int) ($conteos['pendiente'] ?? 0)
        + (int) ($conteos['asignado'] ?? 0)
        + (int) ($conteos['en_ruta'] ?? 0);

    // Estado activo suave: fondo tintado + anillo del color de la bandeja, en
    // lugar del bloque negro que resultaba demasiado brusco.
    $estilosActivos = [
        'pendiente' => [
            'fondo' => 'bg-amber-50',
            'anillo' => 'ring-2 ring-inset ring-amber-300',
            'icono' => 'bg-amber-500 text-white shadow-sm shadow-amber-200',
            'numero' => 'text-amber-700',
            'etiqueta' => 'text-amber-900',
            'detalle' => 'text-amber-700/80',
        ],
        'asignado' => [
            'fondo' => 'bg-violet-50',
            'anillo' => 'ring-2 ring-inset ring-violet-300',
            'icono' => 'bg-violet-500 text-white shadow-sm shadow-violet-200',
            'numero' => 'text-violet-700',
            'etiqueta' => 'text-violet-900',
            'detalle' => 'text-violet-700/80',
        ],
        'en_ruta' => [
            'fondo' => 'bg-sky-50',
            'anillo' => 'ring-2 ring-inset ring-sky-300',
            'icono' => 'bg-sky-500 text-white shadow-sm shadow-sky-200',
            'numero' => 'text-sky-700',
            'etiqueta' => 'text-sky-900',
            'detalle' => 'text-sky-700/80',
        ],
        'entregado' => [
            'fondo' => 'bg-emerald-50',
            'anillo' => 'ring-2 ring-inset ring-emerald-300',
            'icono' => 'bg-emerald-500 text-white shadow-sm shadow-emerald-200',
            'numero' => 'text-emerald-700',
            'etiqueta' => 'text-emerald-900',
            'detalle' => 'text-emerald-700/80',
        ],
        'reprogramacion_pendiente' => [
            'fondo' => 'bg-rose-50',
            'anillo' => 'ring-2 ring-inset ring-rose-300',
            'icono' => 'bg-rose-500 text-white shadow-sm shadow-rose-200',
            'numero' => 'text-rose-700',
            'etiqueta' => 'text-rose-900',
            'detalle' => 'text-rose-700/80',
        ],
        'cancelado' => [
            'fondo' => 'bg-slate-100',
            'anillo' => 'ring-2 ring-inset ring-slate-300',
            'icono' => 'bg-slate-500 text-white shadow-sm shadow-slate-200',
            'numero' => 'text-slate-700',
            'etiqueta' => 'text-slate-900',
            'detalle' => 'text-slate-500',
        ],
    ];
@endphp

<section
    aria-labelledby="resumen-global-titulo"
    class="z-40 w-full min-w-0 max-w-full overflow-hidden rounded-2xl border border-slate-200/80 bg-white/95 shadow-lg shadow-slate-900/5 backdrop-blur xl:sticky xl:top-16"
>
    <header class="flex min-w-0 items-center justify-between gap-3 border-b border-slate-100/80 bg-gradient-to-r from-white via-white to-sky-50/50 px-3 py-2.5 sm:px-4">
        <div class="flex min-w-0 items-center gap-2">
            <span class="grid h-7 w-7 shrink-0 place-items-center rounded-lg bg-gradient-to-br from-sky-500 to-cyan-500 text-[13px] font-black text-white shadow-sm shadow-sky-200" aria-hidden="true">◈</span>

            <h2 id="resumen-global-titulo" class="truncate text-xs font-black text-slate-900 sm:text-sm">
                Resumen general de reparto
            </h2>

            <span class="hidden shrink-0 rounded-full border border-sky-100 bg-sky-50 px-2 py-0.5 text-[9px] font-bold text-sky-700 sm:inline">
                {{ number_format($activos) }} activos
            </span>
        </div>

        @if($hayFiltrosActivos)
            <a href="{{ route('pedidos.index', ['estado' => $estadoActualResumen]) }}"
               class="shrink-0 rounded-full border border-sky-200 bg-sky-50 px-2 py-1 text-[9px] font-black uppercase tracking-wide text-sky-700 transition hover:bg-sky-100">
                Filtros activos · Limpiar
            </a>
        @else
            <p class="hidden shrink-0 text-[9px] font-semibold uppercase tracking-wide text-slate-400 sm:block">
                Toca una tarjeta para ver su bandeja
            </p>
        @endif
    </header>

    <nav aria-label="Bandejas de reparto" class="grid min-w-0 grid-cols-2 gap-2 p-2 sm:grid-cols-4 xl:grid-cols-7">
        @foreach($tarjetas as $tarjeta)
            @php($activo = $estadoActualResumen === $tarjeta['estado'])
            @php($estiloActivo = $estilosActivos[$tarjeta['estado']] ?? $estilosActivos['pendiente'])

            @if($tarjeta['estado'] === 'en_ruta')
                <div class="relative min-w-0">
                    <a
                        href="{{ $urlEstado($tarjeta['estado']) }}"
                        @if($activo) aria-current="page" @endif
                        title="Ver pedidos {{ mb_strtolower($tarjeta['nombre']) }}"
                        class="group flex h-full min-w-0 flex-col gap-1.5 rounded-xl border px-3 pb-7 pt-3 transition duration-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 focus-visible:ring-offset-2 {{ $activo ? $estiloActivo['fondo'].' '.$estiloActivo['anillo'].' border-transparent shadow-sm' : 'border-slate-200/80 bg-white hover:-translate-y-0.5 hover:shadow-md '.$tarjeta['borde'] }}"
                    >
                        <span class="flex min-w-0 items-center gap-2">
                            <span class="grid h-7 w-7 shrink-0 place-items-center rounded-lg text-[12px] transition {{ $activo ? $estiloActivo['icono'] : $tarjeta['color'] }}" aria-hidden="true">{{ $tarjeta['icono'] }}</span>
                            <span class="truncate text-[9px] font-black uppercase tracking-wide {{ $activo ? $estiloActivo['etiqueta'] : 'text-slate-500' }}">{{ $tarjeta['nombre'] }}</span>
                        </span>

                        <span class="text-2xl font-black leading-none tabular-nums {{ $activo ? $estiloActivo['numero'] : $tarjeta['numero'] }}">{{ number_format($tarjeta['valor']) }}</span>

                        <span class="truncate text-[9px] leading-3 {{ $activo ? $estiloActivo['detalle'] : 'text-slate-400' }}">{{ $tarjeta['detalle'] }}</span>
                    </a>

                    <button
                        type="button"
                        onclick="window.open('{{ $urlMapa }}', '_blank', 'noopener')"
                        class="absolute bottom-2 right-2 rounded-md border border-sky-200 bg-white/90 px-1.5 py-0.5 text-[8px] font-black uppercase tracking-wide text-sky-700 shadow-sm backdrop-blur transition hover:border-sky-300 hover:bg-sky-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
                        title="Abrir el mapa de rutas en una ventana nueva"
                    >
                        Ver mapa
                    </button>
                </div>
            @else
                <a
                    href="{{ $urlEstado($tarjeta['estado']) }}"
                    @if($activo) aria-current="page" @endif
                    title="Ver pedidos {{ mb_strtolower($tarjeta['nombre']) }}"
                    class="group flex h-full min-w-0 flex-col gap-1.5 rounded-xl border px-3 py-3 transition duration-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 focus-visible:ring-offset-2 {{ $activo ? $estiloActivo['fondo'].' '.$estiloActivo['anillo'].' border-transparent shadow-sm' : 'border-slate-200/80 bg-white hover:-translate-y-0.5 hover:shadow-md '.$tarjeta['borde'] }}"
                >
                    <span class="flex min-w-0 items-center gap-2">
                        <span class="grid h-7 w-7 shrink-0 place-items-center rounded-lg text-[12px] transition {{ $activo ? $estiloActivo['icono'] : $tarjeta['color'] }}" aria-hidden="true">{{ $tarjeta['icono'] }}</span>
                        <span class="truncate text-[9px] font-black uppercase tracking-wide {{ $activo ? $estiloActivo['etiqueta'] : 'text-slate-500' }}">{{ $tarjeta['nombre'] }}</span>
                    </span>

                    <span class="text-2xl font-black leading-none tabular-nums {{ $activo ? $estiloActivo['numero'] : $tarjeta['numero'] }}">{{ number_format($tarjeta['valor']) }}</span>

                    <span class="truncate text-[9px] leading-3 {{ $activo ? $estiloActivo['detalle'] : 'text-slate-400' }}">{{ $tarjeta['detalle'] }}</span>
                </a>
            @endif
        @endforeach

        {{-- Atención: revisión territorial y pagos pendientes de verificación. --}}
        <a
            href="{{ $urlEstado('pendiente') }}#pedidos-pendientes"
            class="group col-span-2 flex min-w-0 flex-col gap-1.5 rounded-xl border border-amber-200 bg-gradient-to-br from-amber-50 to-white px-3 py-3 transition duration-200 hover:-translate-y-0.5 hover:border-amber-300 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-400 focus-visible:ring-offset-2 sm:col-span-2 xl:col-span-1"
            title="{{ number_format($requierenRevision) }} pedidos requieren revisión territorial y {{ number_format($pagosPorVerificar) }} pagos están por verificar."
        >
            <span class="flex min-w-0 items-center gap-2">
                <span class="grid h-7 w-7 shrink-0 place-items-center rounded-lg bg-amber-100 text-[12px] font-black text-amber-700" aria-hidden="true">!</span>
                <span class="truncate text-[9px] font-black uppercase tracking-wide text-amber-700">Atención</span>
            </span>

            <span class="text-2xl font-black leading-none tabular-nums text-amber-700">{{ number_format($atencionTotal) }}</span>

            <span class="truncate text-[9px] leading-3 text-amber-700/70">
                {{ number_format($sinClasificar) }} sin clasificar · {{ number_format($pagosPorVerificar) }} pagos
            </span>
        </a>
    </nav>
</section>
