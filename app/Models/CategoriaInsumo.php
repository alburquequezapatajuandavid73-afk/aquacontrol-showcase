<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class CategoriaInsumo extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'categorias_insumo';

    protected $fillable = ['codigo', 'nombre', 'descripcion', 'permite_receta', 'activo'];

    protected $casts = ['permite_receta' => 'boolean', 'activo' => 'boolean'];

    public function insumos(): HasMany
    {
        return $this->hasMany(Inventario::class);
    }
}
