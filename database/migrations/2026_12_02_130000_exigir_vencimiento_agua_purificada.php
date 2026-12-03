<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * El agua purificada es una materia prima perecedera: toda compra debe informar
 * su vencimiento. Esta migración activa la regla y completa la fecha de los
 * lotes históricos que quedaron sin vencimiento (vida útil de referencia: 7 días).
 */
return new class extends Migration
{
    private const DIAS_VIDA_UTIL = 7;

    public function up(): void
    {
        $ids = DB::table('inventarios')
            ->where('nombre_insumo', 'Agua purificada')
            ->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        DB::table('inventarios')
            ->whereIn('id', $ids)
            ->update(['requiere_vencimiento' => true]);

        DB::table('lotes_inventario')
            ->whereIn('inventario_id', $ids)
            ->whereNull('fecha_vencimiento')
            ->orderBy('id')
            ->get(['id', 'fecha_ingreso'])
            ->each(function (object $lote): void {
                DB::table('lotes_inventario')
                    ->where('id', $lote->id)
                    ->update([
                        'fecha_vencimiento' => Carbon::parse($lote->fecha_ingreso ?? now())
                            ->addDays(self::DIAS_VIDA_UTIL)
                            ->toDateString(),
                    ]);
            });
    }

    public function down(): void
    {
        DB::table('inventarios')
            ->where('nombre_insumo', 'Agua purificada')
            ->update(['requiere_vencimiento' => false]);
    }
};
