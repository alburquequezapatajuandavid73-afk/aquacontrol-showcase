<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\HistorialInventario;
use App\Models\LoteProducto;
use App\Models\Producto;
use App\Support\EmpresaActual;
use Illuminate\Console\Command;

/**
 * Conciliación de solo lectura para producto terminado.
 * No repone stock, no crea merma y no altera lotes: solo muestra diferencias.
 */
final class ReconciliarProductos extends Command
{
    protected $signature = 'inventario:reconciliar-productos {--tolerancia=0.001}';

    protected $description = 'Compara stock físico, lotes, vencidos y último Kardex sin modificar datos';

    public function handle(EmpresaActual $empresaActual): int
    {
        $tolerancia = $this->decimal((string) $this->option('tolerancia'), 3);
        $diferencias = 0;

        $empresaActual->paraCada(function () use ($tolerancia, &$diferencias): void {
            Producto::query()->orderBy('id')->chunkById(200, function ($productos) use ($tolerancia, &$diferencias): void {
                foreach ($productos as $producto) {
                    $stock = $this->decimal((string) $producto->stock, 3);
                    $saldoLotes = $this->decimal((string) LoteProducto::query()
                        ->where('producto_id', $producto->getKey())
                        ->where('estado', '!=', LoteProducto::ESTADO_ANULADO)
                        ->sum('saldo_actual'), 3);
                    $saldoVencido = $this->decimal((string) LoteProducto::query()
                        ->where('producto_id', $producto->getKey())
                        ->where('estado', '!=', LoteProducto::ESTADO_ANULADO)
                        ->whereNotNull('fecha_vencimiento')
                        ->whereDate('fecha_vencimiento', '<', today())
                        ->sum('saldo_actual'), 3);
                    $ultimoKardex = HistorialInventario::query()
                        ->where('tipo_entidad', 'producto')
                        ->where('entidad_id', $producto->getKey())
                        ->orderByDesc('secuencia')
                        ->value('stock_posterior');

                    $diferenciaKardex = $ultimoKardex === null
                        ? '0.000'
                        : bcsub($stock, $this->decimal((string) $ultimoKardex, 3), 3);
                    $sinLoteEstimado = bcsub($stock, $saldoLotes, 3);

                    $tieneDiferencia = bccomp($this->abs($diferenciaKardex), $tolerancia, 3) > 0;
                    if ($tieneDiferencia) {
                        $diferencias++;
                    }

                    $this->line(sprintf(
                        'Producto #%d %s · stock=%s · Σlotes=%s · vencido=%s · sin_lote_estimado=%s · ultimo_kardex=%s · dif_kardex=%s%s',
                        (int) $producto->getKey(),
                        $producto->nombreProducto,
                        $stock,
                        $saldoLotes,
                        $saldoVencido,
                        $sinLoteEstimado,
                        $ultimoKardex === null ? '-' : $this->decimal((string) $ultimoKardex, 3),
                        $diferenciaKardex,
                        $tieneDiferencia ? ' · REVISAR' : '',
                    ));
                }
            });
        });

        $this->info("Diferencias Kardex superiores a {$tolerancia}: {$diferencias}.");
        $this->line('sin_lote_estimado incluye stock sin lote y posibles descuadres; revisa antes de conciliar.');

        return self::SUCCESS;
    }

    private function decimal(string $valor, int $scale): string
    {
        return bcadd($valor === '' ? '0' : $valor, '0', $scale);
    }

    private function abs(string $valor): string
    {
        return bccomp($valor, '0', 3) < 0 ? bcsub('0', $valor, 3) : $valor;
    }
}
