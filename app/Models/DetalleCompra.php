<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class DetalleCompra extends Model
{
    protected $table = 'detalle_compras';

    protected $fillable = [
        'compra_id', 'inventario_id', 'cantidad', 'costo_unitario', 'subtotal',
        'codigo_lote', 'fecha_fabricacion', 'fecha_vencimiento',
    ];

    protected $casts = [
        'cantidad' => 'decimal:3', 'costo_unitario' => 'decimal:4', 'subtotal' => 'decimal:2',
        'fecha_fabricacion' => 'date', 'fecha_vencimiento' => 'date',
    ];

    public function compra(): BelongsTo
    {
        return $this->belongsTo(Compra::class);
    }

    public function inventario(): BelongsTo
    {
        return $this->belongsTo(Inventario::class);
    }

    public function lote(): HasOne
    {
        return $this->hasOne(LoteInventario::class);
    }
}
