<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos', function (Blueprint $table): void {
            $table->string('sede_nombre_entrega', 150)->nullable()->after('sede_id');
            $table->string('zona_nombre_entrega', 150)->nullable()->after('zona_reparto_id');
            $table->decimal('precision_entrega_metros', 10, 2)->nullable()->after('longitud_entrega');
            $table->string('ubicacion_fuente_entrega', 20)->default('SIN_UBICACION')->after('precision_entrega_metros');
            $table->timestamp('ubicacion_entrega_capturada_at')->nullable()->after('ubicacion_fuente_entrega');
            $table->string('estado_verificacion_territorial', 30)
                ->default('SIN_UBICACION')->after('ubicacion_entrega_capturada_at');
            $table->index(
                ['estado_verificacion_territorial', 'zona_reparto_id'],
                'pedido_verificacion_territorial_idx'
            );
        });

        DB::table('pedidos')->orderBy('id')->chunkById(200, function ($pedidos): void {
            $sedes = DB::table('sedes')
                ->whereIn('id', $pedidos->pluck('sede_id')->filter()->unique())
                ->pluck('nombre', 'id');
            $zonas = DB::table('zonas_reparto')
                ->whereIn('id', $pedidos->pluck('zona_reparto_id')->filter()->unique())
                ->pluck('nombre', 'id');
            $direcciones = DB::table('cliente_direcciones')
                ->whereIn('id', $pedidos->pluck('cliente_direccion_id')->filter()->unique())
                ->get()
                ->keyBy('id');

            foreach ($pedidos as $pedido) {
                $direccion = $pedido->cliente_direccion_id
                    ? $direcciones->get($pedido->cliente_direccion_id)
                    : null;
                $tieneUbicacion = $pedido->latitud_entrega !== null && $pedido->longitud_entrega !== null;

                DB::table('pedidos')->where('id', $pedido->id)->update([
                    'sede_nombre_entrega' => $sedes->get($pedido->sede_id),
                    'zona_nombre_entrega' => $zonas->get($pedido->zona_reparto_id),
                    'precision_entrega_metros' => $direccion?->precision_metros,
                    'ubicacion_fuente_entrega' => $tieneUbicacion
                        ? ($direccion?->ubicacion_fuente ?: 'MAPA')
                        : 'SIN_UBICACION',
                    'ubicacion_entrega_capturada_at' => $tieneUbicacion
                        ? $direccion?->ubicacion_capturada_at
                        : null,
                    'estado_verificacion_territorial' => ! $tieneUbicacion
                        ? 'SIN_UBICACION'
                        : ($pedido->zona_reparto_id === null
                            ? 'SIN_ZONA'
                            : ($direccion?->estado_verificacion_territorial ?: 'PENDIENTE_VERIFICACION')),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $table): void {
            $table->dropIndex('pedido_verificacion_territorial_idx');
            $table->dropColumn([
                'sede_nombre_entrega',
                'zona_nombre_entrega',
                'precision_entrega_metros',
                'ubicacion_fuente_entrega',
                'ubicacion_entrega_capturada_at',
                'estado_verificacion_territorial',
            ]);
        });
    }
};
