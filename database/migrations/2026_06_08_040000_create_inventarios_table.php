<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('inventarios', function (Blueprint $table) {
            $table->id();
            $table->string('nombre_insumo');
            $table->string('slug')->nullable()->unique(); // 👈 FALTABA ESTA LÍNEA
            $table->string('unidad_medida');
            $table->boolean('es_reutilizable')->default(false);
            $table->integer('stock_actual')->default(0);
            $table->decimal('precio_unitario', 10, 2)->default(0);
            $table->integer('stock_minimo_alerta')->default(50);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventarios');
    }
};
