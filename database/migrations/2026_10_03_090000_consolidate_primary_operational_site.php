<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sedes') || ! Schema::hasTable('users')) {
            return;
        }

        DB::transaction(function (): void {
            $sedes = DB::table('sedes')->orderBy('id')->lockForUpdate()->get(['id', 'activo', 'es_principal']);
            if ($sedes->isEmpty()) {
                return;
            }

            $principal = $sedes->first(fn (object $sede): bool => (bool) $sede->activo && (bool) $sede->es_principal)
                ?? $sedes->first(fn (object $sede): bool => (bool) $sede->activo)
                ?? $sedes->first();

            DB::table('sedes')->where('id', '!=', $principal->id)->update(['es_principal' => false]);
            DB::table('sedes')->where('id', $principal->id)->update([
                'activo' => true,
                'es_principal' => true,
            ]);

            // Decisión de puesta en marcha: los usuarios ya existentes parten de la sede principal.
            DB::table('users')->update([
                'sede_id' => $principal->id,
                'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        // Consolidación de datos deliberadamente irreversible: no se pierde la sede operativa
        // de los usuarios al revertir despliegues posteriores.
    }
};
