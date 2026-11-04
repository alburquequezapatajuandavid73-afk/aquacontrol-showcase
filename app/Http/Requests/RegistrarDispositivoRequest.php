<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Cliente;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RegistrarDispositivoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof Cliente;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:4096'],
            'plataforma' => ['required', Rule::in(['android', 'ios'])],
            'nombre_dispositivo' => ['nullable', 'string', 'max:120'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'token.required' => 'No se recibió el identificador de notificaciones del dispositivo.',
            'plataforma.in' => 'La plataforma del dispositivo no es válida.',
        ];
    }
}
