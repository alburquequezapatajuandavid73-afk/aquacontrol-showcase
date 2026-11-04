<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CierreCaja extends Model
{
    use HasFactory, PerteneceAEmpresa;

    protected static function booted(): void
    {
        static::creating(function (CierreCaja $caja): void {
            if ($caja->sede_id === null && $caja->user_id !== null) {
                $caja->sede_id = User::query()->whereKey($caja->user_id)->value('sede_id');
            }

            if ($caja->cerrado_por_user_id === null && strtoupper((string) $caja->estado) === 'CERRADO') {
                $caja->cerrado_por_user_id = $caja->user_id;
            }
        });
    }

    // Campos obligatorios para permitir la inserción masiva (Actualizado)
    protected $fillable = [
        'fecha_cierre',
        'turno',
        'total_efectivo',
        'total_yape_plin',
        'total_yape',
        'total_plin',
        'total_transferencia',
        'total_credito',
        'total_sistema',
        'total_real_entregado',
        'descuadrado',
        'observaciones',
        'user_id', 'sede_id', 'cerrado_por_user_id', 'estado', 'monto_inicial', 'abierto_at', 'cerrado_at',
    ];

    protected $casts = [
        'fecha_cierre' => 'date',
        'abierto_at' => 'datetime',
        'cerrado_at' => 'datetime',
        'monto_inicial' => 'decimal:2',
        'total_efectivo' => 'decimal:2',
        'total_yape_plin' => 'decimal:2',
        'total_yape' => 'decimal:2',
        'total_plin' => 'decimal:2',
        'total_transferencia' => 'decimal:2',
        'total_credito' => 'decimal:2',
        'total_sistema' => 'decimal:2',
        'total_real_entregado' => 'decimal:2',
        'descuadrado' => 'decimal:2',
    ];

    public function scopeAbierta($query)
    {
        return $query->where('estado', 'ABIERTO');
    }

    public function scopeDeSede($query, Sede|int $sede)
    {
        return $query->where('sede_id', $sede instanceof Sede ? $sede->getKey() : $sede);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function abiertaPor(): BelongsTo
    {
        return $this->usuario();
    }

    public function cerradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cerrado_por_user_id');
    }

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class);
    }

    public function ventas(): HasMany
    {
        return $this->hasMany(Venta::class, 'cierre_caja_id');
    }

    public function abonos(): HasMany
    {
        return $this->hasMany(AbonoDeuda::class, 'cierre_caja_id');
    }
}
