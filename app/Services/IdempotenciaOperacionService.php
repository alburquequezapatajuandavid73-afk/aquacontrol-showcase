<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\IdempotenciaOperacionException;
use App\Models\OperacionIdempotente;
use App\Models\Pedido;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

final class IdempotenciaOperacionService
{
    public const ALCANCE_POS = 'POS_STORE';

    private const MINUTOS_BLOQUEO = 5;

    /**
     * @param  array<string, mixed>  $payload
     * @return array{registro: OperacionIdempotente, respuesta: JsonResponse|null}
     */
    public function reclamar(User $actor, string $clave, array $payload): array
    {
        $huella = $this->huella($payload);

        try {
            $registro = OperacionIdempotente::create([
                'clave' => $clave,
                'alcance' => self::ALCANCE_POS,
                'user_id' => $actor->getKey(),
                'huella_solicitud' => $huella,
                'estado' => OperacionIdempotente::PROCESANDO,
                'bloqueado_at' => now(),
            ]);

            return ['registro' => $registro, 'respuesta' => null];
        } catch (QueryException $exception) {
            if (! OperacionIdempotente::query()->where('clave', $clave)->exists()) {
                throw $exception;
            }
        }

        return DB::transaction(function () use ($actor, $clave, $huella): array {
            $registro = OperacionIdempotente::query()->where('clave', $clave)->lockForUpdate()->firstOrFail();

            if ($registro->alcance !== self::ALCANCE_POS || (int) $registro->user_id !== (int) $actor->getKey()) {
                throw new IdempotenciaOperacionException(
                    'La clave de operación pertenece a otro contexto y no puede reutilizarse.',
                    'IDEMPOTENCY_CONTEXT_CONFLICT',
                );
            }

            if (! hash_equals((string) $registro->huella_solicitud, $huella)) {
                throw new IdempotenciaOperacionException(
                    'La operación ya fue utilizada con datos diferentes. Inicia un nuevo intento.',
                    'IDEMPOTENCY_PAYLOAD_CONFLICT',
                );
            }

            if ($registro->estado === OperacionIdempotente::COMPLETADA) {
                return ['registro' => $registro, 'respuesta' => $this->respuestaGuardada($registro)];
            }

            if ($respuesta = $this->reconciliarResultadoPersistido($registro)) {
                return ['registro' => $registro->refresh(), 'respuesta' => $respuesta];
            }

            $bloqueoVigente = $registro->estado === OperacionIdempotente::PROCESANDO
                && $registro->bloqueado_at?->greaterThan(now()->subMinutes(self::MINUTOS_BLOQUEO));

            if ($bloqueoVigente) {
                throw new IdempotenciaOperacionException(
                    'La operación todavía se está procesando. Espera un momento y vuelve a intentarlo con la misma solicitud.',
                    'IDEMPOTENCY_IN_PROGRESS',
                );
            }

            $registro->update([
                'estado' => OperacionIdempotente::PROCESANDO,
                'bloqueado_at' => now(),
                'codigo_http' => null,
                'respuesta' => null,
            ]);

            return ['registro' => $registro->refresh(), 'respuesta' => null];
        }, 3);
    }

    public function completar(OperacionIdempotente $registro, JsonResponse $respuesta): JsonResponse
    {
        $contenido = $respuesta->getData(true);
        $ventaId = isset($contenido['venta_id']) ? (int) $contenido['venta_id'] : null;
        $pedidoId = isset($contenido['pedido_id']) ? (int) $contenido['pedido_id'] : null;

        DB::transaction(function () use ($registro, $respuesta, $contenido, $ventaId, $pedidoId): void {
            $bloqueado = OperacionIdempotente::query()->lockForUpdate()->findOrFail($registro->getKey());
            $bloqueado->update([
                'estado' => OperacionIdempotente::COMPLETADA,
                'tipo_resultado' => $ventaId ? 'VENTA' : ($pedidoId ? 'PEDIDO' : null),
                'venta_id' => $ventaId,
                'pedido_id' => $pedidoId,
                'codigo_http' => $respuesta->getStatusCode(),
                'respuesta' => $contenido,
                'completado_at' => now(),
            ]);
        }, 3);

        return $respuesta->header('Idempotency-Key', $registro->clave);
    }

    public function fallar(OperacionIdempotente $registro): void
    {
        OperacionIdempotente::query()
            ->whereKey($registro->getKey())
            ->where('estado', '!=', OperacionIdempotente::COMPLETADA)
            ->update([
                'estado' => OperacionIdempotente::FALLIDA,
                'bloqueado_at' => null,
                'updated_at' => now(),
            ]);
    }

    /** @param array<string, mixed> $payload */
    private function huella(array $payload): string
    {
        return hash('sha256', json_encode(
            $this->ordenar($payload),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION,
        ));
    }

    private function ordenar(mixed $valor): mixed
    {
        if (! is_array($valor)) {
            return $valor;
        }

        if (array_is_list($valor)) {
            return array_map(fn (mixed $item): mixed => $this->ordenar($item), $valor);
        }

        ksort($valor);

        return array_map(fn (mixed $item): mixed => $this->ordenar($item), $valor);
    }

    private function reconciliarResultadoPersistido(OperacionIdempotente $registro): ?JsonResponse
    {
        $venta = Venta::query()->where('operacion_uuid', $registro->clave)->first();
        if ($venta) {
            $contenido = [
                'success' => true,
                'message' => 'Pedido registrado y procesado con éxito.',
                'venta_id' => $venta->id,
                'numero_nota' => $venta->serie.'-'.str_pad((string) $venta->correlativo, 5, '0', STR_PAD_LEFT),
                'tipo_comprobante' => $venta->tipo_comprobante,
                'formato_comprobante' => $venta->formato_comprobante,
                'comprobante_url' => route('ventas.ticket', $venta),
            ];
            $this->guardarReconciliacion($registro, $contenido, 201, 'VENTA', $venta->id, null);

            return $this->respuestaRepetida($contenido, 201, $registro->clave);
        }

        $pedido = Pedido::query()->where('operacion_uuid', $registro->clave)->first();
        if ($pedido) {
            $contenido = [
                'success' => true,
                'message' => "{$pedido->codigo_comprobante} fue creado y enviado a planificación de reparto.",
                'tipo_operacion' => 'pedido_reparto',
                'pedido_id' => $pedido->id,
                'codigo_pedido' => $pedido->codigo_comprobante,
                'estado_entrega' => DeliveryService::PENDIENTE,
                'tipo_comprobante' => $pedido->tipo_comprobante,
                'formato_comprobante' => $pedido->formato_comprobante,
                'lote_id' => null,
                'venta_id' => null,
                'redirect_url' => route('pedidos.index', ['estado' => DeliveryService::PENDIENTE]),
            ];
            $this->guardarReconciliacion($registro, $contenido, 201, 'PEDIDO', null, $pedido->id);

            return $this->respuestaRepetida($contenido, 201, $registro->clave);
        }

        return null;
    }

    /** @param array<string, mixed> $contenido */
    private function guardarReconciliacion(OperacionIdempotente $registro, array $contenido, int $codigo, string $tipo, ?int $ventaId, ?int $pedidoId): void
    {
        $registro->update([
            'estado' => OperacionIdempotente::COMPLETADA,
            'tipo_resultado' => $tipo,
            'venta_id' => $ventaId,
            'pedido_id' => $pedidoId,
            'codigo_http' => $codigo,
            'respuesta' => $contenido,
            'completado_at' => now(),
        ]);
    }

    private function respuestaGuardada(OperacionIdempotente $registro): JsonResponse
    {
        return $this->respuestaRepetida(
            (array) $registro->respuesta,
            (int) ($registro->codigo_http ?: 200),
            (string) $registro->clave,
        );
    }

    /** @param array<string, mixed> $contenido */
    private function respuestaRepetida(array $contenido, int $codigo, string $clave): JsonResponse
    {
        $contenido['idempotency_replayed'] = true;

        return response()->json($contenido, $codigo)
            ->header('Idempotency-Key', $clave)
            ->header('Idempotency-Replayed', 'true');
    }
}
