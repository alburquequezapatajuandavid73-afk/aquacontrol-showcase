<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventas', function (Blueprint $table): void {
            $table->index(['fechaVenta', 'estadoVenta'], 'ventas_fecha_estado_idx');
            $table->index(['tipo_entrega', 'fechaVenta'], 'ventas_canal_fecha_idx');
        });

        Schema::table('deuda_clientes', function (Blueprint $table): void {
            $table->index(['estado', 'saldo'], 'deudas_estado_saldo_idx');
            $table->index(['fecha_limite', 'saldo'], 'deudas_vencimiento_saldo_idx');
        });

        Schema::table('clientes', function (Blueprint $table): void {
            $table->index('nombre', 'clientes_nombre_idx');
        });
    }

    public function down(): void
    {
        Schema::table('clientes', fn (Blueprint $table) => $table->dropIndex('clientes_nombre_idx'));
        Schema::table('deuda_clientes', function (Blueprint $table): void {
            $table->dropIndex('deudas_estado_saldo_idx');
            $table->dropIndex('deudas_vencimiento_saldo_idx');
        });
        Schema::table('ventas', function (Blueprint $table): void {
            $table->dropIndex('ventas_fecha_estado_idx');
            $table->dropIndex('ventas_canal_fecha_idx');
        });
    }
};
