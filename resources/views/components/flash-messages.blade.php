{{-- Avisos de sesión únicos para todo el panel: las vistas no deben repetirlos. --}}
@php
    $avisos = collect([
        'success' => ['clases' => 'border-emerald-200 bg-emerald-50 text-emerald-800', 'boton' => 'hover:bg-emerald-100', 'rol' => 'status', 'icono' => 'M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z'],
        'warning' => ['clases' => 'border-amber-200 bg-amber-50 text-amber-900', 'boton' => 'hover:bg-amber-100', 'rol' => 'status', 'icono' => 'M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z'],
        'error' => ['clases' => 'border-rose-200 bg-rose-50 text-rose-800', 'boton' => 'hover:bg-rose-100', 'rol' => 'alert', 'icono' => 'M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z'],
    ])->filter(fn ($estilo, $tipo) => filled(session($tipo)));
@endphp

@foreach($avisos as $tipo => $estilo)
    <div x-data="{ visible: true }" x-show="visible" x-transition
        class="mb-5 flex items-start justify-between gap-3 rounded-xl border px-4 py-3 text-sm {{ $estilo['clases'] }}"
        role="{{ $estilo['rol'] }}" data-flash="{{ $tipo }}">
        <div class="flex items-start gap-3">
            <svg class="mt-0.5 h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $estilo['icono'] }}"/></svg>
            <span class="font-semibold">{{ session($tipo) }}</span>
        </div>
        <button type="button" @click="visible = false" class="rounded p-1 leading-none {{ $estilo['boton'] }}" aria-label="Cerrar aviso">×</button>
    </div>
@endforeach
