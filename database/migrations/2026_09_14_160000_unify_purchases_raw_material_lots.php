<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('compras', function (Blueprint $table): void {
            $table->string('estado_compra', 15)->default('RECIBIDA')->index();
            $table->dateTime('recibido_at')->nullable();
            $table->foreignId('recibido_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('anulado_at')->nullable();
            $table->foreignId('anulado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('motivo_anulacion')->nullable();
        });

        Schema::table('detalle_compras', function (Blueprint $table): void {
            $table->string('codigo_lote', 80)->nullable();
            $table->date('fecha_fabricacion')->nullable();
            $table->date('fecha_vencimiento')->nullable();
        });

        Schema::create('proveedor_inventario', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('proveedor_id')->constrained('proveedores')->cascadeOnDelete();
            $table->foreignId('inventario_id')->constrained('inventarios')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['proveedor_id', 'inventario_id']);
        });

        Schema::create('lotes_inventario', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('detalle_compra_id')->nullable()->unique()->constrained('detalle_compras')->nullOnDelete();
            $table->foreignId('inventario_id')->constrained('inventarios')->restrictOnDelete();
            $table->string('codigo_lote', 80);
            $table->date('fecha_ingreso');
            $table->date('fecha_fabricacion')->nullable();
            $table->date('fecha_vencimiento')->nullable();
            $table->decimal('cantidad_inicial', 14, 3);
            $table->decimal('saldo_actual', 14, 3);
            $table->decimal('costo_unitario', 14, 4);
            $table->string('estado', 15)->default('DISPONIBLE');
            $table->timestamps();
            $table->index(['inventario_id', 'estado', 'fecha_vencimiento'], 'lotes_fefo_idx');
            $table->index(['inventario_id', 'fecha_ingreso'], 'lotes_fifo_idx');
        });

        Schema::create('consumos_lotes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lote_inventario_id')->constrained('lotes_inventario')->restrictOnDelete();
            $table->foreignId('produccion_id')->nullable()->constrained('producciones')->nullOnDelete();
            $table->foreignId('inventario_id')->constrained('inventarios')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('tipo', 15)->default('CONSUMO');
            $table->decimal('cantidad', 14, 3);
            $table->decimal('costo_unitario', 14, 4);
            $table->decimal('costo_total', 14, 2);
            $table->string('concepto');
            $table->timestamps();
            $table->index(['produccion_id', 'inventario_id']);
        });

        DB::table('compras')->update([
            'estado_compra' => 'RECIBIDA',
            'recibido_at' => DB::raw('created_at'),
            'recibido_por_user_id' => DB::raw('user_id'),
        ]);

        DB::table('inventarios')
            ->where('stock_actual', '>', 0)
            ->orderBy('id')
            ->each(function (object $inventario): void {
                DB::table('lotes_inventario')->insert([
                    'inventario_id' => $inventario->id,
                    'codigo_lote' => 'SALDO-LEGACY-'.$inventario->id,
                    'fecha_ingreso' => now()->toDateString(),
                    'cantidad_inicial' => $inventario->stock_actual,
                    'saldo_actual' => $inventario->stock_actual,
                    'costo_unitario' => $inventario->precio_unitario ?? 0,
                    'estado' => 'DISPONIBLE',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('consumos_lotes');
        Schema::dropIfExists('lotes_inventario');
        Schema::dropIfExists('proveedor_inventario');

        Schema::table('detalle_compras', function (Blueprint $table): void {
            $table->dropColumn(['codigo_lote', 'fecha_fabricacion', 'fecha_vencimiento']);
        });

        Schema::table('compras', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('recibido_por_user_id');
            $table->dropConstrainedForeignId('anulado_por_user_id');
            $table->dropColumn(['estado_compra', 'recibido_at', 'anulado_at', 'motivo_anulacion']);
        });
    }
};
