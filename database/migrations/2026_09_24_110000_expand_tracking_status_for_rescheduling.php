<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tracking_eventos', function (Blueprint $table): void {
            $table->string('estado', 40)->change();
        });
    }

    public function down(): void
    {
        Schema::table('tracking_eventos', function (Blueprint $table): void {
            $table->string('estado', 20)->change();
        });
    }
};
