<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Sede;
use App\Models\User;
use App\Support\EmpresaActual;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class SedeOperativaService
{
    public const REQUEST_ATTRIBUTE = 'sede_operativa';

    public const SESSION_KEY = 'sede_operativa_id';

    /**
     * Permiso que restringe a un usuario a su propia sucursal. El SuperAdmin
     * queda fuera del alcance y el Administrador de empresa no lo recibe, de
     * modo que conserva la visión consolidada de todas las sucursales.
     */
    public const PERMISO_ALCANCE_SUCURSAL = 'alcance sucursal';

    /** Filtro para un usuario limitado que no tiene sucursal activa: no debe ver datos. */
    public const SEDE_SIN_ASIGNAR = -1;

    /** @var array<int, bool> */
    private array $alcanceSucursal = [];

    /**
     * Resuelve la sede operativa. Los usuarios con acceso multisede pueden
     * utilizar la sede seleccionada; los demás quedan vinculados a su sede_id.
     */
    public function resolver(User $usuario, ?int $sedeSeleccionadaId = null): ?Sede
    {
        if ($this->puedeCambiarContexto($usuario) && $sedeSeleccionadaId !== null) {
            $seleccionada = Sede::query()->activas()->find($sedeSeleccionadaId);

            if ($seleccionada && $this->puedeOperarEn($usuario, $seleccionada)) {
                return $seleccionada;
            }
        }

        if ($usuario->sede_id === null) {
            return null;
        }

        return Sede::query()->activas()->find($usuario->sede_id);
    }

    public function resolverDesdeRequest(Request $request): ?Sede
    {
        $usuario = $request->user();

        // En el panel de plataforma no se opera en ninguna sucursal.
        if (! $usuario instanceof User || app(EmpresaActual::class)->enModoPlataforma()) {
            $request->attributes->set(self::REQUEST_ATTRIBUTE, null);

            return null;
        }

        $seleccionadaId = null;

        if ($request->hasSession()) {
            if ($this->puedeCambiarContexto($usuario)) {
                $valor = $request->session()->get(self::SESSION_KEY);
                $seleccionadaId = is_numeric($valor) ? (int) $valor : null;

                if ($seleccionadaId !== null && ! $this->puedeOperarEn($usuario, $seleccionadaId)) {
                    $request->session()->forget(self::SESSION_KEY);
                    $seleccionadaId = null;
                }
            } else {
                // Impide reutilizar o manipular un contexto multisede desde una cuenta ordinaria.
                $request->session()->forget(self::SESSION_KEY);
            }
        }

        $sede = $this->resolver($usuario, $seleccionadaId);
        $request->attributes->set(self::REQUEST_ATTRIBUTE, $sede);

        return $sede;
    }

    public function seleccionar(Request $request, User $usuario, Sede $sede): Sede
    {
        $this->autorizarCambioContexto($usuario);
        $this->autorizarOperacion($usuario, $sede);

        $request->session()->put(self::SESSION_KEY, $sede->getKey());
        $request->attributes->set(self::REQUEST_ATTRIBUTE, $sede);

        return $sede;
    }

    public function restablecer(Request $request, User $usuario): ?Sede
    {
        $this->autorizarCambioContexto($usuario);

        $request->session()->forget(self::SESSION_KEY);
        $sede = $this->resolver($usuario);
        $request->attributes->set(self::REQUEST_ATTRIBUTE, $sede);

        return $sede;
    }

    /**
     * Indica si el usuario puede elegir una sede diferente a su sede_id.
     * El Administrador de empresa puede cambiar entre las sedes activas de su
     * empresa; el SuperAdmin conserva su alcance global.
     */
    public function puedeCambiarContexto(User $usuario): bool
    {
        return $usuario->tieneAlcanceGlobal() || $this->esAdministradorEmpresa($usuario);
    }

    public function puedeOperarEn(User $usuario, Sede|int $sede): bool
    {
        $sedeId = $sede instanceof Sede ? (int) $sede->getKey() : $sede;
        $sedeActiva = Sede::query()->activas()->whereKey($sedeId)->exists();

        return $sedeActiva
            && ($this->puedeCambiarContexto($usuario) || (int) $usuario->sede_id === $sedeId);
    }

    public function autorizarOperacion(User $usuario, Sede|int $sede): void
    {
        if (! $this->puedeOperarEn($usuario, $sede)) {
            throw new AuthorizationException('No tiene autorización para operar en esta sede.');
        }
    }

    public function autorizarCambioContexto(User $usuario): void
    {
        if (! $this->puedeCambiarContexto($usuario)) {
            throw new AuthorizationException('No tiene autorización para cambiar la sede operativa de la sesión.');
        }
    }

    /**
     * Un usuario con el permiso "alcance sucursal" solo puede consultar y
     * operar sobre su propia sede. El SuperAdmin nunca queda restringido.
     */
    public function limitadoASuSede(User $usuario): bool
    {
        $clave = (int) $usuario->getKey();
        if (array_key_exists($clave, $this->alcanceSucursal)) {
            return $this->alcanceSucursal[$clave];
        }

        return $this->alcanceSucursal[$clave] = ! $usuario->tieneAlcanceGlobal()
            && $usuario->getAllPermissions()->contains('name', self::PERMISO_ALCANCE_SUCURSAL);
    }

    /** Sede a la que queda reducido el usuario, o null si no tiene una activa. */
    public function sedeLimite(User $usuario): ?Sede
    {
        if (! $this->limitadoASuSede($usuario) || $usuario->sede_id === null) {
            return null;
        }

        return Sede::query()->activas()->find($usuario->sede_id);
    }

    /**
     * Identificador para filtrar listados y resúmenes.
     *
     * - null: el usuario conserva la visión completa.
     * - id positivo: debe filtrarse por esa sucursal.
     * - -1: el usuario está limitado pero no tiene sucursal activa, por lo que
     *   ninguna consulta debe devolver registros.
     */
    public function sedeFiltro(User $usuario): ?int
    {
        if (! $this->limitadoASuSede($usuario)) {
            return null;
        }

        return $this->sedeLimite($usuario)?->getKey() ?? self::SEDE_SIN_ASIGNAR;
    }

    /**
     * Aplica el alcance por sucursal a una consulta Eloquent.
     *
     * Sin restricción devuelve la consulta intacta. Con restricción y sin sede
     * activa devuelve un conjunto vacío: es preferible no mostrar datos a
     * exponer los de otra sucursal.
     */
    public function aplicarAlcance(
        Builder $query,
        User $usuario,
        string $columna = 'sede_id',
        bool $incluirSinSede = false,
    ): Builder {
        if (! $this->limitadoASuSede($usuario)) {
            return $query;
        }

        $sede = $this->sedeLimite($usuario);
        if ($sede === null) {
            return $query->whereRaw('1 = 0');
        }

        $columna = $query->qualifyColumn($columna);
        if ($incluirSinSede) {
            return $query->where(fn (Builder $sub) => $sub->where($columna, $sede->getKey())->orWhereNull($columna));
        }

        return $query->where($columna, $sede->getKey());
    }

    /** Reduce un listado de sedes a la sede permitida, si existe restricción. */
    public function limitarSedes(Builder $query, User $usuario): Builder
    {
        if (! $this->limitadoASuSede($usuario)) {
            return $query;
        }

        $sede = $this->sedeLimite($usuario);

        return $sede === null
            ? $query->whereRaw('1 = 0')
            : $query->whereKey($sede->getKey());
    }

    /**
     * Autoriza la administración del territorio (alta, edición o activación de
     * una sede). A diferencia de operar, no exige que la sede esté activa:
     * de lo contrario no sería posible volver a activarla.
     *
     * El aislamiento por empresa lo garantiza el alcance global de {@see Sede}.
     */
    public function autorizarAdministracionSede(User $usuario, Sede|int|null $sede): void
    {
        if ($sede === null) {
            if ($this->limitadoASuSede($usuario)) {
                throw new AuthorizationException('No tiene autorización para administrar sucursales sin asignación.');
            }

            return;
        }

        $sedeId = $sede instanceof Sede ? (int) $sede->getKey() : $sede;

        if ($this->limitadoASuSede($usuario)) {
            if ((int) $usuario->sede_id !== $sedeId) {
                throw new AuthorizationException('Solo puede administrar la sucursal a la que está asignado.');
            }

            return;
        }

        if (! Sede::query()->whereKey($sedeId)->exists()) {
            throw new AuthorizationException('No tiene autorización para administrar esta sucursal.');
        }
    }

    /** Autoriza operar sobre la sede indicada; lanza 403 si está fuera del alcance. */
    public function autorizarSedeDe(User $usuario, Sede|int|null $sede): void
    {
        if ($sede === null) {
            if ($this->limitadoASuSede($usuario)) {
                throw new AuthorizationException('No tiene autorización para operar sobre registros sin sucursal.');
            }

            return;
        }

        $this->autorizarOperacion($usuario, $sede);
    }

    /** Identifica al Administrador de sucursal mediante su permiso de alcance. */
    public function esAdministradorSucursal(User $usuario): bool
    {
        return ! $usuario->tieneAlcanceGlobal() && $this->limitadoASuSede($usuario);
    }

    private function esAdministradorEmpresa(User $usuario): bool
    {
        return $usuario->hasRole(AprovisionamientoEmpresaService::ROL_ADMINISTRADOR_EMPRESA);
    }
}
