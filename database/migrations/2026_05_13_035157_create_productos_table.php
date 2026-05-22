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
        Schema::create('productos', function (Blueprint $table) {
            $table->id();
            $table->string('nombreProducto');

            $table->text('descripcion')->nullable();
            $table->decimal('precio', 10, 2);
            $table->boolean('estado')->default(true);
            $table->string('unidad_medida');
            $table->integer('stock_minimo')->default(0);
            $table->integer('stock')->default(0);
            $table->string('tipoProducto');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('productos');
    }
};
