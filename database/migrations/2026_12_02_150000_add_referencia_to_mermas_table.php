<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mermas', function (Blueprint $table): void {
            $table->string('referencia_tipo', 60)->nullable();
            $table->unsignedBigInteger('referencia_id')->nullable();
            $table->unique(
                ['empresa_id', 'referencia_tipo', 'referencia_id'],
                'mermas_referencia_unica'
            );
        });
    }

    public function down(): void
    {
        Schema::table('mermas', function (Blueprint $table): void {
            $table->dropUnique('mermas_referencia_unica');
            $table->dropColumn(['referencia_tipo', 'referencia_id']);
        });
    }
};
