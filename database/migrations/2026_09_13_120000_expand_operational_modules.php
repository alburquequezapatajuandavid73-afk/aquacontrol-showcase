<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('email_verified_at')->nullable();
        });

        Schema::table('clientes', function (Blueprint $table): void {
            $table->string('email')->nullable()->change();
        });

        Schema::table('inventarios', function (Blueprint $table): void {
            $table->decimal('stock_actual', 12, 2)->default(0)->change();
        });

        Schema::table('mermas', function (Blueprint $table): void {
            $table->decimal('cantidad', 12, 2)->change();
        });

        Schema::create('proveedores', function (Blueprint $table): void {
            $table->id();
            $table->string('ruc_dni', 11)->unique();
            $table->string('razon_social');
            $table->string('direccion')->nullable();
            $table->string('telefono', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('categoria_insumo', 30);
            $table->boolean('estado')->default(true);
            $table->timestamps();
        });

        Schema::create('compras', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('proveedor_id')->constrained('proveedores')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('tipo_comprobante', 20);
            $table->string('serie_numero', 40);
            $table->date('fecha_compra');
            $table->decimal('subtotal', 14, 2);
            $table->decimal('igv', 14, 2)->default(0);
            $table->decimal('total', 14, 2);
            $table->string('estado_pago', 10);
            $table->text('observaciones')->nullable();
            $table->timestamps();
            $table->unique(['proveedor_id', 'tipo_comprobante', 'serie_numero']);
        });

        Schema::create('detalle_compras', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('compra_id')->constrained('compras')->cascadeOnDelete();
            $table->foreignId('inventario_id')->constrained('inventarios')->restrictOnDelete();
            $table->decimal('cantidad', 12, 2);
            $table->decimal('costo_unitario', 14, 4);
            $table->decimal('subtotal', 14, 2);
            $table->timestamps();
        });

        Schema::table('detalle_produccions', function (Blueprint $table): void {
            $table->foreignId('produccion_id')->nullable()->constrained('producciones')->cascadeOnDelete();
            $table->foreignId('inventario_id')->nullable()->constrained('inventarios')->restrictOnDelete();
            $table->decimal('cantidad_requerida', 12, 3)->default(0);
            $table->decimal('cantidad_consumida', 12, 3)->default(0);
            $table->decimal('costo_unitario', 14, 4)->default(0);
            $table->decimal('costo_total', 14, 2)->default(0);
        });

        Schema::table('producciones', function (Blueprint $table): void {
            $table->decimal('ph_medido', 5, 2)->nullable();
            $table->decimal('ppm_tds', 8, 2)->nullable();
            $table->decimal('turbidez_ntu', 8, 3)->nullable();
            $table->foreignId('operador_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('costo_merma', 14, 2)->default(0);
            $table->decimal('costo_total', 14, 2)->default(0);
        });

        Schema::table('mermas', function (Blueprint $table): void {
            $table->foreignId('produccion_id')->nullable()->constrained('producciones')->nullOnDelete();
            $table->string('lote_codigo')->nullable()->index();
            $table->decimal('costo_unitario', 14, 4)->default(0);
            $table->decimal('costo_total', 14, 2)->default(0);
        });

        Schema::create('movimientos_envases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('pedido_id')->nullable()->constrained('pedidos')->nullOnDelete();
            $table->foreignId('compra_id')->nullable()->constrained('compras')->nullOnDelete();
            $table->string('tipo_movimiento', 40);
            $table->unsignedInteger('cantidad');
            $table->string('origen', 30)->nullable();
            $table->string('destino', 30)->nullable();
            $table->text('observacion');
            $table->timestamps();
        });

        Schema::create('ajustes_inventario', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inventario_id')->nullable()->constrained('inventarios')->nullOnDelete();
            $table->foreignId('producto_id')->nullable()->constrained('productos')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('stock_sistema', 12, 2);
            $table->decimal('stock_fisico', 12, 2);
            $table->decimal('diferencia', 12, 2);
            $table->text('justificacion');
            $table->timestamps();
        });

        Schema::table('configuracion_precios', function (Blueprint $table): void {
            $table->date('fecha_inicio')->nullable()->index();
            $table->date('fecha_fin')->nullable()->index();
        });

        Schema::table('deliveries', function (Blueprint $table): void {
            $table->foreignId('pedido_id')->nullable()->unique()->constrained('pedidos')->cascadeOnDelete();
            $table->foreignId('repartidor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('vehiculo_placa', 15)->nullable();
            $table->dateTime('hora_asignacion')->nullable();
            $table->dateTime('hora_salida')->nullable();
            $table->dateTime('hora_entrega')->nullable();
            $table->string('estado', 15)->default('ASIGNADO');
            $table->unsignedInteger('envases_recogidos_vacio')->default(0);
            $table->decimal('monto_cobrado', 14, 2)->default(0);
        });

        Schema::table('pedidos', function (Blueprint $table): void {
            $table->string('metodo_pago', 20)->default('efectivo')->change();
            $table->string('estado_entrega', 20)->default('pendiente')->change();
            $table->dateTime('stock_despachado_at')->nullable()->index();
            $table->dateTime('cancelado_at')->nullable();
            $table->text('motivo_cancelacion')->nullable();
        });

        Schema::table('deuda_clientes', function (Blueprint $table): void {
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->restrictOnDelete();
            $table->foreignId('venta_id')->nullable()->unique()->constrained('ventas')->cascadeOnDelete();
            $table->decimal('monto_original', 14, 2)->default(0);
            $table->decimal('saldo', 14, 2)->default(0);
            $table->date('fecha_limite')->nullable();
            $table->string('estado', 15)->default('PENDIENTE');
        });

        Schema::create('abonos_deuda', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('deuda_cliente_id')->constrained('deuda_clientes')->cascadeOnDelete();
            $table->foreignId('cierre_caja_id')->constrained('cierre_cajas')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('monto', 14, 2);
            $table->string('metodo_pago', 20);
            $table->string('nro_operacion')->nullable();
            $table->timestamps();
        });

        Schema::table('cierre_cajas', function (Blueprint $table): void {
            $table->string('estado', 10)->default('CERRADO')->index();
            $table->decimal('monto_inicial', 14, 2)->default(0);
            $table->dateTime('abierto_at')->nullable();
            $table->dateTime('cerrado_at')->nullable();
        });

        Schema::table('actividades', function (Blueprint $table): void {
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
        });

        Schema::table('empresas', function (Blueprint $table): void {
            $table->unsignedBigInteger('correlativo_nota_venta')->default(0);
            $table->unsignedBigInteger('correlativo_boleta')->default(0);
            $table->unsignedBigInteger('correlativo_factura')->default(0);
        });

        Schema::table('ventas', function (Blueprint $table): void {
            $table->text('motivo_anulacion')->nullable();
            $table->dateTime('anulada_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mermas', fn (Blueprint $table) => $table->integer('cantidad')->change());
        Schema::table('inventarios', fn (Blueprint $table) => $table->integer('stock_actual')->default(0)->change());
        Schema::table('clientes', fn (Blueprint $table) => $table->string('email')->nullable(false)->change());
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('email_verified_at'));
        Schema::table('ventas', fn (Blueprint $table) => $table->dropColumn(['motivo_anulacion', 'anulada_at']));
        Schema::table('empresas', fn (Blueprint $table) => $table->dropColumn(['correlativo_nota_venta', 'correlativo_boleta', 'correlativo_factura']));
        Schema::table('actividades', fn (Blueprint $table) => $table->dropColumn(['ip_address', 'user_agent']));
        Schema::dropIfExists('abonos_deuda');
        Schema::table('cierre_cajas', fn (Blueprint $table) => $table->dropColumn(['estado', 'monto_inicial', 'abierto_at', 'cerrado_at']));
        Schema::table('deuda_clientes', fn (Blueprint $table) => $table->dropColumn(['cliente_id', 'venta_id', 'monto_original', 'saldo', 'fecha_limite', 'estado']));
        Schema::table('pedidos', fn (Blueprint $table) => $table->dropColumn(['stock_despachado_at', 'cancelado_at', 'motivo_cancelacion']));
        Schema::table('deliveries', fn (Blueprint $table) => $table->dropColumn(['pedido_id', 'repartidor_id', 'vehiculo_placa', 'hora_asignacion', 'hora_salida', 'hora_entrega', 'estado', 'envases_recogidos_vacio', 'monto_cobrado']));
        Schema::table('configuracion_precios', fn (Blueprint $table) => $table->dropColumn(['fecha_inicio', 'fecha_fin']));
        Schema::dropIfExists('ajustes_inventario');
        Schema::dropIfExists('movimientos_envases');
        Schema::table('mermas', fn (Blueprint $table) => $table->dropColumn(['produccion_id', 'lote_codigo', 'costo_unitario', 'costo_total']));
        Schema::table('producciones', fn (Blueprint $table) => $table->dropColumn(['ph_medido', 'ppm_tds', 'turbidez_ntu', 'operador_id', 'costo_merma', 'costo_total']));
        Schema::table('detalle_produccions', fn (Blueprint $table) => $table->dropColumn(['produccion_id', 'inventario_id', 'cantidad_requerida', 'cantidad_consumida', 'costo_unitario', 'costo_total']));
        Schema::dropIfExists('detalle_compras');
        Schema::dropIfExists('compras');
        Schema::dropIfExists('proveedores');
    }
};
