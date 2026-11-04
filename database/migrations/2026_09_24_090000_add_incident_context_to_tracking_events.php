<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tracking_eventos', function (Blueprint $table): void {
            $table->unsignedInteger('numero_intento')->default(1)->after('paso_activo');
            $table->string('incidencia_tipo', 30)->nullable()->after('numero_intento');
            $table->unsignedInteger('incidencia_cantidad')->default(0)->after('incidencia_tipo');
            $table->string('incidencia_producto')->nullable()->after('incidencia_cantidad');
            $table->text('incidencia_observacion')->nullable()->after('incidencia_producto');
        });
    }

    public function down(): void
    {
        Schema::table('tracking_eventos', function (Blueprint $table): void {
            $table->dropColumn([
                'numero_intento', 'incidencia_tipo', 'incidencia_cantidad',
                'incidencia_producto', 'incidencia_observacion',
            ]);
        });
    }
};
