<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Repara cobros históricos cuyo saldo ya llegó a cero antes de que
     * Ventas y Pedidos sincronizaran sus respectivos estados de pago.
     */
    public function up(): void
    {
        $ventaIds = DB::table('deuda_clientes')
            ->where('saldo', '<=', 0)
            ->where('estado', 'PAGADA')
            ->whereNotNull('venta_id')
            ->pluck('venta_id');

        if ($ventaIds->isEmpty()) {
            return;
        }

        DB::table('ventas')
            ->whereIn('id', $ventaIds)
            ->where('estadoVenta', '!=', 'ANULADO')
            ->update([
                'estadoVenta' => 'COMPLETADA',
                'updated_at' => now(),
            ]);

        $pedidoIds = DB::table('ventas')
            ->whereIn('id', $ventaIds)
            ->whereNotNull('pedido_id')
            ->pluck('pedido_id');

        if ($pedidoIds->isNotEmpty()) {
            DB::table('pedidos')
                ->whereIn('id', $pedidoIds)
                ->whereIn('estado_pago', ['credito', 'pendiente'])
                ->update([
                    'estado_pago' => 'pagado',
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * No se revierte una conciliación financiera histórica ya confirmada.
     */
    public function down(): void
    {
        // Intencionalmente vacío.
    }
};
