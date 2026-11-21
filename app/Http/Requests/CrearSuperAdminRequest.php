<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Alta de una cuenta de plataforma (SuperAdmin).
 *
 * Crear otra cuenta con acceso total es una operación sensible: exige que la
 * persona que la autoriza confirme su propia contraseña. Además queda auditada
 * en `actividades` como evento de plataforma.
 */
class CrearSuperAdminRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(User::ROL_PLATAFORMA) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'usuario' => ['required', 'string', 'max:255', 'unique:users,usuario'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'dni' => ['required', 'digits:8', 'unique:users,dni'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'current_password' => ['required', 'current_password'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'current_password.current_password' => 'Tu contraseña actual no coincide. No se creó ninguna cuenta.',
        ];
    }
}
