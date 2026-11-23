<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany; // 👈 IMPORTANTE: Cámbialo a Authenticatable si van a hacer login
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Cliente extends Authenticatable // 👈 Hereda de Authenticatable para el Login
{
    use HasApiTokens, HasFactory, PerteneceAEmpresa;

    public const ACCESO_PENDIENTE = 'PENDIENTE_ACTIVACION';

    public const ACCESO_ACTIVO = 'ACTIVO';

    public const ACCESO_BLOQUEADO = 'BLOQUEADO';

    public function pedidos()
    {
        return $this->hasMany(Pedido::class);
    }

    public function deudas()
    {
        return $this->hasMany(DeudaCliente::class);
    }

    public function ventas()
    {
        return $this->hasMany(Venta::class);
    }

    public function dispositivos(): HasMany
    {
        return $this->hasMany(ClienteDispositivo::class);
    }

    public function direcciones(): HasMany
    {
        return $this->hasMany(ClienteDireccion::class)->orderByDesc('es_predeterminada')->orderBy('id');
    }

    public function direccionPredeterminada(): HasOne
    {
        return $this->hasOne(ClienteDireccion::class)
            ->where('activo', true)
            ->where('es_predeterminada', true);
    }

    public function envasesPorTipo(): HasMany
    {
        return $this->hasMany(ClienteEnvase::class);
    }

    public function scopeBuscar($query, ?string $termino)
    {
        $termino = trim((string) $termino);

        return $query->when($termino !== '', function ($query) use ($termino): void {
            $query->where(function ($coincidencia) use ($termino): void {
                $coincidencia->where('nombre', 'like', "%{$termino}%")
                    ->orWhere('documento', 'like', "%{$termino}%");
            });
        });
    }

    public function scopeActivos($query)
    {
        return $query->where('estado', true);
    }

    protected $table = 'clientes';

    protected $fillable = [
        'tipo_cliente',
        'nombre',
        'documento',
        'telefono',
        'telefono_whatsapp',
        'email',
        'direccion',
        'referencia',
        'sede_id',
        'zona_reparto_id',
        'distrito',
        'sector',
        'latitud',
        'longitud',
        'condicion_pago',
        'comprobante_predeterminado',
        'envases_en_poder',
        'observaciones',
        'password', // 👈 Agregado aquí
        'estado',
        'acceso_app_estado',
        'acceso_app_activado_at',
        'creado_como_express',
    ];

    protected $hidden = [
        'password', // 👈 Ocultar la contraseña en consultas JSON/Arrays
    ];

    protected $casts = [
        'estado' => 'boolean',
        'envases_en_poder' => 'integer',
        'password' => 'hashed', // 👈 Laravel se encarga de manejar el hash de forma moderna
        'latitud' => 'decimal:7',
        'longitud' => 'decimal:7',
        'email_verified_at' => 'datetime',
        'acceso_app_activado_at' => 'datetime',
        'creado_como_express' => 'boolean',
    ];

    public function tieneAccesoAppActivo(): bool
    {
        return $this->estado && $this->acceso_app_estado === self::ACCESO_ACTIVO;
    }

    /**
     * Número telefónico normalizado para marcar (solo dígitos).
     */
    public function telefonoParaLlamar(): ?string
    {
        $numero = preg_replace('/\D+/', '', (string) $this->telefono);

        return $numero !== '' ? $numero : null;
    }

    /**
     * Número de WhatsApp normalizado (solo dígitos). Usa el teléfono
     * de llamadas cuando el cliente no registró uno distinto.
     */
    public function telefonoParaWhatsapp(): ?string
    {
        $numero = preg_replace('/\D+/', '', (string) $this->telefono_whatsapp);

        if ($numero === '') {
            $numero = (string) $this->telefonoParaLlamar();
        }

        return $numero !== '' ? $numero : null;
    }

    /**
     * Número de WhatsApp con código de país para enlaces wa.me.
     */
    public function whatsappInternacional(): ?string
    {
        $numero = $this->telefonoParaWhatsapp();

        if ($numero === null) {
            return null;
        }

        if (strlen($numero) === 9) {
            return '51'.$numero;
        }

        return $numero;
    }

    public function sede()
    {
        return $this->belongsTo(Sede::class);
    }

    public function zonaReparto()
    {
        return $this->belongsTo(ZonaReparto::class, 'zona_reparto_id');
    }
}
