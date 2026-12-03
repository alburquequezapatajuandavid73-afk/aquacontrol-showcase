<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agrega el snapshot del costo unitario al momento del despacho
 * (Bloque B, P1-2). Para que las mermas de reparto se valoren con el
 * costo del lote/insumo que salió y no con el promedio actual.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedido_detalles', function (Blueprint $table): void {
            $table->decimal('costo_unitario_snapshot', 14, 4)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pedido_detalles', function (Blueprint $table): void {
            $table->dropColumn('costo_unitario_snapshot');
        });
    }
};
