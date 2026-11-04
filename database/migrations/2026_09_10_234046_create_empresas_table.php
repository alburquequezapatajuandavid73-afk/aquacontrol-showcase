<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('empresas', function (Blueprint $table) {
            $table->id();
            $table->string('razon_social');
            $table->string('nombre_comercial')->nullable();
            $table->char('ruc', 11)->unique();
            $table->string('direccion');
            $table->string('telefono')->nullable();
            $table->string('correo')->nullable();
            $table->string('logo')->nullable();
            
            // Series por defecto para los documentos que mencionaste
            $table->string('serie_nota_venta')->default('NV01');
            $table->string('serie_boleta')->default('B001');
            $table->string('serie_factura')->default('F001');
            
            // Mensaje institucional para el pie de página de los tickets
            $table->text('mensaje_ticket')->nullable();
            
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('empresas');
    }
};