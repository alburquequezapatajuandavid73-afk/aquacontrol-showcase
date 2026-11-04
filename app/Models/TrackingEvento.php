<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TrackingEvento extends Model
{
    use PerteneceAEmpresa;

    public const PENDIENTE = 'PENDIENTE';

    public const ENCOLADO = 'ENCOLADO';

    public const PROCESANDO = 'PROCESANDO';

    public const PUBLICADO = 'PUBLICADO';

    public const FALLIDO = 'FALLIDO';

    public const OMITIDO = 'OMITIDO';

    protected $table = 'tracking_eventos';

    protected $fillable = [
        'pedido_id',
        'cliente_id',
        'version',
        'estado',
        'paso_activo',
        'numero_intento',
        'incidencia_tipo',
        'incidencia_cantidad',
        'incidencia_producto',
        'incidencia_observacion',
        'mensaje',
        'estado_publicacion',
        'intentos',
        'publicado_at',
        'ultimo_error',
        'push_estado',
        'push_intentos',
        'push_publicado_at',
        'push_error',
    ];

    protected $casts = [
        'version' => 'integer',
        'paso_activo' => 'integer',
        'numero_intento' => 'integer',
        'incidencia_cantidad' => 'integer',
        'intentos' => 'integer',
        'publicado_at' => 'datetime',
        'push_intentos' => 'integer',
        'push_publicado_at' => 'datetime',
    ];

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }
}
