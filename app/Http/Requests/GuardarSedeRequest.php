<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Sede;
use App\Support\ReglaEmpresa;
use Illuminate\Foundation\Http\FormRequest;

final class GuardarSedeRequest extends FormRequest
{
    public function authorize(): bool
    {
        // La definición del territorio se administra desde Empresa; se mantiene
        // compatibilidad con los perfiles que históricamente la gestionaban en Reparto.
        return $this->user()?->can('modulo empresa') === true
            || $this->user()?->can('modulo delivery') === true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'codigo' => strtoupper(trim((string) $this->input('codigo'))),
            'nombre' => trim((string) $this->input('nombre')),
            'direccion' => $this->filled('direccion') ? trim((string) $this->input('direccion')) : null,
            'distrito' => $this->filled('distrito') ? trim((string) $this->input('distrito')) : null,
            'es_principal' => $this->boolean('es_principal'),
        ]);
    }

    public function rules(): array
    {
        /** @var Sede|null $sede */
        $sede = $this->route('sede');

        return [
            'codigo' => ['required', 'string', 'max:30', 'alpha_dash', ReglaEmpresa::unica('sedes', 'codigo')->ignore($sede)],
            'nombre' => ['required', 'string', 'max:120'],
            'direccion' => ['required', 'string', 'max:255'],
            'distrito' => ['required', 'string', 'max:100'],
            'latitud' => ['nullable', 'required_with:longitud', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'required_with:latitud', 'numeric', 'between:-180,180'],
            'es_principal' => ['required', 'boolean'],
            'form_context' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'direccion.required' => 'La dirección de despacho es obligatoria.',
            'distrito.required' => 'El distrito de la sede es obligatorio.',
            'latitud.required_with' => 'Selecciona también la latitud en el mapa.',
            'longitud.required_with' => 'Selecciona también la longitud en el mapa.',
        ];
    }
}
