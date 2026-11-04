<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lotes_inventario') || ! Schema::hasTable('historial_inventarios')) {
            return;
        }

        DB::transaction(function (): void {
            $planta = DB::table('inventarios')->where('slug', 'envases_planta')->lockForUpdate()->first();
            if (! $planta) {
                return;
            }

            $origenes = DB::table('inventarios')
                ->whereIn('slug', ['envase_nuevo_20l', 'envases_nuevos'])
                ->where('stock_actual', '>', 0)
                ->lockForUpdate()
                ->get();

            foreach ($origenes as $origen) {
                $cantidad = (float) $origen->stock_actual;
                $costo = (float) ($origen->precio_unitario ?? 0);
                DB::table('historial_inventarios')->insert([
                    'lote_codigo' => 'NORMALIZACION-ENVASES-20260914',
                    'tipo_entidad' => 'insumo',
                    'entidad_id' => $origen->id,
                    'nombre_elemento' => $origen->nombre_insumo,
                    'tipo_movimiento' => 'ajuste',
                    'cantidad' => $cantidad,
                    'precio_unitario' => $costo,
                    'precio_total' => round($cantidad * $costo, 2),
                    'stock_anterior' => $cantidad,
                    'stock_posterior' => 0,
                    'concepto' => 'Normalización de doble conteo histórico; el saldo físico permanece en envases_planta',
                    'user_id' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('lotes_inventario')
                    ->where('inventario_id', $origen->id)
                    ->where('saldo_actual', '>', 0)
                    ->update(['saldo_actual' => 0, 'estado' => 'ANULADO', 'updated_at' => now()]);
                DB::table('inventarios')->where('id', $origen->id)->update([
                    'stock_actual' => 0,
                    'precio_unitario' => 0,
                    'updated_at' => now(),
                ]);
            }
        }, 3);
    }

    public function down(): void
    {
        // La normalización evita reintroducir un activo duplicado; no se revierte automáticamente.
    }
};
