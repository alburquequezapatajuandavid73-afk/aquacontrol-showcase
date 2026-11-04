<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventas', function (Blueprint $table): void {
            $table->foreignId('cierre_caja_id')
                ->nullable()
                ->after('pedido_id')
                ->constrained('cierre_cajas')
                ->restrictOnDelete();
            $table->index(['cierre_caja_id', 'estadoVenta'], 'ventas_caja_estado_idx');
        });
    }

    public function down(): void
    {
        Schema::table('ventas', function (Blueprint $table): void {
            $table->dropIndex('ventas_caja_estado_idx');
            $table->dropConstrainedForeignId('cierre_caja_id');
        });
    }
};
