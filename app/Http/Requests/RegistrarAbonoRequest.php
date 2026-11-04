<?php

namespace App\Http\Requests;

use App\Support\MetodoPago;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegistrarAbonoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $opcion = strtoupper(trim((string) $this->input('metodo_pago')));
        $pago = in_array($opcion, ['EFECTIVO', 'YAPE', 'PLIN', 'TRANSFERENCIA'], true)
            ? MetodoPago::desdeOpcion($opcion)
            : ['metodo_pago' => 'NO_PERMITIDO', 'pasarela_pago' => null];

        $this->merge([
            ...$pago,
            'nro_operacion' => MetodoPago::normalizarReferencia($this->input('nro_operacion')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'monto' => ['required', 'numeric', 'gt:0'],
            'metodo_pago' => ['required', Rule::in([
                MetodoPago::EFECTIVO,
                MetodoPago::BILLETERA_DIGITAL,
                MetodoPago::TRANSFERENCIA,
            ])],
            'pasarela_pago' => ['nullable', Rule::requiredIf(fn (): bool => $this->input('metodo_pago') === MetodoPago::BILLETERA_DIGITAL), Rule::in([MetodoPago::YAPE, MetodoPago::PLIN])],
            'nro_operacion' => [
                'nullable',
                'string',
                'min:3',
                'max:32',
                'regex:/^[A-Z0-9-]+$/',
                Rule::requiredIf(fn (): bool => $this->input('metodo_pago') !== MetodoPago::EFECTIVO),
                Rule::prohibitedIf(fn (): bool => $this->input('metodo_pago') === MetodoPago::EFECTIVO),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'monto.gt' => 'El monto del abono debe ser mayor que cero.',
            'metodo_pago.in' => 'Selecciona una forma de pago válida.',
            'nro_operacion.required' => 'El número de operación o referencia es obligatorio para cobros digitales.',
            'nro_operacion.regex' => 'El número de operación solo puede contener letras, números y guiones.',
        ];
    }
}
