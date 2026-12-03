<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 1 (P1-3): esquema de lotes de producto terminado.
 *
 * Solo estructura: no cambia aún la lógica de producción, reservas ni consumo.
 * `productos.stock` sigue siendo la autoridad de disponibilidad. Los lotes de
 * producto nacen con saldo propio para trazabilidad, costo y FEFO futuro.
 *
 * Las columnas `lote_producto_id` son nullable para que todo el histórico y el
 * stock heredado sigan funcionando sin lote (Opción A crea luego un lote
 * virtual "SALDO INICIAL" por producto al momento del corte).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lotes_producto', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('empresa_id')->nullable()->constrained('empresas')->restrictOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->foreignId('produccion_id')->nullable()->constrained('producciones')->nullOnDelete();
            $table->string('codigo_lote', 80);
            $table->string('origen', 20)->default('PRODUCCION');
            $table->date('fecha_produccion')->nullable();
            $table->date('fecha_vencimiento')->nullable();
            $table->decimal('cantidad_inicial', 14, 3);
            $table->decimal('saldo_actual', 14, 3);
            $table->decimal('costo_unitario', 14, 4)->default(0);
            $table->string('estado', 15)->default('DISPONIBLE');
            $table->timestamps();

            $table->unique(['empresa_id', 'producto_id', 'codigo_lote'], 'lotes_producto_codigo_unique');
            $table->index(['empresa_id', 'producto_id', 'estado', 'fecha_vencimiento'], 'lotes_producto_fefo_idx');
            $table->index(['empresa_id', 'produccion_id'], 'lotes_producto_produccion_idx');
        });

        // Enlace opcional producción ↔ lote. Se deja sin FK física para evitar una
        // referencia circular con `lotes_producto.produccion_id`; la aplicación lo
        // mantiene consistente.
        Schema::table('producciones', function (Blueprint $table): void {
            $table->unsignedBigInteger('lote_producto_id')->nullable()->index();
        });

        Schema::table('historial_inventarios', function (Blueprint $table): void {
            $table->foreignId('lote_producto_id')->nullable()->constrained('lotes_producto')->nullOnDelete();
        });

        Schema::table('pedido_detalles', function (Blueprint $table): void {
            $table->foreignId('lote_producto_id')->nullable()->constrained('lotes_producto')->nullOnDelete();
        });

        Schema::table('detalle_ventas', function (Blueprint $table): void {
            $table->foreignId('lote_producto_id')->nullable()->constrained('lotes_producto')->nullOnDelete();
        });

        Schema::table('mermas', function (Blueprint $table): void {
            $table->foreignId('lote_producto_id')->nullable()->constrained('lotes_producto')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('mermas', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('lote_producto_id');
        });

        Schema::table('detalle_ventas', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('lote_producto_id');
        });

        Schema::table('pedido_detalles', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('lote_producto_id');
        });

        Schema::table('historial_inventarios', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('lote_producto_id');
        });

        Schema::table('producciones', function (Blueprint $table): void {
            $table->dropIndex(['lote_producto_id']);
            $table->dropColumn('lote_producto_id');
        });

        Schema::dropIfExists('lotes_producto');
    }
};
