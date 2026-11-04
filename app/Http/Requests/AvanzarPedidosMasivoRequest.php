<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AvanzarPedidosMasivoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'estado_origen' => ['required', Rule::in(['pendiente', 'en_ruta'])],
            'pedidos' => ['required', 'array', 'min:1', 'max:200'],
            'pedidos.*' => ['required', 'integer', 'distinct', 'exists:pedidos,id'],
            'repartidor_id' => ['nullable', 'exists:users,id'],
            'vehiculo_placa' => ['nullable', 'string', 'max:15'],
        ];
    }

    public function messages(): array
    {
        return [
            'pedidos.required' => 'Selecciona al menos un pedido para avanzar.',
            'pedidos.min' => 'Selecciona al menos un pedido para avanzar.',
            'pedidos.*.distinct' => 'La selección contiene pedidos duplicados.',
        ];
    }
}
