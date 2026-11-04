@props(['status', 'label' => null])

@php
    $normalizado = strtolower((string) $status);
    $clase = match ($normalizado) {
        'pagado', 'pagada', 'completado', 'completada', 'entregado', 'recibido', 'recibida', 'disponible', 'entrega', 'apertura' => 'status-success',
        'pendiente', 'parcial', 'en_ruta', 'en ruta', 'borrador', 'salida' => 'status-warning',
        'vencido', 'vencida', 'anulado', 'anulada', 'merma' => 'status-danger',
        'ajuste' => 'status-neutral',
        default => 'status-neutral',
    };

    $etiquetaPredeterminada = match ($normalizado) {
        'en_ruta', 'en ruta' => 'En ruta',
        'credito', 'crédito' => 'Crédito',
        'pagado' => 'Pagado',
        'pagada' => 'Pagada',
        'completado' => 'Completado',
        'completada' => 'Completada',
        'entregado' => 'Entregado',
        'recibido' => 'Recibido',
        'recibida' => 'Recibida',
        'pendiente' => 'Pendiente',
        'parcial' => 'Parcial',
        'borrador' => 'Borrador',
        'salida' => 'Salida',
        'vencido' => 'Vencido',
        'vencida' => 'Vencida',
        'anulado' => 'Anulado',
        'anulada' => 'Anulada',
        'merma' => 'Merma',
        'ajuste' => 'Ajuste',
        'disponible' => 'Disponible',
        'entrega' => 'Entrega',
        'apertura' => 'Apertura',
        default => str($normalizado)->replace('_', ' ')->ucfirst(),
    };
@endphp

<span {{ $attributes->class(['status-pill', $clase]) }}>{{ $label ?? $etiquetaPredeterminada }}</span>
