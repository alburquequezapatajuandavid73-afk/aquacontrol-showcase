<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MovimientoEnvase extends Model
{
    use HasFactory, PerteneceAEmpresa;

    protected $table = 'movimientos_envases';

    protected $fillable = [
        'tipo_envase_id',
        'cliente_id',
        'user_id',
        'tipo_movimiento',
        'cantidad',
        'observacion', 'pedido_id', 'compra_id', 'origen', 'destino',
    ];

    public function tipoEnvase()
    {
        return $this->belongsTo(TipoEnvase::class);
    }

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function compra()
    {
        return $this->belongsTo(Compra::class);
    }
}
