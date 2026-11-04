<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TarifaProducto extends Model
{
    use HasFactory;

    protected $table = 'tarifas_productos';

    protected $fillable = [
        'configuracion_precio_id',
        'producto_id',
        'producto_nombre',
        'precio_planta',
        'precio_delivery',
        'precio_mayor_planta',
        'precio_mayor_delivery',
    ];

    protected $casts = [
        'precio_planta' => 'decimal:2',
        'precio_delivery' => 'decimal:2',
        'precio_mayor_planta' => 'decimal:2',
        'precio_mayor_delivery' => 'decimal:2',
    ];

    public function estaCompleta(): bool
    {
        return collect([
            $this->precio_planta,
            $this->precio_delivery,
            $this->precio_mayor_planta,
            $this->precio_mayor_delivery,
        ])->every(fn ($precio): bool => $precio !== null && (float) $precio > 0);
    }

    // Relación inversa hacia la cabecera
    public function configuracionPrecio()
    {
        return $this->belongsTo(ConfiguracionPrecio::class, 'configuracion_precio_id');
    }

    // Relación hacia el producto original para conocer su nombre, stock, etc.
    public function producto()
    {
        return $this->belongsTo(Producto::class, 'producto_id');
    }
}
