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
        Schema::create('configuracion_precios', function (Blueprint $table) {
    $table->id();
    $table->string('nombre_version'); // Ej: "Tarifas Oficiales 2026"
    $table->integer('limite_unidades')->default(11);
    $table->boolean('activo')->default(false);
    $table->timestamps();
});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('configuracion_precios');
    }
};
