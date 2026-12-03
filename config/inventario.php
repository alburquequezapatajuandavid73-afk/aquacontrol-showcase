<?php

declare(strict_types=1);

return [
    /*
     * Días de anticipación para alertar lotes que están por vencer.
     * Se usa en las alertas operativas y en el panel de inventarios.
     */
    'dias_alerta_vencimiento' => (int) env('INVENTARIO_DIAS_ALERTA_VENCIMIENTO', 7),
];
