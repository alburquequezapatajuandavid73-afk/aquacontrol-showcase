<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sedes', function (Blueprint $table): void {
            $table->boolean('es_principal')->default(false)->after('activo')->index();
        });

        Schema::table('zonas_reparto', function (Blueprint $table): void {
            $table->string('prioridad_operativa', 10)->default('NORMAL')->after('sector')->index();
            $table->decimal('latitud', 10, 7)->nullable()->after('prioridad_operativa');
            $table->decimal('longitud', 10, 7)->nullable()->after('latitud');
            $table->decimal('radio_cobertura_km', 6, 2)->nullable()->after('longitud');
        });

        $primeraSedeActiva = DB::table('sedes')->where('activo', true)->orderBy('id')->value('id');
        if ($primeraSedeActiva) {
            DB::table('sedes')->where('id', $primeraSedeActiva)->update(['es_principal' => true]);
        }
    }

    public function down(): void
    {
        Schema::table('zonas_reparto', function (Blueprint $table): void {
            $table->dropIndex(['prioridad_operativa']);
            $table->dropColumn(['prioridad_operativa', 'latitud', 'longitud', 'radio_cobertura_km']);
        });

        Schema::table('sedes', function (Blueprint $table): void {
            $table->dropIndex(['es_principal']);
            $table->dropColumn('es_principal');
        });
    }
};
