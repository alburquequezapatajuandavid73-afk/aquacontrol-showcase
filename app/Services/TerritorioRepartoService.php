<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Actividad;
use App\Models\ClienteDireccion;
use App\Models\Pedido;
use App\Models\Sede;
use App\Models\ZonaReparto;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TerritorioRepartoService
{
    private const ESTADOS_PEDIDO_ABIERTO = ['pendiente', 'reprogramacion_pendiente', 'asignado', 'en_ruta'];

    private const ESTADOS_RUTA_ABIERTA = ['asignado', 'en_ruta'];

    public function __construct(private readonly VerificacionTerritorialService $verificacion) {}

    public function crearSede(array $data): Sede
    {
        return DB::transaction(function () use ($data): Sede {
            Sede::query()->orderBy('id')->lockForUpdate()->get(['id']);
            $principal = (bool) ($data['es_principal'] ?? false)
                || ! Sede::query()->where('activo', true)->exists();

            if ($principal) {
                Sede::query()->where('es_principal', true)->update(['es_principal' => false]);
            }

            $sede = Sede::create([...Arr::except($data, ['form_context']), 'activo' => true, 'es_principal' => $principal]);
            Actividad::registrar(
                'reparto',
                'Sede creada',
                "Se creó la sede {$sede->nombre} ({$sede->codigo})".($principal ? ' como sede principal.' : '.'),
                sedeId: (int) $sede->id,
                sujetoType: Sede::class,
                sujetoId: (int) $sede->id,
                nuevos: $sede->only(['codigo', 'nombre', 'direccion', 'distrito', 'latitud', 'longitud', 'es_principal', 'activo']),
            );

            return $sede;
        });
    }

    public function actualizarSede(Sede $sede, array $data): Sede
    {
        return DB::transaction(function () use ($sede, $data): Sede {
            Sede::query()->orderBy('id')->lockForUpdate()->get(['id']);
            $sede = Sede::query()->findOrFail($sede->id);
            $anterior = $sede->only(['codigo', 'nombre', 'direccion', 'distrito', 'latitud', 'longitud', 'es_principal']);
            $principal = (bool) ($data['es_principal'] ?? false);

            if ($principal && ! $sede->activo) {
                throw ValidationException::withMessages([
                    'es_principal' => 'Activa la sede antes de establecerla como principal.',
                ]);
            }
            if ($principal) {
                Sede::query()->whereKeyNot($sede->id)->where('es_principal', true)->update(['es_principal' => false]);
            } elseif ($sede->es_principal && Sede::query()->whereKeyNot($sede->id)->where('activo', true)->exists()) {
                throw ValidationException::withMessages([
                    'es_principal' => 'Antes de quitar la sede principal, selecciona otra sede activa como principal.',
                ]);
            }

            $sede->fill([...Arr::except($data, ['form_context']), 'es_principal' => $principal]);
            $cambios = $sede->getDirty();
            $sede->save();

            if ($cambios !== []) {
                Actividad::registrar(
                    'reparto',
                    'Sede actualizada',
                    $this->descripcionCambios('sede', $sede->nombre, $anterior, $cambios),
                    sedeId: (int) $sede->id,
                    sujetoType: Sede::class,
                    sujetoId: (int) $sede->id,
                    anteriores: array_intersect_key($anterior, $cambios),
                    nuevos: $cambios,
                );
            }

            return $sede;
        });
    }

    public function cambiarEstadoSede(Sede $sede): Sede
    {
        return DB::transaction(function () use ($sede): Sede {
            $sede = Sede::query()->lockForUpdate()->findOrFail($sede->id);

            if ($sede->activo) {
                $motivos = [];
                if ($sede->es_principal) {
                    $motivos[] = 'es la sede principal';
                }
                if ($sede->zonas()->where('activo', true)->exists()) {
                    $motivos[] = 'tiene zonas activas';
                }
                if ($sede->usuarios()->where('estado', true)->exists()) {
                    $motivos[] = 'tiene usuarios activos asignados';
                }
                if ($sede->pedidos()->whereIn('estado_entrega', self::ESTADOS_PEDIDO_ABIERTO)->exists()) {
                    $motivos[] = 'tiene pedidos abiertos';
                }
                if ($sede->rutas()->whereIn('reparto_lotes.estado', self::ESTADOS_RUTA_ABIERTA)->exists()) {
                    $motivos[] = 'tiene rutas abiertas';
                }
                if ($motivos !== []) {
                    throw ValidationException::withMessages(['sede' => 'No puede desactivarse porque '.implode(', ', $motivos).'.']);
                }
            }

            $seEstaActivando = ! $sede->activo;
            $sede->update([
                'activo' => $seEstaActivando,
                'es_principal' => $seEstaActivando
                    ? ! Sede::query()->whereKeyNot($sede->id)->where('activo', true)->where('es_principal', true)->exists()
                    : false,
            ]);
            Actividad::registrar(
                'reparto',
                $sede->activo ? 'Sede activada' : 'Sede desactivada',
                "La sede {$sede->nombre} cambió a estado ".($sede->activo ? 'activo.' : 'inactivo.'),
                sedeId: (int) $sede->id,
                sujetoType: Sede::class,
                sujetoId: (int) $sede->id,
                anteriores: ['activo' => ! $sede->activo],
                nuevos: ['activo' => (bool) $sede->activo],
            );

            return $sede;
        });
    }

    public function crearZona(array $data): ZonaReparto
    {
        return DB::transaction(function () use ($data): ZonaReparto {
            $zona = ZonaReparto::create([...Arr::except($data, ['form_context']), 'activo' => true]);
            Actividad::registrar(
                'reparto',
                'Zona creada',
                "Se creó la zona {$zona->nombre} ({$zona->codigo}) en la sede #{$zona->sede_id}.",
                sedeId: (int) $zona->sede_id,
                sujetoType: ZonaReparto::class,
                sujetoId: (int) $zona->id,
                nuevos: $zona->only(['sede_id', 'codigo', 'nombre', 'distrito', 'sector', 'prioridad_operativa', 'activo']),
            );

            return $zona;
        });
    }

    public function actualizarZona(ZonaReparto $zona, array $data): ZonaReparto
    {
        return DB::transaction(function () use ($zona, $data): ZonaReparto {
            $zona = ZonaReparto::query()->lockForUpdate()->findOrFail($zona->id);
            $nuevoSedeId = (int) $data['sede_id'];
            if ($nuevoSedeId !== $zona->sede_id && ($zona->repartidores()->exists() || $zona->pedidos()->exists())) {
                throw ValidationException::withMessages([
                    'sede_id' => 'La zona ya tiene repartidores o pedidos vinculados. Conserva su sede para no alterar la trazabilidad histórica.',
                ]);
            }

            $anterior = $zona->only(['sede_id', 'codigo', 'nombre', 'distrito', 'sector', 'prioridad_operativa', 'latitud', 'longitud', 'radio_cobertura_km']);
            $zona->fill(Arr::except($data, ['form_context']));
            $cambios = $zona->getDirty();
            $zona->save();
            if (array_key_exists('sede_id', $cambios)) {
                $zona->direccionesClientes()->update(['sede_id' => $zona->sede_id]);
            }
            if ($cambios !== []) {
                Actividad::registrar(
                    'reparto',
                    'Zona actualizada',
                    $this->descripcionCambios('zona', $zona->nombre, $anterior, $cambios),
                    sedeId: (int) $zona->sede_id,
                    sujetoType: ZonaReparto::class,
                    sujetoId: (int) $zona->id,
                    anteriores: array_intersect_key($anterior, $cambios),
                    nuevos: $cambios,
                );
            }
            if (array_intersect(array_keys($cambios), ['latitud', 'longitud', 'radio_cobertura_km']) !== []) {
                $this->sincronizarVerificacionZona($zona);
            }

            return $zona;
        });
    }

    public function cambiarEstadoZona(ZonaReparto $zona): ZonaReparto
    {
        return DB::transaction(function () use ($zona): ZonaReparto {
            $zona = ZonaReparto::query()->lockForUpdate()->findOrFail($zona->id);
            if ($zona->activo && ($zona->repartidores()->where('estado', true)->exists()
                || $zona->pedidos()->whereIn('estado_entrega', self::ESTADOS_PEDIDO_ABIERTO)->exists())) {
                throw ValidationException::withMessages(['zona' => 'No puede desactivarse: tiene repartidores activos o pedidos abiertos vinculados.']);
            }
            if (! $zona->activo && ! $zona->sede()->where('activo', true)->exists()) {
                throw ValidationException::withMessages(['zona' => 'Activa primero la sede responsable de esta zona.']);
            }

            $zona->update(['activo' => ! $zona->activo]);
            $zona->direccionesClientes()->where('activo', true)->update($zona->activo
                ? ['sede_id' => $zona->sede_id, 'estado_clasificacion' => ClienteDireccion::CLASIFICADA]
                : ['sede_id' => null, 'estado_clasificacion' => ClienteDireccion::SIN_CLASIFICAR]);
            if ($zona->activo) {
                $this->sincronizarVerificacionZona($zona);
            }
            Actividad::registrar(
                'reparto',
                $zona->activo ? 'Zona activada' : 'Zona desactivada',
                "La zona {$zona->nombre} cambió a estado ".($zona->activo ? 'activo.' : 'inactivo.'),
                sedeId: (int) $zona->sede_id,
                sujetoType: ZonaReparto::class,
                sujetoId: (int) $zona->id,
                anteriores: ['activo' => ! $zona->activo],
                nuevos: ['activo' => (bool) $zona->activo],
            );

            return $zona;
        });
    }

    private function descripcionCambios(string $tipo, string $nombre, array $anteriores, array $cambios): string
    {
        $campos = implode(', ', array_keys($cambios));
        $valoresPrevios = collect(array_intersect_key($anteriores, $cambios))
            ->map(fn ($valor, $campo) => "{$campo}=".($valor ?? 'vacío'))->implode('; ');

        return "Se actualizó la {$tipo} {$nombre}. Campos: {$campos}. Valores anteriores: {$valoresPrevios}.";
    }

    private function sincronizarVerificacionZona(ZonaReparto $zona): void
    {
        $zona->loadMissing('sede');

        ClienteDireccion::query()
            ->where('zona_reparto_id', $zona->id)
            ->where('activo', true)
            ->orderBy('id')
            ->chunkById(200, function ($direcciones) use ($zona): void {
                foreach ($direcciones as $direccion) {
                    $evaluacion = $this->verificacion->evaluar(
                        $direccion->latitud !== null ? (float) $direccion->latitud : null,
                        $direccion->longitud !== null ? (float) $direccion->longitud : null,
                        $zona,
                    );
                    $direccion->update([
                        'sede_id' => $zona->sede_id,
                        'estado_clasificacion' => $evaluacion['estado'] === ClienteDireccion::VERIFICACION_FUERA_ZONA
                            ? ClienteDireccion::SIN_CLASIFICAR
                            : ClienteDireccion::CLASIFICADA,
                        'estado_verificacion_territorial' => $evaluacion['estado'],
                        'distancia_zona_km' => $evaluacion['distancia_km'],
                        'radio_zona_evaluado_km' => $evaluacion['radio_km'],
                    ]);
                }
            });

        Pedido::query()
            ->where('zona_reparto_id', $zona->id)
            ->whereIn('estado_entrega', [DeliveryService::PENDIENTE, DeliveryService::REPROGRAMACION_PENDIENTE])
            ->orderBy('id')
            ->chunkById(200, function ($pedidos) use ($zona): void {
                foreach ($pedidos as $pedido) {
                    $evaluacion = $this->verificacion->evaluar(
                        $pedido->latitud_entrega !== null ? (float) $pedido->latitud_entrega : null,
                        $pedido->longitud_entrega !== null ? (float) $pedido->longitud_entrega : null,
                        $zona,
                    );
                    $pedido->update([
                        'sede_id' => $zona->sede_id,
                        'sede_nombre_entrega' => $zona->sede?->nombre ?? $pedido->sede_nombre_entrega,
                        'zona_nombre_entrega' => $zona->nombre,
                        'clasificacion_entrega' => $evaluacion['estado'] === ClienteDireccion::VERIFICACION_FUERA_ZONA
                            ? ClienteDireccion::SIN_CLASIFICAR
                            : ClienteDireccion::CLASIFICADA,
                        'estado_verificacion_territorial' => $evaluacion['estado'],
                        'distancia_zona_entrega_km' => $evaluacion['distancia_km'],
                        'radio_zona_entrega_km' => $evaluacion['radio_km'],
                    ]);
                }
            });
    }
}
