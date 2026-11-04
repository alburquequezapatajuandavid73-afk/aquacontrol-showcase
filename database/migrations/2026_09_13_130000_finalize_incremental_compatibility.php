<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'email_verified_at')) {
            Schema::table('users', fn (Blueprint $table) => $table->timestamp('email_verified_at')->nullable());
        }

        Schema::table('clientes', fn (Blueprint $table) => $table->string('email')->nullable()->change());
        Schema::table('inventarios', fn (Blueprint $table) => $table->decimal('stock_actual', 12, 2)->default(0)->change());
        Schema::table('mermas', fn (Blueprint $table) => $table->decimal('cantidad', 12, 2)->change());
        Schema::table('pedidos', function (Blueprint $table): void {
            $table->string('metodo_pago', 20)->default('efectivo')->change();
            $table->string('estado_entrega', 20)->default('pendiente')->change();
        });
    }

    public function down(): void
    {
        // Los cambios amplían compatibilidad y precisión; no se estrechan para evitar pérdida de datos.
    }
};
