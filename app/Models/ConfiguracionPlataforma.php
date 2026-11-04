<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Configuración única de la plataforma (marca y apariencia predeterminada). */
class ConfiguracionPlataforma extends Model
{
    protected $table = 'configuracion_plataforma';

    protected $fillable = ['nombre', 'icono', 'apariencia'];

    protected $casts = ['apariencia' => 'array'];

    public static function actual(): self
    {
        return static::query()->firstOrCreate(['id' => 1], ['nombre' => 'AquaControl']);
    }
}
