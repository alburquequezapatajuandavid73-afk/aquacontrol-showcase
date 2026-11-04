<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sedes', function (Blueprint $table): void {
            $table->id();
            $table->string('codigo', 30)->unique();
            $table->string('nombre', 120);
            $table->string('direccion')->nullable();
            $table->string('distrito', 100)->nullable();
            $table->decimal('latitud', 10, 7)->nullable();
            $table->decimal('longitud', 10, 7)->nullable();
            $table->boolean('activo')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('zonas_reparto', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sede_id')->constrained('sedes')->restrictOnDelete();
            $table->string('codigo', 40)->unique();
            $table->string('nombre', 120);
            $table->string('distrito', 100)->nullable();
            $table->string('sector', 150)->nullable();
            $table->boolean('activo')->default(true)->index();
            $table->timestamps();
            $table->unique(['sede_id', 'nombre']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('sede_id')->nullable()->after('estado')->constrained('sedes')->nullOnDelete();
            $table->string('vehiculo_placa_predeterminada', 15)->nullable()->after('sede_id');
        });

        Schema::create('repartidor_zona', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('zona_reparto_id')->constrained('zonas_reparto')->cascadeOnDelete();
            $table->string('prioridad', 15)->default('APOYO');
            $table->timestamps();
            $table->unique(['user_id', 'zona_reparto_id']);
            $table->index(['zona_reparto_id', 'prioridad']);
        });

        Schema::table('clientes', function (Blueprint $table): void {
            $table->foreignId('sede_id')->nullable()->constrained('sedes')->nullOnDelete();
            $table->foreignId('zona_reparto_id')->nullable()->constrained('zonas_reparto')->nullOnDelete();
            $table->string('distrito', 100)->nullable();
            $table->string('sector', 150)->nullable();
            $table->decimal('latitud', 10, 7)->nullable();
            $table->decimal('longitud', 10, 7)->nullable();
        });

        Schema::table('pedidos', function (Blueprint $table): void {
            $table->foreignId('sede_id')->nullable()->constrained('sedes')->nullOnDelete();
            $table->foreignId('zona_reparto_id')->nullable()->constrained('zonas_reparto')->nullOnDelete();
            $table->string('distrito_entrega', 100)->nullable();
            $table->string('sector_entrega', 150)->nullable();
            $table->decimal('latitud_entrega', 10, 7)->nullable();
            $table->decimal('longitud_entrega', 10, 7)->nullable();
            $table->index(['estado_entrega', 'sede_id', 'zona_reparto_id'], 'pedidos_estado_cobertura_idx');
        });
    }

    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $table): void {
            $table->dropIndex('pedidos_estado_cobertura_idx');
            $table->dropConstrainedForeignId('zona_reparto_id');
            $table->dropConstrainedForeignId('sede_id');
            $table->dropColumn(['distrito_entrega', 'sector_entrega', 'latitud_entrega', 'longitud_entrega']);
        });
        Schema::table('clientes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('zona_reparto_id');
            $table->dropConstrainedForeignId('sede_id');
            $table->dropColumn(['distrito', 'sector', 'latitud', 'longitud']);
        });
        Schema::dropIfExists('repartidor_zona');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('sede_id');
            $table->dropColumn('vehiculo_placa_predeterminada');
        });
        Schema::dropIfExists('zonas_reparto');
        Schema::dropIfExists('sedes');
    }
};
