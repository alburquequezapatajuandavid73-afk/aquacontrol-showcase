<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Produccion extends Model
{
    use HasFactory, PerteneceAEmpresa;

    // Laravel por defecto buscará la tabla "produccions". Forzamos "producciones" en español:
    protected $table = 'producciones';

    protected $fillable = [
        'lote_codigo',
        'producto_id',
        'cantidad_programada',
        'cantidad_producida',
        'estado', // 'pendiente', 'completado', 'cancelado'
        'observaciones',
        'user_id',
        'ph_medido',
        'ppm_tds',
        'turbidez_ntu',
        'operador_id',
        'costo_merma',
        'costo_total',
    ];

    /**
     * Relación: Una orden de producción pertenece a un producto específico.
     */
    public function producto()
    {
        return $this->belongsTo(Producto::class, 'producto_id');
    }

    /**
     * Relación: Una orden de producción fue registrada por un usuario.
     */
    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function detalles()
    {
        return $this->hasMany(DetalleProduccion::class, 'produccion_id');
    }

    public function mermas()
    {
        return $this->hasMany(Merma::class, 'produccion_id');
    }

    public function consumosLotes(): HasMany
    {
        return $this->hasMany(ConsumoLote::class);
    }
}
