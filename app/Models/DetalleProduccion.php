<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DetalleProduccion extends Model
{
    protected $table = 'detalle_produccions';

    protected $fillable = [
        'produccion_id', 'inventario_id', 'cantidad_requerida',
        'cantidad_consumida', 'costo_unitario', 'costo_total',
    ];

    public function produccion()
    {
        return $this->belongsTo(Produccion::class);
    }

    public function inventario()
    {
        return $this->belongsTo(Inventario::class);
    }
}
