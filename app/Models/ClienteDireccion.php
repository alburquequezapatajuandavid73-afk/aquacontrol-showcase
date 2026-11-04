<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class ClienteDireccion extends Model
{
    use PerteneceAEmpresa;

    public const CLASIFICADA = 'CLASIFICADA';

    public const SIN_CLASIFICAR = 'SIN_CLASIFICAR';

    public const FUENTE_GPS = 'GPS';

    public const FUENTE_MAPA = 'MAPA';

    public const FUENTE_SIN_UBICACION = 'SIN_UBICACION';

    public const VERIFICACION_SIN_UBICACION = 'SIN_UBICACION';

    public const VERIFICACION_SIN_ZONA = 'SIN_ZONA';

    public const VERIFICACION_PENDIENTE = 'PENDIENTE_VERIFICACION';

    public const VERIFICACION_COHERENTE = 'COHERENTE';

    public const VERIFICACION_CERCA_LIMITE = 'CERCA_LIMITE';

    public const VERIFICACION_FUERA_ZONA = 'FUERA_ZONA';

    protected $table = 'cliente_direcciones';

    protected $fillable = [
        'cliente_id', 'alias', 'direccion', 'referencia', 'distrito', 'sector',
        'zona_reparto_id', 'sede_id', 'latitud', 'longitud', 'precision_metros',
        'ubicacion_fuente', 'ubicacion_capturada_at', 'estado_verificacion_territorial',
        'distancia_zona_km', 'radio_zona_evaluado_km',
        'estado_clasificacion', 'es_predeterminada', 'activo',
    ];

    protected $casts = [
        'latitud' => 'decimal:7',
        'longitud' => 'decimal:7',
        'precision_metros' => 'decimal:2',
        'distancia_zona_km' => 'decimal:3',
        'radio_zona_evaluado_km' => 'decimal:3',
        'ubicacion_capturada_at' => 'immutable_datetime',
        'es_predeterminada' => 'boolean',
        'activo' => 'boolean',
    ];

    public function tieneUbicacion(): bool
    {
        return $this->latitud !== null && $this->longitud !== null;
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class);
    }

    public function zonaReparto(): BelongsTo
    {
        return $this->belongsTo(ZonaReparto::class, 'zona_reparto_id');
    }

    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class);
    }
}
