<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class GuardarTarifaBorradorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('modulo administrativo') ?? false;
    }

    public function rules(): array
    {
        return [
            'nombre_version' => ['required', 'string', 'max:100'],
            'limite_unidades' => ['required', 'integer', 'min:1', 'max:100000'],
            'fecha_inicio' => ['nullable', 'date'],
            'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
            'motivo' => ['nullable', 'string', 'max:1000'],
            'precios' => ['required', 'array', 'min:1'],
            'precios.*.producto_id' => ['required', 'integer', 'distinct', 'exists:productos,id'],
            'precios.*.precio_planta' => ['nullable', 'numeric', 'gt:0', 'max:99999999.99'],
            'precios.*.precio_delivery' => ['nullable', 'numeric', 'gt:0', 'max:99999999.99'],
            'precios.*.precio_mayor_planta' => ['nullable', 'numeric', 'gt:0', 'max:99999999.99'],
            'precios.*.precio_mayor_delivery' => ['nullable', 'numeric', 'gt:0', 'max:99999999.99'],
        ];
    }
}
