<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

class DeudaCliente extends Model
{
    use PerteneceAEmpresa;

    public const ESTADO_PENDIENTE = 'PENDIENTE';

    public const ESTADO_PARCIAL = 'PARCIAL';

    public const ESTADO_PAGADA = 'PAGADA';

    public const ESTADO_ANULADA = 'ANULADA';

    protected $fillable = ['cliente_id', 'venta_id', 'monto_original', 'saldo', 'fecha_limite', 'estado'];

    protected $casts = ['monto_original' => 'decimal:2', 'saldo' => 'decimal:2', 'fecha_limite' => 'date'];

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }

    public function venta()
    {
        return $this->belongsTo(Venta::class);
    }

    public function abonos()
    {
        return $this->hasMany(AbonoDeuda::class);
    }

    public function ultimoAbono()
    {
        return $this->hasOne(AbonoDeuda::class)->latestOfMany();
    }

    public function scopeConSaldo($query)
    {
        return $query->where('saldo', '>', 0)
            ->whereIn('estado', [self::ESTADO_PENDIENTE, self::ESTADO_PARCIAL]);
    }

    public function scopeBuscarCliente($query, ?string $termino)
    {
        $termino = trim((string) $termino);

        return $query->when($termino !== '', fn ($query) => $query->whereHas(
            'cliente',
            fn ($clientes) => $clientes->buscar($termino)
        ));
    }

    public function scopeVencidas($query, $fecha = null)
    {
        return $query->whereDate('fecha_limite', '<', $fecha ?? today());
    }
}
