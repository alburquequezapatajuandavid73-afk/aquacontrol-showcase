<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Los fondos CONTROL_ENVASE representan custodia física de envases dentro de la
 * planta, no un insumo perecedero. Sus lotes nunca deben vencer.
 *
 * Compras antiguas copiaron la fecha de vencimiento del envase nuevo al lote
 * físico `FISICO-*`, lo que permitió dar de baja por vencimiento envases que en
 * realidad seguían en planta. Esta migración normaliza únicamente los lotes
 * activos (saldo > 0): limpia fechas y los devuelve a DISPONIBLE. Los lotes con
 * saldo cero se conservan intactos como evidencia histórica.
 */
return new class extends Migration
{
    public function up(): void
    {
        $fondos = DB::table('inventarios')
            ->where('naturaleza', 'CONTROL_ENVASE')
            ->pluck('id');

        if ($fondos->isEmpty()) {
            return;
        }

        DB::table('lotes_inventario')
            ->whereIn('inventario_id', $fondos)
            ->where('saldo_actual', '>', 0)
            ->update([
                'fecha_fabricacion' => null,
                'fecha_vencimiento' => null,
                'estado' => 'DISPONIBLE',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // No se restauran fechas históricas: la corrección es unidireccional y
        // no debe reintroducir vencimientos ficticios en la custodia física.
    }
};
