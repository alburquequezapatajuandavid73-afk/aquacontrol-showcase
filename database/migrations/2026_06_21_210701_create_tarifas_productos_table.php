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
        Schema::create('tarifas_productos', function (Blueprint $table) {
            $table->id();
            
            // Enlace con la cabecera (Tu versión de tarifas)
            $table->foreignId('configuracion_precio_id')
                  ->constrained('configuracion_precios')
                  ->onDelete('cascade');
            
            // Enlace con el producto real (Asegúrate de que 'productos' coincide con tu tabla real)
            $table->foreignId('producto_id')
                  ->constrained('productos')
                  ->onDelete('cascade');

            // Matriz dinámica de las 4 variantes comerciales por cada producto
            $table->decimal('precio_planta', 8, 2);
            $table->decimal('precio_delivery', 8, 2);
            $table->decimal('precio_mayor_planta', 8, 2);
            $table->decimal('precio_mayor_delivery', 8, 2);

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tarifas_productos');
    }
};