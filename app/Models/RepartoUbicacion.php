<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class RepartoUbicacion extends Model
{
    use PerteneceAEmpresa;

    public const INICIO_RUTA = 'INICIO_RUTA';
    public const CHECKPOINT = 'CHECKPOINT';
    public const ENTREGA = 'ENTREGA';
    public const INCIDENCIA = 'INCIDENCIA';

    protected $table = 'reparto_ubicaciones';

    protected $fillable = [
        'reparto_lote_id', 'repartidor_id', 'pedido_id', 'tipo',
        'latitud', 'longitud', 'precision_metros', 'velocidad_mps',
        'bateria_porcentaje', 'capturado_at', 'recibido_at',
    ];

    protected $casts = [
        'latitud' => 'float',
        'longitud' => 'float',
        'precision_metros' => 'float',
        'velocidad_mps' => 'float',
        'bateria_porcentaje' => 'integer',
        'capturado_at' => 'datetime',
        'recibido_at' => 'datetime',
    ];

    public function lote(): BelongsTo
    {
        return $this->belongsTo(RepartoLote::class, 'reparto_lote_id');
    }

    public function repartidor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'repartidor_id');
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }
}
