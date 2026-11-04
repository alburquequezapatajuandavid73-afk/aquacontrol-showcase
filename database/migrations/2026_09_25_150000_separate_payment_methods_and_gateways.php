<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventas', function (Blueprint $table): void {
            $table->string('pasarela_pago', 30)->nullable()->after('metodo_pago_origen');
        });
        Schema::table('pedidos', function (Blueprint $table): void {
            $table->string('pasarela_pago', 30)->nullable()->after('metodo_pago');
        });
        Schema::table('abonos_deuda', function (Blueprint $table): void {
            $table->string('pasarela_pago', 30)->nullable()->after('metodo_pago');
        });
        Schema::table('cierre_cajas', function (Blueprint $table): void {
            $table->decimal('total_yape', 14, 2)->default(0)->after('total_yape_plin');
            $table->decimal('total_plin', 14, 2)->default(0)->after('total_yape');
        });
    }

    public function down(): void
    {
        Schema::table('cierre_cajas', fn (Blueprint $table) => $table->dropColumn(['total_yape', 'total_plin']));
        Schema::table('abonos_deuda', fn (Blueprint $table) => $table->dropColumn('pasarela_pago'));
        Schema::table('pedidos', fn (Blueprint $table) => $table->dropColumn('pasarela_pago'));
        Schema::table('ventas', fn (Blueprint $table) => $table->dropColumn('pasarela_pago'));
    }
};
