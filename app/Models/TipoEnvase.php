<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class TipoEnvase extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'tipos_envase';

    protected $fillable = ['codigo', 'nombre', 'capacidad_litros', 'material', 'retornable', 'activo'];

    protected $casts = ['capacidad_litros' => 'decimal:3', 'retornable' => 'boolean', 'activo' => 'boolean'];

    public function insumos(): HasMany
    {
        return $this->hasMany(Inventario::class);
    }

    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class);
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoEnvase::class);
    }

    public function saldosClientes(): HasMany
    {
        return $this->hasMany(ClienteEnvase::class);
    }
}
