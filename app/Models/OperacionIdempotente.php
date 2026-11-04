<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class OperacionIdempotente extends Model
{
    use PerteneceAEmpresa;

    public const PROCESANDO = 'PROCESANDO';

    public const COMPLETADA = 'COMPLETADA';

    public const FALLIDA = 'FALLIDA';

    protected $table = 'operaciones_idempotentes';

    protected $fillable = [
        'clave', 'alcance', 'user_id', 'huella_solicitud', 'estado',
        'tipo_resultado', 'venta_id', 'pedido_id', 'codigo_http',
        'respuesta', 'bloqueado_at', 'completado_at',
    ];

    protected $casts = [
        'respuesta' => 'array',
        'bloqueado_at' => 'datetime',
        'completado_at' => 'datetime',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class);
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }
}
