<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Pedido;
use App\Models\User;
use Illuminate\Support\Collection;

final class PlanificacionRepartoService
{
    public const ZONA_PRINCIPAL = 'ZONA_PRINCIPAL';

    public const ZONA_APOYO = 'ZONA_APOYO';

    public const MISMA_SEDE = 'MISMA_SEDE';

    public const OTRA_SEDE = 'OTRA_SEDE';

    public const SIN_CLASIFICAR = 'SIN_CLASIFICAR';

    public const PAGO_PENDIENTE = 'PAGO_PENDIENTE';

    /** @return array<int, string> */
    public function clasificaciones(Collection $pedidos, User $repartidor): array
    {
        return $pedidos->mapWithKeys(
            fn (Pedido $pedido): array => [(int) $pedido->id => $this->clasificar($pedido, $repartidor)]
        )->all();
    }

    public function clasificar(Pedido $pedido, User $repartidor): string
    {
        if ($pedido->bloqueadoPorRevisionPago()) {
            return self::PAGO_PENDIENTE;
        }

        if ($pedido->clasificacion_entrega !== 'CLASIFICADA'
            || $pedido->sede_id === null
            || $pedido->zona_reparto_id === null
            || ! $pedido->sede?->activo
            || ! $pedido->zonaReparto?->activo) {
            return self::SIN_CLASIFICAR;
        }

        if ($repartidor->sede_id !== null && (int) $pedido->sede_id !== (int) $repartidor->sede_id) {
            return self::OTRA_SEDE;
        }

        $zona = $repartidor->zonasReparto->firstWhere('id', (int) $pedido->zona_reparto_id);
        if ($zona) {
            return $zona->pivot->prioridad === 'PRINCIPAL'
                ? self::ZONA_PRINCIPAL
                : self::ZONA_APOYO;
        }

        return self::MISMA_SEDE;
    }

    public function ordenar(Collection $pedidos, User $repartidor): Collection
    {
        // Se clasifica una sola vez por pedido antes de ordenar. Antes se llamaba a
        // `clasificar` en cada comparación del sort, repitiendo la búsqueda de zona
        // O(n log n) veces sobre la colección de zonas del repartidor.
        return $pedidos
            ->map(fn (Pedido $pedido): array => [
                'pedido' => $pedido,
                'categoria' => $this->clasificar($pedido, $repartidor),
            ])
            ->sort(function (array $primero, array $segundo): int {
                $comparacion = $this->peso($primero['categoria']) <=> $this->peso($segundo['categoria']);

                if ($comparacion !== 0) {
                    return $comparacion;
                }

                // Dentro de una misma categoría territorial, el pago verificado (medios
                // digitales confirmados por administración o operaciones ya pagadas) se
                // prioriza frente a los pedidos que siguen pendientes de revisión o de
                // cobro físico, evitando que el llenado automático proponga primero lo que
                // hoy debe pasar por verificación de comprobante.
                $comparacion = $this->prioridadPago($primero['pedido']) <=> $this->prioridadPago($segundo['pedido']);

                return $comparacion !== 0
                    ? $comparacion
                    : ((int) $segundo['pedido']->id <=> (int) $primero['pedido']->id);
            })
            ->pluck('pedido')
            ->values();
    }

    /**
     * Prioridad operativa de cobro para ordenar pedidos dentro de una categoría.
     *
     * 0: pago verificado (digital confirmado por administración o operación ya pagada).
     * 1: pago pendiente de revisión (PENDIENTE_REVISION u OBSERVADO) — bloqueado.
     * 2: pago pendiente operativo (efectivo por cobrar en ruta o crédito por liquidar).
     */
    public function prioridadPago(Pedido $pedido): int
    {
        if ($pedido->bloqueadoPorRevisionPago()) {
            return 1;
        }

        if ($pedido->estado_verificacion_pago === Pedido::PAGO_VERIFICADO) {
            return 0;
        }

        if ($pedido->estado_verificacion_pago === Pedido::PAGO_NO_REQUIERE_VERIFICACION) {
            return in_array($pedido->estado_pago, ['pagado', 'credito'], true) ? 0 : 2;
        }

        return 2;
    }

    /** @return array<int, array{id: int, unidades: int, categoria: string}> */
    public function compatibles(Collection $pedidosOrdenados, User $repartidor): array
    {
        return $pedidosOrdenados->map(function (Pedido $pedido) use ($repartidor): ?array {
            $categoria = $this->clasificar($pedido, $repartidor);
            if (! in_array($categoria, [self::ZONA_PRINCIPAL, self::ZONA_APOYO], true)) {
                return null;
            }
            // Un comprobante en revisión (PENDIENTE_REVISION u OBSERVADO) nunca entra en
            // la propuesta automática de lote; el administrador debe confirmar o descartar.
            if ($pedido->bloqueadoPorRevisionPago()) {
                return null;
            }

            return [
                'id' => (int) $pedido->id,
                'unidades' => (int) $pedido->detalles->sum('cantidad'),
                'categoria' => $categoria,
            ];
        })->filter()->values()->all();
    }

    /** @return array<int, array{id: int, unidades: int, categoria: string}> */
    public function sugerencias(Collection $pedidosOrdenados, User $repartidor, int $unidadesComprometidas = 0): array
    {
        $capacidad = $repartidor->capacidad_vehiculo_unidades;
        $usadas = max(0, $unidadesComprometidas);
        $sugerencias = [];

        foreach ($this->compatibles($pedidosOrdenados, $repartidor) as $compatible) {
            if ($capacidad !== null && $usadas + $compatible['unidades'] > (int) $capacidad) {
                continue;
            }

            $sugerencias[] = $compatible;
            $usadas += $compatible['unidades'];
        }

        return $sugerencias;
    }

    /**
     * El controlador ya calcula clasificaciones y sugerencias para la vista; se
     * aceptan como parámetros opcionales para no repetir el mismo trabajo.
     *
     * @param  array<int, string>|null  $clasificaciones
     * @param  array<int, array{id: int, unidades: int, categoria: string}>|null  $sugerencias
     * @return array{principal: int, apoyo: int, misma_sede: int, otra_sede: int, sin_clasificar: int, pago_pendiente: int, sugeridos: int, unidades_sugeridas: int, unidades_comprometidas: int, capacidad: int|null, cupo_restante: int|null}
     */
    public function resumen(
        Collection $pedidos,
        User $repartidor,
        int $unidadesComprometidas = 0,
        ?array $clasificaciones = null,
        ?array $sugerencias = null,
    ): array {
        $clasificaciones ??= $this->clasificaciones($pedidos, $repartidor);
        $conteos = collect($clasificaciones)->countBy();
        $sugerencias ??= $this->sugerencias($pedidos, $repartidor, $unidadesComprometidas);
        $capacidad = $repartidor->capacidad_vehiculo_unidades;

        return [
            'principal' => (int) $conteos->get(self::ZONA_PRINCIPAL, 0),
            'apoyo' => (int) $conteos->get(self::ZONA_APOYO, 0),
            'misma_sede' => (int) $conteos->get(self::MISMA_SEDE, 0),
            'otra_sede' => (int) $conteos->get(self::OTRA_SEDE, 0),
            'sin_clasificar' => (int) $conteos->get(self::SIN_CLASIFICAR, 0),
            'pago_pendiente' => (int) $conteos->get(self::PAGO_PENDIENTE, 0),
            'sugeridos' => count($sugerencias),
            'unidades_sugeridas' => array_sum(array_column($sugerencias, 'unidades')),
            'unidades_comprometidas' => max(0, $unidadesComprometidas),
            'capacidad' => $capacidad,
            'cupo_restante' => $capacidad === null ? null : max(0, (int) $capacidad - max(0, $unidadesComprometidas)),
        ];
    }

    private function peso(string $categoria): int
    {
        return match ($categoria) {
            self::ZONA_PRINCIPAL => 0,
            self::ZONA_APOYO => 1,
            self::MISMA_SEDE => 2,
            self::OTRA_SEDE => 3,
            self::SIN_CLASIFICAR => 4,
            default => 5,
        };
    }
}
