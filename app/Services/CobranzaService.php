<?php

namespace App\Services;

use App\Models\AbonoDeuda;
use App\Models\Actividad;
use App\Models\DeudaCliente;
use App\Models\Pedido;
use App\Models\Sede;
use App\Models\User;
use App\Models\Venta;
use App\Support\MetodoPago;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class CobranzaService
{
    public function __construct(private readonly CierreCajaService $cierreCajaService) {}

    /**
     * Registra un abono y sincroniza deuda, venta, pedido, caja y auditoría.
     *
     * @param  array{monto: numeric-string|float|int, metodo_pago: string, pasarela_pago?: string|null, nro_operacion?: string|null}  $datos
     * @return array{pago_total: bool, saldo: float, abono_id: int, venta_id: int|null, comprobante_disponible: bool}
     */
    public function registrarAbono(int $deudaId, User $usuario, Sede $sede, array $datos): array
    {
        return DB::transaction(function () use ($deudaId, $usuario, $sede, $datos): array {
            $usuarioId = (int) $usuario->getKey();
            $caja = $this->cierreCajaService->resolverCajaParaOperacion($sede, $usuario);

            $deuda = DeudaCliente::query()
                ->with('venta.cierreCaja:id,sede_id')
                ->lockForUpdate()
                ->findOrFail($deudaId);

            if (! $deuda->venta?->cierreCaja || (int) $deuda->venta->cierreCaja->sede_id !== (int) $sede->getKey()) {
                throw new RuntimeException('La cuenta por cobrar no pertenece a la sede operativa seleccionada.');
            }
            $saldoAnterior = round((float) $deuda->saldo, 2);
            $monto = round((float) $datos['monto'], 2);
            $metodoPago = strtoupper(trim($datos['metodo_pago']));
            $pasarelaPago = filled($datos['pasarela_pago'] ?? null) ? strtoupper(trim((string) $datos['pasarela_pago'])) : null;
            $numeroOperacion = MetodoPago::normalizarReferencia($datos['nro_operacion'] ?? null);

            if ($saldoAnterior <= 0 || $deuda->estado === DeudaCliente::ESTADO_PAGADA) {
                throw new RuntimeException('La deuda ya se encuentra pagada.');
            }

            if ($monto > $saldoAnterior) {
                throw new RuntimeException('El abono supera el saldo de la deuda.');
            }

            if ($metodoPago !== 'EFECTIVO' && ! $numeroOperacion) {
                throw new RuntimeException('El código de operación es obligatorio para cobros digitales.');
            }

            $abono = AbonoDeuda::create([
                'deuda_cliente_id' => $deuda->id,
                'cierre_caja_id' => $caja->id,
                'user_id' => $usuarioId,
                'monto' => $monto,
                'metodo_pago' => $metodoPago,
                'pasarela_pago' => $pasarelaPago,
                'nro_operacion' => $numeroOperacion,
            ]);

            $saldoNuevo = round(max(0, $saldoAnterior - $monto), 2);
            $pagoTotal = $saldoNuevo === 0.0;

            $deuda->update([
                'saldo' => $saldoNuevo,
                'estado' => $pagoTotal
                    ? DeudaCliente::ESTADO_PAGADA
                    : DeudaCliente::ESTADO_PARCIAL,
            ]);

            $ventaId = null;
            if ($pagoTotal && $deuda->venta_id) {
                $venta = Venta::query()->lockForUpdate()->findOrFail($deuda->venta_id);
                $ventaId = $venta->id;
                $venta->update([
                    'metodo_pago_origen' => $venta->metodo_pago_origen ?: strtoupper($venta->metodoPago),
                    'metodoPago' => $metodoPago,
                    'pasarela_pago' => $pasarelaPago,
                    'nro_operacion_pago' => $numeroOperacion,
                    'estadoVenta' => Venta::ESTADO_CANCELADO,
                    'cobrado_por_user_id' => $usuarioId,
                    'cancelado_at' => now(),
                    'comprobante_disponible_at' => now(),
                ]);

                if ($venta->pedido_id) {
                    Pedido::query()
                        ->whereKey($venta->pedido_id)
                        ->lockForUpdate()
                        ->update([
                            'estado_pago' => 'CANCELADO',
                            'metodo_pago' => $metodoPago,
                            'pasarela_pago' => $pasarelaPago,
                            'nro_operacion' => $numeroOperacion,
                            'cobrado_por_user_id' => $usuarioId,
                            'pago_cancelado_at' => now(),
                        ]);
                }
            }

            Actividad::registrar(
                'cobranza',
                $pagoTotal ? 'Deuda pagada' : 'Abono registrado',
                "Deuda #{$deuda->id}: S/ ".number_format($monto, 2).
                    ' · saldo anterior S/ '.number_format($saldoAnterior, 2).
                    ' · saldo nuevo S/ '.number_format($saldoNuevo, 2).
                    " · medio {$metodoPago}".
                    " · canal {$deuda->venta?->tipo_entrega}".
                    " · responsable #{$usuarioId}",
                $usuarioId,
            );

            return [
                'pago_total' => $pagoTotal,
                'saldo' => $saldoNuevo,
                'abono_id' => $abono->id,
                'venta_id' => $ventaId,
                'comprobante_disponible' => $pagoTotal && $ventaId !== null,
            ];
        }, 3);
    }
}
