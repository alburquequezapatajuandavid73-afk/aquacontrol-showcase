<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventas', function (Blueprint $table): void {
            $table->uuid('operacion_uuid')->nullable()->unique()->after('id');
        });

        Schema::table('pedidos', function (Blueprint $table): void {
            $table->uuid('operacion_uuid')->nullable()->unique()->after('id');
        });

        Schema::create('operaciones_idempotentes', function (Blueprint $table): void {
            $table->id();
            $table->uuid('clave')->unique();
            $table->string('alcance', 50);
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->char('huella_solicitud', 64);
            $table->string('estado', 15);
            $table->string('tipo_resultado', 20)->nullable();
            $table->foreignId('venta_id')->nullable()->constrained('ventas')->nullOnDelete();
            $table->foreignId('pedido_id')->nullable()->constrained('pedidos')->nullOnDelete();
            $table->unsignedSmallInteger('codigo_http')->nullable();
            $table->json('respuesta')->nullable();
            $table->timestamp('bloqueado_at')->nullable();
            $table->timestamp('completado_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'alcance', 'created_at'], 'operaciones_actor_alcance_idx');
            $table->index(['estado', 'bloqueado_at'], 'operaciones_estado_bloqueo_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operaciones_idempotentes');

        Schema::table('pedidos', function (Blueprint $table): void {
            $table->dropUnique(['operacion_uuid']);
            $table->dropColumn('operacion_uuid');
        });

        Schema::table('ventas', function (Blueprint $table): void {
            $table->dropUnique(['operacion_uuid']);
            $table->dropColumn('operacion_uuid');
        });
    }
};
