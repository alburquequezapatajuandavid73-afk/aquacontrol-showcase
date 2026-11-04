<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Sede extends Model
{
    use PerteneceAEmpresa;

    protected $fillable = ['codigo', 'nombre', 'direccion', 'distrito', 'latitud', 'longitud', 'activo', 'es_principal', 'apariencia'];

    protected $casts = ['activo' => 'boolean', 'es_principal' => 'boolean', 'apariencia' => 'array', 'latitud' => 'decimal:7', 'longitud' => 'decimal:7'];

    public function scopeActivas(Builder $query): Builder
    {
        return $query->where('activo', true);
    }

    public function scopePrincipal(Builder $query): Builder
    {
        return $query->where('es_principal', true);
    }

    public static function principalActiva(): ?self
    {
        return self::query()->activas()->principal()->first();
    }

    public function zonas(): HasMany
    {
        return $this->hasMany(ZonaReparto::class);
    }

    public function usuarios(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function repartidores(): HasMany
    {
        return $this->usuarios()->whereHas(
            'roles',
            fn (Builder $query): Builder => $query->where('name', 'Repartidor'),
        );
    }

    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class);
    }

    public function direccionesClientes(): HasMany
    {
        return $this->hasMany(ClienteDireccion::class);
    }

    public function rutas(): HasManyThrough
    {
        return $this->hasManyThrough(RepartoLote::class, User::class, 'sede_id', 'repartidor_id');
    }

    public function mediosPagoConfigurados(): HasMany
    {
        return $this->hasMany(MedioPagoEmpresa::class);
    }
}
