<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Pedido extends Model
{
    use HasFactory, PerteneceAEmpresa;

    public const ORIGEN_APP_MOVIL = 'APP_MOVIL';

    public const ORIGEN_POS = 'POS';

    public const PAGO_NO_REQUIERE_VERIFICACION = 'NO_REQUIERE';

    public const PAGO_PENDIENTE_REVISION = 'PENDIENTE_REVISION';

    public const PAGO_VERIFICADO = 'VERIFICADO';

    public const PAGO_OBSERVADO = 'OBSERVADO';

    public const CANCELACION_PAGO = 'pago_no_verificado';

    public const CANCELACION_TERRITORIO = 'territorio_no_autorizado';

    public const CANCELACION_CLIENTE = 'solicitud_cliente';

    public const CANCELACION_DUPLICADO = 'pedido_duplicado';

    public const CANCELACION_OTRO = 'otro';

    public const CATEGORIAS_CANCELACION = [
        self::CANCELACION_PAGO,
        self::CANCELACION_TERRITORIO,
        self::CANCELACION_CLIENTE,
        self::CANCELACION_DUPLICADO,
        self::CANCELACION_OTRO,
    ];

    /** @return array<string, string> */
    public static function etiquetasCancelacion(): array
    {
        return [
            self::CANCELACION_PAGO => 'Fraude o pago no verificado',
            self::CANCELACION_TERRITORIO => 'Territorio no autorizado',
            self::CANCELACION_CLIENTE => 'Solicitud del cliente',
            self::CANCELACION_DUPLICADO => 'Pedido duplicado',
            self::CANCELACION_OTRO => 'Otro motivo',
        ];
    }

    public static function etiquetaCancelacion(?string $categoria): string
    {
        return self::etiquetasCancelacion()[$categoria ?? ''] ?? 'Otro motivo';
    }

    protected $table = 'pedidos';

    protected $fillable = [
        'operacion_uuid',
        'cliente_id',
        'cliente_direccion_id',
        'creado_por_user_id',
        'codigo_comprobante', // 👈 Actualizado (reemplazó a codigo_boleta)
        'origen',
        'metodo_pago',
        'pasarela_pago',
        'nro_operacion',      // 👈 Añadido (para vouchers de Yape/Plin/Transferencia)
        'comprobante_pago_path',
        'estado_verificacion_pago',
        'comprobante_pago_subido_at',
        'pago_verificado_at',
        'pago_verificado_por_user_id',
        'observacion_verificacion_pago',
        'tipo_comprobante',
        'formato_comprobante',
        'direccion_envio',
        'direccion_alias',
        'referencia_entrega',
        'nota_adicional',
        'sede_id',
        'sede_nombre_entrega',
        'zona_reparto_id',
        'zona_nombre_entrega',
        'clasificacion_entrega',
        'distrito_entrega',
        'sector_entrega',
        'latitud_entrega',
        'longitud_entrega',
        'precision_entrega_metros',
        'ubicacion_fuente_entrega',
        'ubicacion_entrega_capturada_at',
        'estado_verificacion_territorial',
        'distancia_zona_entrega_km',
        'radio_zona_entrega_km',
        'estado_pago',
        'estado_entrega',
        'tracking_version',
        'total',
        'stock_despachado_at',
        'cancelado_at',
        'motivo_cancelacion',
        'categoria_cancelacion',
        'cobrado_por_user_id',
        'pago_cancelado_at',
        // 'tipo_entrega' eliminado porque ya no se usa
    ];

    protected $hidden = [
        // Ruta interna: la evidencia se consulta después mediante un endpoint
        // autorizado, no se expone al cliente ni a Firestore.
        'comprobante_pago_path',
    ];

    // Relación con el Cliente
    public function cliente()
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    public function clienteDireccion()
    {
        return $this->belongsTo(ClienteDireccion::class, 'cliente_direccion_id');
    }

    // Relación con los detalles/productos del pedido
    public function detalles()
    {
        return $this->hasMany(PedidoDetalle::class, 'pedido_id');
    }

    protected $casts = [
        'total' => 'decimal:2',
        'stock_despachado_at' => 'datetime',
        'cancelado_at' => 'datetime',
        'pago_cancelado_at' => 'datetime',
        'comprobante_pago_subido_at' => 'datetime',
        'pago_verificado_at' => 'datetime',
        'tracking_version' => 'integer',
        'latitud_entrega' => 'decimal:7',
        'longitud_entrega' => 'decimal:7',
        'precision_entrega_metros' => 'decimal:2',
        'distancia_zona_entrega_km' => 'decimal:3',
        'radio_zona_entrega_km' => 'decimal:3',
        'ubicacion_entrega_capturada_at' => 'immutable_datetime',
    ];

    /**
     * Identifica una creación concreta del pedido fuera de la base de datos.
     * Evita confundir documentos antiguos de Firestore cuando una base local
     * se reinicia y vuelve a utilizar el mismo ID autoincremental.
     */
    public function trackingIdentity(): string
    {
        return hash('sha256', implode('|', [
            (string) $this->getKey(),
            (string) $this->cliente_id,
            $this->created_at?->clone()->utc()->format('Y-m-d\TH:i:s.u\Z') ?? '',
        ]));
    }

    public function delivery()
    {
        return $this->hasOne(Delivery::class)->latestOfMany();
    }

    public function deliveries()
    {
        return $this->hasMany(Delivery::class)->orderBy('numero_intento');
    }

    public function incidenciasReparto()
    {
        return $this->hasManyThrough(IncidenciaReparto::class, Delivery::class, 'pedido_id', 'delivery_id');
    }

    public function ubicacionesReparto()
    {
        return $this->hasMany(RepartoUbicacion::class);
    }

    public function venta()
    {
        return $this->hasOne(Venta::class);
    }

    public function reservasStock()
    {
        return $this->hasMany(ReservaStockPedido::class);
    }

    public function cobradoPor()
    {
        return $this->belongsTo(User::class, 'cobrado_por_user_id');
    }

    public function pagoVerificadoPor()
    {
        return $this->belongsTo(User::class, 'pago_verificado_por_user_id');
    }

    /** Un pendiente u observado por pago nunca debe entrar en un lote. */
    public function bloqueadoPorRevisionPago(): bool
    {
        return in_array($this->estado_verificacion_pago, [
            self::PAGO_PENDIENTE_REVISION,
            self::PAGO_OBSERVADO,
        ], true);
    }

    public function creadoPor()
    {
        return $this->belongsTo(User::class, 'creado_por_user_id');
    }

    public function sede()
    {
        return $this->belongsTo(Sede::class);
    }

    public function zonaReparto()
    {
        return $this->belongsTo(ZonaReparto::class, 'zona_reparto_id');
    }
}
