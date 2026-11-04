<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Proveedor;
use App\Support\ReglaEmpresa;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class GuardarProveedorRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (! $this->has('estado') && $this->route('proveedor') === null) {
            $this->merge(['estado' => true]);
        }
    }

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $proveedor = $this->route('proveedor');
        $proveedorId = $proveedor instanceof Proveedor ? $proveedor->id : $proveedor;

        return [
            'ruc_dni' => ['required', 'regex:/^(?:\d{8}|\d{11})$/', ReglaEmpresa::unica('proveedores', 'ruc_dni')->ignore($proveedorId)],
            'razon_social' => ['required', 'string', 'max:255'],
            'direccion' => ['nullable', 'string', 'max:500'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'categoria_insumo' => ['required', Rule::in(['materia_prima', 'envases', 'empaques', 'limpieza', 'epp', 'mantenimiento', 'administrativo', 'mixto'])],
            'estado' => ['nullable', 'boolean'],
            'insumos' => ['nullable', 'array'],
            'insumos.*' => ['integer', 'distinct', 'exists:inventarios,id'],
        ];
    }
}
