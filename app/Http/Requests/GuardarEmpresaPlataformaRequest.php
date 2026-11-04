<?php

namespace App\Http\Requests;

use App\Models\Empresa;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class GuardarEmpresaPlataformaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(User::ROL_PLATAFORMA) === true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'codigo' => str((string) $this->input('codigo'))->slug()->toString(),
            'crear_administrador' => $this->boolean('crear_administrador'),
        ]);
    }

    public function rules(): array
    {
        /** @var Empresa|null $empresa */
        $empresa = $this->route('empresa');
        $esAlta = $empresa === null;

        $reglas = [
            'codigo' => ['required', 'string', 'max:40', 'alpha_dash', Rule::unique('empresas', 'codigo')->ignore($empresa)],
            'razon_social' => ['required', 'string', 'max:255'],
            'nombre_comercial' => ['nullable', 'string', 'max:255'],
            'ruc' => ['required', 'digits:11', Rule::unique('empresas', 'ruc')->ignore($empresa)],
            'direccion' => ['required', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'correo' => ['nullable', 'email', 'max:255'],
        ];

        if (! $esAlta) {
            return $reglas;
        }

        return [
            ...$reglas,
            'sucursal.codigo' => ['required', 'string', 'max:30', 'alpha_dash'],
            'sucursal.nombre' => ['required', 'string', 'max:255'],
            'sucursal.direccion' => ['required', 'string', 'max:255'],
            'sucursal.distrito' => ['required', 'string', 'max:100'],
            'crear_administrador' => ['boolean'],
            'administrador.usuario' => ['exclude_unless:crear_administrador,true', 'required', 'string', 'max:255', 'unique:users,usuario'],
            'administrador.email' => ['exclude_unless:crear_administrador,true', 'required', 'email', 'max:255', 'unique:users,email'],
            'administrador.dni' => ['exclude_unless:crear_administrador,true', 'required', 'digits:8', 'unique:users,dni'],
            'administrador.password' => ['exclude_unless:crear_administrador,true', 'required', 'confirmed', Password::defaults()],
        ];
    }

    public function attributes(): array
    {
        return [
            'codigo' => 'código de empresa',
            'sucursal.codigo' => 'código de la sucursal',
            'sucursal.nombre' => 'nombre de la sucursal',
            'sucursal.direccion' => 'dirección de la sucursal',
            'sucursal.distrito' => 'distrito de la sucursal',
            'administrador.usuario' => 'usuario del administrador',
            'administrador.email' => 'correo del administrador',
            'administrador.dni' => 'DNI del administrador',
            'administrador.password' => 'contraseña del administrador',
        ];
    }
}
