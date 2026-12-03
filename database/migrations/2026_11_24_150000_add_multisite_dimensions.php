<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dimensión multisite en inventarios y lotes (Bloque C, P2).
 * `almacen_id` es anticipatorio: no existe tabla de almacenes aún; el campo
 * queda aislado de la FK para estructurar el futuro sin reestructurar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventarios', function (Blueprint $table): void {
            $table->unsignedBigInteger('sede_id')->nullable()->after('ubicacion');
            $table->unsignedBigInteger('almacen_id')->nullable()->after('sede_id');
            $table->foreign('sede_id')->references('id')->on('sedes')->nullOnDelete();
        });

        Schema::table('lotes_inventario', function (Blueprint $table): void {
            $table->unsignedBigInteger('sede_id')->nullable();
            $table->unsignedBigInteger('almacen_id')->nullable();
            $table->foreign('sede_id')->references('id')->on('sedes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('lotes_inventario', function (Blueprint $table): void {
            $table->dropColumn(['sede_id', 'almacen_id']);
        });
        Schema::table('inventarios', function (Blueprint $table): void {
            $table->dropForeign('inventarios_sede_id_foreign');
            $table->dropColumn(['sede_id', 'almacen_id']);
        });
    }
};
