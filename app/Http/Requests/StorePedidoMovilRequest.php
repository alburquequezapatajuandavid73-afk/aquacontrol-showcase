<?php

namespace App\Http\Requests;

use App\Support\FormatoComprobante;
use App\Support\MetodoPago;
use App\Support\TipoComprobante;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StorePedidoMovilRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $productos = collect($this->input('productos', []))
            ->map(function ($linea): array {
                $linea = is_array($linea) ? $linea : [];
                $linea['producto_id'] = $linea['producto_id'] ?? $linea['id'] ?? null;
                unset($linea['id']);

                return $linea;
            })
            ->values()
            ->all();

        $opcionPago = strtoupper(trim((string) $this->input('metodo_pago')));
        $pago = in_array($opcionPago, ['EFECTIVO', 'YAPE', 'PLIN', 'TRANSFERENCIA'], true)
            ? MetodoPago::desdeOpcion($opcionPago)
            : ['metodo_pago' => 'NO_PERMITIDO', 'pasarela_pago' => null];

        $this->merge([
            ...$pago,
            'tipo_comprobante' => TipoComprobante::normalizar($this->input('tipo_comprobante', TipoComprobante::NOTA_VENTA)),
            'formato_comprobante' => FormatoComprobante::normalizar($this->input('formato_comprobante', FormatoComprobante::TICKET_80MM)),
            'nro_operacion' => MetodoPago::normalizarReferencia($this->input('nro_operacion')),
            'productos' => $productos,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'metodo_pago' => ['required', Rule::in([
                MetodoPago::EFECTIVO,
                MetodoPago::BILLETERA_DIGITAL,
                MetodoPago::TRANSFERENCIA,
            ])],
            'pasarela_pago' => [
                'nullable',
                Rule::requiredIf(fn (): bool => $this->input('metodo_pago') === MetodoPago::BILLETERA_DIGITAL),
                Rule::in([MetodoPago::YAPE, MetodoPago::PLIN]),
            ],
            'nro_operacion' => [
                'nullable',
                'string',
                'min:3',
                'max:32',
                'regex:/^[A-Z0-9-]+$/',
                Rule::requiredIf(fn (): bool => $this->input('metodo_pago') !== MetodoPago::EFECTIVO),
                Rule::prohibitedIf(fn (): bool => $this->input('metodo_pago') === MetodoPago::EFECTIVO),
            ],
            'comprobante_pago' => [
                'nullable',
                'file',
                'image',
                'mimes:jpeg,png,jpg,webp',
                'max:5120',
                Rule::requiredIf(fn (): bool => $this->input('metodo_pago') !== MetodoPago::EFECTIVO),
                Rule::prohibitedIf(fn (): bool => $this->input('metodo_pago') === MetodoPago::EFECTIVO),
            ],
            'tipo_comprobante' => ['required', Rule::in(TipoComprobante::habilitados())],
            'formato_comprobante' => ['required', Rule::in(FormatoComprobante::habilitados())],
            'cliente_direccion_id' => [
                'nullable',
                'integer',
                Rule::exists('cliente_direcciones', 'id')->where(fn ($query) => $query
                    ->where('cliente_id', $this->user()?->getKey())
                    ->where('activo', true)),
            ],
            'direccion_envio' => ['required_without:cliente_direccion_id', 'nullable', 'string', 'max:500'],
            'referencia_entrega' => ['nullable', 'string', 'max:500'],
            'nota_adicional' => ['nullable', 'string', 'max:1000'],
            'zona_reparto_id' => ['nullable', 'integer', Rule::exists('zonas_reparto', 'id')->where('activo', true)],
            'distrito_entrega' => ['nullable', 'string', 'max:100'],
            'sector_entrega' => ['nullable', 'string', 'max:150'],
            'latitud_entrega' => ['nullable', 'numeric', 'between:-90,90'],
            'longitud_entrega' => ['nullable', 'numeric', 'between:-180,180'],
            'productos' => ['required', 'array', 'min:1'],
            'productos.*.producto_id' => ['required', 'integer', 'distinct', 'exists:productos,id'],
            'productos.*.cantidad' => ['required', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'metodo_pago.in' => 'La app móvil solo admite Efectivo, Yape, Plin o Transferencia.',
            'tipo_comprobante.in' => 'Por ahora solo está disponible la Nota de venta interna.',
            'formato_comprobante.in' => 'Por ahora solo está disponible el formato Ticket térmico 80 mm.',
            'pasarela_pago.required' => 'Selecciona Yape o Plin como billetera digital.',
            'nro_operacion.required' => 'El número de operación o referencia es obligatorio para pagos digitales.',
            'nro_operacion.prohibited' => 'El pago en efectivo no debe incluir número de operación.',
            'nro_operacion.regex' => 'El número de operación solo puede contener letras, números y guiones.',
            'nro_operacion.min' => 'El número de operación debe tener al menos 3 caracteres.',
            'nro_operacion.max' => 'El número de operación no puede superar los 32 caracteres.',
            'comprobante_pago.required' => 'Adjunta la captura del pago para continuar con un medio digital.',
            'comprobante_pago.image' => 'La evidencia de pago debe ser una imagen válida.',
            'comprobante_pago.mimes' => 'La evidencia debe estar en formato JPG, PNG o WebP.',
            'comprobante_pago.max' => 'La evidencia de pago no puede superar los 5 MB.',
            'comprobante_pago.prohibited' => 'El pago en efectivo no debe incluir una evidencia digital.',
        ];
    }
}
