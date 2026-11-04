<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tarifas_productos', function (Blueprint $table): void {
            $table->dropForeign(['producto_id']);
            $table->foreign('producto_id')
                ->references('id')
                ->on('productos')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tarifas_productos', function (Blueprint $table): void {
            $table->dropForeign(['producto_id']);
            $table->foreign('producto_id')
                ->references('id')
                ->on('productos')
                ->cascadeOnDelete();
        });
    }
};
