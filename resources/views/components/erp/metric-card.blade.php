@props([
    'label',
    'value',
    'detail' => null,
    'tone' => 'sky',
])

@php
    $tones = [
        'sky' => 'bg-sky-50 text-sky-700',
        'emerald' => 'bg-emerald-50 text-emerald-700',
        'amber' => 'bg-amber-50 text-amber-700',
        'rose' => 'bg-rose-50 text-rose-700',
        'violet' => 'bg-violet-50 text-violet-700',
    ];
@endphp

<article {{ $attributes->class(['metric-card']) }}>
    <div class="flex items-start justify-between gap-3">
        <div class="metric-icon {{ $tones[$tone] ?? $tones['sky'] }}">{{ $icon ?? '' }}</div>
        @isset($badge){{ $badge }}@endisset
    </div>
    <p class="metric-value">{{ $value }}</p>
    <p class="metric-label">{{ $label }}</p>
    @if($detail)<p class="mt-2 text-xs text-slate-500">{{ $detail }}</p>@endif
</article>
