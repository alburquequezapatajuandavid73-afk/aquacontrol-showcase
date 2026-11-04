<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reparto_lotes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('repartidor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('asignado_por_id')->constrained('users')->restrictOnDelete();
            $table->string('estado', 20)->default('asignado');
            $table->string('vehiculo_placa', 15)->nullable();
            $table->dateTime('asignado_at');
            $table->dateTime('iniciado_at')->nullable();
            $table->dateTime('completado_at')->nullable();
            $table->timestamps();
            $table->index(['repartidor_id', 'estado'], 'reparto_lotes_repartidor_estado_idx');
        });

        Schema::table('deliveries', function (Blueprint $table): void {
            $table->foreignId('reparto_lote_id')
                ->nullable()
                ->after('id')
                ->constrained('reparto_lotes')
                ->nullOnDelete();
            $table->index(['reparto_lote_id', 'estado'], 'deliveries_lote_estado_idx');
        });

        Schema::create('incidencias_reparto', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('delivery_id')->constrained('deliveries')->cascadeOnDelete();
            $table->foreignId('reportado_por_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('pedido_detalle_id')->nullable()->constrained('pedido_detalles')->nullOnDelete();
            $table->string('tipo', 30);
            $table->unsignedInteger('cantidad')->default(0);
            $table->text('observacion')->nullable();
            $table->string('estado', 20)->default('procesada');
            $table->boolean('afecta_inventario')->default(false);
            $table->dateTime('procesada_at')->nullable();
            $table->timestamps();
            $table->index(['delivery_id', 'estado'], 'incidencias_delivery_estado_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incidencias_reparto');
        Schema::table('deliveries', function (Blueprint $table): void {
            $table->dropIndex('deliveries_lote_estado_idx');
            $table->dropConstrainedForeignId('reparto_lote_id');
        });
        Schema::dropIfExists('reparto_lotes');
    }
};
