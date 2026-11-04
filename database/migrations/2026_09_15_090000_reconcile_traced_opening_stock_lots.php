<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('inventarios') || ! Schema::hasTable('lotes_inventario')) {
            return;
        }

        DB::transaction(function (): void {
            $inventarios = DB::table('inventarios')->orderBy('id')->lockForUpdate()->get();

            foreach ($inventarios as $inventario) {
                $saldoLotes = (float) DB::table('lotes_inventario')
                    ->where('inventario_id', $inventario->id)
                    ->where('saldo_actual', '>', 0)
                    ->sum('saldo_actual');
                $diferencia = round((float) $inventario->stock_actual - $saldoLotes, 3);

                if ($diferencia < -0.0001) {
                    throw new RuntimeException(
                        "No se puede conciliar {$inventario->nombre_insumo}: los lotes superan el stock agregado.",
                    );
                }
                if ($diferencia <= 0.0001) {
                    continue;
                }

                $tieneKardex = DB::table('historial_inventarios')
                    ->where('tipo_entidad', 'insumo')
                    ->where('entidad_id', $inventario->id)
                    ->where('stock_posterior', '>=', $inventario->stock_actual)
                    ->exists();

                if (! $tieneKardex) {
                    throw new RuntimeException(
                        "No se puede crear lote de conciliación para {$inventario->nombre_insumo}: falta el asiento Kardex de origen.",
                    );
                }

                DB::table('lotes_inventario')->insert([
                    'inventario_id' => $inventario->id,
                    'codigo_lote' => 'CONCILIACION-KARDEX-'.$inventario->id.'-20260915',
                    'fecha_ingreso' => now()->toDateString(),
                    'cantidad_inicial' => $diferencia,
                    'saldo_actual' => $diferencia,
                    'costo_unitario' => 0,
                    'estado' => 'DISPONIBLE',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }, 3);
    }

    public function down(): void
    {
        // La conciliación representa stock ya asentado en Kardex y no se elimina automáticamente.
    }
};
