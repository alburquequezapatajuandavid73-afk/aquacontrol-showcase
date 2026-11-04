<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('inventarios')
            ->whereNotIn('naturaleza', ['ENVASE_NUEVO', 'CONTROL_ENVASE'])
            ->whereNotNull('tipo_envase_id')
            ->update([
                'tipo_envase_id' => null,
                'es_reutilizable' => false,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // La asociación anterior era incoherente y no puede reconstruirse de forma segura.
    }
};
