<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ZonaReparto extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'zonas_reparto';

    protected $fillable = [
        'sede_id', 'codigo', 'nombre', 'distrito', 'sector', 'prioridad_operativa',
        'latitud', 'longitud', 'radio_cobertura_km', 'activo',
    ];

    protected $casts = [
        'activo' => 'boolean', 'latitud' => 'decimal:7', 'longitud' => 'decimal:7',
        'radio_cobertura_km' => 'decimal:2',
    ];

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class);
    }

    public function repartidores(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'repartidor_zona', 'zona_reparto_id', 'user_id')
            ->withPivot('prioridad')->withTimestamps();
    }

    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class);
    }

    public function direccionesClientes(): HasMany
    {
        return $this->hasMany(ClienteDireccion::class);
    }
}
