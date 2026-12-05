<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Actividad;
use App\Models\Cliente;
use App\Models\Delivery;
use App\Models\DetalleVenta;
use App\Models\DeudaCliente;
use App\Models\Empresa;
use App\Models\LoteProducto;
use App\Models\MovimientoEnvase;
use App\Models\Pedido;
use App\Models\Sede;
use App\Models\User;
use App\Models\Venta;
use App\Services\CierreCajaService;
use App\Services\EnvaseService;
use App\Services\LoteInventarioService;
use App\Support\EmpresaActual;
use App\Support\MetodoPago;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class CompletarPedidoAction
{
    public function __construct(
        private readonly LoteInventarioService $lotes,
        private readonly CierreCajaService $cierreCajaService,
        private readonly EnvaseService $envases,
    ) {}

    public function execute(Pedido $pedido, array $datosEntrega, int $actorId): Venta
    {
        return DB::transaction(function () use ($pedido, $datosEntrega, $actorId): Venta {
            $pedido = Pedido::with('detalles.producto.insumos')->lockForUpdate()->findOrFail($pedido->id);
            if ($pedido->estado_entrega !== 'en_ruta') {
                throw ValidationException::withMessages([
                    'estado_entrega' => "{$pedido->codigo_comprobante} debe estar EN RUTA antes de marcarse como ENTREGADO.",
                ]);
            }
            if (Venta::where('pedido_id', $pedido->id)->exists()) {
                throw new RuntimeException('El pedido ya fue completado.');
            }
            if (! $pedido->stock_despachado_at) {
                throw new RuntimeException('El pedido debe salir a ruta antes de entregarse.');
            }
            if (! $pedido->sede_id) {
                throw new RuntimeException('El pedido no tiene una sede operativa clasificada y no puede liquidarse.');
            }
            // Si el vencimiento ocurre entre salida a ruta y entrega, no se
            // liquida la venta. El stock no se vuelve a descontar ni se inventa
            // una reintegración; la entrega debe reprogramarse/incidirse.
            foreach ($pedido->detalles as $detalle) {
                if ($detalle->lote_producto_id === null) {
                    continue;
                }
                $lote = LoteProducto::query()->find($detalle->lote_producto_id);
                if ($lote?->fecha_vencimiento?->lt(today())) {
                    throw ValidationException::withMessages([
                        'estado_entrega' => "El lote {$lote->codigo_lote} de {$detalle->producto?->nombreProducto} venció antes de la entrega; no se puede liquidar la venta.",
                    ]);
                }
            }
            $actor = User::query()->findOrFail($actorId);
            $sede = Sede::query()->findOrFail($pedido->sede_id);
            $caja = $this->cierreCajaService->resolverCajaParaOperacion($sede, $actor);
            $empresa = Empresa::query()->lockForUpdate()->find(app(EmpresaActual::class)->idParaRegistro());
            $tipo = $pedido->tipo_comprobante;
            $serieCampo = match ($tipo) {
                'BOLETA' => 'serie_boleta', 'FACTURA' => 'serie_factura', default => 'serie_nota_venta'
            };
            $correlativoCampo = match ($tipo) {
                'BOLETA' => 'correlativo_boleta', 'FACTURA' => 'correlativo_factura', default => 'correlativo_nota_venta'
            };
            $serie = $empresa?->{$serieCampo} ?: match ($tipo) {
                'BOLETA' => 'B001', 'FACTURA' => 'F001', default => 'NV01'
            };
            $correlativo = $empresa ? ((int) $empresa->{$correlativoCampo}) + 1 : ((int) Venta::where('serie', $serie)->max('correlativo')) + 1;
            if ($empresa) {
                $empresa->update([$correlativoCampo => $correlativo]);
            }

            $venta = Venta::create([
                'pedido_id' => $pedido->id, 'cierre_caja_id' => $caja->id,
                'cliente_id' => $pedido->cliente_id, 'user_id' => $actorId,
                'tipo_comprobante' => $tipo, 'serie' => $serie, 'correlativo' => $correlativo,
                'formato_comprobante' => $pedido->formato_comprobante,
                'metodoPago' => strtoupper($pedido->metodo_pago),
                'metodo_pago_origen' => strtoupper($pedido->metodo_pago),
                'pasarela_pago' => $pedido->pasarela_pago,
                'nro_operacion_pago' => $pedido->nro_operacion,
                'total' => $pedido->total,
                'fechaVenta' => now(),
                'estadoVenta' => MetodoPago::esCredito($pedido->metodo_pago) ? Venta::ESTADO_PENDIENTE : Venta::ESTADO_COMPLETADA,
                'tipo_entrega' => 'delivery',
                'comprobante_disponible_at' => MetodoPago::esCredito($pedido->metodo_pago) ? null : now(),
            ]);
            foreach ($pedido->detalles as $detalle) {
                DetalleVenta::create([
                    'venta_id' => $venta->id, 'producto_id' => $detalle->producto_id, 'cantidad' => $detalle->cantidad,
                    'precio' => $detalle->precio, 'subtotal' => $detalle->subtotal,
                    'lote_producto_id' => $detalle->lote_producto_id,
                ]);
            }

            // La entrega de envases se deriva del detalle vigente del pedido.
            // Sumar todas las SALIDA_RUTA duplicaba envases cuando hubo reprogramaciones.
            $salidasPorTipo = $pedido->detalles
                ->groupBy(fn ($detalle) => (int) ($detalle->producto?->tipo_envase_id ?: $this->envases->tipoPredeterminado()->id))
                ->map(fn ($detalles, $tipoId) => (object) [
                    'tipo_envase_id' => (int) $tipoId,
                    'cantidad' => (int) $detalles->sum(
                        fn ($detalle): float => (float) $detalle->cantidad * ($detalle->producto?->cantidadEnvasesPorUnidad() ?? 0)
                    ),
                ])
                ->filter(fn ($item) => $item->cantidad > 0)
                ->values();
            $cliente = Cliente::query()->lockForUpdate()->findOrFail($pedido->cliente_id);
            foreach ($salidasPorTipo as $salida) {
                $tipoEnvaseId = (int) ($salida->tipo_envase_id ?: $this->envases->tipoPredeterminado()->id);
                if ($this->envases->generaCustodia($tipoEnvaseId)) {
                    $this->envases->ajustarCustodiaCliente($cliente, $tipoEnvaseId, (int) $salida->cantidad);
                }
                MovimientoEnvase::create([
                    'tipo_envase_id' => $tipoEnvaseId,
                    'cliente_id' => $cliente->id, 'pedido_id' => $pedido->id, 'user_id' => $actorId, 'tipo_movimiento' => 'ENTREGA_LLENO',
                    'cantidad' => (int) $salida->cantidad, 'origen' => 'TRANSITO', 'destino' => 'CLIENTE', 'observacion' => "Entrega de {$pedido->codigo_comprobante}",
                ]);
            }

            $pendientesRecoger = max(0, (int) ($datosEntrega['envases_recogidos_vacio'] ?? 0));
            $envasesRecogidos = 0;
            foreach ($salidasPorTipo as $salida) {
                if ($pendientesRecoger <= 0) {
                    break;
                }
                $tipoEnvaseId = (int) ($salida->tipo_envase_id ?: $this->envases->tipoPredeterminado()->id);
                if (! $this->envases->generaCustodia($tipoEnvaseId)) {
                    continue;
                }
                $saldoTipo = (int) $cliente->envasesPorTipo()->where('tipo_envase_id', $tipoEnvaseId)->value('cantidad');
                $recogidosTipo = min($pendientesRecoger, $saldoTipo);
                if ($recogidosTipo <= 0) {
                    continue;
                }
                $this->envases->ajustarCustodiaCliente($cliente, $tipoEnvaseId, -$recogidosTipo);
                $planta = $this->envases->inventarioPlanta($tipoEnvaseId);
                $this->lotes->registrarIngresoConLote(
                    $planta,
                    $recogidosTipo,
                    "Retorno de envases - Pedido #{$pedido->codigo_comprobante}",
                    'RETORNO-PED-'.$pedido->id.'-'.now()->format('YmdHisv'),
                    $actorId,
                    (float) $planta->precio_unitario,
                    'ENTREGA',
                    'PEDIDO',
                    $pedido->id,
                );
                MovimientoEnvase::create([
                    'tipo_envase_id' => $tipoEnvaseId,
                    'cliente_id' => $cliente->id, 'pedido_id' => $pedido->id, 'user_id' => $actorId, 'tipo_movimiento' => 'DEVOLUCION_VACIO',
                    'cantidad' => $recogidosTipo, 'origen' => 'CLIENTE', 'destino' => 'PLANTA', 'observacion' => "Canje en {$pedido->codigo_comprobante}",
                ]);
                $envasesRecogidos += $recogidosTipo;
                $pendientesRecoger -= $recogidosTipo;
            }
            if (MetodoPago::esCredito($pedido->metodo_pago)) {
                DeudaCliente::create([
                    'cliente_id' => $cliente->id, 'venta_id' => $venta->id, 'monto_original' => $pedido->total,
                    'saldo' => $pedido->total, 'fecha_limite' => now()->addDays(30), 'estado' => 'PENDIENTE',
                ]);
            }
            $delivery = Delivery::query()->where('pedido_id', $pedido->id)
                ->latest('numero_intento')->lockForUpdate()->first();
            $datosDelivery = [
                'repartidor_id' => $datosEntrega['repartidor_id'] ?? $actorId, 'hora_entrega' => now(), 'estado' => 'ENTREGADO',
                'envases_recogidos_vacio' => $envasesRecogidos,
                'monto_cobrado' => $datosEntrega['monto_cobrado'] ?? (MetodoPago::esCredito($pedido->metodo_pago) ? 0 : $pedido->total),
            ];
            if ($delivery) {
                $delivery->update($datosDelivery);
            } else {
                Delivery::create(['pedido_id' => $pedido->id, 'numero_intento' => 1, ...$datosDelivery]);
            }
            $pedido->update(['estado_entrega' => 'entregado', 'estado_pago' => MetodoPago::esCredito($pedido->metodo_pago) ? 'credito' : 'pagado']);
            Actividad::registrar(
                'delivery',
                'Pedido entregado',
                "{$pedido->codigo_comprobante} convertido en venta {$serie}-{$correlativo}; canal delivery; responsable #{$actorId}",
                $actorId,
                $pedido->sede_id !== null ? (int) $pedido->sede_id : null,
                \App\Models\Pedido::class,
                (int) $pedido->id,
                ['estado_entrega' => 'en_ruta'],
                ['estado_entrega' => 'entregado', 'estado_pago' => $pedido->estado_pago],
            );

            return $venta;
        });
    }
}
