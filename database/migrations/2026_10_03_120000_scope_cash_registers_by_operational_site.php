<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cierre_cajas', function (Blueprint $table): void {
            $table->foreignId('sede_id')->nullable()->after('user_id')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('cerrado_por_user_id')->nullable()->after('sede_id')->constrained('users')->nullOnDelete();
            $table->index(['sede_id', 'estado', 'turno'], 'cierre_cajas_sede_estado_turno_idx');
        });

        $principalId = DB::table('sedes')->where('activo', true)->where('es_principal', true)->value('id')
            ?? DB::table('sedes')->where('activo', true)->orderBy('id')->value('id');
        $sedesPorUsuario = DB::table('users')->pluck('sede_id', 'id');

        DB::table('cierre_cajas')->orderBy('id')->each(function (object $caja) use ($principalId, $sedesPorUsuario): void {
            $sedeId = $sedesPorUsuario->get($caja->user_id) ?? $principalId;
            DB::table('cierre_cajas')->where('id', $caja->id)->update([
                'sede_id' => $sedeId,
                'cerrado_por_user_id' => strtoupper((string) $caja->estado) === 'CERRADO' ? $caja->user_id : null,
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('cierre_cajas', function (Blueprint $table): void {
            $table->dropIndex('cierre_cajas_sede_estado_turno_idx');
            $table->dropConstrainedForeignId('cerrado_por_user_id');
            $table->dropConstrainedForeignId('sede_id');
        });
    }
};
