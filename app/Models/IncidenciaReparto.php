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

    public const CLIENTE_REFUSO = 'cliente_refuso';

    public const OTRA = 'otra';

    /** Tipos sin línea de producto: el pedido completo regresa a planta. */
    public const TIPOS_SIN_DETALLE = [
        self::CLIENTE_AUSENTE,
        self::CLIENTE_REFUSO,
    ];

    /** Catálogo único de motivos aceptados por la API y la app móvil. */
    public const TIPOS = [
        self::BIDON_ROTO,
        self::FUGA,
        self::CLIENTE_AUSENTE,
        self::CLIENTE_REFUSO,
        self::OTRA,
    ];

    /** Tipos que no dejan el pedido en reprogramación automática. */
    public const NO_REPROGRAMAR = [
        self::CLIENTE_REFUSO,
    ];

    public static function debeReprogramar(string $tipo): bool
    {
        return ! in_array($tipo, self::NO_REPROGRAMAR, true);
    }

    /** @return array<string, string> */
    public static function etiquetas(): array
    {
        return [
            self::BIDON_ROTO => 'Bidón roto',
            self::FUGA => 'Bidón con fuga',
            self::CLIENTE_AUSENTE => 'Cliente ausente',
            self::CLIENTE_REFUSO => 'Cliente rechazó el pedido',
            self::OTRA => 'Otra incidencia',
        ];
    }

    public static function etiqueta(string $tipo): string
    {
        return self::etiquetas()[$tipo] ?? $tipo;
    }

    /** Un tipo sin detalle no genera merma de producto terminado. */
    public static function requiereDetalle(string $tipo): bool
    {
        return ! in_array($tipo, self::TIPOS_SIN_DETALLE, true);
    }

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
