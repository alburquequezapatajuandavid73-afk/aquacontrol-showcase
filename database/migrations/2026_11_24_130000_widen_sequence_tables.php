<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Amplía las tablas de secuencia a BIGINT para dar cabida a ids crecientes
 * (Bloque B, P1-1). No hay FK que apunte a estos PK.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kardex_secuencias', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->change();
        });

        Schema::table('pedido_secuencias', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->change();
        });
    }

    public function down(): void
    {
        Schema::table('kardex_secuencias', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->change();
        });

        Schema::table('pedido_secuencias', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->change();
        });
    }
};
