<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

class Merma extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'mermas';

    protected $casts = [
        'cantidad' => 'decimal:3',
        'costo_unitario' => 'decimal:4',
        'costo_total' => 'decimal:2',
        'lote_producto_id' => 'integer',
        'referencia_id' => 'integer',
    ];

    protected $fillable = [
        'user_id',
        'inventario_id',
        'producto_id',
        'pedido_id',
        'incidencia_reparto_id',
        'cantidad',
        'categoria',
        'motivo',
        'etapa_proceso',
        'observaciones',
        'produccion_id',
        'lote_codigo',
        'costo_unitario',
        'costo_total',
        'lote_producto_id',
        'referencia_tipo',
        'referencia_id',
    ];

    // Relación con el usuario que registra
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // 🔗 Relación con el inventario (el insumo afectado)
    public function inventario()
    {
        return $this->belongsTo(Inventario::class);
    }

    public function producto()
    {
        return $this->belongsTo(Producto::class);
    }

    public function pedido()
    {
        return $this->belongsTo(Pedido::class);
    }

    public function incidenciaReparto()
    {
        return $this->belongsTo(IncidenciaReparto::class);
    }
}
