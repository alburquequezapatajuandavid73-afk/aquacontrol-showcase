<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Permite versionar el algoritmo de hash sin reescribir la cadena histórica.
 * Las filas nuevas usan v2, que cubre costos y referencias.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('historial_inventarios', function (Blueprint $table): void {
            $table->unsignedTinyInteger('hash_version')->default(1)->after('hash_integridad');
        });
    }

    public function down(): void
    {
        Schema::table('historial_inventarios', function (Blueprint $table): void {
            $table->dropColumn('hash_version');
        });
    }
};
