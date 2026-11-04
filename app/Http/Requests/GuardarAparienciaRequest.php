<?php

namespace App\Http\Requests;

use App\Services\AparienciaService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Una capa de apariencia. Los colores marcados como "heredar" y las opciones vacías
 * se guardan como nulos para seguir a la capa superior.
 */
class GuardarAparienciaRequest extends FormRequest
{
    public const COLORES = ['color_primario', 'color_acento', 'color_menu'];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $apariencia = (array) $this->input('apariencia', []);
        foreach (self::COLORES as $color) {
            if ($this->boolean("heredar.{$color}")) {
                $apariencia[$color] = null;
            }
        }

        $this->merge(['apariencia' => $apariencia]);
    }

    public function rules(): array
    {
        $hex = ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'];

        return [
            'apariencia.color_primario' => $hex,
            'apariencia.color_acento' => $hex,
            'apariencia.color_menu' => $hex,
            'apariencia.modo' => ['nullable', Rule::in(array_keys(AparienciaService::MODOS))],
            'apariencia.tipografia' => ['nullable', Rule::in(AparienciaService::TIPOGRAFIAS)],
            'apariencia.bordes' => ['nullable', Rule::in(array_keys(AparienciaService::BORDES))],
        ];
    }

    public function attributes(): array
    {
        return [
            'apariencia.color_primario' => 'color principal',
            'apariencia.color_acento' => 'color de acento',
            'apariencia.color_menu' => 'color del menú',
            'apariencia.modo' => 'modo',
            'apariencia.tipografia' => 'tipografía',
            'apariencia.bordes' => 'estilo de bordes',
        ];
    }

    /** Solo lo que esta capa personaliza; null si la capa sigue por completo a la superior. */
    public function capa(): ?array
    {
        $capa = array_filter($this->validated('apariencia') ?? [], fn ($valor) => $valor !== null && $valor !== '');

        return $capa === [] ? null : array_map(fn ($valor) => is_string($valor) && str_starts_with($valor, '#') ? strtolower($valor) : $valor, $capa);
    }
}
