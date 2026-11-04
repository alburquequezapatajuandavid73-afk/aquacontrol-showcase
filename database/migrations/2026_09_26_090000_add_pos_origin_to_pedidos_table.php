<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos', function (Blueprint $table): void {
            $table->string('origen', 20)->nullable()->after('codigo_comprobante')->index();
            $table->foreignId('creado_por_user_id')->nullable()->after('cliente_id')->constrained('users')->nullOnDelete();
            $table->string('referencia_entrega', 500)->nullable()->after('direccion_envio');
        });
    }

    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('creado_por_user_id');
            $table->dropIndex(['origen']);
            $table->dropColumn(['origen', 'referencia_entrega']);
        });
    }
};
