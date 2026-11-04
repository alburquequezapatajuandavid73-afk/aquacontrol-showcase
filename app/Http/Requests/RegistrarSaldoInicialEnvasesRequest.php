<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RegistrarSaldoInicialEnvasesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('ajustar inventario') === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'tipo_envase_id' => [
                'required',
                'integer',
                Rule::exists('tipos_envase', 'id')->where('activo', true),
            ],
            'cantidad' => ['required', 'integer', 'min:1', 'max:1000000'],
            'costo_unitario' => ['nullable', 'numeric', 'min:0', 'max:999999.9999'],
            'fecha_inventario' => ['required', 'date', 'before_or_equal:today'],
            'justificacion' => ['required', 'string', 'min:10', 'max:500'],
            'confirmacion' => ['accepted'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'tipo_envase_id.required' => 'Selecciona la presentación que fue contada físicamente.',
            'cantidad.min' => 'La cantidad inicial debe ser mayor a cero.',
            'fecha_inventario.before_or_equal' => 'La fecha del inventario no puede estar en el futuro.',
            'justificacion.min' => 'Explica el origen del conteo inicial con al menos 10 caracteres.',
            'confirmacion.accepted' => 'Debes confirmar que se trata de existencias anteriores al uso del sistema.',
        ];
    }
}
