<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ActualizarEstadoPedidoRequest extends FormRequest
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
            'estado_entrega' => ['required', Rule::in(['en_ruta', 'entregado'])],
            'repartidor_id' => ['nullable', 'exists:users,id'],
            'vehiculo_placa' => ['nullable', 'string', 'max:15'],
            'envases_recogidos_vacio' => ['nullable', 'integer', 'min:0'],
            'monto_cobrado' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'estado_entrega.in' => 'Solo es posible avanzar a EN RUTA o ENTREGADO.',
        ];
    }
}
