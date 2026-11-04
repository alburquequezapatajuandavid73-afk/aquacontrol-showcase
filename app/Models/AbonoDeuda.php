<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

class AbonoDeuda extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'abonos_deuda';

    protected $fillable = ['deuda_cliente_id', 'cierre_caja_id', 'user_id', 'monto', 'metodo_pago', 'pasarela_pago', 'nro_operacion'];

    protected $casts = ['monto' => 'decimal:2'];

    public function deuda()
    {
        return $this->belongsTo(DeudaCliente::class, 'deuda_cliente_id');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function caja()
    {
        return $this->belongsTo(CierreCaja::class, 'cierre_caja_id');
    }
}
