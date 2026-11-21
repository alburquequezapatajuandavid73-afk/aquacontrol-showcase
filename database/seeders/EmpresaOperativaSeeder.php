<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Empresa;
use App\Services\AprovisionamientoEmpresaService;
use App\Support\EmpresaActual;
use Illuminate\Database\Seeder;

final class EmpresaOperativaSeeder extends Seeder
{
    public function run(): void
    {
        // La migración multiempresa crea la empresa principal; aquí se completan sus datos de demostración.
        Empresa::updateOrCreate(['id' => 1], [
            'codigo' => 'aquacontrol',
            'razon_social' => 'Planta de Tratamiento de Agua Potable S.A.C.',
            'nombre_comercial' => 'AquaControl PTAP',
            'ruc' => '20123456789',
            'direccion' => 'Av. Industrial 123 - Planta de Producción',
            'telefono' => '987654321',
            'correo' => 'operaciones@aquacontrol.local',
            'serie_nota_venta' => 'NV01',
            'serie_boleta' => 'B001',
            'serie_factura' => 'F001',
            'mensaje_ticket' => 'Gracias por su preferencia.',
        ]);

        // Catálogo técnico base (categorías de insumo y tipos de envase) para
        // que la empresa quede operable apenas termina el sembrado. No se crea
        // el fondo de envases en planta: los seeders no fabrican inventario y
        // esos registros nacen bajo demanda en la primera operación.
        app(EmpresaActual::class)->ejecutarComo(1, function (): void {
            app(AprovisionamientoEmpresaService::class)->asegurarCatalogoBase(incluirFondoEnvases: false);
        });
    }
}
