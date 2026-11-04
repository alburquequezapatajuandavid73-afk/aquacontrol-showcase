<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 1. Método UP: Se ejecuta cuando corres 'php artisan migrate'
     * (Aquí creas las tablas)
     */
    public function up(): void
    {
        Schema::create('pedidos', function (Blueprint $table) {
    $table->id();
    $table->foreignId('cliente_id')->nullable()->constrained('clientes')->onDelete('set null');
    
    // Comprobante unificado (Ej: NV-00001, B001-00002, F001-00001)
    $table->string('codigo_comprobante')->unique();
    
    // Tipo de comprobante físico/digital que eligió el cliente
    $table->enum('tipo_comprobante', ['NOTA_VENTA', 'BOLETA', 'FACTURA'])->default('NOTA_VENTA');
    
    // Métodos de pago
    $table->enum('metodo_pago', ['efectivo', 'yape', 'plin', 'tarjeta', 'transferencia'])->default('efectivo');
    
    // NUEVO: Código de operación / voucher (Null si paga en efectivo)
    $table->string('nro_operacion')->nullable(); 

    $table->text('direccion_envio')->nullable();
    $table->text('nota_adicional')->nullable();
    
    $table->enum('estado_pago', ['pagado', 'pendiente', 'credito'])->default('pendiente');
    $table->enum('estado_entrega', ['pendiente', 'en_ruta', 'entregado'])->default('pendiente');
    
    $table->decimal('total', 10, 2);
    $table->timestamps();
});

        Schema::create('pedido_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->constrained('pedidos')->onDelete('cascade');
            $table->foreignId('producto_id')->nullable()->constrained('productos')->onDelete('set null');
            $table->integer('cantidad');
            $table->decimal('precio', 10, 2);
            $table->decimal('subtotal', 10, 2);
            $table->timestamps();
        });
    }

    /**
     * 2. Método DOWN: Se ejecuta cuando reviertes la migración 👈 AQUÍ VA
     * (Aquí borras las tablas creadas)
     */
    public function down(): void
    {
        // Se eliminan en orden inverso para no romper las llaves foráneas
        Schema::dropIfExists('pedido_detalles');
        Schema::dropIfExists('pedidos');
    }
};