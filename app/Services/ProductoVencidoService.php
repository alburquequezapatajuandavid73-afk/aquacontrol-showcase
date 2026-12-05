<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\LoteProducto;
use App\Models\Merma;
use App\Models\Producto;
use App\Models\ReservaStockPedido;
use App\Models\User;
use App\Support\EmpresaActual;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Baja transaccional de producto terminado vencido.
 *
 * `productos.stock` sigue siendo la autoridad. Este servicio no consume FEFO:
 * elige explícitamente el lote vencido, evita reservas conflictivas y registra
 * una única merma + un único egreso Kardex, con reversión total ante cualquier fallo.
 */
final class ProductoVencidoService
{
    public const REFERENCIA_MERMA = 'MERMA_PRODUCTO_VENCIDO';

    public const MOTIVO = 'Producto vencido';

    public const ETAPA = 'Almacén';

    public function __construct(
        private readonly KardexService $kardex,
        private readonly EmpresaActual $empresaActual,
    ) {}

    /**
     * Devuelve null cuando no hay nada que procesar o ya fue procesado.
     */
    public function darDeBajaLoteVencido(LoteProducto $lote, int $actorId): ?Merma
    {
        $loteId = (int) $lote->getKey();

        return $this->empresaActual->ejecutarComo(
            (int) $lote->empresa_id,
            fn (): ?Merma => DB::transaction(function () use ($loteId, $actorId): ?Merma {
                /** @var LoteProducto|null $loteBloqueado */
                $loteBloqueado = LoteProducto::query()->lockForUpdate()->find($loteId);
                if (! $loteBloqueado || ! $this->loteProcesable($loteBloqueado)) {
                    return null;
                }

                $producto = Producto::query()->lockForUpdate()->findOrFail((int) $loteBloqueado->producto_id);
                if (! $this->productoConfiguradoParaBaja($producto)) {
                    return null;
                }

                // Reserva conservadora: si hay unidades comprometidas, primero se
                // reconcilia/reasigna. Nunca se cancela silenciosamente.
                if (ReservaStockPedido::query()
                    ->where('producto_id', $producto->getKey())
                    ->where('estado', ReservaStockPedido::RESERVADA)
                    ->lockForUpdate()
                    ->exists()) {
                    return null;
                }

                // No volver a procesar un lote si ya existe su merma única.
                if (Merma::query()
                    ->where('referencia_tipo', self::REFERENCIA_MERMA)
                    ->where('referencia_id', $loteBloqueado->getKey())
                    ->lockForUpdate()
                    ->exists()) {
                    return null;
                }

                $this->validarOperador($actorId);

                $cantidad = $this->decimal((string) $loteBloqueado->saldo_actual, 3);
                if (bccomp($cantidad, '0', 3) <= 0) {
                    return null;
                }

                $stockActual = $this->decimal((string) $producto->stock, 3);
                if (bccomp($stockActual, $cantidad, 3) < 0) {
                    throw new DomainException(
                        "Stock insuficiente para dar baja el lote {$loteBloqueado->codigo_lote}: "
                        ."stock={$stockActual}; cantidad_baja={$cantidad}. No se crea merma parcial."
                    );
                }

                $costoUnitario = $this->decimal((string) $loteBloqueado->costo_unitario, 4);
                if (bccomp($costoUnitario, '0', 4) < 0) {
                    throw new DomainException("Costo negativo en el lote {$loteBloqueado->codigo_lote}; no se crea merma.");
                }
                $costoTotal = bcmul($cantidad, $costoUnitario, 4);

                $merma = Merma::create([
                    'empresa_id' => $loteBloqueado->empresa_id,
                    'user_id' => $actorId,
                    'inventario_id' => null,
                    'producto_id' => $producto->getKey(),
                    'pedido_id' => null,
                    'incidencia_reparto_id' => null,
                    'cantidad' => $cantidad,
                    'categoria' => 'calidad',
                    'motivo' => self::MOTIVO,
                    'etapa_proceso' => self::ETAPA,
                    'observaciones' => "Baja automática por vencimiento del lote {$loteBloqueado->codigo_lote}.",
                    'produccion_id' => $loteBloqueado->produccion_id,
                    'lote_codigo' => $loteBloqueado->codigo_lote,
                    'costo_unitario' => $costoUnitario,
                    'costo_total' => $costoTotal,
                    'lote_producto_id' => $loteBloqueado->getKey(),
                    'referencia_tipo' => self::REFERENCIA_MERMA,
                    'referencia_id' => $loteBloqueado->getKey(),
                ]);

                // No usar ProductoLoteService::consumir: excluye lotes vencidos.
                // KardexService reduce productos.stock exactamente una vez.
                $this->kardex->registrarEgreso(
                    $producto,
                    $cantidad,
                    self::MOTIVO." - Lote {$loteBloqueado->codigo_lote}",
                    $loteBloqueado->codigo_lote,
                    $costoUnitario,
                    $actorId,
                    'MERMA',
                    self::REFERENCIA_MERMA,
                    (int) $merma->getKey(),
                    (int) $loteBloqueado->getKey(),
                );

                $loteBloqueado->update([
                    'saldo_actual' => '0.000',
                    'estado' => LoteProducto::ESTADO_VENCIDO,
                ]);

                return $merma->refresh();
            }, 3),
        );
    }

    private function loteProcesable(LoteProducto $lote): bool
    {
        // El scheduler marca VENCIDO antes de invocar la baja. También se
        // acepta DISPONIBLE para permitir procesar de forma directa y atómica.
        if (! in_array($lote->estado, [LoteProducto::ESTADO_DISPONIBLE, LoteProducto::ESTADO_VENCIDO], true)) {
            return false;
        }
        if ($lote->fecha_vencimiento === null) {
            return false;
        }
        if (! $lote->fecha_vencimiento->lt(today())) {
            return false;
        }
        if (bccomp($this->decimal((string) $lote->saldo_actual, 3), '0', 3) <= 0) {
            return false;
        }

        return (int) $lote->empresa_id > 0;
    }

    private function productoConfiguradoParaBaja(Producto $producto): bool
    {
        return $producto->vida_util_dias !== null
            && (int) $producto->vida_util_dias > 0;
    }

    private function validarOperador(int $actorId): void
    {
        $valido = User::query()->whereKey($actorId)->where('estado', true)->exists();
        if (! $valido) {
            throw new DomainException('Kardex y merma requieren un usuario real, activo y perteneciente a la empresa.');
        }
    }

    private function decimal(string $valor, int $scale): string
    {
        if (! preg_match('/^-?\d+(?:\.\d+)?$/', $valor)) {
            throw new DomainException("Cantidad numérica no válida: {$valor}.");
        }

        return bcadd($valor, '0', $scale);
    }
}
