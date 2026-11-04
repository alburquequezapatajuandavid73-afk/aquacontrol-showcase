<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventas', function (Blueprint $table): void {
            $table->string('formato_comprobante', 30)
                ->default('TICKET_80MM')
                ->after('tipo_comprobante');
        });

        Schema::table('pedidos', function (Blueprint $table): void {
            $table->string('formato_comprobante', 30)
                ->default('TICKET_80MM')
                ->after('tipo_comprobante');
        });
    }

    public function down(): void
    {
        Schema::table('pedidos', fn (Blueprint $table) => $table->dropColumn('formato_comprobante'));
        Schema::table('ventas', fn (Blueprint $table) => $table->dropColumn('formato_comprobante'));
    }
};
