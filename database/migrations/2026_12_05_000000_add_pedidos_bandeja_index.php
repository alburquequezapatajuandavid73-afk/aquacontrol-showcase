<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La bandeja de pedidos filtra por empresa + estado y ordena por id descendente.
 * El EXPLAIN local mostró `Using filesort`; este índice permite recorrer el
 * estado ya ordenado por id sin ordenar en memoria. No cambia ninguna regla.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos', function (Blueprint $table): void {
            $table->index(['empresa_id', 'estado_entrega', 'id'], 'pedidos_bandeja_empresa_estado_idx');
        });
    }

    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $table): void {
            $table->dropIndex('pedidos_bandeja_empresa_estado_idx');
        });
    }
};
