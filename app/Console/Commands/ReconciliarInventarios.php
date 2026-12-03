<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\HistorialInventario;
use App\Models\Inventario;
use App\Models\LoteInventario;
use App\Models\User;
use App\Services\LoteInventarioService;
use Illuminate\Console\Command;

/**
 * Conciliador de saldos de inventario (Bloque C, P2): reporta
 * `stock_actual` contra Σ lotes y contra el último asiente del kardex.
 * Con --apply, repara mediante LoteInventarioService::ajustar; idempotente.
 */
final class ReconciliarInventarios extends Command
{
    protected $signature = 'inventarios:reconciliar {--apply : Persiste reparación; sin esta opción solo simula} {--tolerancia=0.001}';

    protected $description = 'Detecta y repara descuadres stock vs lotes vs último asiente kardex (Bloque C)';

    public function handle(LoteInventarioService $lotes): int
    {
        $aplicar = (bool) $this->option('apply');
        $tolerancia = (float) $this->option('tolerancia');
        $diferencias = 0;

        Inventario::query()->where('controla_stock', true)->orderBy('id')->chunkById(200, function ($inventarios) use ($aplicar, $tolerancia, $lotes, &$diferencias): void {
            foreach ($inventarios as $inventario) {
                $saldoLotes = (float) LoteInventario::query()
                    ->where('inventario_id', $inventario->id)
                    ->where('saldo_actual', '>', 0)
                    ->sum('saldo_actual');
                $ultimo = HistorialInventario::query()
                    ->where('tipo_entidad', 'insumo')
                    ->where('entidad_id', $inventario->id)
                    ->whereNotNull('secuencia')
                    ->orderByDesc('secuencia')->first();

                $difLotes = round((float) $inventario->stock_actual - $saldoLotes, 4);
                $difUltimo = $ultimo !== null ? round((float) $inventario->stock_actual - (float) $ultimo->stock_posterior, 4) : 0.0;
                if (abs($difLotes) <= $tolerancia && abs($difUltimo) <= $tolerancia) {
                    continue;
                }

                $diferencias++;
                $this->line(sprintf(
                    'Inventario #%d · %s · stock=%s · Σlotes=%s · último asiente=%s · dif.lotes=%s · dif.ultimo=%s',
                    (int) $inventario->id,
                    $inventario->slug,
                    (string) round((float) $inventario->stock_actual, 3),
                    (string) round($saldoLotes, 3),
                    $ultimo !== null ? (string) round((float) $ultimo->stock_posterior, 3) : '-',
                    (string) $difLotes,
                    (string) $difUltimo,
                ));

                if ($aplicar && abs($difLotes) > $tolerancia) {
                    $actorId = User::query()->where('estado', true)->orderBy('id')->first()?->id ?? 0;
                    // Objetivo: stock_actual = Σ saldos de lotes (equivalente al último asiente).
                    $lotes->ajustar(
                        $inventario,
                        (float) $saldoLotes,
                        'Conciliación automática — diferencia stock vs lotes vs último asiente (Bloque C)',
                        $actorId,
                    );
                }
            }
        });

        $this->info(sprintf('%s: %d diferencias encontradas%s.',
            $aplicar ? 'Aplicado' : 'Simulación',
            $diferencias,
            $aplicar ? ' (reparadas)':''));

        return 0;
    }
}
