<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Actividad;
use App\Models\Pedido;
use App\Services\PedidoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Confirma la evidencia de pago sin mezclar revisión humana con planificación,
 * inventario o entrega. El pedido conserva su ciclo de reparto normal.
 */
final class VerificacionPagoPedidoService
{
    public function __construct(
        private readonly PedidoService $pedidos,
    ) {}

    public function confirmar(Pedido $pedido, int $actorId): Pedido
    {
        return DB::transaction(function () use ($pedido, $actorId): Pedido {
            $pedido = Pedido::query()->lockForUpdate()->findOrFail($pedido->id);
            $this->validarPendienteConEvidencia($pedido);

            $pedido->update([
                'estado_pago' => 'pagado',
                'estado_verificacion_pago' => Pedido::PAGO_VERIFICADO,
                'pago_verificado_at' => now(),
                'pago_verificado_por_user_id' => $actorId,
                'observacion_verificacion_pago' => null,
            ]);

            Actividad::registrar(
                'pedido',
                'Comprobante de pago verificado',
                "{$pedido->codigo_comprobante}: comprobante digital confirmado antes de planificación.",
                $actorId,
                $pedido->sede_id !== null ? (int) $pedido->sede_id : null,
                Pedido::class,
                (int) $pedido->id,
                ['estado_verificacion_pago' => Pedido::PAGO_PENDIENTE_REVISION],
                ['estado_verificacion_pago' => Pedido::PAGO_VERIFICADO],
            );

            return $pedido->refresh();
        }, 3);
    }

    /**
     * Descarta un comprobante de pago digital que no pudo verificarse, liberando la
     * reserva de stock del pedido según el flujo operativo existente de cancelación.
     */
    public function descartar(Pedido $pedido, int $actorId, string $motivo): Pedido
    {
        return DB::transaction(function () use ($pedido, $actorId, $motivo): Pedido {
            $pedido = Pedido::query()->lockForUpdate()->findOrFail($pedido->id);
            if (! in_array($pedido->estado_verificacion_pago, [
                Pedido::PAGO_PENDIENTE_REVISION,
                Pedido::PAGO_OBSERVADO,
            ], true)) {
                throw ValidationException::withMessages([
                    'pago' => 'Solo se puede descartar un comprobante que se encuentra en revisión.',
                ]);
            }

            $cancelado = $this->pedidos->cancelar($pedido, $actorId, $motivo, Pedido::CANCELACION_PAGO);

            Actividad::registrar(
                'pedido',
                'Comprobante de pago descartado',
                "{$cancelado->codigo_comprobante}: comprobante digital descartado; reserva liberada. Motivo: {$motivo}",
                $actorId,
                $cancelado->sede_id !== null ? (int) $cancelado->sede_id : null,
                Pedido::class,
                (int) $cancelado->id,
                ['estado_verificacion_pago' => Pedido::PAGO_PENDIENTE_REVISION],
                ['estado_verificacion_pago' => Pedido::PAGO_OBSERVADO, 'motivo' => $motivo],
            );

            return $cancelado;
        }, 3);
    }

    private function validarPendienteConEvidencia(Pedido $pedido): void
    {
        if ($pedido->estado_verificacion_pago !== Pedido::PAGO_PENDIENTE_REVISION) {
            throw ValidationException::withMessages([
                'pago' => 'Este comprobante ya fue revisado o no requiere validación digital.',
            ]);
        }

        $ruta = (string) $pedido->comprobante_pago_path;
        if ($ruta === '' || ! str_starts_with($ruta, 'comprobantes-pago/') || ! Storage::disk('local')->exists($ruta)) {
            throw ValidationException::withMessages([
                'pago' => 'La evidencia de pago no está disponible. Solicita una nueva captura antes de continuar.',
            ]);
        }
    }
}
