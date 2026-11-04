<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Compra extends Model
{
    use PerteneceAEmpresa;

    public const BORRADOR = 'BORRADOR';

    public const RECIBIDA = 'RECIBIDA';

    public const ANULADA = 'ANULADA';

    protected $fillable = [
        'proveedor_id', 'user_id', 'tipo_comprobante', 'serie_numero', 'fecha_compra',
        'subtotal', 'igv', 'total', 'estado_pago', 'observaciones', 'estado_compra',
        'recibido_at', 'recibido_por_user_id', 'anulado_at', 'anulado_por_user_id',
        'motivo_anulacion',
    ];

    protected $casts = [
        'fecha_compra' => 'date', 'subtotal' => 'decimal:2', 'igv' => 'decimal:2',
        'total' => 'decimal:2', 'recibido_at' => 'datetime', 'anulado_at' => 'datetime',
    ];

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function recibidoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recibido_por_user_id');
    }

    public function anuladoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'anulado_por_user_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(DetalleCompra::class);
    }

    public function movimientosEnvases(): HasMany
    {
        return $this->hasMany(MovimientoEnvase::class);
    }
}
