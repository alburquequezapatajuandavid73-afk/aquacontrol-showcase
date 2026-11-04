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
        Schema::create('mermas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');

            // 🔗 Relación con tu tabla de inventarios (insumos)
            $table->foreignId('inventario_id')->constrained('inventarios')->onDelete('cascade');

            $table->integer('cantidad');

            // Clasificación
            $table->enum('categoria', ['insumo', 'proceso', 'calidad']);
            $table->string('motivo'); // ej: "Tapas dañadas", "Agua contaminada"
            $table->string('etapa_proceso')->nullable(); // ej: "Soplado", "Llenado"

            $table->text('observaciones')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mermas');
    }
};
