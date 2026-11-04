<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ReservaStockPedido extends Model
{
    use PerteneceAEmpresa;

    public const RESERVADA = 'RESERVADA';

    public const CONSUMIDA = 'CONSUMIDA';

    public const LIBERADA = 'LIBERADA';

    protected $table = 'reservas_stock_pedidos';

    protected $fillable = [
        'pedido_id', 'producto_id', 'cantidad', 'estado', 'consumida_at', 'liberada_at',
    ];

    protected $casts = [
        'cantidad' => 'integer',
        'consumida_at' => 'datetime',
        'liberada_at' => 'datetime',
    ];

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }
}
