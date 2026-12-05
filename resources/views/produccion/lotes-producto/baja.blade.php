<x-app-layout>
    <div class="min-h-screen bg-slate-50/70 py-8">
        <div class="mx-auto max-w-xl space-y-4 px-4 sm:px-6">
            <section class="rounded-3xl border border-rose-200 bg-white p-5 shadow-sm">
                <a href="{{ route('produccion.lotesProducto.show', $lote) }}" class="text-xs font-black text-sky-700">← Volver al lote</a>
                <h1 class="mt-2 text-xl font-black text-slate-900">Dar de baja lote vencido</h1>

                @if(session('error'))
                    <p class="mt-3 rounded-xl bg-rose-50 px-3 py-2 text-sm font-semibold text-rose-800" role="alert">{{ session('error') }}</p>
                @endif

                @php($saldo = (float) $lote->saldo_actual)
                @php($vencido = $saldo > 0 && $lote->fecha_vencimiento?->lt(today()))
                <dl class="mt-4 grid grid-cols-2 gap-2 text-xs">
                    <div><dt class="font-bold uppercase text-slate-400">Lote</dt><dd class="font-black text-slate-900">{{ $lote->codigo_lote }}</dd></div>
                    <div><dt class="font-bold uppercase text-slate-400">Producto</dt><dd class="font-semibold text-slate-800">{{ $lote->producto?->nombreProducto ?? '—' }}</dd></div>
                    <div><dt class="font-bold uppercase text-slate-400">Saldo</dt><dd class="font-black">{{ number_format($saldo, 3) }} {{ $lote->producto?->unidad_medida }}</dd></div>
                    <div><dt class="font-bold uppercase text-slate-400">Vencimiento</dt><dd class="font-semibold text-rose-700">{{ $lote->fecha_vencimiento?->format('d/m/Y') ?? 'Sin vencimiento' }}</dd></div>
                </dl>

                <p class="mt-4 rounded-xl bg-slate-50 px-3 py-2 text-xs text-slate-600">
                    Se registrará <strong>merma {{ number_format($saldo, 3) }}</strong>, reducirá <strong>productos.stock</strong> una sola vez, pondrá saldo 0, marcará <strong>VENCIDO</strong> y generará Kardex <strong>MERMA</strong>. Es idempotente.
                </p>

                @if(! $vencido)
                    <p class="mt-3 text-xs font-semibold text-amber-700">No hay saldo vencido que pueda darse de baja.</p>
                @endif

                <form method="POST" action="{{ route('produccion.lotesProducto.darDeBaja', $lote) }}"
                    onsubmit="return confirm('¿Dar de baja {{ number_format($saldo, 3) }} unidad(es) del lote {{ e($lote->codigo_lote) }}? Registrará merma, ajustará stock y Kardex.');">
                    @csrf
                    <div class="mt-4 flex flex-wrap gap-2">
                        <button type="submit" @disabled(! $vencido)
                            class="rounded-xl bg-rose-600 px-4 py-2.5 text-sm font-black text-white hover:bg-rose-700 disabled:cursor-not-allowed disabled:opacity-50">
                            Dar de baja
                        </button>
                        <a href="{{ route('produccion.lotesProducto.show', $lote) }}" class="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-bold text-slate-700">Cancelar</a>
                    </div>
                </form>
            </section>
        </div>
    </div>
</x-app-layout>
