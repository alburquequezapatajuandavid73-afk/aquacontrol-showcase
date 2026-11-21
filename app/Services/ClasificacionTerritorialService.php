<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Actividad;
use App\Models\Cliente;
use App\Models\ClienteDireccion;
use App\Models\Pedido;
use App\Models\ZonaReparto;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ClasificacionTerritorialService
{
    public function __construct(private readonly VerificacionTerritorialService $verificacion) {}

    /** @return array{zona_reparto_id:?int,zona_nombre:?string,sede_id:?int,sede_nombre:?string,estado_clasificacion:string,distrito:?string,sector:?string,zona:?ZonaReparto} */
    public function clasificar(?int $zonaId): array
    {
        if (! $zonaId) {
            return [
                'zona_reparto_id' => null,
                'zona_nombre' => null,
                'sede_id' => null,
                'sede_nombre' => null,
                'estado_clasificacion' => ClienteDireccion::SIN_CLASIFICAR,
                'distrito' => null,
                'sector' => null,
                'zona' => null,
            ];
        }

        $zona = ZonaReparto::query()->with('sede')->where('activo', true)->find($zonaId);
        if (! $zona || ! $zona->sede?->activo) {
            throw ValidationException::withMessages([
                'zona_reparto_id' => 'La zona elegida no está disponible. Selecciona una zona activa o solicita su clasificación.',
            ]);
        }

        return [
            'zona_reparto_id' => (int) $zona->id,
            'zona_nombre' => $zona->nombre,
            'sede_id' => (int) $zona->sede_id,
            'sede_nombre' => $zona->sede->nombre,
            'estado_clasificacion' => ClienteDireccion::CLASIFICADA,
            'distrito' => $zona->distrito,
            'sector' => $zona->sector,
            'zona' => $zona,
        ];
    }

    /** @param array<string, mixed> $datos */
    public function crearDireccion(Cliente $cliente, array $datos, ?int $actorId = null): ClienteDireccion
    {
        return DB::transaction(function () use ($cliente, $datos, $actorId): ClienteDireccion {
            Cliente::query()->whereKey($cliente->getKey())->lockForUpdate()->firstOrFail();
            $normalizados = $this->normalizarDireccion($datos);
            $esPrimera = ! $cliente->direcciones()->where('activo', true)->exists();
            $predeterminada = $esPrimera || filter_var($datos['es_predeterminada'] ?? false, FILTER_VALIDATE_BOOL);

            if ($predeterminada) {
                $cliente->direcciones()->update(['es_predeterminada' => false]);
            }

            $direccion = $cliente->direcciones()->create([
                ...$normalizados,
                'es_predeterminada' => $predeterminada,
                'activo' => true,
            ]);

            if ($predeterminada) {
                $this->sincronizarLegacy($direccion);
            }

            Actividad::registrar('cliente', 'Dirección de entrega creada', "Se agregó '{$direccion->alias}' al cliente #{$cliente->id} con estado {$direccion->estado_clasificacion}.", $actorId);

            return $direccion->load(['sede', 'zonaReparto']);
        }, 3);
    }

    /** @param array<string, mixed> $datos */
    public function actualizarDireccion(ClienteDireccion $direccion, array $datos, ?int $actorId = null): ClienteDireccion
    {
        return DB::transaction(function () use ($direccion, $datos, $actorId): ClienteDireccion {
            $bloqueada = ClienteDireccion::query()->lockForUpdate()->findOrFail($direccion->id);
            Cliente::query()->whereKey($bloqueada->cliente_id)->lockForUpdate()->firstOrFail();
            ClienteDireccion::query()->where('cliente_id', $bloqueada->cliente_id)->orderBy('id')->lockForUpdate()->get(['id']);
            if (! $bloqueada->activo) {
                throw ValidationException::withMessages(['direccion' => 'La dirección está inactiva y no puede editarse.']);
            }

            $normalizados = $this->normalizarDireccion($datos);
            $sinPredeterminada = ! ClienteDireccion::query()->where('cliente_id', $bloqueada->cliente_id)
                ->where('activo', true)->where('es_predeterminada', true)->whereKeyNot($bloqueada->id)->exists();
            $predeterminada = $bloqueada->es_predeterminada
                || $sinPredeterminada
                || filter_var($datos['es_predeterminada'] ?? false, FILTER_VALIDATE_BOOL);
            if ($predeterminada) {
                ClienteDireccion::query()->where('cliente_id', $bloqueada->cliente_id)
                    ->whereKeyNot($bloqueada->id)->update(['es_predeterminada' => false]);
            }

            $bloqueada->update([...$normalizados, 'es_predeterminada' => $predeterminada]);
            if ($predeterminada) {
                $this->sincronizarLegacy($bloqueada);
            }
            Actividad::registrar('cliente', 'Dirección de entrega actualizada', "Se actualizó '{$bloqueada->alias}' del cliente #{$bloqueada->cliente_id}.", $actorId);

            return $bloqueada->refresh()->load(['sede', 'zonaReparto']);
        }, 3);
    }

    public function marcarPredeterminada(ClienteDireccion $direccion, ?int $actorId = null): ClienteDireccion
    {
        return DB::transaction(function () use ($direccion, $actorId): ClienteDireccion {
            $bloqueada = ClienteDireccion::query()->lockForUpdate()->findOrFail($direccion->id);
            Cliente::query()->whereKey($bloqueada->cliente_id)->lockForUpdate()->firstOrFail();
            ClienteDireccion::query()->where('cliente_id', $bloqueada->cliente_id)->orderBy('id')->lockForUpdate()->get(['id']);
            if (! $bloqueada->activo) {
                throw ValidationException::withMessages(['direccion' => 'No se puede seleccionar una dirección inactiva.']);
            }
            ClienteDireccion::query()->where('cliente_id', $bloqueada->cliente_id)->update(['es_predeterminada' => false]);
            $bloqueada->update(['es_predeterminada' => true]);
            $this->sincronizarLegacy($bloqueada);
            Actividad::registrar('cliente', 'Dirección predeterminada actualizada', "Se seleccionó '{$bloqueada->alias}' para el cliente #{$bloqueada->cliente_id}.", $actorId);

            return $bloqueada->refresh();
        }, 3);
    }

    public function desactivarDireccion(ClienteDireccion $direccion, ?int $actorId = null): void
    {
        DB::transaction(function () use ($direccion, $actorId): void {
            $bloqueada = ClienteDireccion::query()->lockForUpdate()->findOrFail($direccion->id);
            Cliente::query()->whereKey($bloqueada->cliente_id)->lockForUpdate()->firstOrFail();
            ClienteDireccion::query()->where('cliente_id', $bloqueada->cliente_id)->orderBy('id')->lockForUpdate()->get(['id']);
            if (! $bloqueada->activo) {
                return;
            }
            $eraPredeterminada = $bloqueada->es_predeterminada;
            $bloqueada->update(['activo' => false, 'es_predeterminada' => false]);
            if ($eraPredeterminada) {
                $siguiente = ClienteDireccion::query()->where('cliente_id', $bloqueada->cliente_id)
                    ->where('activo', true)->oldest('id')->lockForUpdate()->first();
                $siguiente?->update(['es_predeterminada' => true]);
                if ($siguiente) {
                    $this->sincronizarLegacy($siguiente);
                } else {
                    Cliente::query()->whereKey($bloqueada->cliente_id)->update([
                        'direccion' => null, 'referencia' => null, 'sede_id' => null, 'zona_reparto_id' => null,
                        'distrito' => null, 'sector' => null, 'latitud' => null, 'longitud' => null,
                    ]);
                }
            }
            Actividad::registrar('cliente', 'Dirección de entrega desactivada', "Se desactivó '{$bloqueada->alias}' del cliente #{$bloqueada->cliente_id} sin eliminar su historial.", $actorId);
        }, 3);
    }

    public function activarDireccion(ClienteDireccion $direccion, ?int $actorId = null): ClienteDireccion
    {
        return DB::transaction(function () use ($direccion, $actorId): ClienteDireccion {
            $bloqueada = ClienteDireccion::query()->lockForUpdate()->findOrFail($direccion->id);
            $cliente = Cliente::query()->whereKey($bloqueada->cliente_id)->lockForUpdate()->firstOrFail();
            ClienteDireccion::query()->where('cliente_id', $bloqueada->cliente_id)->orderBy('id')->lockForUpdate()->get(['id']);
            if ($bloqueada->activo) {
                return $bloqueada->load(['sede', 'zonaReparto']);
            }

            $zonaValida = $bloqueada->zona_reparto_id
                ? ZonaReparto::query()->whereKey($bloqueada->zona_reparto_id)->where('activo', true)
                    ->whereHas('sede', fn ($query) => $query->where('activo', true))->exists()
                : false;
            $territorio = $this->clasificar($zonaValida ? (int) $bloqueada->zona_reparto_id : null);
            $evaluacion = $this->verificacion->evaluar(
                $bloqueada->latitud !== null ? (float) $bloqueada->latitud : null,
                $bloqueada->longitud !== null ? (float) $bloqueada->longitud : null,
                $territorio['zona'],
            );
            $sinPredeterminada = ! ClienteDireccion::query()->where('cliente_id', $bloqueada->cliente_id)
                ->where('activo', true)->where('es_predeterminada', true)->exists();

            $bloqueada->update([
                'activo' => true,
                'es_predeterminada' => $sinPredeterminada,
                'zona_reparto_id' => $territorio['zona_reparto_id'],
                'sede_id' => $territorio['sede_id'],
                'estado_clasificacion' => $evaluacion['estado'] === ClienteDireccion::VERIFICACION_FUERA_ZONA
                    ? ClienteDireccion::SIN_CLASIFICAR
                    : $territorio['estado_clasificacion'],
                'distrito' => $territorio['distrito'],
                'sector' => $territorio['sector'] ?? $bloqueada->sector,
                'estado_verificacion_territorial' => $evaluacion['estado'],
                'distancia_zona_km' => $evaluacion['distancia_km'],
                'radio_zona_evaluado_km' => $evaluacion['radio_km'],
            ]);
            if ($sinPredeterminada) {
                $this->sincronizarLegacy($bloqueada);
            }

            Actividad::registrar('cliente', 'Dirección de entrega reactivada', "Se reactivó '{$bloqueada->alias}' del cliente #{$cliente->id} con estado {$bloqueada->estado_clasificacion}.", $actorId);

            return $bloqueada->refresh()->load(['sede', 'zonaReparto']);
        }, 3);
    }

    /**
     * Resuelve la fotografía territorial que debe copiarse al pedido.
     * La sede recibida desde un cliente externo se ignora siempre.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function resolverDestinoPedido(Cliente $cliente, array $datos): array
    {
        if (! empty($datos['cliente_direccion_id'])) {
            $direccion = ClienteDireccion::query()
                ->where('cliente_id', $cliente->id)
                ->where('activo', true)
                ->find((int) $datos['cliente_direccion_id']);
            if (! $direccion) {
                throw ValidationException::withMessages([
                    'cliente_direccion_id' => 'La dirección seleccionada no pertenece al cliente o ya no está disponible.',
                ]);
            }
            $territorio = $this->clasificar($direccion->zona_reparto_id);
            $territorio = $this->heredarSedeDelCliente($territorio, $cliente);

            return [
                'cliente_direccion_id' => $direccion->id,
                'direccion_alias' => $direccion->alias,
                'direccion_envio' => $direccion->direccion,
                'referencia_entrega' => $direccion->referencia,
                'sede_id' => $territorio['sede_id'],
                'sede_nombre_entrega' => $territorio['sede_nombre'],
                'zona_reparto_id' => $territorio['zona_reparto_id'],
                'zona_nombre_entrega' => $territorio['zona_nombre'],
                'clasificacion_entrega' => $direccion->estado_clasificacion,
                'distrito_entrega' => $direccion->distrito ?: $territorio['distrito'],
                'sector_entrega' => $direccion->sector ?: $territorio['sector'],
                'latitud_entrega' => $direccion->latitud,
                'longitud_entrega' => $direccion->longitud,
                'precision_entrega_metros' => $direccion->precision_metros,
                'ubicacion_fuente_entrega' => $direccion->ubicacion_fuente,
                'ubicacion_entrega_capturada_at' => $direccion->ubicacion_capturada_at,
                'estado_verificacion_territorial' => $direccion->estado_verificacion_territorial,
                'distancia_zona_entrega_km' => $direccion->distancia_zona_km,
                'radio_zona_entrega_km' => $direccion->radio_zona_evaluado_km,
            ];
        }

        $zonaId = ! empty($datos['zona_reparto_id'])
            ? (int) $datos['zona_reparto_id']
            : ($cliente->zona_reparto_id ? (int) $cliente->zona_reparto_id : null);
        $territorio = $this->clasificar($zonaId);
        $territorio = $this->heredarSedeDelCliente($territorio, $cliente);
        $latitud = $datos['latitud_entrega'] ?? $cliente->latitud;
        $longitud = $datos['longitud_entrega'] ?? $cliente->longitud;
        $tieneUbicacion = $latitud !== null && $longitud !== null;
        $evaluacion = $this->verificacion->evaluar(
            $latitud !== null ? (float) $latitud : null,
            $longitud !== null ? (float) $longitud : null,
            $territorio['zona'],
        );

        return [
            'cliente_direccion_id' => null,
            'direccion_alias' => null,
            'direccion_envio' => trim((string) ($datos['direccion_envio'] ?? $cliente->direccion ?? '')),
            'referencia_entrega' => $datos['referencia_entrega'] ?? $cliente->referencia,
            'sede_id' => $territorio['sede_id'],
            'sede_nombre_entrega' => $territorio['sede_nombre'],
            'zona_reparto_id' => $territorio['zona_reparto_id'],
            'zona_nombre_entrega' => $territorio['zona_nombre'],
            'clasificacion_entrega' => $evaluacion['estado'] === ClienteDireccion::VERIFICACION_FUERA_ZONA
                ? ClienteDireccion::SIN_CLASIFICAR
                : $territorio['estado_clasificacion'],
            'distrito_entrega' => $datos['distrito_entrega'] ?? $territorio['distrito'] ?? $cliente->distrito,
            'sector_entrega' => $datos['sector_entrega'] ?? $territorio['sector'] ?? $cliente->sector,
            'latitud_entrega' => $latitud,
            'longitud_entrega' => $longitud,
            'precision_entrega_metros' => null,
            'ubicacion_fuente_entrega' => $tieneUbicacion
                ? ClienteDireccion::FUENTE_MAPA
                : ClienteDireccion::FUENTE_SIN_UBICACION,
            'ubicacion_entrega_capturada_at' => null,
            'estado_verificacion_territorial' => $evaluacion['estado'],
            'distancia_zona_entrega_km' => $evaluacion['distancia_km'],
            'radio_zona_entrega_km' => $evaluacion['radio_km'],
        ];
    }

    /**
     * Si la dirección no tiene una zona clasificada, el pedido hereda la sede
     * del cliente para no quedar huérfano y salir del alcance de su sucursal.
     *
     * @param  array<string, mixed>  $territorio
     * @return array<string, mixed>
     */
    private function heredarSedeDelCliente(array $territorio, Cliente $cliente): array
    {
        if (! empty($territorio['sede_id']) || $cliente->sede_id === null) {
            return $territorio;
        }

        $sede = $cliente->relationLoaded('sede') ? $cliente->sede : $cliente->sede()->first();
        if ($sede === null || ! $sede->activo) {
            return $territorio;
        }

        $territorio['sede_id'] = (int) $sede->getKey();
        $territorio['sede_nombre'] = $sede->nombre;

        return $territorio;
    }

    /** @param array<string, mixed> $datos @return array<string, mixed> */
    private function normalizarDireccion(array $datos): array
    {
        $direccion = trim((string) ($datos['direccion'] ?? ''));
        if ($direccion === '') {
            throw ValidationException::withMessages(['direccion' => 'Escribe la dirección exacta de entrega.']);
        }
        $latitud = $datos['latitud'] ?? null;
        $longitud = $datos['longitud'] ?? null;
        if (($latitud === null) xor ($longitud === null)) {
            throw ValidationException::withMessages(['latitud' => 'La ubicación debe incluir latitud y longitud.']);
        }
        if ($latitud !== null && ((float) $latitud < -90 || (float) $latitud > 90 || (float) $longitud < -180 || (float) $longitud > 180)) {
            throw ValidationException::withMessages(['latitud' => 'Las coordenadas de la dirección no son válidas.']);
        }

        $territorio = $this->clasificar(! empty($datos['zona_reparto_id']) ? (int) $datos['zona_reparto_id'] : null);
        $tieneUbicacion = $latitud !== null;
        $precision = $tieneUbicacion && isset($datos['precision_metros'])
            ? (float) $datos['precision_metros']
            : null;
        if ($precision !== null && ($precision < 0 || $precision > 100000)) {
            throw ValidationException::withMessages([
                'precision_metros' => 'La precisión informada para la ubicación no es válida.',
            ]);
        }

        $fuente = $tieneUbicacion
            ? strtoupper(trim((string) ($datos['ubicacion_fuente'] ?? '')))
            : ClienteDireccion::FUENTE_SIN_UBICACION;
        if ($tieneUbicacion && $fuente === '') {
            // Compatibilidad con aplicaciones anteriores que solo enviaban coordenadas.
            $fuente = $precision !== null ? ClienteDireccion::FUENTE_GPS : ClienteDireccion::FUENTE_MAPA;
        }
        if ($tieneUbicacion && ! in_array($fuente, [ClienteDireccion::FUENTE_GPS, ClienteDireccion::FUENTE_MAPA], true)) {
            throw ValidationException::withMessages([
                'ubicacion_fuente' => 'El origen de la ubicación debe ser GPS o MAPA.',
            ]);
        }

        $capturadaAt = null;
        if ($tieneUbicacion) {
            try {
                $capturadaAt = filled($datos['ubicacion_capturada_at'] ?? null)
                    ? CarbonImmutable::parse((string) $datos['ubicacion_capturada_at'])
                    : now();
            } catch (\Throwable) {
                throw ValidationException::withMessages([
                    'ubicacion_capturada_at' => 'La fecha de captura de la ubicación no es válida.',
                ]);
            }
            if ($capturadaAt->isAfter(now()->addMinutes(5))) {
                throw ValidationException::withMessages([
                    'ubicacion_capturada_at' => 'La fecha de captura de la ubicación no puede estar en el futuro.',
                ]);
            }
        }

        $evaluacion = $this->verificacion->evaluar(
            $tieneUbicacion ? (float) $latitud : null,
            $tieneUbicacion ? (float) $longitud : null,
            $territorio['zona'],
        );

        return [
            'alias' => trim((string) ($datos['alias'] ?? 'Casa')) ?: 'Casa',
            'direccion' => $direccion,
            'referencia' => filled($datos['referencia'] ?? null) ? trim((string) $datos['referencia']) : null,
            'distrito' => filled($datos['distrito'] ?? null) ? trim((string) $datos['distrito']) : $territorio['distrito'],
            'sector' => $territorio['sector'] ?? (filled($datos['zona_sugerida'] ?? $datos['sector'] ?? null)
                ? trim((string) ($datos['zona_sugerida'] ?? $datos['sector']))
                : null),
            'zona_reparto_id' => $territorio['zona_reparto_id'],
            'sede_id' => $territorio['sede_id'],
            'estado_clasificacion' => $evaluacion['estado'] === ClienteDireccion::VERIFICACION_FUERA_ZONA
                ? ClienteDireccion::SIN_CLASIFICAR
                : $territorio['estado_clasificacion'],
            'latitud' => $latitud,
            'longitud' => $longitud,
            'precision_metros' => $precision,
            'ubicacion_fuente' => $fuente,
            'ubicacion_capturada_at' => $capturadaAt,
            'estado_verificacion_territorial' => $evaluacion['estado'],
            'distancia_zona_km' => $evaluacion['distancia_km'],
            'radio_zona_evaluado_km' => $evaluacion['radio_km'],
        ];
    }

    public function reclasificarPedido(Pedido $pedido, ZonaReparto $zona, ?int $actorId = null): Pedido
    {
        return DB::transaction(function () use ($pedido, $zona, $actorId): Pedido {
            $pedido = Pedido::query()->lockForUpdate()->findOrFail($pedido->id);
            $zona = ZonaReparto::query()->with('sede')->where('activo', true)->lockForUpdate()->findOrFail($zona->id);
            if (! $zona->sede?->activo) {
                throw ValidationException::withMessages(['zona_reparto_id' => 'La sede responsable de la zona no está activa.']);
            }

            $evaluacion = $this->verificacion->evaluar(
                $pedido->latitud_entrega !== null ? (float) $pedido->latitud_entrega : null,
                $pedido->longitud_entrega !== null ? (float) $pedido->longitud_entrega : null,
                $zona,
            );
            $pedido->update([
                'sede_id' => $zona->sede_id,
                'sede_nombre_entrega' => $zona->sede->nombre,
                'zona_reparto_id' => $zona->id,
                'zona_nombre_entrega' => $zona->nombre,
                // Elegir la zona desde administración constituye la decisión final;
                // la observación geométrica se conserva para auditoría y contexto.
                'clasificacion_entrega' => ClienteDireccion::CLASIFICADA,
                'estado_verificacion_territorial' => $evaluacion['estado'],
                'distancia_zona_entrega_km' => $evaluacion['distancia_km'],
                'radio_zona_entrega_km' => $evaluacion['radio_km'],
                'distrito_entrega' => $zona->distrito ?: $pedido->distrito_entrega,
                'sector_entrega' => $zona->sector ?: $pedido->sector_entrega,
            ]);

            if ($pedido->cliente_direccion_id !== null) {
                $direccion = ClienteDireccion::query()
                    ->whereKey($pedido->cliente_direccion_id)
                    ->where('cliente_id', $pedido->cliente_id)
                    ->where('activo', true)
                    ->lockForUpdate()
                    ->first();
                $direccion?->update([
                    'sede_id' => $zona->sede_id,
                    'zona_reparto_id' => $zona->id,
                    'distrito' => $zona->distrito,
                    'sector' => $zona->sector,
                    'estado_clasificacion' => ClienteDireccion::CLASIFICADA,
                    'estado_verificacion_territorial' => $evaluacion['estado'],
                    'distancia_zona_km' => $evaluacion['distancia_km'],
                    'radio_zona_evaluado_km' => $evaluacion['radio_km'],
                ]);
                if ($direccion?->es_predeterminada) {
                    $this->sincronizarLegacy($direccion);
                }
            }

            $distancia = $evaluacion['distancia_km'] !== null ? number_format($evaluacion['distancia_km'], 3).' km' : 'sin distancia calculable';
            Actividad::registrar(
                'reparto',
                'Destino de pedido clasificado',
                "{$pedido->codigo_comprobante} fue confirmado en {$zona->nombre}; estado {$evaluacion['estado']}; {$distancia}.",
                $actorId,
            );

            return $pedido->refresh();
        }, 3);
    }

    private function sincronizarLegacy(ClienteDireccion $direccion): void
    {
        $datos = [
            'direccion' => $direccion->direccion,
            'referencia' => $direccion->referencia,
            'zona_reparto_id' => $direccion->zona_reparto_id,
            'distrito' => $direccion->distrito,
            'sector' => $direccion->sector,
            'latitud' => $direccion->latitud,
            'longitud' => $direccion->longitud,
        ];

        // Una dirección sin zona no debe borrar la sucursal ya asignada al
        // cliente; de hacerlo, el cliente saldría del alcance de su sucursal.
        if ($direccion->sede_id !== null) {
            $datos['sede_id'] = $direccion->sede_id;
        }

        Cliente::query()->whereKey($direccion->cliente_id)->update($datos);
    }
}
