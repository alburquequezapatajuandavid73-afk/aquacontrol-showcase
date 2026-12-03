<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tipos decimales para productos terminados y producciones (Bloque C, P2).
 * `productos.stock` deja de ser entero para soportar unidades fraccionadas
 * de producto terminado; `producciones.cantidad_producida` por igual.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('productos', function (Blueprint $table): void {
            $table->decimal('stock', 14, 3)->default(0)->change();
        });

        Schema::table('producciones', function (Blueprint $table): void {
            $table->decimal('cantidad_producida', 14, 3)->default(0)->change();
        });
    }

    public function down(): void
    {
        Schema::table('producciones', function (Blueprint $table): void {
            $table->integer('cantidad_producida')->default(0)->change();
        });

        Schema::table('productos', function (Blueprint $table): void {
            $table->integer('stock')->default(0)->change();
        });
    }
};
