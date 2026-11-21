<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Separa el nombre visible (editable por el SuperAdmin) del nombre técnico
     * que usa el sistema en listas blancas, middleware y seeders.
     */
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->string('nombre_visible')->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn('nombre_visible');
        });
    }
};
