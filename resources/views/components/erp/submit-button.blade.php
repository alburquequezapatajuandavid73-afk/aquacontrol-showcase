@props(['label' => 'Guardar', 'loadingLabel' => 'Procesando…'])

<button type="submit" x-bind:disabled="submitting" {{ $attributes->class(['btn-primary disabled:cursor-wait disabled:opacity-60']) }}>
    <svg x-cloak x-show="submitting" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4Z" />
    </svg>
    <span x-text="submitting ? @js($loadingLabel) : @js($label)">{{ $label }}</span>
</button>
