<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Proveedor extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'proveedores';

    protected $fillable = ['ruc_dni', 'razon_social', 'direccion', 'telefono', 'email', 'categoria_insumo', 'estado'];

    protected $casts = ['estado' => 'boolean'];

    public function compras(): HasMany
    {
        return $this->hasMany(Compra::class);
    }

    public function insumos(): BelongsToMany
    {
        return $this->belongsToMany(Inventario::class, 'proveedor_inventario')->withTimestamps();
    }

    public function scopeBuscar(Builder $query, ?string $termino): Builder
    {
        $termino = trim((string) $termino);

        return $query->when($termino !== '', fn (Builder $q): Builder => $q->where(
            fn (Builder $filtro): Builder => $filtro
                ->where('razon_social', 'like', "%{$termino}%")
                ->orWhere('ruc_dni', 'like', "%{$termino}%")
                ->orWhere('telefono', 'like', "%{$termino}%")
                ->orWhere('email', 'like', "%{$termino}%")
        ));
    }
}
