<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class IncidenciaReparto extends Model
{
    use PerteneceAEmpresa;

    public const BIDON_ROTO = 'bidon_roto';

    public const FUGA = 'fuga';

    public const CLIENTE_AUSENTE = 'cliente_ausente';

    protected $table = 'incidencias_reparto';

    protected $fillable = [
        'delivery_id', 'reportado_por_id', 'pedido_detalle_id', 'tipo', 'cantidad',
        'observacion', 'estado', 'afecta_inventario', 'procesada_at',
    ];

    protected $casts = [
        'cantidad' => 'integer',
        'afecta_inventario' => 'boolean',
        'procesada_at' => 'datetime',
    ];

    public function entrega(): BelongsTo
    {
        return $this->belongsTo(Delivery::class, 'delivery_id');
    }

    public function reportadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reportado_por_id');
    }

    public function detalle(): BelongsTo
    {
        return $this->belongsTo(PedidoDetalle::class, 'pedido_detalle_id');
    }

    public function merma()
    {
        return $this->hasOne(Merma::class);
    }
}
