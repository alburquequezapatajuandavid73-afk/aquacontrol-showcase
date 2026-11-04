<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class RepartoLote extends Model
{
    use PerteneceAEmpresa;

    public const ASIGNADO = 'asignado';

    public const EN_RUTA = 'en_ruta';

    public const COMPLETADO = 'completado';

    protected $table = 'reparto_lotes';

    protected $fillable = [
        'repartidor_id', 'asignado_por_id', 'estado', 'vehiculo_placa',
        'asignado_at', 'iniciado_at', 'completado_at',
    ];

    protected $casts = [
        'asignado_at' => 'datetime',
        'iniciado_at' => 'datetime',
        'completado_at' => 'datetime',
    ];

    public function repartidor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'repartidor_id');
    }

    public function asignadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asignado_por_id');
    }

    public function entregas(): HasMany
    {
        return $this->hasMany(Delivery::class, 'reparto_lote_id');
    }

    public function ubicaciones(): HasMany
    {
        return $this->hasMany(RepartoUbicacion::class, 'reparto_lote_id');
    }

    public function ultimaUbicacion(): HasOne
    {
        return $this->hasOne(RepartoUbicacion::class, 'reparto_lote_id')->latestOfMany('capturado_at');
    }
}
