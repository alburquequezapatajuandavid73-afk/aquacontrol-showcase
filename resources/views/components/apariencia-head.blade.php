{{-- Aplica la apariencia resuelta (plataforma → empresa → sucursal) antes del primer pintado. --}}
@php
    $aparienciaServicio = app(\App\Services\AparienciaService::class);
    $apariencia = $aparienciaServicio->actual();
    $urlFuente = $aparienciaServicio->urlFuente($apariencia);
@endphp
<meta name="theme-color" content="{{ $apariencia['color_menu'] }}">
@if($urlFuente)
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="{{ $urlFuente }}">
@endif
{{-- Sin escapar a propósito: AparienciaService solo emite colores hex validados y fuentes de una lista cerrada. --}}
<style>:root { {!! $aparienciaServicio->variablesCss($apariencia) !!} }</style>
{{-- Controles nativos: los desplegables de <select> y los estados focus:bg-white
     no forman parte de la paleta de Tailwind y quedaban blancos en modo oscuro. --}}
<style>
    select option,
    select optgroup {
        background-color: #ffffff;
        color: #0f172a;
    }

    :root[data-oscuro] select option,
    :root[data-oscuro] select optgroup {
        background-color: rgb(var(--ac-superficie));
        color: rgb(var(--ac-neutro-800));
    }

    :root[data-oscuro] .focus\:bg-white:focus {
        background-color: rgb(var(--ac-superficie));
    }

    :root[data-oscuro] .focus\:ring-blue-50:focus {
        --tw-ring-color: rgb(var(--ac-neutro-600));
    }
</style>
<script>
    (function (modo, bordes) {
        var raiz = document.documentElement;
        raiz.setAttribute('data-bordes', bordes);
        if (modo === 'oscuro' || (modo === 'sistema' && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            raiz.setAttribute('data-oscuro', '');
        }
    })(@js($apariencia['modo']), @js($apariencia['bordes']));
</script>
