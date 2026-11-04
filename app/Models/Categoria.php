<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;


use Illuminate\Database\Eloquent\Model;

class Categoria extends Model
{
    use PerteneceAEmpresa;

    
    protected $table = 'categorias';

    protected $fillable = [
        'nombre',
        'descripcion',
        'estado',
    ];

    protected $casts = [
        'id' => 'integer',
        'estado' => 'boolean',
    ];

    // Relación: Una categoría tiene muchos productos
    public function productos()
    {
        return $this->hasMany(Producto::class, 'categoria_id');
    }
}