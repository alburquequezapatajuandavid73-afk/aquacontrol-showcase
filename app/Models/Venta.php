<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Venta extends Model
{
    use PerteneceAEmpresa;

    public const ESTADO_PENDIENTE = 'PENDIENTE';

    public const ESTADO_COMPLETADA = 'COMPLETADA';

    /** Venta a crédito liquidada financieramente. */
    public const ESTADO_CANCELADO = 'CANCELADO';

    public const ESTADO_ANULADO = 'ANULADO';

    protected $table = 'ventas';

    protected $fillable = [
        'operacion_uuid',
        'fechaVenta',
        'tipo_comprobante',
        'formato_comprobante',
        'serie',
        'correlativo',
        'total',
        'metodoPago',
        'metodo_pago_origen',
        'pasarela_pago',
        'nro_operacion_pago',
        'estadoVenta',
        'tipo_entrega',
        'cliente_id',
        'user_id',
        'cobrado_por_user_id',
        'pedido_id',
        'cierre_caja_id',
        'motivo_anulacion',
        'anulada_at',
        'cancelado_at',
        'comprobante_disponible_at',
    ];

    /**
     * Castea fechaVenta como un objeto Carbon con fecha y hora completas.
     */
    protected $casts = [
        'fechaVenta' => 'datetime',
        'anulada_at' => 'datetime',
        'cancelado_at' => 'datetime',
        'comprobante_disponible_at' => 'datetime',
    ];

    // Relaciones
    public function detalles()
    {
        return $this->hasMany(DetalleVenta::class, 'venta_id');
    }

    public function cliente()
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    public function deuda()
    {
        return $this->hasOne(DeudaCliente::class);
    }

    public function pedido()
    {
        return $this->belongsTo(Pedido::class, 'pedido_id');
    }

    public function user()
    {
        // Asegúrate de que 'user_id' sea el nombre correcto de tu columna en la tabla ventas
        return $this->belongsTo(User::class, 'user_id');
    }

    public function cobradoPor()
    {
        return $this->belongsTo(User::class, 'cobrado_por_user_id');
    }

    public function cierreCaja(): BelongsTo
    {
        return $this->belongsTo(CierreCaja::class, 'cierre_caja_id');
    }

    /** Ventas que cuentan para indicadores: todas salvo las anuladas. */
    public function scopeVigentes($query)
    {
        return $query->where('estadoVenta', '!=', self::ESTADO_ANULADO);
    }

    public function scopeComprobanteDisponible($query)
    {
        return $query->whereNotNull('comprobante_disponible_at')
            ->whereIn('estadoVenta', [self::ESTADO_COMPLETADA, self::ESTADO_CANCELADO]);
    }

    public function getCanalEtiquetaAttribute(): string
    {
        return match (strtolower((string) $this->tipo_entrega)) {
            'delivery' => 'Delivery / Reparto en ruta',
            'preventa' => 'Preventa',
            default => 'Venta en mostrador',
        };
    }
}
