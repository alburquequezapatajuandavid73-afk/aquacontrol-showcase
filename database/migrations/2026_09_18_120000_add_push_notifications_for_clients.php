<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cliente_dispositivos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->text('token_fcm');
            $table->string('plataforma', 20)->default('android');
            $table->string('nombre_dispositivo', 120)->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamp('ultimo_uso_at')->nullable();
            $table->timestamps();

            $table->index(['cliente_id', 'activo']);
        });

        Schema::table('tracking_eventos', function (Blueprint $table): void {
            $table->string('push_estado', 15)->default('PENDIENTE')->after('ultimo_error');
            $table->unsignedTinyInteger('push_intentos')->default(0)->after('push_estado');
            $table->timestamp('push_publicado_at')->nullable()->after('push_intentos');
            $table->text('push_error')->nullable()->after('push_publicado_at');
            $table->index(['push_estado', 'created_at'], 'tracking_push_pendientes_idx');
        });
    }

    public function down(): void
    {
        Schema::table('tracking_eventos', function (Blueprint $table): void {
            $table->dropIndex('tracking_push_pendientes_idx');
            $table->dropColumn(['push_estado', 'push_intentos', 'push_publicado_at', 'push_error']);
        });

        Schema::dropIfExists('cliente_dispositivos');
    }
};
