<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Actividad;
use App\Models\Cliente;
use App\Models\ClienteDireccion;
use App\Models\Pedido;
use App\Models\ReservaStockPedido;
use App\Support\EmpresaActual;
use App\Support\FormatoComprobante;
use App\Support\MetodoPago;
use App\Support\TipoComprobante;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class PedidoService
{
    public function __construct(
        private readonly PrecioService $precios,
        private readonly TrackingOutboxService $tracking,
        private readonly ClasificacionTerritorialService $territorios,
        private readonly StockDisponibleService $stockDisponible,
    ) {}

    /**
     * Crea el pedido y sus reservas sin descontar inventario ni generar venta.
     *
     * @param  array<string, mixed>  $datos
     */
    public function crear(Cliente $cliente, array $datos, string $origen, ?int $actorId = null): Pedido
    {
        return DB::transaction(function () use ($cliente, $datos, $origen, $actorId): Pedido {
            $tipoComprobante = TipoComprobante::asegurarHabilitado(
                $datos['tipo_comprobante'] ?? TipoComprobante::NOTA_VENTA
            );
            $formatoComprobante = FormatoComprobante::asegurarHabilitado(
                $datos['formato_comprobante'] ?? FormatoComprobante::TICKET_80MM
            );
            $detalles = [];
            $total = 0.0;

            // Un mismo producto no puede eludir stock repitiendo líneas. Se
            // agrega antes de validar disponibilidad, calcular precio y reservar.
            $lineas = collect($datos['productos'] ?? [])
                ->map(fn ($linea): array => [
                    'productoId' => (int) ($linea['producto_id'] ?? $linea['id'] ?? 0),
                    'cantidad' => (int) ($linea['cantidad'] ?? 0),
                ])
                ->filter(fn (array $linea): bool => $linea['productoId'] >= 1 && $linea['cantidad'] >= 1)
                ->groupBy('productoId')
                ->map(fn ($grupo, $productoId): array => [
                    'productoId' => (int) $productoId,
                    'cantidad' => (int) $grupo->sum('cantidad'),
                ])
                ->sortKeys()
                ->values();

            foreach ($lineas as $linea) {
                $productoId = $linea['productoId'];
                $cantidad = $linea['cantidad'];

                $producto = $this->stockDisponible->bloquearYValidar($productoId, $cantidad);

                $precio = $this->precios->resolverPrecio($productoId, $cantidad, 'delivery', $cliente->id);
                $subtotal = round($cantidad * $precio, 2);
                $total += $subtotal;
                $detalles[] = compact('productoId', 'cantidad', 'precio', 'subtotal');
            }

            if ($detalles === []) {
                throw new RuntimeException('Debes añadir al menos un producto válido al pedido.');
            }

            // Numeración PED-xxxxxx independiente por empresa: la fila de control usa el id de la empresa.
            $empresaId = (int) app(EmpresaActual::class)->idParaRegistro();
            $secuencia = DB::table('pedido_secuencias')->lockForUpdate()->where('id', $empresaId)->first();
            if (! $secuencia) {
                DB::table('pedido_secuencias')->insert([
                    'id' => $empresaId, 'ultimo_numero' => 0, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $secuencia = DB::table('pedido_secuencias')->lockForUpdate()->where('id', $empresaId)->first();
            }
            $siguiente = ((int) $secuencia->ultimo_numero) + 1;
            DB::table('pedido_secuencias')->where('id', $empresaId)->update([
                'ultimo_numero' => $siguiente,
                'updated_at' => now(),
            ]);

            $metodoPago = strtoupper((string) $datos['metodo_pago']);
            $esPagoDigitalMovil = $origen === Pedido::ORIGEN_APP_MOVIL
                && ! in_array($metodoPago, [MetodoPago::EFECTIVO, MetodoPago::CREDITO], true);
            $estadoPago = MetodoPago::esCredito($metodoPago)
                ? 'credito'
                : ($esPagoDigitalMovil ? 'pendiente' : ($metodoPago === MetodoPago::EFECTIVO ? 'pendiente' : 'pagado'));

            $destino = $this->territorios->resolverDestinoPedido($cliente, $datos);

            $pedido = Pedido::create([
                'operacion_uuid' => $datos['operacion_uuid'] ?? null,
                'cliente_id' => $cliente->id,
                'cliente_direccion_id' => $destino['cliente_direccion_id'],
                'creado_por_user_id' => $actorId,
                'codigo_comprobante' => 'PED-'.str_pad((string) $siguiente, 6, '0', STR_PAD_LEFT),
                'origen' => strtoupper($origen),
                'tipo_comprobante' => $tipoComprobante,
                'formato_comprobante' => $formatoComprobante,
                'metodo_pago' => $metodoPago,
                'pasarela_pago' => $datos['pasarela_pago'] ?? null,
                'nro_operacion' => $datos['nro_operacion'] ?? null,
                'comprobante_pago_path' => $datos['comprobante_pago_path'] ?? null,
                'estado_verificacion_pago' => $esPagoDigitalMovil
                    ? Pedido::PAGO_PENDIENTE_REVISION
                    : Pedido::PAGO_NO_REQUIERE_VERIFICACION,
                'comprobante_pago_subido_at' => $esPagoDigitalMovil ? now() : null,
                'direccion_envio' => $destino['direccion_envio'],
                'direccion_alias' => $destino['direccion_alias'],
                'referencia_entrega' => $destino['referencia_entrega'],
                'nota_adicional' => $datos['nota_adicional'] ?? null,
                'sede_id' => $destino['sede_id'],
                'sede_nombre_entrega' => $destino['sede_nombre_entrega'],
                'zona_reparto_id' => $destino['zona_reparto_id'],
                'zona_nombre_entrega' => $destino['zona_nombre_entrega'],
                'clasificacion_entrega' => $destino['clasificacion_entrega'],
                'distrito_entrega' => $destino['distrito_entrega'],
                'sector_entrega' => $destino['sector_entrega'],
                'latitud_entrega' => $destino['latitud_entrega'],
                'longitud_entrega' => $destino['longitud_entrega'],
                'precision_entrega_metros' => $destino['precision_entrega_metros'],
                'ubicacion_fuente_entrega' => $destino['ubicacion_fuente_entrega'],
                'ubicacion_entrega_capturada_at' => $destino['ubicacion_entrega_capturada_at'],
                'estado_verificacion_territorial' => $destino['estado_verificacion_territorial'],
                'distancia_zona_entrega_km' => $destino['distancia_zona_entrega_km'],
                'radio_zona_entrega_km' => $destino['radio_zona_entrega_km'],
                'estado_pago' => $estadoPago,
                'estado_entrega' => DeliveryService::PENDIENTE,
                'total' => round($total, 2),
            ]);

            foreach ($detalles as $linea) {
                $pedido->detalles()->create([
                    'producto_id' => $linea['productoId'],
                    'cantidad' => $linea['cantidad'],
                    'precio' => $linea['precio'],
                    'subtotal' => $linea['subtotal'],
                ]);
                $pedido->reservasStock()->create([
                    'producto_id' => $linea['productoId'],
                    'cantidad' => $linea['cantidad'],
                    'estado' => ReservaStockPedido::RESERVADA,
                ]);
            }

            Actividad::registrar(
                'pedido',
                $origen === Pedido::ORIGEN_POS ? 'Pedido de reparto creado desde POS' : 'Pedido móvil registrado',
                "{$pedido->codigo_comprobante} creado para cliente #{$cliente->id} por S/ ".number_format($total, 2)."; origen {$origen}",
                $actorId,
                $pedido->sede_id !== null ? (int) $pedido->sede_id : null,
                Pedido::class,
                (int) $pedido->id,
                null,
                [
                    'codigo_comprobante' => $pedido->codigo_comprobante,
                    'total' => $total,
                    'origen' => $origen,
                    'estado_entrega' => $pedido->estado_entrega,
                ],
            );
            $mensajeTracking = $pedido->clasificacion_entrega === ClienteDireccion::SIN_CLASIFICAR
                ? 'Tu pedido fue recibido. La planta confirmará la cobertura de la dirección antes de asignarlo a reparto.'
                : null;
            $this->tracking->registrar($pedido, DeliveryService::PENDIENTE, $mensajeTracking);

            return $pedido->load('detalles.producto', 'reservasStock');
        }, 3);
    }

    public function cancelar(Pedido $pedido, int $actorId, string $motivo, ?string $categoria = null): Pedido
    {
        $categoria = in_array($categoria, Pedido::CATEGORIAS_CANCELACION, true)
            ? $categoria
            : Pedido::CANCELACION_OTRO;

        return DB::transaction(function () use ($pedido, $actorId, $motivo, $categoria): Pedido {
            $pedido = Pedido::query()
                ->with(['reservasStock', 'delivery'])
                ->lockForUpdate()
                ->findOrFail($pedido->getKey());

            if (! in_array($pedido->estado_entrega, [
                DeliveryService::PENDIENTE,
                DeliveryService::REPROGRAMACION_PENDIENTE,
                DeliveryService::CON_INCIDENCIA,
            ], true)) {
                throw ValidationException::withMessages([
                    'pedido' => 'Solo se puede cancelar un pedido pendiente, reprogramable o con incidencia no reprogramable que todavía no salió a ruta.',
                ]);
            }
            if ($pedido->stock_despachado_at !== null) {
                throw ValidationException::withMessages([
                    'pedido' => 'El pedido ya descontó inventario y no puede cancelarse desde planificación.',
                ]);
            }

            $motivo = trim($motivo);
            $ahora = now();
            $pedido->reservasStock()
                ->where('estado', ReservaStockPedido::RESERVADA)
                ->lockForUpdate()
                ->update([
                    'estado' => ReservaStockPedido::LIBERADA,
                    'liberada_at' => $ahora,
                    'consumida_at' => null,
                    'updated_at' => $ahora,
                ]);
            $pedido->update([
                'estado_entrega' => DeliveryService::CANCELADO,
                'cancelado_at' => $ahora,
                'motivo_cancelacion' => $motivo,
                'categoria_cancelacion' => $categoria,
            ]);

            $this->tracking->registrar(
                $pedido->refresh(),
                DeliveryService::CANCELADO,
                'Tu pedido fue cancelado por la planta. Motivo: '.$motivo,
            );
            Actividad::registrar(
                'pedido',
                'Pedido de reparto cancelado',
                "{$pedido->codigo_comprobante} cancelado (".Pedido::etiquetaCancelacion($categoria)."); reservas liberadas. Motivo: {$motivo}",
                $actorId,
                $pedido->sede_id !== null ? (int) $pedido->sede_id : null,
                Pedido::class,
                (int) $pedido->id,
                ['estado_entrega' => DeliveryService::PENDIENTE, 'motivo_cancelacion' => null],
                ['estado_entrega' => DeliveryService::CANCELADO, 'categoria_cancelacion' => $categoria, 'motivo_cancelacion' => $motivo],
            );

            return $pedido->refresh()->load('reservasStock');
        }, 3);
    }
}
