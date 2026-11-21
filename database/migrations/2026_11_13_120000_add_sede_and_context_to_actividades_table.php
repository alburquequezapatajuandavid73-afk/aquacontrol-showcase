<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * La auditoría conserva la sucursal donde ocurrió el cambio y, cuando el
     * evento lo conoce, el registro afectado y los valores anteriores/nuevos.
     */
    public function up(): void
    {
        Schema::table('actividades', function (Blueprint $table): void {
            // Sin restricción FK explícita para mantener compatibilidad con SQLite
            // al agregar la columna sobre una tabla existente.
            $table->unsignedBigInteger('sede_id')->nullable()->after('user_id');
            $table->string('sujeto_type')->nullable()->after('sede_id');
            $table->unsignedBigInteger('sujeto_id')->nullable()->after('sujeto_type');
            $table->json('datos_anteriores')->nullable()->after('sujeto_id');
            $table->json('datos_nuevos')->nullable()->after('datos_anteriores');

            $table->index(['sede_id', 'created_at']);
            $table->index(['sujeto_type', 'sujeto_id']);
        });
    }

    public function down(): void
    {
        Schema::table('actividades', function (Blueprint $table): void {
            $table->dropIndex(['sede_id', 'created_at']);
            $table->dropIndex(['sujeto_type', 'sujeto_id']);
            $table->dropColumn(['sede_id', 'sujeto_type', 'sujeto_id', 'datos_anteriores', 'datos_nuevos']);
        });
    }
};
