<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventas', function (Blueprint $table): void {
            $table->string('metodo_pago_origen', 20)->nullable()->after('metodoPago');
            $table->string('nro_operacion_pago', 100)->nullable()->after('metodo_pago_origen');
            $table->foreignId('cobrado_por_user_id')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
            $table->timestamp('cancelado_at')->nullable()->after('anulada_at');
            $table->timestamp('comprobante_disponible_at')->nullable()->after('cancelado_at')->index();
        });

        Schema::table('pedidos', function (Blueprint $table): void {
            $table->foreignId('cobrado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('pago_cancelado_at')->nullable()->index();
        });

        DB::table('ventas')->whereNull('metodo_pago_origen')->update([
            'metodo_pago_origen' => DB::raw('metodoPago'),
        ]);

        DB::table('ventas')
            ->whereRaw('UPPER(metodoPago) <> ?', ['CREDITO'])
            ->where('estadoVenta', '<>', 'ANULADO')
            ->whereNull('comprobante_disponible_at')
            ->update(['comprobante_disponible_at' => DB::raw('COALESCE(fechaVenta, created_at)')]);

        DB::table('deuda_clientes')
            ->where('estado', 'PAGADA')
            ->where('saldo', '<=', 0)
            ->whereNotNull('venta_id')
            ->orderBy('id')
            ->each(function (object $deuda): void {
                $abono = DB::table('abonos_deuda')
                    ->where('deuda_cliente_id', $deuda->id)
                    ->latest('id')
                    ->first();

                if (! $abono) {
                    return;
                }

                $venta = DB::table('ventas')->where('id', $deuda->venta_id)->first();
                if (! $venta || $venta->estadoVenta === 'ANULADO') {
                    return;
                }

                $fechaCancelacion = $abono->created_at ?? now();
                DB::table('ventas')->where('id', $venta->id)->update([
                    'estadoVenta' => 'CANCELADO',
                    'metodo_pago_origen' => $venta->metodo_pago_origen ?: $venta->metodoPago,
                    'metodoPago' => $abono->metodo_pago,
                    'nro_operacion_pago' => $abono->nro_operacion,
                    'cobrado_por_user_id' => $abono->user_id,
                    'cancelado_at' => $fechaCancelacion,
                    'comprobante_disponible_at' => $fechaCancelacion,
                    'updated_at' => now(),
                ]);

                if ($venta->pedido_id) {
                    DB::table('pedidos')->where('id', $venta->pedido_id)->update([
                        'estado_pago' => 'CANCELADO',
                        'metodo_pago' => strtolower($abono->metodo_pago),
                        'nro_operacion' => $abono->nro_operacion,
                        'cobrado_por_user_id' => $abono->user_id,
                        'pago_cancelado_at' => $fechaCancelacion,
                        'updated_at' => now(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('cobrado_por_user_id');
            $table->dropColumn('pago_cancelado_at');
        });
        Schema::table('ventas', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('cobrado_por_user_id');
            $table->dropColumn([
                'metodo_pago_origen',
                'nro_operacion_pago',
                'cancelado_at',
                'comprobante_disponible_at',
            ]);
        });
    }
};
