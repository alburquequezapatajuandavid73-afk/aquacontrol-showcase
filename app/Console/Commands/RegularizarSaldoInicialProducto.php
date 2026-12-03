<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\LoteProducto;
use App\Models\Producto;
use App\Support\EmpresaActual;
use Illuminate\Console\Command;

/**
 * Fase 5 (P1-3, Opción A): regulariza el stock histórico de producto terminado
 * con un lote virtual "SALDO INICIAL" por producto.
 *
 * Regla: para cada producto, el lote virtual cubre exactamente la diferencia
 * entre `productos.stock` y la suma de sus lotes reales no anulados. No modifica
 * en ningún caso `productos.stock` ni escribe asientos de Kardex: solo crea o
 * ajusta el lote de equilibrio para que el reporte de trazabilidad concilie.
 *
 * Es idempotente: ejecutarlo de nuevo deja el mismo resultado.
 */
final class RegularizarSaldoInicialProducto extends Command
{
    private const ORIGEN = LoteProducto::ORIGEN_SALDO_INICIAL;

    protected $signature = 'inventario:saldo-inicial-producto
                            {--apply : Persiste los lotes virtuales; sin esta opción solo simula}
                            {--tolerancia=0.001 : Diferencia mínima para considerar un ajuste}';

    protected $description = 'Crea o ajusta el lote virtual SALDO INICIAL de productos terminados sin tocar el stock';

    public function handle(EmpresaActual $empresaActual): int
    {
        $aplicar = (bool) $this->option('apply');
        $tolerancia = (float) $this->option('tolerancia');

        $creados = 0;
        $actualizados = 0;
        $sinCambios = 0;
        $sobreTrazados = 0;

        $procesar = function () use ($aplicar, $tolerancia, &$creados, &$actualizados, &$sinCambios, &$sobreTrazados): void {
            Producto::query()
                ->orderBy('id')
                ->chunkById(200, function ($productos) use ($aplicar, $tolerancia, &$creados, &$actualizados, &$sinCambios, &$sobreTrazados): void {
                    foreach ($productos as $producto) {
                        $stock = round((float) $producto->stock, 3);

                        $saldoOtrosLotes = round((float) LoteProducto::query()
                            ->where('producto_id', $producto->id)
                            ->where('estado', '!=', LoteProducto::ESTADO_ANULADO)
                            ->where('origen', '!=', self::ORIGEN)
                            ->sum('saldo_actual'), 3);

                        $objetivo = round($stock - $saldoOtrosLotes, 3);

                        if ($objetivo < -$tolerancia) {
                            $sobreTrazados++;
                            $this->warn(sprintf(
                                'Producto #%d %s: los lotes reales (%s) superan el stock (%s). El lote virtual se deja en 0.',
                                (int) $producto->id,
                                $producto->nombreProducto,
                                number_format($saldoOtrosLotes, 3),
                                number_format($stock, 3),
                            ));
                            $objetivo = 0.0;
                        }

                        if ($objetivo <= $tolerancia) {
                            $objetivo = 0.0;
                        }

                        $virtuales = LoteProducto::query()
                            ->where('producto_id', $producto->id)
                            ->where('origen', self::ORIGEN)
                            ->orderBy('id')
                            ->get();

                        /** @var LoteProducto|null $virtual */
                        $virtual = $virtuales->shift();

                        if ($virtual === null) {
                            if ($objetivo <= 0) {
                                $sinCambios++;

                                continue;
                            }

                            $this->line(sprintf(
                                'Producto #%d %s: crear lote virtual %s con saldo %s (stock %s, lotes reales %s).',
                                (int) $producto->id,
                                $producto->nombreProducto,
                                $this->codigo($producto),
                                number_format($objetivo, 3),
                                number_format($stock, 3),
                                number_format($saldoOtrosLotes, 3),
                            ));

                            if ($aplicar) {
                                LoteProducto::create([
                                    'producto_id' => $producto->id,
                                    'produccion_id' => null,
                                    'codigo_lote' => $this->codigo($producto),
                                    'origen' => self::ORIGEN,
                                    'fecha_produccion' => null,
                                    'fecha_vencimiento' => null,
                                    'cantidad_inicial' => $objetivo,
                                    'saldo_actual' => $objetivo,
                                    'costo_unitario' => round((float) $producto->costo_promedio, 4),
                                    'estado' => LoteProducto::ESTADO_DISPONIBLE,
                                ]);
                            }

                            $creados++;

                            continue;
                        }

                        // Solo debe existir un lote virtual canónico por producto.
                        foreach ($virtuales as $extra) {
                            if ((float) $extra->saldo_actual <= $tolerancia) {
                                continue;
                            }

                            if ($aplicar) {
                                $extra->update([
                                    'saldo_actual' => 0,
                                    'estado' => LoteProducto::ESTADO_AGOTADO,
                                ]);
                            }

                            $this->warn(sprintf(
                                'Producto #%d %s: lote virtual duplicado %s llevado a saldo 0.',
                                (int) $producto->id,
                                $producto->nombreProducto,
                                $extra->codigo_lote,
                            ));
                        }

                        $saldoVirtual = round((float) $virtual->saldo_actual, 3);
                        if (abs($saldoVirtual - $objetivo) <= $tolerancia) {
                            $sinCambios++;

                            continue;
                        }

                        $this->line(sprintf(
                            'Producto #%d %s: ajustar lote virtual %s de %s a %s.',
                            (int) $producto->id,
                            $producto->nombreProducto,
                            $virtual->codigo_lote,
                            number_format($saldoVirtual, 3),
                            number_format($objetivo, 3),
                        ));

                        if ($aplicar) {
                            $virtual->update([
                                'cantidad_inicial' => max((float) $virtual->cantidad_inicial, $objetivo),
                                'saldo_actual' => $objetivo,
                                'estado' => $objetivo > 0
                                    ? LoteProducto::ESTADO_DISPONIBLE
                                    : LoteProducto::ESTADO_AGOTADO,
                                'costo_unitario' => (float) $virtual->costo_unitario > 0
                                    ? $virtual->costo_unitario
                                    : round((float) $producto->costo_promedio, 4),
                            ]);
                        }

                        $actualizados++;
                    }
                });
        };

        // Se ejecuta una vez por empresa para que el lote virtual nazca con el
        // `empresa_id` correcto; sin contexto, el scope global abarcaría todo.
        if ($empresaActual->id() !== null) {
            $procesar();
        } else {
            $empresaActual->paraCada(function () use ($procesar): void {
                $procesar();
            });
        }

        $this->info(sprintf(
            '%s: %d lote(s) virtual(es) creado(s), %d actualizado(s), %d sin cambios, %d producto(s) con lotes reales por encima del stock. %s',
            $aplicar ? 'Aplicado' : 'Simulación',
            $creados,
            $actualizados,
            $sinCambios,
            $sobreTrazados,
            $aplicar ? '' : 'Ejecuta con --apply para persistir.',
        ));

        return self::SUCCESS;
    }

    private function codigo(Producto $producto): string
    {
        return 'SALDO-INICIAL-P'.$producto->id;
    }
}
