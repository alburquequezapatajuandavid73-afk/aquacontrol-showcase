<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $huerfanos = DB::table('inventarios')
            ->where('naturaleza', 'CONTROL_ENVASE')
            ->where('stock_actual', 0)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('lotes_inventario')->whereColumn('lotes_inventario.inventario_id', 'inventarios.id'))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('receta_producto')->whereColumn('receta_producto.insumo_id', 'inventarios.id'))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('proveedor_inventario')->whereColumn('proveedor_inventario.inventario_id', 'inventarios.id'))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('historial_inventarios')
                ->where('tipo_entidad', 'inventario')
                ->whereColumn('historial_inventarios.entidad_id', 'inventarios.id'))
            ->pluck('id');

        if ($huerfanos->isNotEmpty()) {
            DB::table('inventarios')->whereIn('id', $huerfanos)->delete();
        }
    }

    public function down(): void
    {
        // Un fondo técnico se recrea al registrar la primera operación real del envase.
    }
};
