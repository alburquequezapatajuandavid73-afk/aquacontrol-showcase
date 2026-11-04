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
            // Se mantiene como texto para admitir nuevos estados financieros
            // sin reconstruir un ENUM en cada ampliación del flujo.
            $table->string('estado_pago', 20)->default('pendiente')->change();
        });
    }

    public function down(): void
    {
        DB::table('pedidos')
            ->whereRaw('LOWER(estado_pago) = ?', ['cancelado'])
            ->update(['estado_pago' => 'pagado']);

        Schema::table('pedidos', function (Blueprint $table): void {
            $table->enum('estado_pago', ['pagado', 'pendiente', 'credito'])
                ->default('pendiente')
                ->change();
        });
    }
};
