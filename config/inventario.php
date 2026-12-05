<?php

declare(strict_types=1);

return [
    /*
     * Días de anticipación para alertar lotes que están por vencer.
     * Se usa en las alertas operativas y en el panel de inventarios.
     */
    'dias_alerta_vencimiento' => (int) env('INVENTARIO_DIAS_ALERTA_VENCIMIENTO', 7),

    /*
     * Fase D completa para producto terminado. No aplica si el producto no tiene
     * vida útil ni si el lote no tiene fecha de vencimiento.
     */
    'merma_producto_vencido_automatica' => (bool) env('INVENTARIO_MERMA_PRODUCTO_VENCIDO_AUTOMATICA', true),

    // Usuario real y activo de cada empresa que queda como responsable en
    // Kardex. Sin este valor no se escribe merma automática; se deja pendiente.
    'merma_producto_vencido_user_id' => env('INVENTARIO_MERMA_PRODUCTO_VENCIDO_USER_ID'),
];
