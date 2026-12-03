<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase D-lite: vida útil configurable por producto terminado.
 *
 * `NULL` significa que el producto no maneja vencimiento (envases, repuestos,
 * accesorios). Cuando tiene días configurados, al crear el lote de producción
 * se calcula `fecha_produccion + vida_util_dias`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('productos', function (Blueprint $table): void {
            $table->unsignedSmallInteger('vida_util_dias')
                ->nullable()
                ->after('stock_maximo')
                ->comment('Días de vida útil desde la producción; NULL = sin vencimiento');
        });
    }

    public function down(): void
    {
        Schema::table('productos', function (Blueprint $table): void {
            $table->dropColumn('vida_util_dias');
        });
    }
};
