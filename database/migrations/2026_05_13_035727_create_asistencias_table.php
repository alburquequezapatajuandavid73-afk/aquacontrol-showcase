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
        Schema::create('asistencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->date('fecha'); // Para saber a qué día corresponde la jornada
            $table->timestamp('hora_ingreso')->nullable(); // Hora exacta en tiempo real al hacer clic
            $table->timestamp('hora_salida')->nullable();  // Hora exacta en tiempo real al salir
            $table->enum('estado', ['presente', 'tardanza', 'falta', 'permiso'])->default('falta');
            $table->unsignedBigInteger('registrado_por')->nullable(); // Quién dio el visto bueno o null si fue el propio sistema/huella
            $table->text('observacion')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('asistencias');
    }
};