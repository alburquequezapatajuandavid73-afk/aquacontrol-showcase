<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receta_producto', function (Blueprint $table) {
            $table->id();
            
            // Relación con tu tabla de productos comercializables
            $table->foreignId('producto_id')->constrained('productos')->onDelete('cascade');

            // Relación con tu tabla de inventarios (que actúa como tus insumos)
            $table->foreignId('insumo_id')->constrained('inventarios')->onDelete('cascade');

            // Cambiado a decimal para admitir litros, kilos o fracciones (Ej: 20.00 litros de agua)
            $table->decimal('cantidad_consumida', 10, 2)->default(1.00);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receta_producto');
    }
};