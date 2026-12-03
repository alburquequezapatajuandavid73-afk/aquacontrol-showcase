<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sube la precisión monetaria y de cantidades para que el costo real de
 * insumos como el agua (0.0017) no se redondee a cero.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventarios', function (Blueprint $table): void {
            $table->decimal('precio_unitario', 14, 4)->default(0)->change();
            $table->decimal('stock_actual', 14, 3)->default(0)->change();
        });

        Schema::table('historial_inventarios', function (Blueprint $table): void {
            $table->decimal('cantidad', 14, 3)->change();
            $table->decimal('precio_unitario', 14, 4)->default(0)->change();
            $table->decimal('precio_total', 14, 4)->default(0)->change();
            $table->decimal('stock_anterior', 14, 3)->change();
            $table->decimal('stock_posterior', 14, 3)->change();
        });

        Schema::table('detalle_compras', function (Blueprint $table): void {
            $table->decimal('cantidad', 14, 3)->change();
        });

        Schema::table('receta_producto', function (Blueprint $table): void {
            $table->decimal('cantidad_consumida', 14, 4)->default(1)->change();
        });

        Schema::table('mermas', function (Blueprint $table): void {
            $table->decimal('cantidad', 14, 3)->change();
        });
    }

    public function down(): void
    {
        Schema::table('inventarios', function (Blueprint $table): void {
            $table->decimal('precio_unitario', 10, 2)->default(0)->change();
            $table->decimal('stock_actual', 12, 2)->default(0)->change();
        });

        Schema::table('historial_inventarios', function (Blueprint $table): void {
            $table->decimal('cantidad', 10, 2)->change();
            $table->decimal('precio_unitario', 10, 2)->default(0)->change();
            $table->decimal('precio_total', 10, 2)->default(0)->change();
            $table->decimal('stock_anterior', 10, 2)->change();
            $table->decimal('stock_posterior', 10, 2)->change();
        });

        Schema::table('detalle_compras', function (Blueprint $table): void {
            $table->decimal('cantidad', 12, 2)->change();
        });

        Schema::table('receta_producto', function (Blueprint $table): void {
            $table->decimal('cantidad_consumida', 10, 2)->default(1)->change();
        });

        Schema::table('mermas', function (Blueprint $table): void {
            $table->decimal('cantidad', 12, 2)->change();
        });
    }
};
