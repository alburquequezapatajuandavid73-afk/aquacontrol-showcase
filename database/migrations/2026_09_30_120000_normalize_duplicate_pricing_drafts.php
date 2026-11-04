<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $borradores = DB::table('configuracion_precios')
            ->where('estado', 'BORRADOR')
            ->orderByDesc('id')
            ->pluck('id');

        if ($borradores->count() <= 1) {
            return;
        }

        DB::table('configuracion_precios')
            ->whereIn('id', $borradores->slice(1)->values())
            ->update([
                'estado' => 'DESCARTADA',
                'activo' => false,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Los borradores duplicados eran ambiguos y no deben recuperarse automáticamente.
    }
};
