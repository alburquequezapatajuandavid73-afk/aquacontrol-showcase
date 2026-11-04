<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kardex_secuencias', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('ultima_secuencia')->default(0);
            $table->string('ultimo_hash', 64)->nullable();
            $table->timestamps();
        });

        Schema::table('historial_inventarios', function (Blueprint $table): void {
            $table->string('categoria_movimiento', 20)->nullable()->after('tipo_movimiento')->index();
            $table->string('referencia_tipo', 60)->nullable()->after('concepto');
            $table->unsignedBigInteger('referencia_id')->nullable()->after('referencia_tipo');
            $table->string('responsable_nombre')->nullable()->after('user_id');
            $table->unsignedBigInteger('secuencia')->nullable()->after('id')->unique();
            $table->string('hash_anterior', 64)->nullable()->after('secuencia');
            $table->string('hash_integridad', 64)->nullable()->after('hash_anterior')->unique();
            $table->index(['created_at', 'id'], 'historial_fecha_id_idx');
            $table->index(['tipo_entidad', 'entidad_id', 'created_at'], 'historial_entidad_fecha_idx');
            $table->index(['referencia_tipo', 'referencia_id'], 'historial_referencia_idx');
        });

        $responsableId = DB::table('users')->where('estado', true)->orderBy('id')->value('id')
            ?? DB::table('users')->orderBy('id')->value('id');

        if ($responsableId !== null) {
            DB::table('historial_inventarios')->whereNull('user_id')->update(['user_id' => $responsableId]);
        }
        DB::table('historial_inventarios')->orderBy('id')->get()->each(function (object $movimiento): void {
            $nombre = DB::table('users')->where('id', $movimiento->user_id)->value('usuario') ?? 'Operador histórico';
            DB::table('historial_inventarios')->where('id', $movimiento->id)->update(['responsable_nombre' => $nombre]);
        });

        $secuencia = 0;
        $hashAnterior = null;

        DB::table('historial_inventarios')->orderBy('created_at')->orderBy('id')->get()->each(
            function (object $movimiento) use (&$secuencia, &$hashAnterior): void {
                $secuencia++;
                $categoria = $this->inferirCategoria((string) $movimiento->tipo_movimiento, (string) $movimiento->concepto);
                $payload = implode('|', [
                    $secuencia, $hashAnterior ?? 'ORIGEN', $movimiento->tipo_entidad, $movimiento->entidad_id, $categoria,
                    number_format((float) $movimiento->cantidad, 2, '.', ''),
                    number_format((float) $movimiento->stock_anterior, 2, '.', ''),
                    number_format((float) $movimiento->stock_posterior, 2, '.', ''),
                    $movimiento->lote_codigo ?? '', $movimiento->concepto, $movimiento->user_id ?? 0,
                ]);
                $hash = hash('sha256', $payload);

                DB::table('historial_inventarios')->where('id', $movimiento->id)->update([
                    'categoria_movimiento' => $categoria, 'secuencia' => $secuencia,
                    'hash_anterior' => $hashAnterior, 'hash_integridad' => $hash,
                ]);
                $hashAnterior = $hash;
            },
        );

        DB::table('kardex_secuencias')->insert([
            'id' => 1, 'ultima_secuencia' => $secuencia, 'ultimo_hash' => $hashAnterior,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::table('historial_inventarios', function (Blueprint $table): void {
            $table->dropIndex('historial_fecha_id_idx');
            $table->dropIndex('historial_entidad_fecha_idx');
            $table->dropIndex('historial_referencia_idx');
            $table->dropUnique(['secuencia']);
            $table->dropUnique(['hash_integridad']);
            $table->dropColumn(['categoria_movimiento', 'referencia_tipo', 'referencia_id', 'responsable_nombre', 'secuencia', 'hash_anterior', 'hash_integridad']);
        });
        Schema::dropIfExists('kardex_secuencias');
    }

    private function inferirCategoria(string $tipo, string $concepto): string
    {
        $texto = mb_strtolower($concepto);

        return match (true) {
            str_contains($texto, 'merma'), str_contains($texto, 'baja') => 'MERMA',
            $tipo === 'ajuste' => 'AJUSTE',
            $tipo === 'egreso' => 'SALIDA',
            default => 'ENTREGA',
        };
    }
};
