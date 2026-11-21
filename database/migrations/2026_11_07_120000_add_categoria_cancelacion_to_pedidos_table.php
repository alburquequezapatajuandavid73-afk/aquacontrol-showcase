<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clasifica el motivo de una cancelación para que el historial unificado de
 * incidencias pueda separar fraude de pago, territorio no autorizado y
 * cancelaciones operativas sin depender del texto libre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos', function (Blueprint $table): void {
            $table->string('categoria_cancelacion', 40)
                ->nullable()
                ->after('motivo_cancelacion')
                ->index();
        });
    }

    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $table): void {
            $table->dropIndex(['categoria_cancelacion']);
            $table->dropColumn('categoria_cancelacion');
        });
    }
};
