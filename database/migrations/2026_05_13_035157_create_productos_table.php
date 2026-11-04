<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('productos', function (Blueprint $table) {
            $table->id();
            $table->string('nombreProducto');
            $table->text('descripcion')->nullable();
            $table->boolean('estado')->default(true);
            $table->string('unidad_medida');
            $table->integer('stock_minimo')->default(0);
            $table->integer('stock')->default(0);
            $table->string('tipoProducto');
            $table->boolean('incluye_envase')->default(false);
            
            // NUEVOS CAMPOS AGREGADOS:
            $table->foreignId('categoria_id')->nullable()->constrained('categorias')->nullOnDelete();
            $table->string('imagen')->nullable(); // Ruta o URL de la imagen del producto

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('productos');
    }
};