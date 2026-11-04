<?php

namespace Database\Seeders;

use App\Models\Cliente;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class ClienteSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Cliente Persona Natural
        $documentoPersona = '45781234';
        
        Cliente::updateOrCreate(['documento' => $documentoPersona], [
            'tipo_cliente'             => 'Persona',
            'nombre'                   => 'Juan Carlos Pérez Mendoza',
            'telefono'                 => '987654321',
            'email'                    => 'juan.perez@email.com',
            'password'                 => Hash::make($documentoPersona), // 👈 Contraseña igual a su DNI
            'direccion'                => 'Av. Los Próceres 456, Int. 302 - Santiago de Surco',
            'referencia'               => 'Derecha de la I.E Esther carso',
            'condicion_pago'           => 'Contado',
            'comprobante_predeterminado' => 'Boleta',
            'observaciones'            => 'Cliente residencial frecuente. Dejar los bidones en recepción si no se encuentra.',
            'estado'                   => 1,
        ]);

        // 2. Cliente Empresa
        $documentoEmpresa = '20123456789';

        Cliente::updateOrCreate(['documento' => $documentoEmpresa], [
            'tipo_cliente'             => 'Empresa',
            'nombre'                   => 'Corporación Alimentos & Bebidas S.A.C.',
            'telefono'                 => '014456789',
            'email'                    => 'logistica@corp-alimentos.com',
            'password'                 => Hash::make($documentoEmpresa), // 👈 Contraseña igual a su RUC
            'direccion'                => 'Calle Las Camelias 820, Piso 5 - San Isidro',
            'referencia'               => 'Al frente del colegio nacional',
            'condicion_pago'           => 'Mensual',
            'comprobante_predeterminado' => 'Factura',
            'observaciones'            => 'Corte de facturación los días 25 de cada mes. Solicita siempre orden de compra interna.',
            'estado'                   => 1,
        ]);
    }
}
