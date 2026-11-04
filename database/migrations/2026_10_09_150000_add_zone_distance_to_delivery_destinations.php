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
            $table->decimal('distancia_zona_km', 10, 3)->nullable()->after('estado_verificacion_territorial');
            $table->decimal('radio_zona_evaluado_km', 10, 3)->nullable()->after('distancia_zona_km');
        });
        Schema::table('pedidos', function (Blueprint $table): void {
            $table->decimal('distancia_zona_entrega_km', 10, 3)->nullable()->after('estado_verificacion_territorial');
            $table->decimal('radio_zona_entrega_km', 10, 3)->nullable()->after('distancia_zona_entrega_km');
        });

        $zonas = DB::table('zonas_reparto')->get()->keyBy('id');
        $evaluar = static function ($registro, $zona) {
            if ($registro->latitud === null || $registro->longitud === null) {
                return ['SIN_UBICACION', null, $zona?->radio_cobertura_km];
            }
            if (! $zona) {
                return ['SIN_ZONA', null, null];
            }
            if ($zona->latitud === null || $zona->longitud === null || $zona->radio_cobertura_km === null || (float) $zona->radio_cobertura_km <= 0) {
                return ['PENDIENTE_VERIFICACION', null, $zona->radio_cobertura_km];
            }

            $latitud1 = deg2rad((float) $registro->latitud);
            $latitud2 = deg2rad((float) $zona->latitud);
            $deltaLatitud = deg2rad((float) $zona->latitud - (float) $registro->latitud);
            $deltaLongitud = deg2rad((float) $zona->longitud - (float) $registro->longitud);
            $a = sin($deltaLatitud / 2) ** 2 + cos($latitud1) * cos($latitud2) * sin($deltaLongitud / 2) ** 2;
            $a = max(0.0, min(1.0, $a));
            $distancia = round(6371.0088 * 2 * atan2(sqrt($a), sqrt(1 - $a)), 3);
            $radio = (float) $zona->radio_cobertura_km;
            $margen = max(0.0, min(0.49, (float) config('reparto.verificacion.margen_limite_porcentaje', 15) / 100));
            $estado = $distancia < $radio * (1 - $margen)
                ? 'COHERENTE'
                : ($distancia <= $radio * (1 + $margen) ? 'CERCA_LIMITE' : 'FUERA_ZONA');

            return [$estado, $distancia, $radio];
        };

        DB::table('cliente_direcciones')->orderBy('id')->chunkById(200, function ($direcciones) use ($zonas, $evaluar): void {
            foreach ($direcciones as $direccion) {
                [$estado, $distancia, $radio] = $evaluar($direccion, $zonas->get($direccion->zona_reparto_id));
                $cambios = [
                    'estado_verificacion_territorial' => $estado,
                    'distancia_zona_km' => $distancia,
                    'radio_zona_evaluado_km' => $radio,
                ];
                if ($estado === 'FUERA_ZONA') {
                    $cambios['estado_clasificacion'] = 'SIN_CLASIFICAR';
                }
                DB::table('cliente_direcciones')->where('id', $direccion->id)->update($cambios);
            }
        });

        DB::table('pedidos')->orderBy('id')->chunkById(200, function ($pedidos) use ($zonas, $evaluar): void {
            foreach ($pedidos as $pedido) {
                $registro = (object) ['latitud' => $pedido->latitud_entrega, 'longitud' => $pedido->longitud_entrega];
                [$estado, $distancia, $radio] = $evaluar($registro, $zonas->get($pedido->zona_reparto_id));
                $cambios = [
                    'estado_verificacion_territorial' => $estado,
                    'distancia_zona_entrega_km' => $distancia,
                    'radio_zona_entrega_km' => $radio,
                ];
                if ($estado === 'FUERA_ZONA' && in_array($pedido->estado_entrega, ['pendiente', 'reprogramacion_pendiente'], true)) {
                    $cambios['clasificacion_entrega'] = 'SIN_CLASIFICAR';
                }
                DB::table('pedidos')->where('id', $pedido->id)->update($cambios);
            }
        });
    }

    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $table): void {
            $table->dropColumn(['distancia_zona_entrega_km', 'radio_zona_entrega_km']);
        });
        Schema::table('cliente_direcciones', function (Blueprint $table): void {
            $table->dropColumn(['distancia_zona_km', 'radio_zona_evaluado_km']);
        });
    }
};
