<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Tracking de Delivery en Firestore
    |--------------------------------------------------------------------------
    |
    | Firestore solo contiene una proyección visual de estado para Flutter.
    | Inventario, Kardex, pagos, crédito y comprobantes permanecen en Laravel.
    |
    */
    'enabled' => (bool) env('FIREBASE_TRACKING_ENABLED', false),
    'credentials' => base_path((string) env('FIREBASE_CREDENTIALS', 'app/firebase/service-account.json')),
    'project_id' => env('FIREBASE_PROJECT_ID'),
    'queue' => env('FIREBASE_TRACKING_QUEUE', 'tracking'),
    'collection' => 'pedido_tracking',
    'push_enabled' => (bool) env('FIREBASE_PUSH_ENABLED', true),
    'push_queue' => env('FIREBASE_PUSH_QUEUE', 'tracking'),
    'notification_channel' => 'pedidos_channel',
];
