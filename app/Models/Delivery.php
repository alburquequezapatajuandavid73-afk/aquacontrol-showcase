<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

class Delivery extends Model
{
    use PerteneceAEmpresa;

    protected $fillable = [
        'reparto_lote_id', 'pedido_id', 'numero_intento', 'reintento_de_id', 'repartidor_id', 'vehiculo_placa', 'hora_asignacion',
        'hora_salida', 'hora_entrega', 'estado', 'envases_recogidos_vacio', 'monto_cobrado',
    ];

    protected $casts = [
        'hora_asignacion' => 'datetime', 'hora_salida' => 'datetime',
        'hora_entrega' => 'datetime', 'monto_cobrado' => 'decimal:2', 'numero_intento' => 'integer',
    ];

    public function pedido()
    {
        return $this->belongsTo(Pedido::class);
    }

    public function repartidor()
    {
        return $this->belongsTo(User::class, 'repartidor_id');
    }

    public function lote()
    {
        return $this->belongsTo(RepartoLote::class, 'reparto_lote_id');
    }

    public function incidencias()
    {
        return $this->hasMany(IncidenciaReparto::class);
    }

    public function intentoAnterior()
    {
        return $this->belongsTo(self::class, 'reintento_de_id');
    }

    public function reintentos()
    {
        return $this->hasMany(self::class, 'reintento_de_id');
    }
}
