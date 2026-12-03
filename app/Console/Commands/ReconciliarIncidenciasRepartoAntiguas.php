<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\IncidenciaReparto;
use App\Models\Inventario;
use App\Models\MovimientoEnvase;
use App\Models\Pedido;
use App\Models\ReservaStockPedido;
use App\Services\DeliveryService;
use App\Services\LoteInventarioService;
use App\Services\MermaRepartoService;
use App\Services\TrackingOutboxService;
use App\Support\EmpresaActual;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ReconciliarIncidenciasRepartoAntiguas extends Command
{
    protected $signature = 'delivery:reconciliar-incidencias-antiguas';

    protected $description = 'Migra incidencias terminales antiguas al flujo auditable de reprogramación';

    public function handle(MermaRepartoService $mermas, LoteInventarioService $lotes, TrackingOutboxService $tracking): int
    {
        $pedidos = Pedido::query()->where('estado_entrega', DeliveryService::CON_INCIDENCIA)->pluck('empresa_id', 'id');
        $procesados = 0;

        foreach ($pedidos as $pedidoId => $empresaId) {
            // Los fondos de envases (slug envases_planta) son propios de cada empresa.
            app(EmpresaActual::class)->ejecutarComo((int) $empresaId, fn () => DB::transaction(function () use ($pedidoId, $mermas, $lotes, $tracking, &$procesados): void {
                $pedido = Pedido::query()->with([
                    'detalles.producto.insumos', 'reservasStock',
                    'delivery.incidencias.detalle.producto.insumos',
                ])->lockForUpdate()->findOrFail($pedidoId);
                if ($pedido->estado_entrega !== DeliveryService::CON_INCIDENCIA) {
                    return;
                }
                $entrega = $pedido->delivery;
                $incidencia = $entrega?->incidencias->sortByDesc('id')->first();
                if (! $entrega || ! $incidencia) {
                    return;
                }

                if ($incidencia->tipo !== IncidenciaReparto::CLIENTE_AUSENTE && ! $incidencia->merma) {
                    $detalle = $incidencia->detalle;
                    if ($detalle) {
                        $mermas->registrar($incidencia, $detalle, (int) $incidencia->cantidad, (int) $incidencia->reportado_por_id);
                    }
                }

                $yaConcilioEnvases = MovimientoEnvase::query()->where('pedido_id', $pedido->id)
                    ->whereIn('tipo_movimiento', ['RETORNO_INCIDENCIA', 'BAJA_FISICA'])->exists();
                if (! $yaConcilioEnvases) {
                    foreach ($pedido->detalles as $linea) {
                        $afectadas = $incidencia->pedido_detalle_id === $linea->id
                            ? (int) $incidencia->cantidad
                            : 0;
                        $retornadas = $incidencia->tipo === IncidenciaReparto::CLIENTE_AUSENTE
                            ? (int) $linea->cantidad
                            : max(0, (int) $linea->cantidad - $afectadas);
                        $envasesUnidad = (int) $linea->producto->cantidadEnvasesPorUnidad();
                        if ($envasesUnidad < 1) {
                            continue;
                        }
                        $envasesPlanta = Inventario::query()->where('slug', 'envases_planta')->firstOrFail();
                        $retorno = $retornadas * $envasesUnidad;
                        $baja = $afectadas * $envasesUnidad;
                        if ($retorno > 0) {
                            $lotes->registrarIngresoConLote(
                                $envasesPlanta, $retorno,
                                "Conciliación de retorno - Pedido #{$pedido->codigo_comprobante}",
                                'RET-LEGACY-'.$incidencia->id.'-'.$linea->id,
                                (int) $incidencia->reportado_por_id,
                                referenciaTipo: 'INCIDENCIA_REPARTO', referenciaId: $incidencia->id,
                            );
                            $this->movimientoEnvase($pedido, $incidencia, $retorno, 'RETORNO_INCIDENCIA', 'PLANTA');
                        }
                        if ($baja > 0) {
                            $this->movimientoEnvase($pedido, $incidencia, $baja, 'BAJA_FISICA', 'BAJA');
                        }
                    }
                }

                $reprogramar = IncidenciaReparto::debeReprogramar($incidencia->tipo);
                $reservaLiberada = $pedido->reservasStock->every(
                    fn (ReservaStockPedido $reserva): bool => $reserva->estado === ReservaStockPedido::LIBERADA,
                );
                if (! $reprogramar && $reservaLiberada && $yaConcilioEnvases) {
                    // CLIENTE_REFUSO permanece en CON_INCIDENCIA: ya está conciliado.
                    return;
                }

                if ($reprogramar) {
                    $pedido->reservasStock()->update([
                        'estado' => ReservaStockPedido::RESERVADA,
                        'consumida_at' => null,
                        'liberada_at' => null,
                    ]);
                } else {
                    $pedido->reservasStock()->update([
                        'estado' => ReservaStockPedido::LIBERADA,
                        'consumida_at' => null,
                        'liberada_at' => now(),
                    ]);
                }
                $estadoDestino = $reprogramar
                    ? DeliveryService::REPROGRAMACION_PENDIENTE
                    : DeliveryService::CON_INCIDENCIA;
                $pedido->update([
                    'estado_entrega' => $estadoDestino,
                    'stock_despachado_at' => null,
                ]);
                $tracking->registrar(
                    $pedido->refresh(),
                    $estadoDestino,
                    $reprogramar
                        ? 'La entrega presentó una incidencia. Prepararemos la reposición del mismo pedido sin costo adicional.'
                        : 'El cliente rechazó el pedido; el stock volvió a planta y la planta revisará la incidencia.',
                );
                $procesados++;
            }, 3));
        }

        $this->info("Incidencias antiguas conciliadas: {$procesados}.");

        return self::SUCCESS;
    }

    private function movimientoEnvase(Pedido $pedido, IncidenciaReparto $incidencia, int $cantidad, string $tipo, string $destino): void
    {
        MovimientoEnvase::create([
            'cliente_id' => $pedido->cliente_id,
            'pedido_id' => $pedido->id,
            'user_id' => $incidencia->reportado_por_id,
            'tipo_movimiento' => $tipo,
            'cantidad' => $cantidad,
            'origen' => 'TRANSITO',
            'destino' => $destino,
            'observacion' => "Conciliación de incidencia #{$incidencia->id} en {$pedido->codigo_comprobante}",
        ]);
    }
}
