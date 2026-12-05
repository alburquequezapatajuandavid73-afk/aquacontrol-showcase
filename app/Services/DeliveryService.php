<?php

declare(strict_types=1);

namespace App\Services;

use App\Actions\CompletarPedidoAction;
use App\Models\Actividad;
use App\Models\ClienteDireccion;
use App\Models\Delivery;
use App\Models\IncidenciaReparto;
use App\Models\MovimientoEnvase;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\RepartoLote;
use App\Models\ReservaStockPedido;
use App\Models\User;
use App\Models\ZonaReparto;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeliveryService
{
    public const PENDIENTE = 'pendiente';

    public const EN_RUTA = 'en_ruta';

    public const ENTREGADO = 'entregado';

    public const ASIGNADO = 'asignado';

    public const CON_INCIDENCIA = 'con_incidencia';

    public const REPROGRAMACION_PENDIENTE = 'reprogramacion_pendiente';

    public const CANCELADO = 'cancelado';

    private const TRANSICIONES = [
        self::EN_RUTA => self::ENTREGADO,
    ];

    /** @var array{lote_id: int, agregado: bool, pedidos: int, unidades: int, unidades_previas: int, capacidad: int|null}|null */
    private ?array $ultimaAsignacion = null;

    public function __construct(
        private readonly LoteInventarioService $lotes,
        private readonly ProductoLoteService $productoLotes,
        private readonly CompletarPedidoAction $completarPedido,
        private readonly TrackingOutboxService $tracking,
        private readonly MermaRepartoService $mermas,
        private readonly EnvaseService $envases,
        private readonly StockDisponibleService $stockDisponible,
    ) {}

    /**
     * @param  array<int, int|string>  $pedidoIds
     */
    public function asignarLote(array $pedidoIds, int $repartidorId, int $actorId, ?string $placa = null): RepartoLote
    {
        $ids = collect($pedidoIds)->map(fn ($id): int => (int) $id)->unique()->values();
        if ($ids->isEmpty() || $ids->count() !== count($pedidoIds)) {
            throw ValidationException::withMessages(['pedidos' => 'Selecciona pedidos pendientes sin duplicados.']);
        }

        $this->ultimaAsignacion = null;

        return DB::transaction(function () use ($ids, $repartidorId, $actorId, $placa): RepartoLote {
            $repartidor = User::query()->lockForUpdate()->findOrFail($repartidorId);
            if (! $repartidor->estado || ! $repartidor->hasRole('Repartidor')) {
                throw ValidationException::withMessages(['repartidor_id' => 'Selecciona un repartidor activo.']);
            }
            if (! $repartidor->disponible_reparto) {
                throw ValidationException::withMessages(['repartidor_id' => 'El repartidor no está disponible para recibir lotes.']);
            }

            // Un lote preparado (asignado y sin iniciar) se sigue completando
            // hasta agotar la capacidad del vehículo. Cuando el repartidor inicia
            // la ruta desde la app, el lote queda cerrado y no admite más pedidos.
            $lote = RepartoLote::query()
                ->where('repartidor_id', $repartidor->id)
                ->whereIn('estado', [RepartoLote::ASIGNADO, RepartoLote::EN_RUTA])
                ->lockForUpdate()
                ->first();

            if ($lote?->estado === RepartoLote::EN_RUTA) {
                throw ValidationException::withMessages([
                    'repartidor_id' => 'El repartidor ya inició la ruta. No puede recibir más pedidos hasta que la finalice.',
                ]);
            }

            $pedidos = Pedido::query()->with('detalles')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $asignables = [self::PENDIENTE, self::REPROGRAMACION_PENDIENTE];
            if ($pedidos->count() !== $ids->count() || $pedidos->contains(fn (Pedido $pedido): bool => ! in_array($pedido->estado_entrega, $asignables, true))) {
                throw ValidationException::withMessages(['pedidos' => 'Todos los pedidos deben estar pendientes o pendientes de reprogramación.']);
            }
            if ($pedidos->contains(fn (Pedido $pedido): bool => $pedido->bloqueadoPorRevisionPago())) {
                throw ValidationException::withMessages([
                    'pedidos' => 'Confirma primero los comprobantes de pago digital pendientes antes de asignar el lote.',
                ]);
            }
            // La clasificación es estricta desde que la empresa configura su primera
            // cobertura activa. Esto conserva operativo el modo inicial/legado de una
            // instalación todavía sin sedes ni zonas.
            $usaCoberturaTerritorial = ZonaReparto::query()->where('activo', true)
                ->whereHas('sede', fn ($sede) => $sede->where('activo', true))->exists();
            if ($usaCoberturaTerritorial) {
                if ($pedidos->contains(fn (Pedido $pedido): bool => $pedido->sede_id === null || $pedido->zona_reparto_id === null)) {
                    throw ValidationException::withMessages(['pedidos' => 'Clasifica la sede y zona de todos los pedidos antes de asignarlos.']);
                }
                if ($pedidos->contains(fn (Pedido $pedido): bool => $pedido->clasificacion_entrega !== ClienteDireccion::CLASIFICADA)) {
                    throw ValidationException::withMessages(['pedidos' => 'Hay destinos con revisión territorial obligatoria. Confirma su zona antes de asignarlos.']);
                }
                $zonasValidas = ZonaReparto::query()->whereIn('id', $pedidos->pluck('zona_reparto_id'))
                    ->where('activo', true)->whereHas('sede', fn ($sede) => $sede->where('activo', true))->get()->keyBy('id');
                if ($pedidos->contains(function (Pedido $pedido) use ($zonasValidas): bool {
                    $zona = $zonasValidas->get($pedido->zona_reparto_id);

                    return ! $zona || (int) $zona->sede_id !== (int) $pedido->sede_id;
                })) {
                    throw ValidationException::withMessages(['pedidos' => 'La clasificación territorial contiene una zona o sede inactiva. Corrígela antes de asignar.']);
                }
            }

            $zonasRepartidor = $repartidor->zonasReparto()->pluck('zonas_reparto.id')->map(fn ($id): int => (int) $id);
            $coberturaConfigurada = $repartidor->sede_id !== null || $zonasRepartidor->isNotEmpty();
            if ($coberturaConfigurada) {
                if ($pedidos->pluck('sede_id')->unique()->count() > 1) {
                    throw ValidationException::withMessages(['pedidos' => 'Un lote solo puede contener pedidos de una misma sede.']);
                }
                if ($repartidor->sede_id !== null && (int) $pedidos->first()->sede_id !== (int) $repartidor->sede_id) {
                    throw ValidationException::withMessages(['repartidor_id' => 'La sede del repartidor no coincide con la sede de los pedidos.']);
                }
                $zonasFuera = $pedidos->pluck('zona_reparto_id')->map(fn ($id): int => (int) $id)->diff($zonasRepartidor);
                if ($zonasRepartidor->isNotEmpty() && $zonasFuera->isNotEmpty()) {
                    throw ValidationException::withMessages(['pedidos' => 'Todos los pedidos deben pertenecer a zonas asignadas al repartidor.']);
                }
            }

            $unidadesPrevias = $lote ? $this->unidadesDelLote($lote) : 0;
            $unidadesNuevas = (int) $pedidos->sum(
                fn (Pedido $pedido): int => (int) $pedido->detalles->sum('cantidad')
            );
            $unidadesLote = $unidadesPrevias + $unidadesNuevas;
            if ($repartidor->capacidad_vehiculo_unidades !== null
                && $unidadesLote > (int) $repartidor->capacidad_vehiculo_unidades) {
                $cupo = max(0, (int) $repartidor->capacidad_vehiculo_unidades - $unidadesPrevias);

                throw ValidationException::withMessages([
                    'pedidos' => "El lote sumaría {$unidadesLote} unidades y supera la capacidad de {$repartidor->capacidad_vehiculo_unidades} unidades del vehículo. Cupo disponible: {$cupo}.",
                ]);
            }

            $nuevoLote = $lote === null;
            if ($nuevoLote) {
                $lote = RepartoLote::create([
                    'repartidor_id' => $repartidor->id,
                    'asignado_por_id' => $actorId,
                    'estado' => RepartoLote::ASIGNADO,
                    'vehiculo_placa' => $placa,
                    'asignado_at' => now(),
                ]);
            } elseif (filled($placa) && blank($lote->vehiculo_placa)) {
                $lote->update(['vehiculo_placa' => $placa]);
            }

            // Si el lote ya tenía placa, las entregas agregadas la conservan.
            $placaEfectiva = filled($placa) ? $placa : $lote->vehiculo_placa;

            foreach ($pedidos as $pedido) {
                $anterior = Delivery::query()->where('pedido_id', $pedido->id)
                    ->latest('numero_intento')->lockForUpdate()->first();
                $numeroIntento = ((int) ($anterior?->numero_intento ?? 0)) + 1;
                Delivery::create([
                    'reparto_lote_id' => $lote->id,
                    'pedido_id' => $pedido->id,
                    'numero_intento' => $numeroIntento,
                    'reintento_de_id' => $anterior?->id,
                    'repartidor_id' => $repartidor->id,
                    'vehiculo_placa' => $placaEfectiva,
                    'hora_asignacion' => now(),
                    'hora_salida' => null,
                    'hora_entrega' => null,
                    'estado' => 'ASIGNADO',
                ]);
                $pedido->update(['estado_entrega' => self::ASIGNADO]);
                $this->tracking->registrar($pedido, self::ASIGNADO);
            }

            Actividad::registrar(
                'delivery',
                $nuevoLote ? 'Lote de reparto asignado' : 'Pedidos agregados a lote de reparto',
                $nuevoLote
                    ? "Lote #{$lote->id} con {$pedidos->count()} pedido(s) asignado al repartidor #{$repartidor->id}"
                    : "Lote #{$lote->id}: {$pedidos->count()} pedido(s) agregados; total {$unidadesLote} unidades",
                $actorId,
                $repartidor->sede_id !== null ? (int) $repartidor->sede_id : null,
                RepartoLote::class,
                (int) $lote->id,
                null,
                ['pedidos' => $pedidos->count(), 'unidades' => $unidadesLote, 'repartidor_id' => (int) $repartidor->id],
            );

            $this->ultimaAsignacion = [
                'lote_id' => (int) $lote->id,
                'agregado' => ! $nuevoLote,
                'pedidos' => $pedidos->count(),
                'unidades' => $unidadesLote,
                'unidades_previas' => $unidadesPrevias,
                'capacidad' => $repartidor->capacidad_vehiculo_unidades,
            ];

            return $lote->load('entregas.pedido');
        }, 3);
    }

    /**
     * Detalle de la última asignación para que el panel pueda explicar si creó
     * un lote nuevo o agregó pedidos a uno preparado.
     *
     * @return array{lote_id: int, agregado: bool, pedidos: int, unidades: int, unidades_previas: int, capacidad: int|null}|null
     */
    public function ultimaAsignacion(): ?array
    {
        return $this->ultimaAsignacion;
    }

    /** Unidades ya comprometidas en un lote (solo entregas aún asignadas). */
    private function unidadesDelLote(RepartoLote $lote): int
    {
        $lote->loadMissing('entregas.pedido.detalles');

        return (int) $lote->entregas->sum(
            fn (Delivery $entrega): int => (int) ($entrega->pedido?->detalles->sum('cantidad') ?? 0)
        );
    }

    public function iniciarLote(int $loteId, int $actorId): RepartoLote
    {
        return DB::transaction(function () use ($loteId, $actorId): RepartoLote {
            $lote = RepartoLote::query()->with(['entregas.pedido.detalles.producto.insumos', 'entregas.pedido.reservasStock'])
                ->lockForUpdate()->findOrFail($loteId);
            if ($lote->repartidor_id !== $actorId || $lote->estado !== RepartoLote::ASIGNADO) {
                throw ValidationException::withMessages(['lote' => 'El lote no está asignado a este repartidor o ya fue iniciado.']);
            }
            if (RepartoLote::query()->where('repartidor_id', $actorId)
                ->where('estado', RepartoLote::EN_RUTA)->whereKeyNot($lote->id)->exists()) {
                throw ValidationException::withMessages(['lote' => 'Finaliza la ruta activa antes de iniciar otro lote.']);
            }
            if ($lote->entregas->isEmpty() || $lote->entregas->contains(fn (Delivery $entrega): bool => $entrega->estado !== 'ASIGNADO' || $entrega->pedido?->estado_entrega !== self::ASIGNADO)) {
                throw ValidationException::withMessages(['lote' => 'El lote contiene pedidos que ya no están asignados.']);
            }

            foreach ($lote->entregas as $entrega) {
                $this->ponerEnRuta($entrega->pedido, $actorId, [
                    'delivery_id' => $entrega->id,
                    'repartidor_id' => $actorId,
                    'vehiculo_placa' => $lote->vehiculo_placa,
                ]);
                $this->tracking->registrar($entrega->pedido->refresh(), self::EN_RUTA);
            }
            $lote->update(['estado' => RepartoLote::EN_RUTA, 'iniciado_at' => now()]);

            Actividad::registrar(
                'delivery',
                'Ruta iniciada',
                "Lote #{$lote->id} salió a ruta",
                $actorId,
                $lote->entregas->first()?->pedido?->sede_id !== null
                    ? (int) $lote->entregas->first()->pedido->sede_id
                    : null,
                RepartoLote::class,
                (int) $lote->id,
                ['estado' => RepartoLote::ASIGNADO],
                ['estado' => RepartoLote::EN_RUTA],
            );

            return $lote->refresh()->load('entregas.pedido');
        }, 3);
    }

    /** @param array{tipo: string, pedido_detalle_id?: int|null, cantidad?: int, observacion?: string|null} $datos */
    public function registrarIncidencia(int $pedidoId, int $actorId, array $datos): IncidenciaReparto
    {
        return DB::transaction(function () use ($pedidoId, $actorId, $datos): IncidenciaReparto {
            $entrega = Delivery::query()
                ->with(['pedido.detalles.producto.insumos', 'pedido.reservasStock', 'lote'])
                ->where('pedido_id', $pedidoId)->latest('numero_intento')
                ->lockForUpdate()->firstOrFail();
            if ($entrega->repartidor_id !== $actorId || $entrega->estado !== 'EN_RUTA' || $entrega->pedido?->estado_entrega !== self::EN_RUTA) {
                throw ValidationException::withMessages(['pedido' => 'Solo puedes reportar incidencias de una entrega propia en ruta.']);
            }

            $tipo = (string) ($datos['tipo'] ?? '');
            if (! in_array($tipo, IncidenciaReparto::TIPOS, true)) {
                throw ValidationException::withMessages(['tipo' => 'El motivo de la incidencia no es válido.']);
            }
            $observacion = trim((string) ($datos['observacion'] ?? ''));
            if ($tipo === IncidenciaReparto::OTRA && mb_strlen($observacion) < 5) {
                throw ValidationException::withMessages(['observacion' => 'Describe la incidencia con al menos 5 caracteres.']);
            }

            $detalle = null;
            $cantidad = (int) ($datos['cantidad'] ?? 0);
            if (IncidenciaReparto::requiereDetalle($tipo)) {
                $detalle = $entrega->pedido->detalles->firstWhere('id', (int) ($datos['pedido_detalle_id'] ?? 0));
                if (! $detalle || $cantidad < 1 || $cantidad > (int) $detalle->cantidad) {
                    throw ValidationException::withMessages(['cantidad' => 'La cantidad afectada debe pertenecer a una línea del pedido y no excederla.']);
                }
            }

            $incidencia = IncidenciaReparto::create([
                'delivery_id' => $entrega->id,
                'reportado_por_id' => $actorId,
                'pedido_detalle_id' => $detalle?->id,
                'tipo' => $tipo,
                'cantidad' => $cantidad,
                'observacion' => $observacion !== '' ? $observacion : null,
                'estado' => 'procesada',
                'afecta_inventario' => $detalle !== null,
                'procesada_at' => now(),
            ]);

            if ($detalle) {
                $this->mermas->registrar($incidencia, $detalle, $cantidad, $actorId);
            }

            // El lote ya descontó todo al salir. Se reintegra únicamente lo que vuelve a planta;
            // las unidades rotas o con fuga permanecen como pérdida registrada, sin doble egreso.
            foreach ($entrega->pedido->detalles as $linea) {
                $afectadas = $detalle && $linea->id === $detalle->id ? $cantidad : 0;
                $retornadas = in_array($tipo, IncidenciaReparto::TIPOS_SIN_DETALLE, true)
                    ? (int) $linea->cantidad
                    : max(0, (int) $linea->cantidad - $afectadas);
                if ($retornadas > 0) {
                    $this->productoLotes->reintegrar(
                        $linea->producto,
                        $retornadas,
                        $linea->lote_producto_id,
                        "Retorno por incidencia - Pedido #{$entrega->pedido->codigo_comprobante}",
                        $actorId,
                        'INCIDENCIA_REPARTO',
                        (int) $incidencia->id,
                        (float) $linea->costo_unitario_snapshot,
                    );
                }

                $envasesPorUnidad = (int) ($linea->producto?->cantidadEnvasesPorUnidad() ?? 0);
                if ($envasesPorUnidad > 0) {
                    $envasesRetornados = $retornadas * $envasesPorUnidad;
                    $envasesAfectados = $afectadas * $envasesPorUnidad;
                    $tipoEnvaseId = (int) ($linea->producto?->tipo_envase_id ?: $this->envases->tipoPredeterminado()->id);
                    $envasesPlanta = $this->envases->inventarioPlanta($tipoEnvaseId);
                    if ($envasesRetornados > 0) {
                        $this->lotes->registrarIngresoConLote(
                            $envasesPlanta,
                            $envasesRetornados,
                            "Retorno de envases por incidencia - Pedido #{$entrega->pedido->codigo_comprobante}",
                            'RET-INC-'.$incidencia->id.'-'.$linea->id,
                            $actorId,
                            referenciaTipo: 'INCIDENCIA_REPARTO',
                            referenciaId: $incidencia->id,
                        );
                    }
                    if ($envasesRetornados > 0) {
                        MovimientoEnvase::create([
                            'tipo_envase_id' => $tipoEnvaseId,
                            'cliente_id' => $entrega->pedido->cliente_id,
                            'pedido_id' => $entrega->pedido->id,
                            'user_id' => $actorId,
                            'tipo_movimiento' => 'RETORNO_INCIDENCIA',
                            'cantidad' => $envasesRetornados,
                            'origen' => 'TRANSITO',
                            'destino' => 'PLANTA',
                            'observacion' => "Retorno por incidencia en {$entrega->pedido->codigo_comprobante}",
                        ]);
                    }
                    if ($envasesAfectados > 0) {
                        MovimientoEnvase::create([
                            'tipo_envase_id' => $tipoEnvaseId,
                            'cliente_id' => $entrega->pedido->cliente_id,
                            'pedido_id' => $entrega->pedido->id,
                            'user_id' => $actorId,
                            'tipo_movimiento' => 'BAJA_FISICA',
                            'cantidad' => $envasesAfectados,
                            'origen' => 'TRANSITO',
                            'destino' => 'BAJA',
                            'observacion' => "Baja por {$incidencia->tipo} en {$entrega->pedido->codigo_comprobante}",
                        ]);
                    }
                }
            }

            $reprogramar = IncidenciaReparto::debeReprogramar($tipo);
            $estadoPedido = $reprogramar
                ? self::REPROGRAMACION_PENDIENTE
                : self::CON_INCIDENCIA;

            $entrega->update(['estado' => 'CON_INCIDENCIA', 'hora_entrega' => now()]);
            if ($reprogramar) {
                // El pedido sigue vivo: las unidades devueltas quedan reservadas
                // para el reintento y las dañadas deben reponerse.
                $entrega->pedido->reservasStock()->update([
                    'estado' => ReservaStockPedido::RESERVADA,
                    'consumida_at' => null,
                    'liberada_at' => null,
                ]);
            } else {
                // El cliente rechazó el pedido: el stock volvió a planta y la
                // reserva debe liberarse para no bloquear la venta a otros clientes.
                $entrega->pedido->reservasStock()->update([
                    'estado' => ReservaStockPedido::LIBERADA,
                    'consumida_at' => null,
                    'liberada_at' => now(),
                ]);
            }
            $entrega->pedido->update([
                'estado_entrega' => $estadoPedido,
                'stock_despachado_at' => null,
            ]);
            $mensajeCliente = $this->mensajeIncidenciaCliente($tipo, $cantidad, $detalle?->producto?->nombreProducto);
            $this->tracking->registrar($entrega->pedido->refresh(), $estadoPedido, $mensajeCliente);
            $this->finalizarLoteSiCorresponde((int) $entrega->reparto_lote_id);

            Actividad::registrar(
                'delivery',
                'Incidencia de reparto',
                "Pedido {$entrega->pedido->codigo_comprobante}: {$tipo}",
                $actorId,
                $entrega->pedido->sede_id !== null ? (int) $entrega->pedido->sede_id : null,
                IncidenciaReparto::class,
                (int) $incidencia->id,
                null,
                ['tipo' => $tipo, 'cantidad' => $datos['cantidad'] ?? null, 'pedido_id' => (int) $entrega->pedido->id],
            );

            return $incidencia->load('detalle.producto');
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{pedido_id: int, estado_anterior: string, estado_actual: string, venta_id: int|null}
     */
    public function avanzar(int $pedidoId, string $estadoDestino, int $actorId, array $datos = []): array
    {
        return DB::transaction(function () use ($pedidoId, $estadoDestino, $actorId, $datos): array {
            $pedido = $this->pedidoBloqueado($pedidoId);
            $this->validarTransicion($pedido, $estadoDestino);

            return $this->ejecutarTransicion($pedido, $estadoDestino, $actorId, $datos);
        }, 3);
    }

    public function siguienteEstado(string $estado): ?string
    {
        return self::TRANSICIONES[$estado] ?? null;
    }

    private function pedidoBloqueado(int $pedidoId): Pedido
    {
        return Pedido::query()
            ->with(['detalles.producto.insumos', 'delivery', 'reservasStock'])
            ->lockForUpdate()
            ->findOrFail($pedidoId);
    }

    private function validarTransicion(Pedido $pedido, string $estadoDestino): void
    {
        $esperado = $this->siguienteEstado((string) $pedido->estado_entrega);
        if ($esperado !== $estadoDestino) {
            throw ValidationException::withMessages([
                'estado_entrega' => "Transición inválida para {$pedido->codigo_comprobante}: {$pedido->estado_entrega} → {$estadoDestino}. El siguiente estado permitido es ".($esperado ?? 'ninguno').'.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{pedido_id: int, estado_anterior: string, estado_actual: string, venta_id: int|null}
     */
    private function ejecutarTransicion(Pedido $pedido, string $estadoDestino, int $actorId, array $datos): array
    {
        $estadoAnterior = (string) $pedido->estado_entrega;
        $venta = null;

        if ($estadoDestino === self::EN_RUTA) {
            $this->ponerEnRuta($pedido, $actorId, $datos);
        } elseif ($estadoDestino === self::ENTREGADO) {
            $venta = $this->completarPedido->execute($pedido, $datos, $actorId);
        }

        $pedido->refresh();
        $this->tracking->registrar($pedido, $estadoDestino);
        $this->finalizarLoteSiCorresponde((int) ($pedido->delivery?->reparto_lote_id ?? 0));

        Actividad::registrar(
            'delivery',
            'Pedido avanzado',
            "{$pedido->codigo_comprobante}: {$estadoAnterior} → {$estadoDestino}; responsable #{$actorId}",
            $actorId,
            $pedido->sede_id !== null ? (int) $pedido->sede_id : null,
            Pedido::class,
            (int) $pedido->id,
            ['estado_entrega' => $estadoAnterior],
            ['estado_entrega' => $estadoDestino],
        );

        return [
            'pedido_id' => $pedido->id,
            'estado_anterior' => $estadoAnterior,
            'estado_actual' => $estadoDestino,
            'venta_id' => $venta?->id,
        ];
    }

    /** @param array<string, mixed> $datos */
    private function ponerEnRuta(Pedido $pedido, int $actorId, array $datos): void
    {
        if ($pedido->stock_despachado_at) {
            throw ValidationException::withMessages([
                'estado_entrega' => "{$pedido->codigo_comprobante} ya descontó stock al salir a ruta.",
            ]);
        }

        foreach ($pedido->detalles as $detalle) {
            $reserva = ReservaStockPedido::query()
                ->where('pedido_id', $pedido->id)
                ->where('producto_id', $detalle->producto_id)
                ->lockForUpdate()
                ->first();
            if ($reserva && $reserva->estado !== ReservaStockPedido::RESERVADA) {
                throw ValidationException::withMessages([
                    'estado_entrega' => "La reserva de {$detalle->producto?->nombreProducto} ya fue procesada.",
                ]);
            }

            // Fase D: un lote vencido o no vendible no puede salir a ruta.
            // La reserva propia no se resta aquí; solo se bloquea el saldo vencido.
            $producto = Producto::query()->lockForUpdate()->findOrFail((int) $detalle->producto_id);
            $vencido = $this->stockDisponible->vencidoNoProcesado((int) $detalle->producto_id);
            $fisico = (string) $producto->stock;
            if (bccomp((string) $detalle->cantidad, bcsub($fisico, (string) $vencido, 3), 3) > 0) {
                throw ValidationException::withMessages([
                    'estado_entrega' => "No hay stock vendible suficiente de {$producto->nombreProducto} para iniciar ruta; revisa lotes vencidos y conciliación.",
                ]);
            }

            // Snapshot del costo al despachar: las mermas de reparto se valoran
            // con el costo del lote/insumo que salió, no con el promedio actual.
            $snapshot = (float) ($detalle->producto?->costo_promedio ?? 0);
            if ($snapshot > 0 && $detalle->costo_unitario_snapshot === null) {
                $detalle->update(['costo_unitario_snapshot' => $snapshot]);
            }

            $consumo = $this->productoLotes->consumir(
                $detalle->producto,
                (float) $detalle->cantidad,
                "Salida a Ruta - Pedido #{$pedido->codigo_comprobante}",
                $actorId,
                'PEDIDO',
                (int) $pedido->id,
            );
            if ($consumo['lote_producto_id'] !== null) {
                $detalle->update(['lote_producto_id' => $consumo['lote_producto_id']]);
            }

            $reserva?->update([
                'estado' => ReservaStockPedido::CONSUMIDA,
                'consumida_at' => now(),
            ]);
        }

        $envasesPorTipo = $pedido->detalles
            ->groupBy(fn ($detalle) => (int) ($detalle->producto?->tipo_envase_id ?: 0))
            ->map(fn ($detalles) => (int) $detalles->sum(fn ($detalle): float => (float) $detalle->cantidad * ($detalle->producto?->cantidadEnvasesPorUnidad() ?? 0)))
            ->filter();
        foreach ($envasesPorTipo as $tipoOriginal => $envasesRuta) {
            $tipoEnvaseId = $tipoOriginal ?: $this->envases->tipoPredeterminado()->id;
            $envasesPlanta = $this->envases->inventarioPlanta((int) $tipoEnvaseId);
            $this->lotes->consumir(
                $envasesPlanta,
                $envasesRuta,
                "Transferencia de envases nuevos - Pedido #{$pedido->codigo_comprobante}",
                null,
                $actorId,
                'SALIDA_ENVASE',
            );
            MovimientoEnvase::create([
                'tipo_envase_id' => $tipoEnvaseId,
                'cliente_id' => $pedido->cliente_id,
                'pedido_id' => $pedido->id,
                'user_id' => $actorId,
                'tipo_movimiento' => 'SALIDA_RUTA',
                'cantidad' => $envasesRuta,
                'origen' => 'RACK_LLENO',
                'destino' => 'TRANSITO',
                'observacion' => "Salida de {$pedido->codigo_comprobante}",
            ]);
        }

        $pedido->update([
            'estado_entrega' => self::EN_RUTA,
            'stock_despachado_at' => now(),
        ]);
        $delivery = isset($datos['delivery_id'])
            ? Delivery::query()->findOrFail((int) $datos['delivery_id'])
            : Delivery::query()->where('pedido_id', $pedido->id)->latest('numero_intento')->first();
        $valoresDelivery = [
            'repartidor_id' => $datos['repartidor_id'] ?? $actorId,
            'vehiculo_placa' => $datos['vehiculo_placa'] ?? null,
            'hora_asignacion' => now(),
            'hora_salida' => now(),
            'estado' => 'EN_RUTA',
        ];
        if ($delivery) {
            $delivery->update($valoresDelivery);
        } else {
            Delivery::create(['pedido_id' => $pedido->id, 'numero_intento' => 1, ...$valoresDelivery]);
        }
    }

    private function finalizarLoteSiCorresponde(int $loteId): void
    {
        if ($loteId < 1) {
            return;
        }

        $lote = RepartoLote::query()->lockForUpdate()->find($loteId);
        if (! $lote || $lote->estado === RepartoLote::COMPLETADO) {
            return;
        }

        $pendientes = $lote->entregas()
            ->whereNotIn('estado', ['ENTREGADO', 'CON_INCIDENCIA'])
            ->exists();
        if (! $pendientes) {
            $lote->update(['estado' => RepartoLote::COMPLETADO, 'completado_at' => now()]);
        }
    }

    private function mensajeIncidenciaCliente(string $tipo, int $cantidad, ?string $producto): string
    {
        return match ($tipo) {
            IncidenciaReparto::BIDON_ROTO => "Se reportó la rotura de {$cantidad} unidad(es) de {$producto}. Prepararemos la reposición del pedido completo sin costo adicional.",
            IncidenciaReparto::FUGA => "Se reportó una fuga en {$cantidad} unidad(es) de {$producto}. Prepararemos la reposición del pedido completo sin costo adicional.",
            IncidenciaReparto::CLIENTE_AUSENTE => 'No pudimos completar la entrega porque no encontramos al cliente. Coordinaremos un nuevo intento con el mismo pedido.',
            IncidenciaReparto::CLIENTE_REFUSO => 'El cliente rechazó el pedido; se devolvió el stock a planta y la planta revisará la incidencia. No se reprograma automáticamente.',
            IncidenciaReparto::OTRA => 'Se reportó una incidencia durante la entrega. El pedido será revisado y reprogramado sin costo adicional.',
            default => 'La entrega presentó una incidencia y será reprogramada sin costo adicional.',
        };
    }
}
