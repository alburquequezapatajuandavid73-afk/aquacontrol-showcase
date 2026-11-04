<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pedido_secuencias', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('ultimo_numero')->default(0);
            $table->timestamps();
        });

        Schema::create('reservas_stock_pedidos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pedido_id')->constrained('pedidos')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->unsignedInteger('cantidad');
            $table->string('estado', 15)->default('RESERVADA');
            $table->dateTime('consumida_at')->nullable();
            $table->dateTime('liberada_at')->nullable();
            $table->timestamps();
            $table->unique(['pedido_id', 'producto_id']);
            $table->index(['producto_id', 'estado'], 'reservas_producto_estado_idx');
        });

        DB::table('pedido_secuencias')->insert([
            'id' => 1,
            'ultimo_numero' => (int) (DB::table('pedidos')->max('id') ?? 0),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('reservas_stock_pedidos');
        Schema::dropIfExists('pedido_secuencias');
    }
};
