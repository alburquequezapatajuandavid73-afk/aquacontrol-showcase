<?php

namespace App\Http\Controllers\Plataforma;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Personal de soporte de la plataforma: usuarios sin empresa con acceso a todas.
 */
class EquipoController extends Controller
{
    public function index(): View
    {
        return view('plataforma.equipo', [
            'equipo' => $this->equipo()->orderByDesc('estado')->orderBy('usuario')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'usuario' => ['required', 'string', 'max:255', 'unique:users,usuario'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'dni' => ['required', 'digits:8', 'unique:users,dni'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $usuario = User::create([...$datos, 'estado' => true]);
        $usuario->forceFill(['empresa_id' => null])->saveQuietly();
        $usuario->assignRole(User::ROL_PLATAFORMA);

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

        $miembro->update(['estado' => ! $miembro->estado]);

        return back()->with('success', $miembro->estado ? "{$miembro->usuario} fue reactivado." : "{$miembro->usuario} ya no puede ingresar.");
    }

    private function equipo()
    {
        return User::entreEmpresas()->whereNull('empresa_id')->role(User::ROL_PLATAFORMA);
    }
}
