<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cliente_direcciones', function (Blueprint $table): void {
            $table->decimal('precision_metros', 10, 2)->nullable()->after('longitud');
            $table->string('ubicacion_fuente', 20)->default('SIN_UBICACION')->after('precision_metros');
            $table->timestamp('ubicacion_capturada_at')->nullable()->after('ubicacion_fuente');
            $table->string('estado_verificacion_territorial', 30)
                ->default('SIN_UBICACION')->after('ubicacion_capturada_at');
            $table->index(
                ['estado_verificacion_territorial', 'zona_reparto_id'],
                'cliente_direccion_verificacion_idx'
            );
        });

        DB::table('cliente_direcciones')
            ->whereNotNull('latitud')
            ->whereNotNull('longitud')
            ->whereNull('zona_reparto_id')
            ->update([
                'ubicacion_fuente' => 'MAPA',
                'estado_verificacion_territorial' => 'SIN_ZONA',
            ]);

        DB::table('cliente_direcciones')
            ->whereNotNull('latitud')
            ->whereNotNull('longitud')
            ->whereNotNull('zona_reparto_id')
            ->update([
                'ubicacion_fuente' => 'MAPA',
                'estado_verificacion_territorial' => 'PENDIENTE_VERIFICACION',
            ]);
    }

    public function down(): void
    {
        Schema::table('cliente_direcciones', function (Blueprint $table): void {
            $table->dropIndex('cliente_direccion_verificacion_idx');
            $table->dropColumn([
                'precision_metros',
                'ubicacion_fuente',
                'ubicacion_capturada_at',
                'estado_verificacion_territorial',
            ]);
        });
    }
};
