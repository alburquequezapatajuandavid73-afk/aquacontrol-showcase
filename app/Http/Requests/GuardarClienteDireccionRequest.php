<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\ClienteDireccion;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class GuardarClienteDireccionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'alias' => trim((string) $this->input('alias')),
            'direccion' => trim((string) $this->input('direccion')),
            'referencia' => filled($this->input('referencia')) ? trim((string) $this->input('referencia')) : null,
            'zona_sugerida' => filled($this->input('zona_sugerida')) ? trim((string) $this->input('zona_sugerida')) : null,
            'ubicacion_fuente' => filled($this->input('ubicacion_fuente'))
                ? strtoupper(trim((string) $this->input('ubicacion_fuente')))
                : null,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'alias' => ['required', 'string', 'max:50'],
            'direccion' => ['required', 'string', 'max:500'],
            'referencia' => ['nullable', 'string', 'max:500'],
            'zona_reparto_id' => ['nullable', 'integer', Rule::exists('zonas_reparto', 'id')->where('activo', true)],
            'zona_sugerida' => ['nullable', 'required_without:zona_reparto_id', 'string', 'max:150'],
            'latitud' => ['nullable', 'required_with:longitud', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'required_with:latitud', 'numeric', 'between:-180,180'],
            'precision_metros' => [
                'nullable',
                Rule::prohibitedIf(fn (): bool => ! $this->filled('latitud') || ! $this->filled('longitud')),
                'numeric', 'min:0', 'max:100000',
            ],
            'ubicacion_fuente' => [
                'nullable',
                Rule::prohibitedIf(fn (): bool => ! $this->filled('latitud') || ! $this->filled('longitud')),
                Rule::in([ClienteDireccion::FUENTE_GPS, ClienteDireccion::FUENTE_MAPA]),
            ],
            'ubicacion_capturada_at' => [
                'bail', 'nullable',
                Rule::prohibitedIf(fn (): bool => ! $this->filled('latitud') || ! $this->filled('longitud')),
                'date',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (CarbonImmutable::parse((string) $value)->isAfter(now()->addMinutes(5))) {
                        $fail('La fecha de captura de la ubicación no puede estar en el futuro.');
                    }
                },
            ],
            'es_predeterminada' => ['nullable', 'boolean'],
        ];
    }
}
