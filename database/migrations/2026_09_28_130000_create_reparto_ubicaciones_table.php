<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reparto_ubicaciones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reparto_lote_id')->constrained('reparto_lotes')->restrictOnDelete();
            $table->foreignId('repartidor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('pedido_id')->nullable()->constrained('pedidos')->nullOnDelete();
            $table->string('tipo', 25);
            $table->decimal('latitud', 10, 7);
            $table->decimal('longitud', 10, 7);
            $table->decimal('precision_metros', 8, 2)->nullable();
            $table->decimal('velocidad_mps', 8, 2)->nullable();
            $table->unsignedTinyInteger('bateria_porcentaje')->nullable();
            $table->timestamp('capturado_at');
            $table->timestamp('recibido_at');
            $table->timestamps();

            $table->index(['reparto_lote_id', 'capturado_at'], 'reparto_ubicaciones_lote_fecha_idx');
            $table->index(['repartidor_id', 'capturado_at'], 'reparto_ubicaciones_repartidor_fecha_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reparto_ubicaciones');
    }
};
