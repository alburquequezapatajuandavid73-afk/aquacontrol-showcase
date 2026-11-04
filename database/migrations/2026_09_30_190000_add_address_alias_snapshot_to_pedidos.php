<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos', function (Blueprint $table): void {
            $table->string('direccion_alias', 50)->nullable()->after('direccion_envio');
        });

        DB::table('pedidos')->whereNotNull('cliente_direccion_id')->orderBy('id')->chunkById(250, function ($pedidos): void {
            foreach ($pedidos as $pedido) {
                $alias = DB::table('cliente_direcciones')->where('id', $pedido->cliente_direccion_id)->value('alias');
                if ($alias) {
                    DB::table('pedidos')->where('id', $pedido->id)->update(['direccion_alias' => $alias]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('pedidos', fn (Blueprint $table) => $table->dropColumn('direccion_alias'));
    }
};
