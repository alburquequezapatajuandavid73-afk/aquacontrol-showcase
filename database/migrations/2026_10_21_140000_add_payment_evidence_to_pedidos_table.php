<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos', function (Blueprint $table): void {
            $table->string('comprobante_pago_path')->nullable()->after('nro_operacion');
            $table->string('estado_verificacion_pago', 30)->default('NO_REQUIERE')->after('comprobante_pago_path');
            $table->timestamp('comprobante_pago_subido_at')->nullable()->after('estado_verificacion_pago');
            $table->timestamp('pago_verificado_at')->nullable()->after('comprobante_pago_subido_at');
            $table->foreignId('pago_verificado_por_user_id')->nullable()->after('pago_verificado_at')
                ->constrained('users')->nullOnDelete();
            $table->text('observacion_verificacion_pago')->nullable()->after('pago_verificado_por_user_id');
            $table->index(['estado_entrega', 'estado_verificacion_pago'], 'pedidos_entrega_verificacion_pago_idx');
        });
    }

    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $table): void {
            $table->dropIndex('pedidos_entrega_verificacion_pago_idx');
            $table->dropConstrainedForeignId('pago_verificado_por_user_id');
            $table->dropColumn([
                'comprobante_pago_path',
                'estado_verificacion_pago',
                'comprobante_pago_subido_at',
                'pago_verificado_at',
                'observacion_verificacion_pago',
            ]);
        });
    }
};
