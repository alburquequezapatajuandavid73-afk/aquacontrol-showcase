<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use App\Notifications\SecurePasswordResetLink;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens; // Asegúrate de tener esto para tus roles
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasApiTokens, HasFactory, HasRoles, Notifiable, PerteneceAEmpresa;

    /**
     * Los atributos que son asignables en masa (Mass Assignable).
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'usuario',
        'email',
        'dni',
        'telefono',
        'password',
        'estado', // <-- ¡ESTE ES EL QUE FALTA! Añádelo aquí
        'sede_id',
        'vehiculo_placa_predeterminada',
        'disponible_reparto',
        'capacidad_vehiculo_unidades',
    ];

    /**
     * Los atributos que deben ocultarse para la serialización.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'estado' => 'boolean',
            'disponible_reparto' => 'boolean',
            'capacidad_vehiculo_unidades' => 'integer',
            'ultimo_acceso_at' => 'datetime',
        ];
    }

    /**
     * Relación: Un usuario tiene muchos registros de asistencia.
     */
    public function asistencias()
    {
        return $this->hasMany(Asistencia::class, 'user_id');
    }

    public function lotesReparto()
    {
        return $this->hasMany(RepartoLote::class, 'repartidor_id');
    }

    public function ubicacionesReparto()
    {
        return $this->hasMany(RepartoUbicacion::class, 'repartidor_id');
    }

    public function ultimaUbicacionReparto(): HasOne
    {
        return $this->hasOne(RepartoUbicacion::class, 'repartidor_id')->latestOfMany('capturado_at');
    }

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class);
    }

    public function scopeDeSede(Builder $query, Sede|int $sede): Builder
    {
        return $query->where('sede_id', $sede instanceof Sede ? $sede->getKey() : $sede);
    }

    public function scopeSinSede(Builder $query): Builder
    {
        return $query->whereNull('sede_id');
    }

    public function scopeGlobales(Builder $query): Builder
    {
        return $query->whereHas('roles', fn (Builder $roles): Builder => $roles->where('name', 'SuperAdmin'));
    }

    public function tieneSedeOperativa(): bool
    {
        return $this->sede_id !== null && ($this->relationLoaded('sede') ? $this->sede?->activo === true : $this->sede()->where('activo', true)->exists());
    }

    public const ROL_PLATAFORMA = 'SuperAdmin';

    public const ROL_REPARTIDOR = 'Repartidor';

    public function tieneAlcanceGlobal(): bool
    {
        return $this->hasRole(self::ROL_PLATAFORMA);
    }

    /**
     * Quién puede administrar sucursales y zonas.
     *
     * Los perfiles de reparto con supervisión conservan el acceso heredado del
     * módulo delivery; el repartidor operativo no define territorio. El permiso
     * de usuarios identifica a los administradores (empresa y sucursal), y el
     * alcance real de cada sede se valida después en el controlador.
     */
    public function puedeAdministrarTerritorio(): bool
    {
        if ($this->tieneAlcanceGlobal() || $this->can('modulo empresa') || $this->can('modulo usuarios')) {
            return true;
        }

        return $this->can('modulo delivery') && ! $this->hasRole(self::ROL_REPARTIDOR);
    }

    /** El personal de plataforma (sin empresa) debe poder resolverse dentro de cualquier empresa. */
    protected static function incluyeRegistrosDePlataforma(): bool
    {
        return true;
    }

    /** Usuarios de la empresa, sin el personal de soporte de la plataforma. */
    public function scopeDeEmpresa(Builder $query): Builder
    {
        return $query->whereNotNull($query->qualifyColumn('empresa_id'));
    }

    public function zonasReparto()
    {
        return $this->belongsToMany(ZonaReparto::class, 'repartidor_zona', 'user_id', 'zona_reparto_id')
            ->withPivot('prioridad')->withTimestamps();
    }

    /**
     * Un repartidor puede recibir pedidos mientras no haya iniciado la ruta.
     *
     * El lote asignado pero aún no iniciado no lo excluye: se sigue completando
     * hasta agotar la capacidad del vehículo. La capacidad se evalúa con
     * puedeRecibirLote(), porque depende de las unidades ya comprometidas.
     */
    public function scopeDisponiblesParaReparto(Builder $query): Builder
    {
        return $query->role('Repartidor')
            ->where('estado', true)
            ->where('disponible_reparto', true)
            ->whereDoesntHave('lotesReparto', fn (Builder $lotes) => $lotes->where('estado', RepartoLote::EN_RUTA));
    }

    /** Lote preparado que todavía no salió a ruta. */
    public function lotePendiente(): HasOne
    {
        return $this->hasOne(RepartoLote::class, 'repartidor_id')
            ->where('estado', RepartoLote::ASIGNADO)
            ->latestOfMany('asignado_at');
    }

    /** Lote que el repartidor ya inició y todavía está en curso. */
    public function loteEnRuta(): HasOne
    {
        return $this->hasOne(RepartoLote::class, 'repartidor_id')
            ->where('estado', RepartoLote::EN_RUTA)
            ->latestOfMany('iniciado_at');
    }

    public function estaEnRuta(): bool
    {
        return $this->relationLoaded('loteEnRuta')
            ? $this->loteEnRuta !== null
            : $this->loteEnRuta()->exists();
    }

    /** Unidades (bidones/productos) ya comprometidas en el lote preparado. */
    public function unidadesEnLotePendiente(): int
    {
        $lote = $this->relationLoaded('lotePendiente')
            ? $this->lotePendiente
            : $this->lotePendiente()->with('entregas.pedido.detalles')->first();

        if (! $lote) {
            return 0;
        }

        $lote->loadMissing('entregas.pedido.detalles');

        return (int) $lote->entregas->sum(
            fn (Delivery $entrega): int => (int) ($entrega->pedido?->detalles->sum('cantidad') ?? 0)
        );
    }

    /** Cupo que le queda al vehículo. null significa que no tiene límite configurado. */
    public function cupoRestante(): ?int
    {
        if ($this->capacidad_vehiculo_unidades === null) {
            return null;
        }

        return max(0, (int) $this->capacidad_vehiculo_unidades - $this->unidadesEnLotePendiente());
    }

    public function puedeRecibirLote(): bool
    {
        if (! $this->hasRole('Repartidor') || ! $this->estado || ! $this->disponible_reparto) {
            return false;
        }

        if ($this->estaEnRuta()) {
            return false;
        }

        $cupo = $this->cupoRestante();

        return $cupo === null || $cupo > 0;
    }

    /**
     * Estado operativo para el planificador.
     *
     * libre       → sin lote y con cupo
     * preparando  → lote asignado con cupo disponible
     * lleno       → lote asignado sin cupo (puede iniciar ruta, no recibir más)
     * en_ruta     → ya inició la ruta desde la app
     * no_disponible → interruptor manual apagado o usuario inactivo
     */
    public function estadoReparto(): string
    {
        if (! $this->estado || ! $this->disponible_reparto) {
            return 'no_disponible';
        }

        if ($this->estaEnRuta()) {
            return 'en_ruta';
        }

        $lote = $this->relationLoaded('lotePendiente')
            ? $this->lotePendiente
            : $this->lotePendiente()->first();

        if (! $lote) {
            return 'libre';
        }

        $cupo = $this->cupoRestante();

        return $cupo !== null && $cupo <= 0 ? 'lleno' : 'preparando';
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new SecurePasswordResetLink($token));
    }
}
