<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Apariencia por capas: plataforma → empresa → sucursal. Un valor nulo en una
 * capa significa "heredar de la capa superior".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('configuracion_plataforma', function (Blueprint $table): void {
            $table->id();
            $table->string('nombre')->default('AquaControl');
            $table->string('icono')->nullable();
            $table->json('apariencia')->nullable();
            $table->timestamps();
        });

        Schema::table('empresas', function (Blueprint $table): void {
            $table->json('apariencia')->nullable()->after('mensaje_ticket');
        });

        Schema::table('sedes', function (Blueprint $table): void {
            $table->json('apariencia')->nullable()->after('es_principal');
        });
    }

    public function down(): void
    {
        Schema::table('sedes', fn (Blueprint $table) => $table->dropColumn('apariencia'));
        Schema::table('empresas', fn (Blueprint $table) => $table->dropColumn('apariencia'));
        Schema::dropIfExists('configuracion_plataforma');
    }
};
