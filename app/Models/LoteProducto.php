<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lote de producto terminado (Fase 1, P1-3).
 *
 * Trazabilidad de existencias por producto: origen (producción, saldo inicial
 * o ajuste), vencimiento y costo unitario propio del lote. El stock global del
 * producto continúa viviendo en `productos.stock`.
 */
final class LoteProducto extends Model
{
    use PerteneceAEmpresa;

    public const ORIGEN_PRODUCCION = 'PRODUCCION';
    public const ORIGEN_SALDO_INICIAL = 'SALDO_INICIAL';
    public const ORIGEN_AJUSTE = 'AJUSTE';

    public const ESTADO_DISPONIBLE = 'DISPONIBLE';
    public const ESTADO_AGOTADO = 'AGOTADO';
    public const ESTADO_VENCIDO = 'VENCIDO';
    public const ESTADO_ANULADO = 'ANULADO';

    protected $table = 'lotes_producto';

    protected $fillable = [
        'empresa_id',
        'producto_id',
        'produccion_id',
        'codigo_lote',
        'origen',
        'fecha_produccion',
        'fecha_vencimiento',
        'cantidad_inicial',
        'saldo_actual',
        'costo_unitario',
        'estado',
    ];

    protected $casts = [
        'fecha_produccion' => 'date',
        'fecha_vencimiento' => 'date',
        'cantidad_inicial' => 'decimal:3',
        'saldo_actual' => 'decimal:3',
        'costo_unitario' => 'decimal:4',
    ];

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id');
    }

    public function produccion(): BelongsTo
    {
        return $this->belongsTo(Produccion::class, 'produccion_id');
    }

    /** Líneas de pedido despachadas con este lote. */
    public function pedidoDetalles(): HasMany
    {
        return $this->hasMany(PedidoDetalle::class, 'lote_producto_id');
    }

    /** Líneas de venta cobradas con este lote. */
    public function detalleVentas(): HasMany
    {
        return $this->hasMany(DetalleVenta::class, 'lote_producto_id');
    }

    /** Mermas registradas contra este lote. */
    public function mermas(): HasMany
    {
        return $this->hasMany(Merma::class, 'lote_producto_id');
    }

    /** Movimientos de Kardex que tocaron este lote. */
    public function movimientos(): HasMany
    {
        return $this->hasMany(HistorialInventario::class, 'lote_producto_id');
    }
}
