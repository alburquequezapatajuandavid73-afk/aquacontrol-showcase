<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ventas', function (Blueprint $table) {
            $table->id();
            $table->dateTime('fechaVenta');
            
            // Datos del Comprobante / Nota de Venta Interna
            $table->string('tipo_comprobante', 30)->default('NOTA_VENTA'); // NOTA_VENTA, TICKET, etc.
            $table->string('serie', 10)->default('NV01');                  // Ej: NV01
            $table->unsignedInteger('correlativo');                      // 1, 2, 3... (Número autoincrementable por serie)

            $table->decimal('total', 10, 2);
            $table->string('metodoPago');
            $table->string('estadoVenta'); // PENDIENTE, COMPLETADO, ANULADO

            // Tipo de entrega para la logística de la app (Planta o Delivery)
            $table->enum('tipo_entrega', ['planta', 'delivery'])->default('planta');

            // Relaciones
            $table->foreignId('cliente_id')->constrained('clientes')->onDelete('cascade');
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ventas');
    }
};