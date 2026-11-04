<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class Actividad extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'actividades';

    protected $fillable = [
        'tipo',
        'titulo',
        'descripcion',
        'user_id',
        'ip_address',
        'user_agent',
    ];

    /**
     * Relación con el modelo User
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Método estático para registrar actividades fácilmente
     */
    public static function registrar(
        string $tipo, 
        string $titulo, 
        string $descripcion, 
        ?int $userId = null
    ): self {
        $actor = Auth::user();

        return self::create([
            'tipo'        => $tipo,
            'titulo'      => $titulo,
            'descripcion' => $descripcion,
            'user_id'     => $userId ?? ($actor instanceof User ? $actor->getKey() : null),
            'ip_address'  => request()?->ip(),
            'user_agent'  => request()?->userAgent(),
        ]);
    }
}
