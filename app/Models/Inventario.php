<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Inventario extends Model
{
    use HasFactory, PerteneceAEmpresa;

    protected $table = 'inventarios';

    protected $fillable = [
        'nombre_insumo',
        'categoria_insumo_id',
        'tipo_envase_id',
        'slug',
        'naturaleza',
        'unidad_medida',
        'stock_actual',
        'stock_minimo_alerta',
        'es_reutilizable',
        'controla_stock',
        'permite_receta',
        'requiere_lote',
        'requiere_vencimiento',
        'activo',
        'ubicacion',
        'precio_unitario',
    ];

    protected $casts = [
        'id' => 'integer',
        'stock_actual' => 'decimal:2',
        'precio_unitario' => 'decimal:4',
        'stock_minimo_alerta' => 'integer',
        'es_reutilizable' => 'boolean', // 👈 RECOMENDADO
        'controla_stock' => 'boolean',
        'permite_receta' => 'boolean',
        'requiere_lote' => 'boolean',
        'requiere_vencimiento' => 'boolean',
        'activo' => 'boolean',
    ];

    public function productos(): BelongsToMany
    {
        return $this->belongsToMany(Producto::class, 'receta_producto', 'insumo_id', 'producto_id')
            ->withPivot('cantidad_consumida')
            ->withTimestamps();
    }

    public function categoria()
    {
        return $this->belongsTo(CategoriaInsumo::class, 'categoria_insumo_id');
    }

    public function tipoEnvase()
    {
        return $this->belongsTo(TipoEnvase::class);
    }

    // Relación con las mermas registradas de este insumo
    public function mermas(): HasMany
    {
        return $this->hasMany(Merma::class, 'inventario_id');
    }

    public function lotes(): HasMany
    {
        return $this->hasMany(LoteInventario::class);
    }

    public function siguienteLote(): HasOne
    {
        return $this->hasOne(LoteInventario::class)
            ->where('saldo_actual', '>', 0)
            ->where('estado', 'DISPONIBLE')
            ->where(fn ($query) => $query->whereNull('fecha_vencimiento')->orWhereDate('fecha_vencimiento', '>=', today()))
            ->orderByRaw('CASE WHEN fecha_vencimiento IS NULL THEN 1 ELSE 0 END')
            ->orderBy('fecha_vencimiento')
            ->orderBy('fecha_ingreso')
            ->orderBy('id');
    }

    public function proveedores(): BelongsToMany
    {
        return $this->belongsToMany(Proveedor::class, 'proveedor_inventario')->withTimestamps();
    }

    public function consumosLotes(): HasMany
    {
        return $this->hasMany(ConsumoLote::class);
    }
}
