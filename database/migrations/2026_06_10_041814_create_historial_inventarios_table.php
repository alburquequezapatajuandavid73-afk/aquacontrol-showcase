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
        Schema::create('historial_inventarios', function (Blueprint $table) {
            $table->id();
            $table->string('tipo_entidad');
            $table->unsignedBigInteger('entidad_id');
            $table->string('nombre_elemento');

            $table->string('tipo_movimiento');
            // He cambiado 'integer' a 'decimal' para que aceptes números como 1.5
            $table->decimal('cantidad', 10, 2);
            $table->decimal('stock_anterior', 10, 2);
            $table->decimal('stock_posterior', 10, 2);
            $table->string('concepto');

            // Aquí tienes tus precios y el usuario
            $table->decimal('precio_unitario', 10, 2)->default(0);
            $table->decimal('precio_total', 10, 2)->default(0);
            $table->foreignId('user_id')->nullable()->constrained()->onDelete('set null');

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('historial_inventarios');
    }
};
