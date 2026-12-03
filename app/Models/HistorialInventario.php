<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

final class HistorialInventario extends Model
{
    use HasFactory, PerteneceAEmpresa;

    protected $table = 'historial_inventarios';

    protected $fillable = [
        'lote_codigo',
        'tipo_entidad',
        'entidad_id',
        'nombre_elemento',
        'tipo_movimiento',
        'categoria_movimiento',
        'cantidad',
        'precio_total',
        'precio_unitario',
        'stock_anterior',
        'stock_posterior',
        'concepto',
        'user_id',
        'responsable_nombre',
        'referencia_tipo',
        'referencia_id',
        'lote_producto_id',
        'secuencia',
        'hash_anterior',
        'hash_integridad',
        'hash_version',
    ];

    protected $casts = [
        'cantidad' => 'decimal:3',
        'precio_unitario' => 'decimal:4',
        'precio_total' => 'decimal:4',
        'stock_anterior' => 'decimal:3',
        'stock_posterior' => 'decimal:3',
        'secuencia' => 'integer',
        'hash_version' => 'integer',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('El Kardex es inmutable: no se permite editar un asiento.'));
        static::deleting(fn () => throw new LogicException('El Kardex es inmutable: no se permite eliminar un asiento.'));
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopeFiltrar(Builder $query, array $filtros): Builder
    {
        return $query
            ->when($filtros['fecha_desde'] ?? null, fn (Builder $q, string $fecha) => $q->whereDate('created_at', '>=', $fecha))
            ->when($filtros['fecha_hasta'] ?? null, fn (Builder $q, string $fecha) => $q->whereDate('created_at', '<=', $fecha))
            ->when($filtros['categoria'] ?? null, fn (Builder $q, string $categoria) => $q->where('categoria_movimiento', $categoria))
            ->when($filtros['entidad'] ?? null, fn (Builder $q, string $entidad) => $q->where('tipo_entidad', $entidad))
            ->when($filtros['search'] ?? null, function (Builder $q, string $search): void {
                $q->where(fn (Builder $sub) => $sub
                    ->where('nombre_elemento', 'like', "%{$search}%")
                    ->orWhere('concepto', 'like', "%{$search}%")
                    ->orWhere('lote_codigo', 'like', "%{$search}%"));
            });
    }
}
