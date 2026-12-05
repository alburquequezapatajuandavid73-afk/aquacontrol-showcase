<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Actividad;
use App\Models\Cliente;
use App\Models\DeudaCliente;
use App\Models\Empresa;
use App\Models\MovimientoEnvase;
use App\Models\Sede;
use App\Models\User;
use App\Models\Venta;
use App\Support\EmpresaActual;
use App\Support\FormatoComprobante;
use App\Support\MetodoPago;
use App\Support\TipoComprobante;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Autoridad transaccional para una venta inmediata con recojo en planta.
 *
 * La venta, su detalle, caja, stock, envases, crédito y correlativo se confirman
 * juntos. Cualquier excepción revierte todos esos efectos comerciales.
 */
final class VentaInmediataService
{
    public function __construct(
        private readonly PrecioService $precios,
        private readonly LoteInventarioService $lotes,
        private readonly CierreCajaService $cajas,
        private readonly EnvaseService $envases,
        private readonly StockDisponibleService $stockDisponible,
        private readonly ProductoLoteService $productoLotes,
    ) {}

    /**
     * @param array{
     *   operacion_uuid: string,
     *   cliente_id: int|string,
     *   is_express: bool,
     *   express_tipo_cliente?: string|null,
     *   express_nombre?: string|null,
     *   express_dni?: string|null,
     *   express_telefono?: string|null,
     *   express_telefono_whatsapp?: string|null,
     *   express_email?: string|null,
     *   tipo_comprobante: string,
     *   formato_comprobante?: string,
     *   tipo_entrega: string,
     *   metodo_pago: string,
     *   pasarela_pago: string|null,
     *   nro_operacion_pago?: string|null,
     *   fecha_limite_credito?: string|null,
     *   productos: array<int, array{id?: int|string, producto_id?: int|string, cantidad?: int|string}>
     * } $datos
     * @return array{venta: Venta, numero_nota: string, cliente_express_id: int|null}
     */
    public function registrar(User $actor, Sede $sede, array $datos): array
    {
        if (strtolower((string) $datos['tipo_entrega']) !== 'planta') {
            throw new RuntimeException('La venta inmediata solo admite recojo en planta.');
        }

        return DB::transaction(function () use ($actor, $sede, $datos): array {
            $caja = $this->cajas->resolverCajaParaOperacion($sede, $actor);
            [$cliente, $esClienteExpress] = $this->resolverCliente($datos, $actor);
            $total = 0.0;
            $detalles = [];
            $consumosProducto = [];

            // Repetir una línea no debe eludir la validación contra el stock.
            $productos = collect($datos['productos'])
                ->filter(fn (array $producto): bool => (int) ($producto['cantidad'] ?? 0) > 0)
                ->groupBy(fn (array $producto): int => (int) ($producto['id'] ?? $producto['producto_id'] ?? 0))
                ->map(fn ($grupo, $productoId): array => array_merge($grupo->first(), [
                    'id' => (int) $productoId,
                    'producto_id' => (int) $productoId,
                    'cantidad' => (int) $grupo->sum(fn (array $producto): int => (int) ($producto['cantidad'] ?? 0)),
                ]))
                ->sortKeys()
                ->values();

            foreach ($productos as $entrada) {
                $productoId = (int) ($entrada['id'] ?? $entrada['producto_id'] ?? 0);
                $cantidad = (int) ($entrada['cantidad'] ?? 0);
                if ($productoId <= 0 || $cantidad <= 0) {
                    continue;
                }

                $producto = $this->stockDisponible
                    ->bloquearYValidar($productoId, $cantidad)
                    ->load('insumos');

                // El stock se descuenta después de crear la venta para poder
                // referenciar el asiento del Kardex con el id de la operación.
                $consumosProducto[] = [
                    'producto' => $producto,
                    'cantidad' => $cantidad,
                ];

                $envasesPorUnidad = $producto->cantidadEnvasesPorUnidad();
                if ($envasesPorUnidad > 0) {
                    $cantidadEnvases = (int) round($cantidad * $envasesPorUnidad);
                    $tipoEnvaseId = (int) ($producto->tipo_envase_id ?: $this->envases->tipoPredeterminado()->id);
                    $inventarioEnvases = $this->envases->inventarioPlanta($tipoEnvaseId);

                    $this->lotes->consumir(
                        $inventarioEnvases,
                        $cantidadEnvases,
                        "Transferencia de envases nuevos en venta de {$producto->nombreProducto}",
                        null,
                        (int) $actor->getKey(),
                        'SALIDA_ENVASE',
                    );

                    // Los envases descartables salen de la planta pero no generan
                    // custodia: el cliente no los devuelve.
                    if ($this->envases->generaCustodia($tipoEnvaseId)) {
                        $clienteBloqueado = Cliente::query()->lockForUpdate()->findOrFail($cliente->getKey());
                        $this->envases->ajustarCustodiaCliente($clienteBloqueado, $tipoEnvaseId, $cantidadEnvases);
                    }
                    MovimientoEnvase::create([
                        'tipo_envase_id' => $tipoEnvaseId,
                        'cliente_id' => $cliente->getKey(),
                        'user_id' => $actor->getKey(),
                        'tipo_movimiento' => 'SALIDA_MOSTRADOR',
                        'cantidad' => $cantidadEnvases,
                        'origen' => 'RACK_LLENO',
                        'destino' => 'CLIENTE',
                        'observacion' => 'Entrega de envases en venta de mostrador',
                    ]);
                }

                $precio = $this->precios->resolverPrecio($productoId, $cantidad, 'planta');
                $subtotal = $cantidad * $precio;
                $total += $subtotal;
                $detalles[] = [
                    'producto_id' => $productoId,
                    'cantidad' => $cantidad,
                    'precio' => $precio,
                    'subtotal' => $subtotal,
                ];
            }

            if ($detalles === []) {
                throw new RuntimeException('Debes añadir al menos 1 producto válido para procesar la venta.');
            }

            $tipoComprobante = TipoComprobante::asegurarHabilitado(
                $datos['tipo_comprobante'] ?? TipoComprobante::NOTA_VENTA
            );
            $formatoComprobante = FormatoComprobante::asegurarHabilitado(
                $datos['formato_comprobante'] ?? FormatoComprobante::TICKET_80MM
            );
            [$serie, $correlativo] = $this->reservarCorrelativo($tipoComprobante);
            $fecha = Carbon::now('America/Lima');
            $esCredito = $datos['metodo_pago'] === 'CREDITO';

            $venta = Venta::create([
                'operacion_uuid' => $datos['operacion_uuid'],
                'fechaVenta' => $fecha,
                'tipo_comprobante' => $tipoComprobante,
                'formato_comprobante' => $formatoComprobante,
                'serie' => $serie,
                'correlativo' => $correlativo,
                'total' => $total,
                'metodoPago' => $datos['metodo_pago'],
                'metodo_pago_origen' => $datos['metodo_pago'],
                'pasarela_pago' => $datos['pasarela_pago'],
                'nro_operacion_pago' => $datos['nro_operacion_pago'] ?? null,
                'estadoVenta' => $esCredito ? Venta::ESTADO_PENDIENTE : Venta::ESTADO_COMPLETADA,
                'tipo_entrega' => 'planta',
                'cliente_id' => $cliente->getKey(),
                'user_id' => $actor->getKey(),
                'cierre_caja_id' => $caja->getKey(),
                'comprobante_disponible_at' => $esCredito ? null : $fecha,
            ]);
            $detallesVenta = $venta->detalles()->createMany($detalles);

            foreach ($consumosProducto as $indice => $consumo) {
                $resultado = $this->productoLotes->consumir(
                    $consumo['producto'],
                    (float) $consumo['cantidad'],
                    "Venta en mostrador {$serie}-{$correlativo}",
                    (int) $actor->getKey(),
                    'VENTA',
                    (int) $venta->id,
                );
                $detalleVenta = $detallesVenta->get($indice);
                if ($detalleVenta && $resultado['lote_producto_id'] !== null) {
                    $detalleVenta->update(['lote_producto_id' => $resultado['lote_producto_id']]);
                }
            }

            if ($esCredito) {
                DeudaCliente::create([
                    'cliente_id' => $cliente->getKey(),
                    'venta_id' => $venta->getKey(),
                    'monto_original' => $total,
                    'saldo' => $total,
                    'fecha_limite' => ($datos['fecha_limite_credito'] ?? null) ?: now()->addDays(30),
                    'estado' => 'PENDIENTE',
                ]);
            }

            $monto = number_format($total, 2, '.', ',');
            Actividad::registrar(
                'venta',
                'Nota de venta interna registrada',
                "Nota de venta interna #{$serie}-{$correlativo} por S/. {$monto} ("
                    .MetodoPago::etiqueta($datos['metodo_pago'], $datos['pasarela_pago'])
                    ."); canal planta; responsable #{$actor->getKey()}",
                (int) $actor->getKey(),
                (int) $caja->sede_id,
                Venta::class,
                (int) $venta->id,
                null,
                [
                    'total' => $total,
                    'serie' => $serie,
                    'correlativo' => $correlativo,
                    'metodo_pago' => $datos['metodo_pago'],
                    'estadoVenta' => $venta->estadoVenta,
                ],
            );

            return [
                'venta' => $venta,
                'numero_nota' => "{$serie}-".str_pad((string) $correlativo, 5, '0', STR_PAD_LEFT),
                'cliente_express_id' => $esClienteExpress ? (int) $cliente->getKey() : null,
            ];
        }, 3);
    }

    /** @return array{Cliente, bool} */
    private function resolverCliente(array $datos, User $actor): array
    {
        $sedeId = isset($datos['sede_id']) && $datos['sede_id'] !== null ? (int) $datos['sede_id'] : null;

        if (! $datos['is_express']) {
            $cliente = Cliente::query()
                ->where('estado', true)
                ->when($sedeId !== null, fn ($query) => $query->where('sede_id', $sedeId))
                ->lockForUpdate()
                ->findOrFail((int) $datos['cliente_id']);

            return [$cliente, false];
        }

        $email = mb_strtolower(trim((string) ($datos['express_email'] ?? '')));
        $cliente = Cliente::create([
            'tipo_cliente' => $datos['express_tipo_cliente'],
            'nombre' => $datos['express_nombre'],
            'documento' => $datos['express_dni'],
            'telefono' => $datos['express_telefono'] ?: null,
            'telefono_whatsapp' => ($datos['express_telefono_whatsapp'] ?? null) ?: null,
            'email' => $email !== '' ? $email : null,
            'direccion' => null,
            'referencia' => null,
            'sede_id' => $sedeId,
            'estado' => true,
            'password' => Str::random(64),
            'acceso_app_estado' => Cliente::ACCESO_PENDIENTE,
            'acceso_app_activado_at' => null,
            'creado_como_express' => true,
        ]);

        Actividad::registrar(
            'cliente',
            'Nuevo cliente express',
            "{$cliente->nombre} fue registrado durante una operación comercial",
            (int) $actor->getKey(),
            $cliente->sede_id !== null ? (int) $cliente->sede_id : null,
            Cliente::class,
            (int) $cliente->id,
            null,
            ['tipo_cliente' => $cliente->tipo_cliente, 'sede_id' => $cliente->sede_id],
        );

        return [$cliente, true];
    }

    /** @return array{string, int} */
    private function reservarCorrelativo(string $tipoComprobante): array
    {
        $empresa = Empresa::query()->lockForUpdate()->find(app(EmpresaActual::class)->idParaRegistro());
        $seriePredeterminada = match ($tipoComprobante) {
            'BOLETA' => 'B001',
            'FACTURA' => 'F001',
            default => 'NV01',
        };
        $campo = match ($tipoComprobante) {
            'BOLETA' => 'correlativo_boleta',
            'FACTURA' => 'correlativo_factura',
            default => 'correlativo_nota_venta',
        };
        $serie = match ($tipoComprobante) {
            'BOLETA' => $empresa?->serie_boleta,
            'FACTURA' => $empresa?->serie_factura,
            default => $empresa?->serie_nota_venta,
        } ?: $seriePredeterminada;
        $correlativo = $empresa
            ? ((int) $empresa->{$campo}) + 1
            : ((int) Venta::query()->where('serie', $serie)->max('correlativo')) + 1;

        if ($empresa) {
            $empresa->update([$campo => $correlativo]);
        }

        return [$serie, $correlativo];
    }
}
