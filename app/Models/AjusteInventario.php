<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

class AjusteInventario extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'ajustes_inventario';

    protected $fillable = ['inventario_id', 'producto_id', 'user_id', 'stock_sistema', 'stock_fisico', 'diferencia', 'justificacion'];
}
