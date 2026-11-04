<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Compra;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class GuardarCompraRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (! $this->has('estado_compra')) {
            $this->merge(['estado_compra' => Compra::RECIBIDA]);
        }
    }

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $compra = $this->route('compra');
        $compraId = $compra instanceof Compra ? $compra->id : $compra;

        return [
            'proveedor_id' => ['required', 'exists:proveedores,id'],
            'tipo_comprobante' => ['required', Rule::in(['FACTURA', 'BOLETA', 'GUIA_REMISION'])],
            'serie_numero' => [
                'required', 'string', 'max:40',
                Rule::unique('compras')->where(fn ($query) => $query
                    ->where('proveedor_id', $this->input('proveedor_id'))
                    ->where('tipo_comprobante', $this->input('tipo_comprobante')))
                    ->ignore($compraId),
            ],
            'fecha_compra' => ['required', 'date'],
            'estado_pago' => ['required', Rule::in(['PAGADO', 'CREDITO'])],
            'estado_compra' => ['required', Rule::in([Compra::BORRADOR, Compra::RECIBIDA])],
            'observaciones' => ['nullable', 'string', 'max:1000'],
            'igv' => ['nullable', 'numeric', 'min:0'],
            'detalles' => ['required', 'array', 'min:1', 'max:100'],
            'detalles.*.inventario_id' => ['required', 'integer', 'distinct', 'exists:inventarios,id'],
            'detalles.*.cantidad' => ['required', 'numeric', 'gt:0'],
            'detalles.*.costo_total' => ['nullable', 'numeric', 'min:0', 'required_without:detalles.*.costo_unitario'],
            // Compatibilidad temporal con formularios o integraciones anteriores.
            'detalles.*.costo_unitario' => ['nullable', 'numeric', 'min:0', 'required_without:detalles.*.costo_total'],
            'detalles.*.codigo_lote' => ['nullable', 'string', 'max:80'],
            'detalles.*.fecha_fabricacion' => ['nullable', 'date'],
            'detalles.*.fecha_vencimiento' => ['nullable', 'date', 'after_or_equal:today', 'after_or_equal:detalles.*.fecha_fabricacion'],
        ];
    }

    public function messages(): array
    {
        return [
            'serie_numero.unique' => 'El comprobante ya fue registrado para este proveedor.',
            'detalles.*.inventario_id.distinct' => 'Un insumo no puede repetirse dentro de la misma compra.',
            'detalles.*.costo_total.required_without' => 'Ingresa el costo total de cada línea de compra.',
            'detalles.*.costo_unitario.required_without' => 'Cada línea debe incluir su costo total o costo unitario.',
            'detalles.*.fecha_vencimiento.after_or_equal' => 'El vencimiento no puede ser anterior a la fabricación.',
        ];
    }
}
