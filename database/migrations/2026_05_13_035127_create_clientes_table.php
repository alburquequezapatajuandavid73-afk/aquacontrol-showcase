<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clientes', function (Blueprint $table) {
            $table->id();

            // Datos de autenticación para la App Móvil
            $table->string('email')->unique();
            $table->string('password'); // ¡Nuevo! Requerido para iniciar sesión

            // Datos de identificación
            $table->enum('tipo_cliente', ['Persona', 'Empresa']);
            $table->string('nombre'); // Nombre completo o Razón Social
            $table->string('documento', 11)->unique(); // DNI (8) o RUC (11)
            $table->string('telefono')->nullable();

            // CAMPOS LOGÍSTICOS Y DE FACTURACIÓN
            $table->string('direccion')->nullable();
            $table->text('referencia')->nullable(); // ¡Nuevo! Importante para el delivery

            $table->enum('condicion_pago', ['Contado', 'Semanal', 'Mensual', 'Credito'])->default('Contado');
            $table->enum('comprobante_predeterminado', ['Boleta', 'Factura'])->default('Boleta');

            // CONTROL DE ACTIVO EN POSESIÓN
            $table->integer('envases_en_poder')->default(0);

            $table->text('observaciones')->nullable();
            $table->boolean('estado')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clientes');
    }
};
