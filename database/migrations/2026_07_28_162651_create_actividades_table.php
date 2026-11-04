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
        Schema::create('actividades', function (Blueprint $table) {
            $table->id();
            $table->string('tipo'); // ej: 'cliente', 'venta', 'stock', 'produccion', 'cierre_caja'
            $table->string('titulo'); // ej: 'Nuevo cliente registrado'
            $table->text('descripcion'); // ej: 'Juan Pérez se unió al sistema'
            $table->foreignId('user_id')->nullable()->constrained()->onDelete('cascade');
            $table->timestamps(); // Genera created_at para calcular "Hace 2 minutos" y filtrar por día
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('actividades');
    }
};
