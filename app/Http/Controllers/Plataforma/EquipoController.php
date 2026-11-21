<?php

namespace App\Http\Controllers\Plataforma;

use App\Http\Controllers\Controller;
use App\Http\Requests\CrearSuperAdminRequest;
use App\Models\Actividad;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Personal de soporte de la plataforma: usuarios sin empresa con acceso a todas.
 *
 * Crear otra cuenta de SuperAdmin exige re-autenticación (contraseña actual) y
 * deja rastro en la auditoría de plataforma. Desactivar o reactivar también se
 * audita.
 */
class EquipoController extends Controller
{
    public function index(): View
    {
        return view('plataforma.equipo', [
            'equipo' => $this->equipo()->orderByDesc('estado')->orderBy('usuario')->get(),
        ]);
    }

    public function store(CrearSuperAdminRequest $request): RedirectResponse
    {
        $datos = $request->validated();
        unset($datos['current_password']);

        $usuario = User::create([...$datos, 'estado' => true]);
        $usuario->forceFill(['empresa_id' => null, 'sede_id' => null])->saveQuietly();
        $usuario->assignRole(User::ROL_PLATAFORMA);

        Actividad::registrarPlataforma(
            'plataforma',
            'Cuenta de SuperAdmin creada',
            "{$request->user()->usuario} creó la cuenta de plataforma {$usuario->usuario} ({$usuario->email}).",
            sujetoType: User::class,
            sujetoId: (int) $usuario->getKey(),
            nuevos: [
                'usuario' => $usuario->usuario,
                'email' => $usuario->email,
                'rol' => User::ROL_PLATAFORMA,
            ],
        );

        return back()->with('success', "{$usuario->usuario} ya forma parte del equipo de soporte.");
    }

    public function cambiarEstado(Request $request, int $usuario): RedirectResponse
    {
        $miembro = $this->equipo()->findOrFail($usuario);
        if ($miembro->is($request->user())) {
            return back()->with('error', 'No puedes desactivar tu propia cuenta.');
        }
        if ($miembro->estado && $this->equipo()->where('estado', true)->whereKeyNot($miembro->id)->doesntExist()) {
            return back()->with('error', 'Debe quedar al menos una persona activa en el equipo de soporte.');
        }

        $estadoAnterior = (bool) $miembro->estado;
        $miembro->update(['estado' => ! $estadoAnterior]);

        Actividad::registrarPlataforma(
            'plataforma',
            $miembro->estado ? 'Cuenta de SuperAdmin reactivada' : 'Cuenta de SuperAdmin desactivada',
            "{$request->user()->usuario} ".($miembro->estado ? 'reactivó' : 'desactivó')." la cuenta de plataforma {$miembro->usuario}.",
            sujetoType: User::class,
            sujetoId: (int) $miembro->getKey(),
            anteriores: ['estado' => $estadoAnterior],
            nuevos: ['estado' => (bool) $miembro->estado],
        );

        return back()->with('success', $miembro->estado ? "{$miembro->usuario} fue reactivado." : "{$miembro->usuario} ya no puede ingresar.");
    }

    private function equipo()
    {
        return User::entreEmpresas()->whereNull('empresa_id')->role(User::ROL_PLATAFORMA);
    }
}
