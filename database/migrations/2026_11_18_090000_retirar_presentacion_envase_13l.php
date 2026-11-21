<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Retira la presentación de 13 L que las instalaciones anteriores sembraban por
 * defecto. Solo se elimina cuando no tiene referencias: si la empresa ya operó
 * con ella, se conserva intacta para no romper inventarios, productos,
 * movimientos ni saldos de clientes.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tipos = DB::table('tipos_envase')
            ->where('codigo', 'BIDON_13L')
            ->pluck('id');

        foreach ($tipos as $tipoId) {
            $enUso = DB::table('inventarios')->where('tipo_envase_id', $tipoId)->exists()
                || DB::table('productos')->where('tipo_envase_id', $tipoId)->exists()
                || DB::table('movimientos_envases')->where('tipo_envase_id', $tipoId)->exists()
                || DB::table('cliente_envases')->where('tipo_envase_id', $tipoId)->exists();

            if (! $enUso) {
                DB::table('tipos_envase')->where('id', $tipoId)->delete();
            }
        }
    }

    public function down(): void
    {
        // Limpieza de datos históricos: no se recrea la presentación retirada.
    }
};
