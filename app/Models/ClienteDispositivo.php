<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ClienteDispositivo extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'cliente_dispositivos';

    protected $fillable = [
        'cliente_id',
        'token_hash',
        'token_fcm',
        'plataforma',
        'nombre_dispositivo',
        'activo',
        'ultimo_uso_at',
    ];

    protected $hidden = ['token_fcm', 'token_hash'];

    protected $casts = [
        'activo' => 'boolean',
        'ultimo_uso_at' => 'datetime',
    ];

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }
}
