<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medios_pago_empresa', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('sede_id')->nullable()->constrained('sedes')->nullOnDelete();
            // GENERAL o SEDE:{id}. Evita duplicar una configuración dentro del mismo alcance.
            $table->string('alcance_clave', 32)->default('GENERAL');
            $table->string('tipo', 32);
            $table->boolean('activo')->default(false);
            $table->string('titular')->nullable();
            $table->string('numero_celular', 20)->nullable();
            $table->string('banco')->nullable();
            $table->string('numero_cuenta', 80)->nullable();
            $table->string('cci', 30)->nullable();
            $table->string('qr_path')->nullable();
            $table->text('instrucciones')->nullable();
            $table->foreignId('actualizado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['empresa_id', 'alcance_clave', 'tipo'], 'medios_pago_empresa_alcance_tipo_unique');
            $table->index(['empresa_id', 'sede_id', 'activo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medios_pago_empresa');
    }
};
