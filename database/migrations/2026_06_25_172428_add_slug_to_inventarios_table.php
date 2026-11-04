<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Solo ejecuta esto si la columna NO existe
        if (!Schema::hasColumn('inventarios', 'slug')) {
            Schema::table('inventarios', function (Blueprint $table) {
                $table->string('slug')->nullable()->after('id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('inventarios', function (Blueprint $table) {
            $table->dropColumn('slug');
        });
    }
};
