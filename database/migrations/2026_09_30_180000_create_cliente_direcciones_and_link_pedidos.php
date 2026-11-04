<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cliente_direcciones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->string('alias', 50)->default('Casa');
            $table->string('direccion', 500);
            $table->string('referencia', 500)->nullable();
            $table->string('distrito', 100)->nullable();
            $table->string('sector', 150)->nullable();
            $table->foreignId('zona_reparto_id')->nullable()->constrained('zonas_reparto')->nullOnDelete();
            $table->foreignId('sede_id')->nullable()->constrained('sedes')->nullOnDelete();
            $table->decimal('latitud', 10, 7)->nullable();
            $table->decimal('longitud', 10, 7)->nullable();
            $table->string('estado_clasificacion', 20)->default('SIN_CLASIFICAR');
            $table->boolean('es_predeterminada')->default(false);
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->index(['cliente_id', 'activo', 'es_predeterminada'], 'cliente_direccion_operativa_idx');
            $table->index(['estado_clasificacion', 'sede_id', 'zona_reparto_id'], 'cliente_direccion_cobertura_idx');
        });

        Schema::table('pedidos', function (Blueprint $table): void {
            $table->foreignId('cliente_direccion_id')->nullable()->after('cliente_id')
                ->constrained('cliente_direcciones')->nullOnDelete();
            $table->string('clasificacion_entrega', 20)->default('SIN_CLASIFICAR')->after('zona_reparto_id');
            $table->index(['clasificacion_entrega', 'estado_entrega'], 'pedidos_clasificacion_estado_idx');
        });

        $ahora = now();
        DB::table('clientes')->orderBy('id')->chunkById(250, function ($clientes) use ($ahora): void {
            foreach ($clientes as $cliente) {
                $tieneDireccion = filled($cliente->direccion)
                    || filled($cliente->referencia)
                    || $cliente->zona_reparto_id !== null
                    || $cliente->latitud !== null
                    || $cliente->longitud !== null;
                if (! $tieneDireccion) {
                    continue;
                }

                $zona = $cliente->zona_reparto_id !== null
                    ? DB::table('zonas_reparto')->where('id', $cliente->zona_reparto_id)->first()
                    : null;
                $clasificada = $zona !== null && (bool) $zona->activo;

                DB::table('cliente_direcciones')->insert([
                    'cliente_id' => $cliente->id,
                    'alias' => 'Principal',
                    'direccion' => trim((string) ($cliente->direccion ?: 'Dirección pendiente de completar')),
                    'referencia' => $cliente->referencia,
                    'distrito' => $cliente->distrito ?: $zona?->distrito,
                    'sector' => $cliente->sector ?: $zona?->sector,
                    'zona_reparto_id' => $zona?->id,
                    'sede_id' => $zona?->sede_id,
                    'latitud' => $cliente->latitud,
                    'longitud' => $cliente->longitud,
                    'estado_clasificacion' => $clasificada ? 'CLASIFICADA' : 'SIN_CLASIFICAR',
                    'es_predeterminada' => true,
                    'activo' => true,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ]);
            }
        });

        DB::table('pedidos')
            ->whereNotNull('sede_id')
            ->whereNotNull('zona_reparto_id')
            ->update(['clasificacion_entrega' => 'CLASIFICADA']);
    }

    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $table): void {
            $table->dropIndex('pedidos_clasificacion_estado_idx');
            $table->dropConstrainedForeignId('cliente_direccion_id');
            $table->dropColumn('clasificacion_entrega');
        });
        Schema::dropIfExists('cliente_direcciones');
    }
};
