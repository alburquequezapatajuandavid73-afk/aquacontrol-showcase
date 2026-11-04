<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos', function (Blueprint $table): void {
            $table->unsignedInteger('tracking_version')->default(0)->after('estado_entrega');
        });

        Schema::create('tracking_eventos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pedido_id')->constrained('pedidos')->restrictOnDelete();
            $table->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('estado', 20);
            $table->unsignedTinyInteger('paso_activo');
            $table->string('mensaje', 300);
            $table->string('estado_publicacion', 15)->default('PENDIENTE');
            $table->unsignedTinyInteger('intentos')->default(0);
            $table->timestamp('publicado_at')->nullable();
            $table->text('ultimo_error')->nullable();
            $table->timestamps();

            $table->unique(['pedido_id', 'version']);
            $table->index(['estado_publicacion', 'created_at'], 'tracking_pendientes_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tracking_eventos');
        Schema::table('pedidos', fn (Blueprint $table) => $table->dropColumn('tracking_version'));
    }
};
