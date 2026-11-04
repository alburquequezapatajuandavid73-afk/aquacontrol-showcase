<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Sede;
use App\Models\User;
use App\Support\EmpresaActual;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class SedeOperativaService
{
    public const REQUEST_ATTRIBUTE = 'sede_operativa';

    public const SESSION_KEY = 'sede_operativa_id';

    public function resolver(User $usuario, ?int $sedeSeleccionadaId = null): ?Sede
    {
        if ($usuario->tieneAlcanceGlobal() && $sedeSeleccionadaId !== null) {
            $seleccionada = Sede::query()->activas()->find($sedeSeleccionadaId);
            if ($seleccionada) {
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
            if ($usuario->tieneAlcanceGlobal()) {
                $valor = $request->session()->get(self::SESSION_KEY);
                $seleccionadaId = is_numeric($valor) ? (int) $valor : null;

                if ($seleccionadaId !== null && ! Sede::query()->activas()->whereKey($seleccionadaId)->exists()) {
                    $request->session()->forget(self::SESSION_KEY);
                    $seleccionadaId = null;
                }
            } else {
                // Impide reutilizar o manipular un contexto global desde una cuenta ordinaria.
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

        if (! $sede->activo) {
            throw ValidationException::withMessages([
                'sede_id' => 'La sede operativa seleccionada debe estar activa.',
            ]);
        }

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

    public function puedeOperarEn(User $usuario, Sede|int $sede): bool
    {
        $sedeId = $sede instanceof Sede ? (int) $sede->getKey() : $sede;
        $sedeActiva = Sede::query()->activas()->whereKey($sedeId)->exists();

        return $sedeActiva && ($usuario->tieneAlcanceGlobal() || (int) $usuario->sede_id === $sedeId);
    }

    public function autorizarOperacion(User $usuario, Sede|int $sede): void
    {
        if (! $this->puedeOperarEn($usuario, $sede)) {
            throw new AuthorizationException('No tiene autorización para operar en esta sede.');
        }
    }

    public function autorizarCambioContexto(User $usuario): void
    {
        if (! $usuario->tieneAlcanceGlobal()) {
            throw new AuthorizationException('Solo un SuperAdmin puede cambiar la sede operativa de la sesión.');
        }
    }
}
