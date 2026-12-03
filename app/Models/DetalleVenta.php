<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DetalleVenta extends Model
{
    protected $table = 'detalle_ventas';

    protected $fillable = [
        'cantidad',
        'precio',
        'subtotal',
        'venta_id',
        'producto_id',
        'lote_producto_id',
    ];

    // Relación inversa con la venta principal
    public function venta() {
        return $this->belongsTo(Venta::class, 'venta_id');
    }

    // Relación con el producto para poder extraer el nombre en el Index
    public function producto() {
        return $this->belongsTo(Producto::class, 'producto_id');
    }
}