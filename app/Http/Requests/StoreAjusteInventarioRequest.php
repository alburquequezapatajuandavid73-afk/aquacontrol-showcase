<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreAjusteInventarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('ajustar inventario') === true;
    }

    public function rules(): array
    {
        $tabla = $this->string('tipo_entidad')->toString() === 'producto' ? 'productos' : 'inventarios';

        return [
            'tipo_entidad' => ['required', Rule::in(['insumo', 'producto'])],
            'entidad_id' => ['required', 'integer', Rule::exists($tabla, 'id')],
            'stock_fisico' => ['required', 'numeric', 'min:0'],
            'justificacion' => ['required', 'string', 'min:10', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'justificacion.min' => 'La justificación debe explicar la diferencia física con al menos 10 caracteres.',
            'entidad_id.exists' => 'El elemento seleccionado ya no existe.',
        ];
    }
}
