<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deliveries', function (Blueprint $table): void {
            $table->dropForeign(['pedido_id']);
        });
        Schema::table('deliveries', function (Blueprint $table): void {
            $table->dropUnique(['pedido_id']);
            $table->foreign('pedido_id')->references('id')->on('pedidos')->cascadeOnDelete();
            $table->unsignedInteger('numero_intento')->default(1)->after('pedido_id');
            $table->foreignId('reintento_de_id')->nullable()->after('numero_intento')
                ->constrained('deliveries')->nullOnDelete();
            $table->unique(['pedido_id', 'numero_intento'], 'deliveries_pedido_intento_unique');
        });

        Schema::table('mermas', function (Blueprint $table): void {
            $table->foreignId('inventario_id')->nullable()->change();
            $table->foreignId('producto_id')->nullable()->after('inventario_id')
                ->constrained('productos')->restrictOnDelete();
            $table->foreignId('pedido_id')->nullable()->after('producto_id')
                ->constrained('pedidos')->nullOnDelete();
            $table->foreignId('incidencia_reparto_id')->nullable()->unique()->after('pedido_id')
                ->constrained('incidencias_reparto')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('mermas', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('incidencia_reparto_id');
            $table->dropConstrainedForeignId('pedido_id');
            $table->dropConstrainedForeignId('producto_id');
            $table->foreignId('inventario_id')->nullable(false)->change();
        });

        Schema::table('deliveries', function (Blueprint $table): void {
            $table->dropForeign(['pedido_id']);
        });
        Schema::table('deliveries', function (Blueprint $table): void {
            $table->dropUnique('deliveries_pedido_intento_unique');
            $table->dropConstrainedForeignId('reintento_de_id');
            $table->dropColumn('numero_intento');
            $table->unique('pedido_id');
            $table->foreign('pedido_id')->references('id')->on('pedidos')->cascadeOnDelete();
        });
    }
};
