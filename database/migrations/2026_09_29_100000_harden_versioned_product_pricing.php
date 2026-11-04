<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicados = DB::table('tarifas_productos')
            ->select('configuracion_precio_id', 'producto_id', DB::raw('COUNT(*) AS total'))
            ->groupBy('configuracion_precio_id', 'producto_id')
            ->having('total', '>', 1)
            ->exists();

        if ($duplicados) {
            throw new RuntimeException('Existen productos duplicados dentro de una misma tarifa. Corrígelos antes de migrar.');
        }

        Schema::table('configuracion_precios', function (Blueprint $table): void {
            $table->string('estado', 20)->default('BORRADOR')->after('activo')->index();
            $table->foreignId('origen_id')->nullable()->after('estado')->constrained('configuracion_precios')->nullOnDelete();
            $table->foreignId('creado_por_id')->nullable()->after('origen_id')->constrained('users')->nullOnDelete();
            $table->foreignId('publicado_por_id')->nullable()->after('creado_por_id')->constrained('users')->nullOnDelete();
            $table->text('motivo')->nullable()->after('fecha_fin');
            $table->dateTime('publicado_at')->nullable()->after('motivo')->index();
        });

        DB::table('configuracion_precios')->where('activo', true)->update([
            'estado' => 'ACTIVA',
            'publicado_at' => DB::raw('updated_at'),
        ]);
        DB::table('configuracion_precios')->where('activo', false)->update([
            'estado' => 'HISTORICA',
            'publicado_at' => DB::raw('updated_at'),
        ]);

        Schema::table('tarifas_productos', function (Blueprint $table): void {
            $table->decimal('precio_planta', 10, 2)->nullable()->change();
            $table->decimal('precio_delivery', 10, 2)->nullable()->change();
            $table->decimal('precio_mayor_planta', 10, 2)->nullable()->change();
            $table->decimal('precio_mayor_delivery', 10, 2)->nullable()->change();
            $table->string('producto_nombre', 255)->nullable()->after('producto_id');
            $table->unique(['configuracion_precio_id', 'producto_id'], 'tarifa_producto_version_unique');
        });

        DB::table('tarifas_productos')
            ->join('productos', 'productos.id', '=', 'tarifas_productos.producto_id')
            ->select('tarifas_productos.id', 'productos.nombreProducto')
            ->orderBy('tarifas_productos.id')
            ->each(fn (object $fila) => DB::table('tarifas_productos')
                ->where('id', $fila->id)
                ->update(['producto_nombre' => $fila->nombreProducto]));
    }

    public function down(): void
    {
        DB::table('tarifas_productos')->whereNull('precio_planta')->update(['precio_planta' => 0]);
        DB::table('tarifas_productos')->whereNull('precio_delivery')->update(['precio_delivery' => 0]);
        DB::table('tarifas_productos')->whereNull('precio_mayor_planta')->update(['precio_mayor_planta' => 0]);
        DB::table('tarifas_productos')->whereNull('precio_mayor_delivery')->update(['precio_mayor_delivery' => 0]);

        Schema::table('tarifas_productos', function (Blueprint $table): void {
            $table->dropUnique('tarifa_producto_version_unique');
            $table->dropColumn('producto_nombre');
            $table->decimal('precio_planta', 8, 2)->nullable(false)->change();
            $table->decimal('precio_delivery', 8, 2)->nullable(false)->change();
            $table->decimal('precio_mayor_planta', 8, 2)->nullable(false)->change();
            $table->decimal('precio_mayor_delivery', 8, 2)->nullable(false)->change();
        });

        Schema::table('configuracion_precios', function (Blueprint $table): void {
            $table->dropForeign(['origen_id']);
            $table->dropForeign(['creado_por_id']);
            $table->dropForeign(['publicado_por_id']);
            $table->dropColumn(['estado', 'origen_id', 'creado_por_id', 'publicado_por_id', 'motivo', 'publicado_at']);
        });
    }
};
