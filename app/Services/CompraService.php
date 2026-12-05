<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Actividad;
use App\Models\Compra;
use App\Models\DetalleCompra;
use App\Models\Inventario;
use App\Models\LoteInventario;
use App\Models\MovimientoEnvase;
use App\Models\Proveedor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CompraService
{
    public function __construct(
        private readonly InventarioService $inventarioService,
        private readonly LoteInventarioService $loteInventarioService,
        private readonly EnvaseService $envaseService,
    ) {}

    /** @param array<string, mixed> $data */
    public function crear(array $data, int $actorId): Compra
    {
        return DB::transaction(function () use ($data, $actorId): Compra {
            $estadoSolicitado = $data['estado_compra'];
            $compra = $this->guardarCabeceraYDetalles(new Compra, $data, $actorId);

            if ($estadoSolicitado === Compra::RECIBIDA) {
                $this->recepcionarBloqueada($compra, $actorId);
            }

            Actividad::registrar(
                'compra',
                $estadoSolicitado === Compra::RECIBIDA ? 'Compra registrada y recibida' : 'Borrador de compra registrado',
                "Compra {$compra->serie_numero} por S/ ".number_format((float) $compra->total, 2),
                $actorId,
            );

            return $compra->fresh(['proveedor', 'detalles.inventario', 'detalles.lote']);
        }, 3);
    }

    /** @param array<string, mixed> $data */
    public function actualizarBorrador(Compra $compra, array $data, int $actorId): Compra
    {
        return DB::transaction(function () use ($compra, $data, $actorId): Compra {
            $compra = Compra::query()->lockForUpdate()->findOrFail($compra->id);
            if ($compra->estado_compra !== Compra::BORRADOR) {
                throw ValidationException::withMessages(['compra' => 'Solo se pueden editar compras en BORRADOR.']);
            }

            $compra->detalles()->delete();
            $estadoSolicitado = $data['estado_compra'];
            $compra = $this->guardarCabeceraYDetalles($compra, $data, $actorId);
            if ($estadoSolicitado === Compra::RECIBIDA) {
                $this->recepcionarBloqueada($compra, $actorId);
            }

            Actividad::registrar('compra', 'Borrador de compra actualizado', "Compra {$compra->serie_numero}", $actorId);

            return $compra->fresh(['proveedor', 'detalles.inventario', 'detalles.lote']);
        }, 3);
    }

    public function recepcionar(Compra $compra, int $actorId): Compra
    {
        return DB::transaction(function () use ($compra, $actorId): Compra {
            $compra = Compra::query()->with('detalles.inventario')->lockForUpdate()->findOrFail($compra->id);
            $this->recepcionarBloqueada($compra, $actorId);
            Actividad::registrar('compra', 'Compra recibida', "Compra {$compra->serie_numero}; stock y lotes actualizados", $actorId);

            return $compra->fresh(['detalles.lote']);
        }, 3);
    }

    public function anular(Compra $compra, string $motivo, int $actorId): Compra
    {
        return DB::transaction(function () use ($compra, $motivo, $actorId): Compra {
            $compra = Compra::query()->with(['detalles.inventario', 'detalles.lote.inventario'])->lockForUpdate()->findOrFail($compra->id);
            if ($compra->estado_compra === Compra::ANULADA) {
                throw ValidationException::withMessages(['compra' => 'La compra ya se encuentra anulada.']);
            }

            if ($compra->estado_compra === Compra::RECIBIDA) {
                $sinLote = $compra->detalles->first(fn (DetalleCompra $detalle): bool => $detalle->lote === null);
                $consumido = $compra->detalles->first(fn (DetalleCompra $detalle): bool => $detalle->lote !== null
                    && abs((float) $detalle->lote->saldo_actual - (float) $detalle->lote->cantidad_inicial) > 0.0001);
                if ($sinLote || $consumido) {
                    throw ValidationException::withMessages([
                        'compra' => 'No se puede anular: uno o más lotes ya fueron consumidos o pertenecen al historial anterior.',
                    ]);
                }

                foreach ($compra->detalles as $detalle) {
                    $lote = LoteInventario::query()->lockForUpdate()->findOrFail($detalle->lote->id);
                    $inventario = Inventario::query()->lockForUpdate()->findOrFail($lote->inventario_id);
                    $stockAnterior = (float) $inventario->stock_actual;
                    $cantidad = (float) $lote->cantidad_inicial;
                    $valorRestante = ($stockAnterior * (float) $inventario->precio_unitario)
                        - ($cantidad * (float) $lote->costo_unitario);

                    $this->inventarioService->registrarEgreso(
                        $inventario,
                        $cantidad,
                        "Anulación de compra {$compra->serie_numero}",
                        $lote->codigo_lote,
                        (float) $lote->costo_unitario,
                        $actorId,
                    );
                    $stockPosterior = (float) $inventario->fresh()->stock_actual;
                    $inventario->update(['precio_unitario' => $stockPosterior > 0 ? max(0, $valorRestante / $stockPosterior) : 0]);
                    $lote->update(['saldo_actual' => 0, 'estado' => 'ANULADO']);

                    if ($detalle->inventario->naturaleza === 'ENVASE_NUEVO' || in_array($detalle->inventario->slug, ['envase_nuevo_20l', 'envases_nuevos'], true)) {
                        $tipoEnvaseId = $this->envaseService->tipoIdDeInsumo($detalle->inventario);
                        $envasesPlantaBase = $this->envaseService->inventarioPlanta($tipoEnvaseId);
                        $envasesPlanta = Inventario::query()->lockForUpdate()->findOrFail($envasesPlantaBase->id);
                        $stockPlantaAnterior = (float) $envasesPlanta->stock_actual;
                        $consumoFisico = $this->loteInventarioService->consumir(
                            $envasesPlanta,
                            $cantidad,
                            "Salida física por anulación de compra {$compra->serie_numero}",
                            null,
                            $actorId,
                            'ANULACION_COMPRA',
                        );
                        $valorPlantaRestante = ($stockPlantaAnterior * (float) $envasesPlanta->precio_unitario)
                            - (float) $consumoFisico['costo_total'];
                        $stockPlantaPosterior = (float) $envasesPlanta->fresh()->stock_actual;
                        $envasesPlanta->update([
                            'precio_unitario' => $stockPlantaPosterior > 0
                                ? max(0, $valorPlantaRestante / $stockPlantaPosterior)
                                : 0,
                        ]);
                    }
                }

                foreach ($compra->movimientosEnvases()->where('tipo_movimiento', 'COMPRA_NUEVO')->get() as $movimiento) {
                    MovimientoEnvase::create([
                        'tipo_envase_id' => $movimiento->tipo_envase_id,
                        'compra_id' => $compra->id,
                        'user_id' => $actorId,
                        'tipo_movimiento' => 'REVERSO_COMPRA',
                        'cantidad' => $movimiento->cantidad,
                        'origen' => 'PLANTA',
                        'destino' => 'PROVEEDOR',
                        'observacion' => "Reversión por anulación de {$compra->serie_numero}",
                    ]);
                }
            }

            $compra->update([
                'estado_compra' => Compra::ANULADA,
                'anulado_at' => now(),
                'anulado_por_user_id' => $actorId,
                'motivo_anulacion' => $motivo,
            ]);
            Actividad::registrar('compra', 'Compra anulada', "{$compra->serie_numero}: {$motivo}", $actorId);

            return $compra;
        }, 3);
    }

    /** @param array<string, mixed> $data */
    private function guardarCabeceraYDetalles(Compra $compra, array $data, int $actorId): Compra
    {
        $detalles = collect($data['detalles'])
            ->map(fn (array $detalle): array => $this->normalizarImportesDetalle($detalle));

        $lotesVencidos = $detalles->filter(
            fn (array $detalle): bool => ! empty($detalle['fecha_vencimiento'])
                && Carbon::parse($detalle['fecha_vencimiento'])->startOfDay()->lt(today())
        );
        if ($lotesVencidos->isNotEmpty()) {
            throw ValidationException::withMessages([
                'detalles' => 'No se permite recepcionar un lote con fecha de vencimiento anterior a hoy.',
            ]);
        }

        $inventariosCompra = Inventario::query()
            ->whereIn('id', $detalles->pluck('inventario_id'))
            ->get()
            ->keyBy('id');
        foreach ($detalles as $indice => $detalle) {
            $inventario = $inventariosCompra->get((int) $detalle['inventario_id']);
            if (! $inventario || ! $inventario->activo || ! $inventario->controla_stock || $inventario->naturaleza === 'CONTROL_ENVASE') {
                throw ValidationException::withMessages(["detalles.{$indice}.inventario_id" => 'El artículo no está habilitado para compras.']);
            }
            if ($inventario->requiere_vencimiento && empty($detalle['fecha_vencimiento'])) {
                throw ValidationException::withMessages(["detalles.{$indice}.fecha_vencimiento" => "{$inventario->nombre_insumo} requiere fecha de vencimiento."]);
            }
        }

        $proveedor = Proveedor::query()->with('insumos:id')->lockForUpdate()->findOrFail($data['proveedor_id']);
        if (! $proveedor->estado) {
            throw ValidationException::withMessages(['proveedor_id' => 'El proveedor seleccionado se encuentra inactivo.']);
        }
        $permitidos = $proveedor->insumos->pluck('id');
        $solicitados = $detalles->pluck('inventario_id')->map(fn ($id): int => (int) $id);
        if ($permitidos->isNotEmpty() && $solicitados->diff($permitidos)->isNotEmpty()) {
            throw ValidationException::withMessages([
                'detalles' => 'La compra contiene materias primas no vinculadas al proveedor seleccionado.',
            ]);
        }

        // El importe ingresado por línea es la autoridad financiera. No se reconstruye
        // multiplicando el costo unitario redondeado, lo que podría alterar centavos.
        $subtotal = round((float) $detalles->sum('subtotal'), 2);
        $igv = round((float) ($data['igv'] ?? 0), 2);
        $compra->fill([
            ...collect($data)->except(['detalles', 'igv'])->all(),
            'user_id' => $compra->exists ? $compra->user_id : $actorId,
            'estado_compra' => Compra::BORRADOR,
            'subtotal' => $subtotal,
            'igv' => $igv,
            'total' => $subtotal + $igv,
        ])->save();

        foreach ($detalles as $item) {
            $compra->detalles()->create($item);
        }
        $proveedor->insumos()->syncWithoutDetaching($solicitados->all());

        return $compra->load('detalles.inventario');
    }

    /**
     * Conserva el importe exacto de la línea y deriva el costo que utilizan
     * inventario, lotes, producción y mermas.
     *
     * @param  array<string, mixed>  $detalle
     * @return array<string, mixed>
     */
    private function normalizarImportesDetalle(array $detalle): array
    {
        $cantidad = (float) ($detalle['cantidad'] ?? 0);
        if ($cantidad <= 0) {
            throw ValidationException::withMessages([
                'detalles' => 'La cantidad de cada insumo debe ser mayor que cero.',
            ]);
        }

        $incluyeCostoTotal = array_key_exists('costo_total', $detalle)
            && $detalle['costo_total'] !== null
            && $detalle['costo_total'] !== '';

        if ($incluyeCostoTotal) {
            $subtotal = round((float) $detalle['costo_total'], 2);
            $costoUnitario = round($subtotal / $cantidad, 4);
        } elseif (array_key_exists('costo_unitario', $detalle)) {
            $costoUnitario = round((float) $detalle['costo_unitario'], 4);
            $subtotal = round($cantidad * $costoUnitario, 2);
        } else {
            throw ValidationException::withMessages([
                'detalles' => 'Cada línea debe incluir el costo total o el costo unitario.',
            ]);
        }

        if ($subtotal < 0 || $costoUnitario < 0) {
            throw ValidationException::withMessages([
                'detalles' => 'Los costos de compra no pueden ser negativos.',
            ]);
        }

        unset($detalle['costo_total']);

        return [
            ...$detalle,
            'cantidad' => $cantidad,
            'costo_unitario' => $costoUnitario,
            'subtotal' => $subtotal,
        ];
    }

    private function recepcionarBloqueada(Compra $compra, int $actorId): void
    {
        if ($compra->estado_compra !== Compra::BORRADOR) {
            throw ValidationException::withMessages(['compra' => 'Solo una compra en BORRADOR puede ser recibida.']);
        }
        $compra->loadMissing(['proveedor', 'detalles.inventario']);
        if (! $compra->proveedor->estado) {
            throw ValidationException::withMessages(['proveedor_id' => 'No se puede recibir una compra de un proveedor inactivo.']);
        }

        foreach ($compra->detalles as $indice => $detalle) {
            if ($detalle->inventario?->requiere_vencimiento && ! $detalle->fecha_vencimiento) {
                throw ValidationException::withMessages([
                    'compra' => "El lote de {$detalle->inventario->nombre_insumo} requiere fecha de vencimiento para poder recibirse.",
                ]);
            }
            if ($detalle->fecha_vencimiento?->lt(today())) {
                throw ValidationException::withMessages([
                    'compra' => "El lote de {$detalle->inventario->nombre_insumo} venció antes de su recepción.",
                ]);
            }
            if ($detalle->fecha_fabricacion && $detalle->fecha_vencimiento
                && $detalle->fecha_fabricacion->gt($detalle->fecha_vencimiento)) {
                throw ValidationException::withMessages([
                    'compra' => "Las fechas del lote de {$detalle->inventario->nombre_insumo} son inconsistentes.",
                ]);
            }

            $origen = Inventario::query()->lockForUpdate()->findOrFail($detalle->inventario_id);
            $esEnvaseNuevo = $origen->naturaleza === 'ENVASE_NUEVO'
                || in_array($origen->slug, ['envase_nuevo_20l', 'envases_nuevos'], true);
            $envasesPlanta = $esEnvaseNuevo
                ? $this->envaseService->inventarioPlanta($this->envaseService->tipoIdDeInsumo($origen))
                : null;
            $origen = Inventario::query()->lockForUpdate()->findOrFail($origen->id);
            $cantidad = (float) $detalle->cantidad;
            $costoNuevo = (float) $detalle->costo_unitario;
            $stockAnterior = (float) $origen->stock_actual;
            $costoAnterior = (float) $origen->precio_unitario;
            $costoPromedio = ($stockAnterior + $cantidad) > 0
                ? (($stockAnterior * $costoAnterior) + ($cantidad * $costoNuevo)) / ($stockAnterior + $cantidad)
                : $costoNuevo;
            $codigoLote = trim((string) $detalle->codigo_lote) ?: 'CMP-'.$compra->id.'-'.str_pad((string) ($indice + 1), 3, '0', STR_PAD_LEFT);

            $this->inventarioService->registrarIngreso(
                $origen,
                $cantidad,
                "Recepción de compra {$compra->serie_numero}",
                $codigoLote,
                $costoNuevo,
                $actorId,
            );
            $origen->refresh()->update(['precio_unitario' => round($costoPromedio, 4)]);
            LoteInventario::create([
                'detalle_compra_id' => $detalle->id,
                'inventario_id' => $origen->id,
                'codigo_lote' => $codigoLote,
                'fecha_ingreso' => now()->toDateString(),
                'fecha_fabricacion' => $detalle->fecha_fabricacion,
                'fecha_vencimiento' => $detalle->fecha_vencimiento,
                'cantidad_inicial' => $cantidad,
                'saldo_actual' => $cantidad,
                'costo_unitario' => $costoNuevo,
                'estado' => 'DISPONIBLE',
            ]);

            if ($esEnvaseNuevo) {
                $envasesPlanta = Inventario::query()->lockForUpdate()->findOrFail($envasesPlanta->id);
                $stockPlantaAnterior = (float) $envasesPlanta->stock_actual;
                $costoPlantaAnterior = (float) $envasesPlanta->precio_unitario;
                $costoPromedioPlanta = ($stockPlantaAnterior + $cantidad) > 0
                    ? (($stockPlantaAnterior * $costoPlantaAnterior) + ($cantidad * $costoNuevo)) / ($stockPlantaAnterior + $cantidad)
                    : $costoNuevo;

                // El mismo ingreso mantiene dos dimensiones deliberadas: el saldo
                // asignable a recetas y el total físico que permanece en planta.
                $this->inventarioService->registrarIngreso(
                    $envasesPlanta,
                    $cantidad,
                    "Ingreso físico de envases por compra {$compra->serie_numero}",
                    $codigoLote,
                    $costoNuevo,
                    $actorId,
                );
                $envasesPlanta->refresh()->update(['precio_unitario' => round($costoPromedioPlanta, 4)]);
                LoteInventario::create([
                    'inventario_id' => $envasesPlanta->id,
                    'codigo_lote' => 'FISICO-'.mb_substr($codigoLote, 0, 73),
                    'fecha_ingreso' => now()->toDateString(),
                    // El fondo CONTROL_ENVASE representa custodia física, no un
                    // insumo perecedero. Aunque el envase nuevo comprado tenga
                    // vencimiento para su dimensión asignable, el bidón que ya
                    // está en planta no vence y no debe aparecer en bajas por
                    // vencimiento.
                    'fecha_fabricacion' => null,
                    'fecha_vencimiento' => null,
                    'cantidad_inicial' => $cantidad,
                    'saldo_actual' => $cantidad,
                    'costo_unitario' => $costoNuevo,
                    'estado' => 'DISPONIBLE',
                ]);

                MovimientoEnvase::create([
                    'tipo_envase_id' => $this->envaseService->tipoIdDeInsumo($origen),
                    'compra_id' => $compra->id,
                    'user_id' => $actorId,
                    'tipo_movimiento' => 'COMPRA_NUEVO',
                    'cantidad' => (int) $cantidad,
                    'origen' => 'PROVEEDOR',
                    'destino' => 'PLANTA',
                    'observacion' => "Ingreso único por compra {$compra->serie_numero}",
                ]);
            }
        }

        $compra->update([
            'estado_compra' => Compra::RECIBIDA,
            'recibido_at' => now(),
            'recibido_por_user_id' => $actorId,
        ]);
    }
}
