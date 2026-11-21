<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use App\Services\SedeOperativaService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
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
        'sede_id',
        'sujeto_type',
        'sujeto_id',
        'datos_anteriores',
        'datos_nuevos',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'datos_anteriores' => 'array',
        'datos_nuevos' => 'array',
    ];

    /**
     * Relación con el modelo User
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Sucursal donde ocurrió el cambio auditado. */
    public function sede()
    {
        return $this->belongsTo(Sede::class, 'sede_id');
    }

    /**
     * Registra un cambio relevante. La sede se toma del contexto operativo
     * resuelto por el middleware; los llamadores pueden sobrescribirla cuando
     * el evento afecta a un registro de otra sede (por ejemplo, editar usuarios).
     *
     * @param  array<string, mixed>|null  $anteriores
     * @param  array<string, mixed>|null  $nuevos
     */
    public static function registrar(
        string $tipo,
        string $titulo,
        string $descripcion,
        ?int $userId = null,
        ?int $sedeId = null,
        ?string $sujetoType = null,
        ?int $sujetoId = null,
        ?array $anteriores = null,
        ?array $nuevos = null,
    ): self {
        $actor = Auth::user();

        return self::create([
            'tipo' => $tipo,
            'titulo' => $titulo,
            'descripcion' => $descripcion,
            'user_id' => $userId ?? ($actor instanceof User ? $actor->getKey() : null),
            'sede_id' => $sedeId ?? self::sedeContextual($actor instanceof User ? $actor : null),
            'sujeto_type' => $sujetoType,
            'sujeto_id' => $sujetoId,
            'datos_anteriores' => $anteriores,
            'datos_nuevos' => $nuevos,
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
        ]);
    }

    /**
     * Registra una acción de plataforma que no pertenece a ninguna empresa.
     *
     * Se usa para eventos sensibles del equipo de soporte, como crear o
     * desactivar cuentas de SuperAdmin. Quedan con `empresa_id` y `sede_id`
     * nulos para no mezclarlos con la actividad operativa de un inquilino.
     *
     * @param  array<string, mixed>|null  $anteriores
     * @param  array<string, mixed>|null  $nuevos
     */
    public static function registrarPlataforma(
        string $tipo,
        string $titulo,
        string $descripcion,
        ?int $userId = null,
        ?string $sujetoType = null,
        ?int $sujetoId = null,
        ?array $anteriores = null,
        ?array $nuevos = null,
    ): self {
        $actor = Auth::user();

        $actividad = new self([
            'tipo' => $tipo,
            'titulo' => $titulo,
            'descripcion' => $descripcion,
            'user_id' => $userId ?? ($actor instanceof User ? $actor->getKey() : null),
            'sujeto_type' => $sujetoType,
            'sujeto_id' => $sujetoId,
            'datos_anteriores' => $anteriores,
            'datos_nuevos' => $nuevos,
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
        ]);

        // `empresa_id` no es fillable: se fuerza a null para marcar el evento
        // como plataforma antes del hook que asigna la empresa predeterminada.
        $actividad->forceFill(['empresa_id' => null, 'sede_id' => null])->save();

        return $actividad;
    }

    /**
     * Sede del contexto operativo de la petición. En procesos sin petición web
     * (colas, consola, API) se usa la sede base del actor.
     */
    private static function sedeContextual(?User $actor): ?int
    {
        if (app()->bound('request')) {
            $request = request();

            if ($request instanceof Request) {
                $sede = $request->attributes->get(SedeOperativaService::REQUEST_ATTRIBUTE);

                if ($sede instanceof Sede) {
                    return (int) $sede->getKey();
                }
            }
        }

        return $actor?->sede_id !== null ? (int) $actor->sede_id : null;
    }
}
