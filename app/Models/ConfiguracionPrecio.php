<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ConfiguracionPrecio extends Model
{
    use HasFactory, PerteneceAEmpresa;

    public const BORRADOR = 'BORRADOR';

    public const PROGRAMADA = 'PROGRAMADA';

    public const ACTIVA = 'ACTIVA';

    public const HISTORICA = 'HISTORICA';

    public const DESCARTADA = 'DESCARTADA';

    protected $table = 'configuracion_precios';

    protected $fillable = [
        'nombre_version',
        'limite_unidades',
        'activo',
        'estado',
        'origen_id',
        'creado_por_id',
        'publicado_por_id',
        'fecha_inicio',
        'fecha_fin',
        'motivo',
        'publicado_at',
    ];

    protected $casts = [
        'activo' => 'boolean',
        'fecha_inicio' => 'date',
        'fecha_fin' => 'date',
        'publicado_at' => 'datetime',
        'limite_unidades' => 'integer',
    ];

    protected static function booted(): void
    {
        // Compatibilidad con integraciones existentes que todavía crean una
        // configuración usando solamente activo=true.
        static::creating(function (self $configuracion): void {
            if ($configuracion->activo && ! $configuracion->estado) {
                $configuracion->estado = self::ACTIVA;
                $configuracion->publicado_at ??= now();
            }
        });
    }

    // Relación: Una versión de tarifas tiene el desglose de precios de muchos productos
    public function detalles()
    {
        return $this->hasMany(TarifaProducto::class, 'configuracion_precio_id');
    }

    public function origen()
    {
        return $this->belongsTo(self::class, 'origen_id');
    }

    public function creadoPor()
    {
        return $this->belongsTo(User::class, 'creado_por_id');
    }

    public function publicadoPor()
    {
        return $this->belongsTo(User::class, 'publicado_por_id');
    }
}
