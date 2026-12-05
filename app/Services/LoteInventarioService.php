<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Actividad;
use App\Models\ConsumoLote;
use App\Models\HistorialInventario;
use App\Models\Inventario;
use App\Models\LoteInventario;
use App\Models\Merma;
use App\Models\MovimientoEnvase;
use App\Models\Produccion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class LoteInventarioService
{
    public function __construct(
        private readonly InventarioService $inventarioService,
        private readonly EnvaseService $envases,
    ) {}

    /**
     * Consume por FEFO y usa FIFO cuando el insumo no tiene vencimiento.
     *
     * @return array{costo_total: float, lotes: Collection<int, ConsumoLote>}
     */
    public function consumir(
        Inventario $inventario,
        float $cantidad,
        string $concepto,
        ?Produccion $produccion,
        int $actorId,
        string $tipo = 'CONSUMO',
    ): array {
        if ($cantidad <= 0) {
            return ['costo_total' => 0.0, 'lotes' => collect()];
        }

        return DB::transaction(function () use ($inventario, $cantidad, $concepto, $produccion, $actorId, $tipo): array {
            $inventario = Inventario::query()->lockForUpdate()->findOrFail($inventario->id);
            $this->validarSaldoAgregadoContraLotes($inventario);

            // Identificamos los lotes vencidos con saldo antes de marcarlos, para
            // poder explicar al usuario el motivo real cuando el consumo no alcance.
            $vencidosConSaldo = LoteInventario::query()
                ->where('inventario_id', $inventario->id)
                ->where('saldo_actual', '>', 0)
                ->whereDate('fecha_vencimiento', '<', now()->toDateString())
                ->get();

            if ($vencidosConSaldo->isNotEmpty()) {
                LoteInventario::query()
                    ->whereIn('id', $vencidosConSaldo->pluck('id'))
                    ->update(['estado' => 'VENCIDO']);
            }

            $lotes = LoteInventario::query()
                ->where('inventario_id', $inventario->id)
                ->where('saldo_actual', '>', 0)
                ->where('estado', 'DISPONIBLE')
                ->orderByRaw('CASE WHEN fecha_vencimiento IS NULL THEN 1 ELSE 0 END')
                ->orderBy('fecha_vencimiento')
                ->orderBy('fecha_ingreso')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $disponible = (float) $lotes->sum('saldo_actual');

            if ($disponible + 0.0001 < $cantidad) {
                throw new RuntimeException(
                    $this->mensajeFaltante($inventario, $cantidad, $disponible, $vencidosConSaldo),
                );
            }

            $pendiente = $cantidad;
            $costoTotal = 0.0;
            $consumos = collect();

            foreach ($lotes as $lote) {
                if ($pendiente <= 0.0001) {
                    break;
                }

                $tomada = min($pendiente, (float) $lote->saldo_actual);
                $nuevoSaldo = max(0, (float) $lote->saldo_actual - $tomada);
                $lote->update([
                    'saldo_actual' => $nuevoSaldo,
                    'estado' => $nuevoSaldo <= 0.0001 ? 'AGOTADO' : 'DISPONIBLE',
                ]);

                $this->inventarioService->registrarEgreso(
                    $inventario,
                    $tomada,
                    $concepto,
                    $lote->codigo_lote,
                    (float) $lote->costo_unitario,
                    $actorId,
                    str_starts_with(strtoupper($tipo), 'MERMA') ? 'MERMA' : 'SALIDA',
                    $produccion ? 'PRODUCCION' : strtoupper($tipo),
                    $produccion?->id,
                );

                $costo = round($tomada * (float) $lote->costo_unitario, 2);
                $consumos->push(ConsumoLote::create([
                    'lote_inventario_id' => $lote->id,
                    'produccion_id' => $produccion?->id,
                    'inventario_id' => $inventario->id,
                    'user_id' => $actorId,
                    'tipo' => $tipo,
                    'cantidad' => $tomada,
                    'costo_unitario' => $lote->costo_unitario,
                    'costo_total' => $costo,
                    'concepto' => $concepto,
                ]));
                $costoTotal += $costo;
                $pendiente -= $tomada;
            }

            return ['costo_total' => round($costoTotal, 2), 'lotes' => $consumos];
        });
    }

    /**
     * Da de baja un lote vencido con saldo: descuenta stock por Kardex, registra
     * la merma y deja el lote en cero. Es una operación manual y auditada porque
     * el descarte físico lo confirma el administrador.
     *
     * @return array{cantidad: float, costo_total: float, merma_id: int}
     */
    public function darDeBajaVencido(LoteInventario $lote, int $actorId, ?string $motivo = null): array
    {
        return DB::transaction(function () use ($lote, $actorId, $motivo): array {
            $lote = LoteInventario::query()->lockForUpdate()->findOrFail($lote->id);
            $inventario = Inventario::query()->lockForUpdate()->findOrFail($lote->inventario_id);

            $cantidad = round((float) $lote->saldo_actual, 3);
            if ($cantidad <= 0.0001) {
                throw new RuntimeException('El lote ya no tiene saldo para dar de baja.');
            }
            if ($inventario->naturaleza === 'CONTROL_ENVASE') {
                throw new RuntimeException(
                    'Los envases en planta no vencen: su lote representa custodia física. Corrige el saldo con una toma física o registra una merma por rotura; no uses la baja por vencimiento.',
                );
            }
            if ($lote->fecha_vencimiento === null || ! $lote->fecha_vencimiento->lt(today())) {
                throw new RuntimeException('Solo se pueden dar de baja lotes vencidos con saldo.');
            }
            if ((float) $inventario->stock_actual + 0.0001 < $cantidad) {
                throw new RuntimeException("El stock de {$inventario->nombre_insumo} es menor al saldo del lote. Concilia el inventario antes de continuar.");
            }

            $costoUnitario = (float) $lote->costo_unitario;
            $costoTotal = round($cantidad * $costoUnitario, 2);
            $motivo = trim((string) ($motivo ?: 'Baja por vencimiento'));
            $concepto = "Baja de lote vencido {$lote->codigo_lote}: {$motivo}";

            $this->inventarioService->registrarEgreso(
                $inventario,
                $cantidad,
                $concepto,
                $lote->codigo_lote,
                $costoUnitario,
                $actorId,
                'MERMA',
                'BAJA_LOTE_VENCIDO',
                $lote->id,
            );

            $lote->update(['saldo_actual' => 0, 'estado' => 'AGOTADO']);

            $merma = Merma::create([
                'user_id' => $actorId,
                'inventario_id' => $inventario->id,
                'cantidad' => $cantidad,
                'categoria' => 'insumo',
                'motivo' => 'Baja de lote vencido',
                'etapa_proceso' => 'Almacén',
                'observaciones' => trim("Lote {$lote->codigo_lote} venció el ".($lote->fecha_vencimiento?->format('d/m/Y') ?? '-').". {$motivo}"),
                'lote_codigo' => $lote->codigo_lote,
                'costo_unitario' => $costoUnitario,
                'costo_total' => $costoTotal,
                'referencia_tipo' => 'LOTE_INVENTARIO',
                'referencia_id' => $lote->id,
            ]);

            // Un envase nuevo existe en dos dimensiones: saldo asignable a
            // recetas y custodia física en planta. Si se descarta el lote
            // asignable, la misma unidad debe salir del fondo físico para que
            // la tarjeta "Envases en planta" no quede inflada.
            $this->bajaFisicaEnvaseNuevo($inventario, $lote, $cantidad, $concepto, $actorId);

            Actividad::registrar(
                'stock',
                'Baja de lote vencido',
                "Se dieron de baja {$cantidad} {$inventario->unidad_medida} de {$inventario->nombre_insumo} (lote {$lote->codigo_lote}): {$motivo}",
                $actorId,
            );

            return ['cantidad' => $cantidad, 'costo_total' => $costoTotal, 'merma_id' => (int) $merma->id];
        }, 3);
    }

    /**
     * Acompaña la baja de un lote de envase nuevo con la salida del mismo
     * número de unidades del fondo físico de su presentación.
     */
    private function bajaFisicaEnvaseNuevo(
        Inventario $inventario,
        LoteInventario $lote,
        float $cantidad,
        string $concepto,
        int $actorId,
    ): void {
        if (! $this->esEnvaseNuevo($inventario)) {
            return;
        }

        $tipoEnvaseId = $this->envases->tipoIdDeInsumo($inventario);
        $fondoBase = $this->envases->inventarioPlanta($tipoEnvaseId);
        $fondo = Inventario::query()->lockForUpdate()->findOrFail($fondoBase->id);

        if ((float) $fondo->stock_actual + 0.0001 < $cantidad) {
            throw new RuntimeException(
                "El fondo físico de {$fondo->nombre_insumo} no tiene saldo suficiente para acompañar la baja del envase nuevo. Concilia el fondo antes de continuar.",
            );
        }

        $this->consumir(
            $fondo,
            $cantidad,
            "Baja física de envase nuevo por vencimiento: {$lote->codigo_lote}",
            null,
            $actorId,
            'MERMA_ENVASE',
        );

        MovimientoEnvase::create([
            'tipo_envase_id' => $tipoEnvaseId,
            'user_id' => $actorId,
            'tipo_movimiento' => 'BAJA_FISICA',
            'cantidad' => (int) round($cantidad),
            'origen' => 'PLANTA',
            'destino' => 'BAJA',
            'observacion' => "Baja de lote vencido {$lote->codigo_lote}: {$concepto}",
        ]);
    }

    private function esEnvaseNuevo(Inventario $inventario): bool
    {
        return $inventario->naturaleza === 'ENVASE_NUEVO'
            || in_array($inventario->slug, ['envase_nuevo_20l', 'envases_nuevos'], true);
    }

    public function registrarIngresoConLote(
        Inventario $inventario,
        float $cantidad,
        string $concepto,
        string $codigoLote,
        int $actorId,
        ?float $costoUnitario = null,
        string $categoria = 'ENTREGA',
        ?string $referenciaTipo = null,
        ?int $referenciaId = null,
        ?string $fechaIngreso = null,
    ): LoteInventario {
        if ($cantidad <= 0) {
            throw new RuntimeException('La cantidad de ingreso debe ser mayor a cero.');
        }

        return DB::transaction(function () use ($inventario, $cantidad, $concepto, $codigoLote, $actorId, $costoUnitario, $categoria, $referenciaTipo, $referenciaId, $fechaIngreso): LoteInventario {
            $inventario = Inventario::query()->lockForUpdate()->findOrFail($inventario->id);
            $this->validarSaldoAgregadoContraLotes($inventario);
            $costo = $costoUnitario ?? (float) $inventario->precio_unitario;

            $this->inventarioService->registrarIngreso(
                $inventario,
                $cantidad,
                $concepto,
                $codigoLote,
                $costo,
                $actorId,
                $categoria,
                $referenciaTipo,
                $referenciaId,
            );

            return LoteInventario::create([
                'inventario_id' => $inventario->id,
                'codigo_lote' => $codigoLote,
                'fecha_ingreso' => $fechaIngreso ?? today(),
                'cantidad_inicial' => $cantidad,
                'saldo_actual' => $cantidad,
                'costo_unitario' => $costo,
                'estado' => 'DISPONIBLE',
            ]);
        }, 3);
    }

    public function ajustar(
        Inventario $inventario,
        float $stockFisico,
        string $justificacion,
        int $actorId,
    ): HistorialInventario {
        return DB::transaction(function () use ($inventario, $stockFisico, $justificacion, $actorId): HistorialInventario {
            $inventario = Inventario::query()->lockForUpdate()->findOrFail($inventario->id);
            $stockSistema = (float) $inventario->stock_actual;
            $saldoLotes = (float) LoteInventario::query()
                ->where('inventario_id', $inventario->id)
                ->where('saldo_actual', '>', 0)
                ->lockForUpdate()
                ->sum('saldo_actual');
            // La toma física es también el único punto autorizado para conciliar
            // saldos heredados sin lote: los lotes deben terminar en el mismo stock físico.
            $diferencia = round($stockFisico - $saldoLotes, 3);

            if ($diferencia > 0.0001) {
                LoteInventario::create([
                    'inventario_id' => $inventario->id,
                    'codigo_lote' => 'AJUSTE-'.$inventario->id.'-'.now()->format('YmdHisv'),
                    'fecha_ingreso' => today(),
                    'cantidad_inicial' => $diferencia,
                    'saldo_actual' => $diferencia,
                    'costo_unitario' => $inventario->precio_unitario,
                    'estado' => 'DISPONIBLE',
                ]);
            } elseif ($diferencia < -0.0001) {
                $pendiente = abs($diferencia);
                $lotes = LoteInventario::query()
                    ->where('inventario_id', $inventario->id)
                    ->where('saldo_actual', '>', 0)
                    ->orderByRaw('CASE WHEN fecha_vencimiento IS NULL THEN 1 ELSE 0 END')
                    ->orderBy('fecha_vencimiento')
                    ->orderBy('fecha_ingreso')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                foreach ($lotes as $lote) {
                    if ($pendiente <= 0.0001) {
                        break;
                    }
                    $cantidad = min($pendiente, (float) $lote->saldo_actual);
                    $saldo = max(0, (float) $lote->saldo_actual - $cantidad);
                    $lote->update(['saldo_actual' => $saldo, 'estado' => $saldo <= 0.0001 ? 'AGOTADO' : 'DISPONIBLE']);
                    ConsumoLote::create([
                        'lote_inventario_id' => $lote->id,
                        'inventario_id' => $inventario->id,
                        'user_id' => $actorId,
                        'tipo' => 'AJUSTE',
                        'cantidad' => $cantidad,
                        'costo_unitario' => $lote->costo_unitario,
                        'costo_total' => round($cantidad * (float) $lote->costo_unitario, 2),
                        'concepto' => $justificacion,
                    ]);
                    $pendiente -= $cantidad;
                }

                if ($pendiente > 0.0001) {
                    throw new RuntimeException("Los lotes de {$inventario->nombre_insumo} no cubren el ajuste solicitado.");
                }
            }

            return $this->inventarioService->registrarAjuste($inventario, $stockFisico, $justificacion, $actorId);
        }, 3);
    }

    private function mensajeFaltante(
        Inventario $inventario,
        float $cantidad,
        float $disponible,
        Collection $vencidos,
    ): string {
        $nombre = $inventario->nombre_insumo;
        $unidad = $inventario->unidad_medida;

        $detalleVencidos = $vencidos
            ->map(fn (LoteInventario $lote): string => sprintf(
                '%s (venció el %s, saldo %s %s)',
                $lote->codigo_lote,
                $lote->fecha_vencimiento?->format('d/m/Y') ?? '-',
                number_format((float) $lote->saldo_actual, 3),
                $unidad,
            ))
            ->implode('; ');

        if ($disponible <= 0.0001) {
            if ($vencidos->isNotEmpty()) {
                return "No hay lotes vigentes de {$nombre}: el lote {$detalleVencidos} está vencido. "
                    .'Registra una nueva compra con un lote y una fecha de vencimiento futura.';
            }

            return "No hay lotes con saldo disponible para {$nombre}. "
                .'Registra una compra o un ajuste autorizado antes de consumir.';
        }

        $mensaje = sprintf(
            'Saldo insuficiente de %s: se requieren %s %s y solo hay %s %s en lotes vigentes.',
            $nombre,
            number_format($cantidad, 3),
            $unidad,
            number_format($disponible, 3),
            $unidad,
        );

        if ($vencidos->isNotEmpty()) {
            $mensaje .= " Lotes vencidos con saldo: {$detalleVencidos}.";
        }

        return $mensaje;
    }

    private function validarSaldoAgregadoContraLotes(Inventario $inventario): void
    {
        $saldoLotes = (float) LoteInventario::query()
            ->where('inventario_id', $inventario->id)
            ->where('saldo_actual', '>', 0)
            ->sum('saldo_actual');
        $diferencia = round((float) $inventario->stock_actual - $saldoLotes, 3);

        if (abs($diferencia) > 0.0001) {
            throw new RuntimeException(
                "El stock de {$inventario->nombre_insumo} no coincide con sus lotes. Registra una conciliación autorizada antes de continuar.",
            );
        }
    }
}
