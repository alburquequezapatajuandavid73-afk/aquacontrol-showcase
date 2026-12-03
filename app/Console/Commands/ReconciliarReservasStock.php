<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\IncidenciaReparto;
use App\Models\ReservaStockPedido;
use App\Services\DeliveryService;
use Illuminate\Console\Command;

/**
 * Libera reservas de stock que quedaron atascadas en pedidos ya cerrados o
 * con una incidencia que no se reprograma.
 */
final class ReconciliarReservasStock extends Command
{
    protected $signature = 'reservas:reconciliar {--apply : Persiste los cambios; sin esta opción solo simula}';

    protected $description = 'Libera reservas de stock huérfanas o de pedidos no reprogramables';

    public function handle(): int
    {
        $aplicar = (bool) $this->option('apply');
        $liberadas = 0;

        ReservaStockPedido::query()
            ->where('estado', ReservaStockPedido::RESERVADA)
            ->with('pedido')
            ->orderBy('id')
            ->chunkById(200, function ($reservas) use ($aplicar, &$liberadas): void {
                foreach ($reservas as $reserva) {
                    $pedido = $reserva->pedido;
                    $motivo = $this->motivoLiberacion($pedido);
                    if ($motivo === null) {
                        continue;
                    }

                    $this->line(sprintf(
                        'Reserva #%d · pedido %s · %s',
                        $reserva->id,
                        $pedido?->codigo_comprobante ?? 'inexistente',
                        $motivo,
                    ));

                    if ($aplicar) {
                        $reserva->update([
                            'estado' => ReservaStockPedido::LIBERADA,
                            'liberada_at' => now(),
                            'consumida_at' => null,
                        ]);
                    }
                    $liberadas++;
                }
            });

        $this->info(sprintf(
            '%s: %d reserva(s) liberada(s).',
            $aplicar ? 'Aplicado' : 'Simulación',
            $liberadas,
        ));

        return self::SUCCESS;
    }

    private function motivoLiberacion(?\App\Models\Pedido $pedido): ?string
    {
        if ($pedido === null) {
            return 'pedido inexistente';
        }

        if (in_array($pedido->estado_entrega, [DeliveryService::CANCELADO, DeliveryService::ENTREGADO], true)) {
            return "pedido {$pedido->estado_entrega}";
        }

        if ($pedido->estado_entrega !== DeliveryService::CON_INCIDENCIA) {
            return null;
        }

        $incidencia = IncidenciaReparto::query()
            ->whereHas('entrega', fn ($query) => $query->where('pedido_id', $pedido->id))
            ->latest('id')
            ->first();

        if ($incidencia === null || ! IncidenciaReparto::debeReprogramar($incidencia->tipo)) {
            return 'incidencia no reprogramable';
        }

        return null;
    }
}
