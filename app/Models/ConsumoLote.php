<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ConsumoLote extends Model
{
    protected $table = 'consumos_lotes';

    protected $fillable = [
        'lote_inventario_id', 'produccion_id', 'inventario_id', 'user_id',
        'tipo', 'cantidad', 'costo_unitario', 'costo_total', 'concepto',
    ];

    protected $casts = [
        'cantidad' => 'decimal:3',
        'costo_unitario' => 'decimal:4',
        'costo_total' => 'decimal:2',
    ];

    public function lote(): BelongsTo
    {
        return $this->belongsTo(LoteInventario::class, 'lote_inventario_id');
    }

    public function produccion(): BelongsTo
    {
        return $this->belongsTo(Produccion::class);
    }
}
