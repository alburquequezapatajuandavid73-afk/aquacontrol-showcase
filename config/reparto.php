<?php

return [
    // Pedidos que se renderizan por página en las bandejas de planificación.
    // La asignación sigue aceptando hasta 200; esta cifra solo limita el HTML
    // inicial para que la pantalla responda rápido con muchas órdenes abiertas.
    'pedidos_por_pagina' => (int) env('REPARTO_PEDIDOS_POR_PAGINA', 60),

    'verificacion' => [
        // Banda a cada lado del radio que se considera cercana al límite.
        'margen_limite_porcentaje' => (float) env('REPARTO_ZONE_BOUNDARY_MARGIN_PERCENT', 15),
    ],
    'mapa' => [
        'tiles_url' => env('REPARTO_MAP_TILES_URL', 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png'),
        'attribution' => env('REPARTO_MAP_ATTRIBUTION', '&copy; OpenStreetMap contributors'),
        'actualizacion_segundos' => (int) env('REPARTO_MAP_REFRESH_SECONDS', 60),
        'ubicacion_reciente_minutos' => (int) env('REPARTO_LOCATION_FRESH_MINUTES', 5),
        'ubicacion_atrasada_minutos' => (int) env('REPARTO_LOCATION_STALE_MINUTES', 15),
        'maximo_puntos_recorrido' => (int) env('REPARTO_MAP_MAX_ROUTE_POINTS', 100),
        'precision_maxima_metros' => (int) env('REPARTO_LOCATION_MAX_ACCURACY_METERS', 5000),
    ],
];
