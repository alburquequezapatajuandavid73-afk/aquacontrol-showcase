<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ClienteEnvase extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'cliente_envases';

    protected $fillable = ['cliente_id', 'tipo_envase_id', 'cantidad'];

    protected $casts = ['cantidad' => 'integer'];

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function tipoEnvase(): BelongsTo
    {
        return $this->belongsTo(TipoEnvase::class);
    }
}
