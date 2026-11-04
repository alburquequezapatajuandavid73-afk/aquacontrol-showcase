<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class LoteInventario extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'lotes_inventario';

    protected $fillable = [
        'detalle_compra_id', 'inventario_id', 'codigo_lote', 'fecha_ingreso',
        'fecha_fabricacion', 'fecha_vencimiento', 'cantidad_inicial',
        'saldo_actual', 'costo_unitario', 'estado',
    ];

    protected $casts = [
        'fecha_ingreso' => 'date',
        'fecha_fabricacion' => 'date',
        'fecha_vencimiento' => 'date',
        'cantidad_inicial' => 'decimal:3',
        'saldo_actual' => 'decimal:3',
        'costo_unitario' => 'decimal:4',
    ];

    public function detalleCompra(): BelongsTo
    {
        return $this->belongsTo(DetalleCompra::class);
    }

    public function inventario(): BelongsTo
    {
        return $this->belongsTo(Inventario::class);
    }

    public function consumos(): HasMany
    {
        return $this->hasMany(ConsumoLote::class);
    }
}
