<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedioPagoEmpresa extends Model
{
    use PerteneceAEmpresa;

    public const YAPE = 'YAPE';

    public const PLIN = 'PLIN';

    public const TRANSFERENCIA_BANCARIA = 'TRANSFERENCIA_BANCARIA';

    public const TIPOS = [
        self::YAPE,
        self::PLIN,
        self::TRANSFERENCIA_BANCARIA,
    ];

    protected $table = 'medios_pago_empresa';

    protected $fillable = [
        'empresa_id',
        'sede_id',
        'alcance_clave',
        'tipo',
        'activo',
        'titular',
        'numero_celular',
        'banco',
        'numero_cuenta',
        'cci',
        'qr_path',
        'instrucciones',
        'actualizado_por_user_id',
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class);
    }

    public function actualizadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actualizado_por_user_id');
    }

    public static function etiqueta(string $tipo): string
    {
        return match ($tipo) {
            self::YAPE => 'Yape',
            self::PLIN => 'Plin',
            self::TRANSFERENCIA_BANCARIA => 'Transferencia bancaria',
            default => $tipo,
        };
    }
}
