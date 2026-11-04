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
<script>
    (function (modo, bordes) {
        var raiz = document.documentElement;
        raiz.setAttribute('data-bordes', bordes);
        if (modo === 'oscuro' || (modo === 'sistema' && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            raiz.setAttribute('data-oscuro', '');
        }
    })(@js($apariencia['modo']), @js($apariencia['bordes']));
</script>
