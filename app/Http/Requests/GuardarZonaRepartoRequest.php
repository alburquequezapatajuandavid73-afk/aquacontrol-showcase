<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\ZonaReparto;
use App\Support\ReglaEmpresa;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class GuardarZonaRepartoRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Las zonas se definen junto a la sucursal en el módulo Empresa; se conserva
        // el acceso para los perfiles que las gestionaban desde Reparto.
        return $this->user()?->can('modulo empresa') === true
            || $this->user()?->can('modulo delivery') === true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'codigo' => strtoupper(trim((string) $this->input('codigo'))),
            'nombre' => trim((string) $this->input('nombre')),
            'distrito' => trim((string) $this->input('distrito')),
            'sector' => trim((string) $this->input('sector')),
            'prioridad_operativa' => strtoupper(trim((string) $this->input('prioridad_operativa', 'NORMAL'))),
            'radio_cobertura_km' => $this->filled('radio_cobertura_km') ? $this->input('radio_cobertura_km') : null,
        ]);
    }

    public function rules(): array
    {
        /** @var ZonaReparto|null $zona */
        $zona = $this->route('zona');

        return [
            'sede_id' => ['required', 'integer', ReglaEmpresa::existe('sedes', 'id')->where('activo', true)],
            'codigo' => ['required', 'string', 'max:40', 'alpha_dash', ReglaEmpresa::unica('zonas_reparto', 'codigo')->ignore($zona)],
            'nombre' => [
                'required', 'string', 'max:120',
                Rule::unique('zonas_reparto', 'nombre')
                    ->where('sede_id', $this->integer('sede_id'))
                    ->ignore($zona),
            ],
            'distrito' => ['required', 'string', 'max:100'],
            'sector' => ['required', 'string', 'max:150'],
            'prioridad_operativa' => ['required', Rule::in(['ALTA', 'NORMAL', 'BAJA'])],
            'latitud' => ['nullable', 'required_with:longitud', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'required_with:latitud', 'numeric', 'between:-180,180'],
            'radio_cobertura_km' => ['nullable', 'numeric', 'min:0.10', 'max:100'],
            'form_context' => ['nullable', 'string'],
        ];
    }
}
