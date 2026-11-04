<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\ClienteActivationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

final class ClienteActivationController extends Controller
{
    public function show(string $token, ClienteActivationService $service): View
    {
        $cliente = $service->clientePorTokenValido($token);

        return view('auth.activate-client', [
            'token' => $token,
            'cliente' => $cliente,
            'valido' => $cliente !== null,
        ]);
    }

    public function store(Request $request, ClienteActivationService $service): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'size:64'],
            'password' => [
                'required',
                'confirmed',
                'max:72',
                Password::min(10)->letters()->mixedCase()->numbers(),
            ],
        ]);

        $service->activar($data['token'], $data['password']);

        return redirect()->route('cliente.activacion.show', ['token' => $data['token']])
            ->with('activation_success', 'Tu cuenta quedó activada. Ya puedes iniciar sesión en la aplicación con tu DNI/RUC y la contraseña que acabas de crear.');
    }
}
