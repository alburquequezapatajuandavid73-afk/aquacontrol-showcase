<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('categorias_insumo')->updateOrInsert(
            ['codigo' => 'AGUA_TRATAMIENTO'],
            [
                'nombre' => 'Agua y tratamiento',
                'descripcion' => 'Agua cruda, medios filtrantes e insumos asociados al tratamiento y purificación.',
                'permite_receta' => true,
                'activo' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );
    }

    public function down(): void
    {
        $categoria = DB::table('categorias_insumo')->where('codigo', 'AGUA_TRATAMIENTO')->first();
        if ($categoria && ! DB::table('inventarios')->where('categoria_insumo_id', $categoria->id)->exists()) {
            DB::table('categorias_insumo')->where('id', $categoria->id)->delete();
        }
    }
};
