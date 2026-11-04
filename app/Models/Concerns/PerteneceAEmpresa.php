<?php

namespace App\Models\Concerns;

use App\Models\Empresa;
use App\Support\EmpresaActual;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aísla los registros por empresa: filtra las consultas por la empresa en contexto
 * y asigna la empresa a los registros nuevos.
 */
trait PerteneceAEmpresa
{
    public const ALCANCE_EMPRESA = 'empresa';

    public static function bootPerteneceAEmpresa(): void
    {
        static::addGlobalScope(self::ALCANCE_EMPRESA, function (Builder $query): void {
            $empresaId = app(EmpresaActual::class)->id();
            if ($empresaId === null) {
                return;
            }

            $columna = $query->qualifyColumn('empresa_id');
            static::incluyeRegistrosDePlataforma()
                ? $query->where(fn (Builder $q) => $q->where($columna, $empresaId)->orWhereNull($columna))
                : $query->where($columna, $empresaId);
        });

        // Un empresa_id asignado explícitamente a null marca un registro de plataforma.
        static::creating(function (Model $modelo): void {
            if (! array_key_exists('empresa_id', $modelo->getAttributes())) {
                $modelo->setAttribute('empresa_id', app(EmpresaActual::class)->idParaRegistro());
            }
        });
    }

    /**
     * Registros sin empresa que pertenecen a la plataforma (p. ej. el personal de soporte)
     * y deben seguir resolviéndose dentro de cualquier empresa.
     */
    protected static function incluyeRegistrosDePlataforma(): bool
    {
        return false;
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    /** Consulta todas las empresas; reservado para soporte de plataforma y procesos internos. */
    public static function entreEmpresas(): Builder
    {
        return static::query()->withoutGlobalScope(self::ALCANCE_EMPRESA);
    }
}
