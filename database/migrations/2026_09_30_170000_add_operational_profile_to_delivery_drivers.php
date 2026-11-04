<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('disponible_reparto')->default(true)->after('vehiculo_placa_predeterminada')->index();
            $table->unsignedSmallInteger('capacidad_vehiculo_unidades')->nullable()->after('disponible_reparto');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['disponible_reparto']);
            $table->dropColumn(['disponible_reparto', 'capacidad_vehiculo_unidades']);
        });
    }
};
