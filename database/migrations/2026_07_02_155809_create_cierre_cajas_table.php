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
    Schema::create('cierre_cajas', function (Blueprint $table) {
        $table->id();
        $table->date('fecha_cierre');
        $table->string('turno'); // 'mañana', 'tarde', 'completo'
        $table->decimal('total_efectivo', 10, 2)->default(0.00);
        $table->decimal('total_yape_plin', 10, 2)->default(0.00);
        $table->decimal('total_transferencia', 10, 2)->default(0.00);
        $table->decimal('total_credito', 10, 2)->default(0.00); // <-- NUEVA COLUMNA
        $table->decimal('total_sistema', 10, 2); // Suma bruta de TODO
        $table->decimal('total_real_entregado', 10, 2); // Lo que el operario cuenta a mano
        $table->decimal('descuadrado', 10, 2); // Diferencia
        $table->text('observaciones')->nullable();
        $table->foreignId('user_id')->constrained('users');
        $table->timestamps();
    });

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cierre_cajas');
    }
};
