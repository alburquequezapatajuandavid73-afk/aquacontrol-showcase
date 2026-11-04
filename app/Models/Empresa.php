<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Empresa extends Model
{
    use HasFactory;

    protected $table = 'empresas';

    protected $fillable = [
        'codigo',
        'activo',
        'razon_social',
        'nombre_comercial',
        'ruc',
        'direccion',
        'telefono',
        'correo',
        'logo',
        'icono_marca',
        'serie_nota_venta',
        'serie_boleta',
        'serie_factura',
        'mensaje_ticket',
        'apariencia',
        'correlativo_nota_venta',
        'correlativo_boleta',
        'correlativo_factura',
    ];

    protected function casts(): array
    {
        return ['activo' => 'boolean', 'apariencia' => 'array'];
    }

    public function scopeActivas(Builder $query): Builder
    {
        return $query->where('activo', true);
    }

    /** Sucursales (sedes operativas) de la empresa. */
    public function sedes(): HasMany
    {
        return $this->hasMany(Sede::class)->withoutGlobalScope(Sede::ALCANCE_EMPRESA);
    }

    public function mediosPago(): HasMany
    {
        return $this->hasMany(MedioPagoEmpresa::class);
    }
}
