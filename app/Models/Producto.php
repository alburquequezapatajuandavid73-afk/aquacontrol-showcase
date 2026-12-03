<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Producto extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'productos';

    protected $fillable = [
        'nombreProducto',
        'descripcion',
        'estado',
        'unidad_medida',
        'stock_minimo',
        'stock_maximo',
        'vida_util_dias',
        'stock',
        'costo_promedio',
        'tipoProducto',
        'incluye_envase',
        'categoria_id', // 👈 AGREGADO
        'tipo_envase_id',
        'modalidad_envase',
        'cantidad_envases',
        'imagen',         // 👈 AGREGADO
    ];

    protected $casts = [
        'id' => 'integer',
        'stock' => 'decimal:3',
        'stock_minimo' => 'integer',
        'stock_maximo' => 'integer',
        'vida_util_dias' => 'integer',
        'costo_promedio' => 'decimal:4',
        'estado' => 'boolean',
        'incluye_envase' => 'boolean',
        'categoria_id' => 'integer', // 👈 AGREGADO
        'cantidad_envases' => 'integer',
    ];

    // 🚀 Relación: Un producto pertenece a una categoría
    public function categoria()
    {
        return $this->belongsTo(Categoria::class, 'categoria_id');
    }

    public function insumos()
    {
        return $this->belongsToMany(Inventario::class, 'receta_producto', 'producto_id', 'insumo_id')
            ->withPivot('cantidad_consumida')
            ->withTimestamps();
    }

    public function getEnvaseInfoAttribute()
    {
        $cantidad = $this->cantidadEnvasesPorUnidad();

        return ['es_envase' => $cantidad > 0, 'cantidad' => $cantidad];
    }

    /**
     * Una sola regla para mostrador y delivery: únicamente la presencia explícita
     * del insumo de compra "Envases Nuevos" transfiere un envase al cliente.
     * Una recarga sin este insumo no altera la custodia.
     */
    public function cantidadEnvasesPorUnidad(): float
    {
        if ($this->tipo_envase_id && $this->modalidad_envase === 'ENVASE_NUEVO') {
            return max(0, (float) $this->cantidad_envases);
        }

        $insumos = $this->relationLoaded('insumos') ? $this->insumos : $this->insumos()->get();
        $cantidadReceta = (float) $insumos
            ->filter(fn (Inventario $insumo): bool => in_array(
                $insumo->slug,
                ['envases_nuevos', 'envase_nuevo_20l'],
                true,
            ))
            ->sum(fn (Inventario $insumo): float => (float) $insumo->pivot->cantidad_consumida);

        return max(0, $cantidadReceta);
    }

    public function tipoEnvase()
    {
        return $this->belongsTo(TipoEnvase::class);
    }

    // 1. Relación para obtener todas las tarifas históricas de este producto
    public function tarifasProductos()
    {
        return $this->hasMany(TarifaProducto::class, 'producto_id');
    }

    // 2. Relación directa exclusiva para obtener la tarifa del producto que pertenece a la TARIFA ACTIVA ACTUAL
    public function tarifaActiva()
    {
        return $this->hasOne(TarifaProducto::class, 'producto_id')
            ->whereHas('configuracionPrecio', function ($query) {
                $query->where('activo', true);
            });
    }

    public function reservasStock()
    {
        return $this->hasMany(ReservaStockPedido::class);
    }

    /** Lotes de producto terminado (Fase 1, P1-3). */
    public function lotesProducto(): HasMany
    {
        return $this->hasMany(LoteProducto::class, 'producto_id');
    }
}
