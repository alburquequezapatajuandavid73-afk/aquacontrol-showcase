<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class CrearTarifaBorradorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('modulo administrativo') ?? false;
    }

    public function rules(): array
    {
        return [
            'nombre_version' => ['nullable', 'string', 'max:100'],
            'limite_unidades' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'fecha_inicio' => ['nullable', 'date'],
            'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
            'motivo' => ['nullable', 'string', 'max:1000'],
            'origen_id' => ['nullable', 'integer', 'exists:configuracion_precios,id'],
        ];
    }
}
