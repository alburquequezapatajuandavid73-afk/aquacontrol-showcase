<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\PrecioNoConfiguradoException;
use App\Exceptions\TarifaVencidaException;
use App\Models\Actividad;
use App\Models\ConfiguracionPrecio;
use App\Models\Producto;
use App\Models\TarifaProducto;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class PrecioService
{
    public function configuracionVigente(bool $conDetalles = false): ?ConfiguracionPrecio
    {
        $this->sincronizarVigencia();
        $hoy = CarbonImmutable::today();

        return ConfiguracionPrecio::query()
            ->where('estado', ConfiguracionPrecio::ACTIVA)
            ->where('activo', true)
            ->where(fn ($q) => $q->whereNull('fecha_inicio')->orWhereDate('fecha_inicio', '<=', $hoy))
            ->where(fn ($q) => $q->whereNull('fecha_fin')->orWhereDate('fecha_fin', '>=', $hoy))
            ->when($conDetalles, fn ($q) => $q->with('detalles.producto'))
            ->latest('id')
            ->first();
    }

    public function sincronizarVigencia(): void
    {
        DB::transaction(function (): void {
            $hoy = CarbonImmutable::today();
            $versiones = ConfiguracionPrecio::query()
                ->whereIn('estado', [ConfiguracionPrecio::ACTIVA, ConfiguracionPrecio::PROGRAMADA])
                ->lockForUpdate()
                ->get();

            foreach ($versiones->where('estado', ConfiguracionPrecio::ACTIVA) as $activa) {
                if ($activa->fecha_fin && $activa->fecha_fin->lt($hoy)) {
                    $activa->update(['estado' => ConfiguracionPrecio::HISTORICA, 'activo' => false]);
                }
            }

            $programada = $versiones
                ->where('estado', ConfiguracionPrecio::PROGRAMADA)
                ->filter(fn (ConfiguracionPrecio $version): bool => (! $version->fecha_inicio || $version->fecha_inicio->lte($hoy))
                    && (! $version->fecha_fin || $version->fecha_fin->gte($hoy)))
                ->sortByDesc(fn (ConfiguracionPrecio $version): string => ($version->fecha_inicio?->format('Y-m-d') ?? '0000-00-00').'-'.str_pad((string) $version->id, 12, '0', STR_PAD_LEFT))
                ->first();

            if ($programada) {
                ConfiguracionPrecio::query()->where('activo', true)->whereKeyNot($programada->id)->update([
                    'activo' => false,
                    'estado' => ConfiguracionPrecio::HISTORICA,
                ]);
                $programada->update(['activo' => true, 'estado' => ConfiguracionPrecio::ACTIVA]);
            }
        }, 3);
    }

    /**
     * Tarifa de referencia para crear una nueva versión cuando ninguna está vigente:
     * se toma la última histórica (la más reciente), conservando sus precios base
     * para que el borrador nuevo arranque con valores editables en lugar de vacíos.
     */
    private function ultimaHistorica(): ?ConfiguracionPrecio
    {
        return ConfiguracionPrecio::query()
            ->where('estado', ConfiguracionPrecio::HISTORICA)
            ->orderByDesc('id')
            ->first();
    }

    /** @param array<string, mixed> $datos */
    public function crearBorrador(array $datos, int $actorId): ConfiguracionPrecio
    {
        return DB::transaction(function () use ($datos, $actorId): ConfiguracionPrecio {
            $existente = ConfiguracionPrecio::query()
                ->where('estado', ConfiguracionPrecio::BORRADOR)
                ->lockForUpdate()
                ->first();
            if ($existente) {
                throw ValidationException::withMessages([
                    'borrador' => "Ya existe el borrador \"{$existente->nombre_version}\". Continúalo o descártalo antes de crear otro.",
                ]);
            }

            $origen = ! empty($datos['origen_id'])
                ? ConfiguracionPrecio::with('detalles')->findOrFail((int) $datos['origen_id'])
                : ($this->configuracionVigente(true) ?? $this->ultimaHistorica());
            $nombre = trim((string) ($datos['nombre_version'] ?? ''));
            $borrador = ConfiguracionPrecio::create([
                'nombre_version' => $nombre !== '' ? $nombre : 'Actualización '.now()->format('d/m/Y H:i'),
                'limite_unidades' => (int) ($datos['limite_unidades'] ?? $origen?->limite_unidades ?? 11),
                'activo' => false,
                'estado' => ConfiguracionPrecio::BORRADOR,
                'origen_id' => $origen?->id,
                'creado_por_id' => $actorId,
                'fecha_inicio' => $datos['fecha_inicio'] ?? null,
                'fecha_fin' => $datos['fecha_fin'] ?? null,
                'motivo' => $datos['motivo'] ?? null,
            ]);

            $origenPorProducto = $origen?->detalles->keyBy('producto_id') ?? collect();
            foreach (Producto::query()->where('estado', true)->orderBy('id')->get() as $producto) {
                $anterior = $origenPorProducto->get($producto->id);
                $borrador->detalles()->create([
                    'producto_id' => $producto->id,
                    'producto_nombre' => $producto->nombreProducto,
                    'precio_planta' => $anterior?->precio_planta,
                    'precio_delivery' => $anterior?->precio_delivery,
                    'precio_mayor_planta' => $anterior?->precio_mayor_planta,
                    'precio_mayor_delivery' => $anterior?->precio_mayor_delivery,
                ]);
            }

            Actividad::registrar('configuracion', 'Borrador de tarifa creado', "Se creó {$borrador->nombre_version} desde ".($origen?->nombre_version ?? 'cero'), $actorId);

            return $borrador->load('detalles.producto');
        }, 3);
    }

    /** @param array<string, mixed> $datos */
    public function guardarBorrador(ConfiguracionPrecio $borrador, array $datos, int $actorId): ConfiguracionPrecio
    {
        if ($borrador->estado !== ConfiguracionPrecio::BORRADOR) {
            throw ValidationException::withMessages(['tarifa' => 'Solo una tarifa en borrador puede modificarse.']);
        }

        return DB::transaction(function () use ($borrador, $datos, $actorId): ConfiguracionPrecio {
            $borrador = ConfiguracionPrecio::query()->lockForUpdate()->findOrFail($borrador->id);
            $borrador->update([
                'nombre_version' => $datos['nombre_version'],
                'limite_unidades' => (int) $datos['limite_unidades'],
                'fecha_inicio' => $datos['fecha_inicio'] ?? null,
                'fecha_fin' => $datos['fecha_fin'] ?? null,
                'motivo' => $datos['motivo'] ?? null,
            ]);

            foreach ($datos['precios'] as $item) {
                $producto = Producto::query()->findOrFail((int) $item['producto_id']);
                $borrador->detalles()->updateOrCreate(
                    ['producto_id' => $producto->id],
                    [
                        'producto_nombre' => $producto->nombreProducto,
                        'precio_planta' => $item['precio_planta'] ?? null,
                        'precio_delivery' => $item['precio_delivery'] ?? null,
                        'precio_mayor_planta' => $item['precio_mayor_planta'] ?? null,
                        'precio_mayor_delivery' => $item['precio_mayor_delivery'] ?? null,
                    ],
                );
            }

            Actividad::registrar('configuracion', 'Borrador de tarifa actualizado', "Se guardaron cambios en {$borrador->nombre_version}", $actorId);

            return $borrador->refresh()->load('detalles.producto');
        }, 3);
    }

    /** @param array<string, mixed> $datos */
    public function guardarYPublicar(ConfiguracionPrecio $borrador, array $datos, int $actorId): ConfiguracionPrecio
    {
        return DB::transaction(function () use ($borrador, $datos, $actorId): ConfiguracionPrecio {
            $guardado = $this->guardarBorrador($borrador, $datos, $actorId);

            return $this->publicar($guardado, $actorId);
        }, 3);
    }

    public function descartarBorrador(ConfiguracionPrecio $borrador, int $actorId): ConfiguracionPrecio
    {
        if ($borrador->estado !== ConfiguracionPrecio::BORRADOR) {
            throw ValidationException::withMessages([
                'borrador' => 'Solo se puede descartar una versión que todavía está en borrador.',
            ]);
        }

        return DB::transaction(function () use ($borrador, $actorId): ConfiguracionPrecio {
            $borrador = ConfiguracionPrecio::query()->lockForUpdate()->findOrFail($borrador->id);
            $borrador->update([
                'estado' => ConfiguracionPrecio::DESCARTADA,
                'activo' => false,
            ]);

            Actividad::registrar(
                'configuracion',
                'Borrador de tarifa descartado',
                "Se descartó {$borrador->nombre_version} sin afectar la tarifa vigente",
                $actorId,
            );

            return $borrador->refresh();
        }, 3);
    }

    public function publicar(ConfiguracionPrecio $borrador, int $actorId): ConfiguracionPrecio
    {
        return DB::transaction(function () use ($borrador, $actorId): ConfiguracionPrecio {
            $borrador = ConfiguracionPrecio::query()->with('detalles')->lockForUpdate()->findOrFail($borrador->id);
            if ($borrador->estado !== ConfiguracionPrecio::BORRADOR) {
                throw ValidationException::withMessages(['tarifa' => 'La versión seleccionada ya no es un borrador.']);
            }

            $this->incorporarProductosNuevos($borrador);
            $borrador->load('detalles');
            $productosActivos = Producto::query()->where('estado', true)->pluck('nombreProducto', 'id');
            $detalles = $borrador->detalles->keyBy('producto_id');
            $incompletos = $productosActivos->filter(function (string $nombre, int $id) use ($detalles): bool {
                $detalle = $detalles->get($id);

                return ! $detalle || ! $detalle->estaCompleta();
            });

            if ($incompletos->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'precios' => 'Completa los cuatro precios de: '.$incompletos->values()->implode(', ').'.',
                ]);
            }

            $hoy = CarbonImmutable::today();
            if ($borrador->fecha_fin && $borrador->fecha_fin->lt($hoy)) {
                throw ValidationException::withMessages(['fecha_fin' => 'No puedes publicar una tarifa cuya vigencia ya terminó.']);
            }
            $programada = $borrador->fecha_inicio && $borrador->fecha_inicio->gt($hoy);
            if ($programada) {
                $conflicto = ConfiguracionPrecio::query()
                    ->where('estado', ConfiguracionPrecio::PROGRAMADA)
                    ->whereKeyNot($borrador->id)
                    ->where(fn ($q) => $q->whereNull('fecha_fin')->orWhereDate('fecha_fin', '>=', $borrador->fecha_inicio))
                    ->when($borrador->fecha_fin, fn ($q) => $q->whereDate('fecha_inicio', '<=', $borrador->fecha_fin))
                    ->orderBy('fecha_inicio')
                    ->first();
                if ($conflicto) {
                    throw ValidationException::withMessages([
                        'fecha_inicio' => "La vigencia se cruza con la tarifa programada \"{$conflicto->nombre_version}\".",
                    ]);
                }
            }
            if (! $programada) {
                ConfiguracionPrecio::query()->where('activo', true)->whereKeyNot($borrador->id)->update([
                    'activo' => false,
                    'estado' => ConfiguracionPrecio::HISTORICA,
                ]);
            }
            $borrador->update([
                'activo' => ! $programada,
                'estado' => $programada ? ConfiguracionPrecio::PROGRAMADA : ConfiguracionPrecio::ACTIVA,
                'publicado_por_id' => $actorId,
                'publicado_at' => now(),
            ]);

            Actividad::registrar('configuracion', $programada ? 'Tarifa programada' : 'Tarifa publicada', "{$borrador->nombre_version} con {$productosActivos->count()} producto(s)", $actorId);

            return $borrador->refresh();
        }, 3);
    }

    public function incorporarProductosNuevos(ConfiguracionPrecio $borrador): void
    {
        if ($borrador->estado !== ConfiguracionPrecio::BORRADOR) {
            return;
        }
        $existentes = $borrador->detalles()->pluck('producto_id');
        foreach (Producto::query()->where('estado', true)->whereNotIn('id', $existentes)->get() as $producto) {
            $borrador->detalles()->create(['producto_id' => $producto->id, 'producto_nombre' => $producto->nombreProducto]);
        }
    }

    /** @return EloquentCollection<int, Producto> */
    public function productosVendibles(string $canal): EloquentCollection
    {
        $configuracion = $this->configuracionVigente();
        if (! $configuracion) {
            return new EloquentCollection;
        }
        $campo = strtolower($canal) === 'delivery' ? 'precio_delivery' : 'precio_planta';

        return Producto::query()
            ->where('estado', true)
            ->whereHas('tarifasProductos', fn ($q) => $q->where('configuracion_precio_id', $configuracion->id)->where($campo, '>', 0))
            ->orderBy('id')
            ->get();
    }

    /**
     * Resolución con desglose comercial: expone el precio regular, el tramo
     * mayorista, el descuento por volumen y el precio unitario aplicado, sin
     * exponer únicamente el importe final a los consumidores internos.
     *
     * @return array<string, mixed>
     */
    public function resolverPrecioConDesglose(int $productoId, int $cantidad, string $tipoEntrega, ?int $clienteId = null): array
    {
        if ($cantidad < 1) {
            throw new RuntimeException('La cantidad debe ser mayor a cero.');
        }
        $configuracion = $this->configuracionVigente();
        if (! $configuracion) {
            $ultima = $this->ultimaHistorica();

            throw new TarifaVencidaException($ultima?->nombre_version, $ultima?->fecha_fin?->toDateString());
        }
        $tarifa = TarifaProducto::query()->where('configuracion_precio_id', $configuracion->id)->where('producto_id', $productoId)->first();
        if (! $tarifa || ! $tarifa->estaCompleta()) {
            $productoNombre = (string) ($tarifa?->producto_nombre ?: Producto::query()->find($productoId)?->nombreProducto ?: 'Producto');

            throw new PrecioNoConfiguradoException((int) $productoId, $productoNombre);
        }

        $delivery = strtolower($tipoEntrega) === 'delivery';
        $mayorista = $cantidad > $configuracion->limite_unidades;
        $campo = $delivery
            ? ($mayorista ? 'precio_mayor_delivery' : 'precio_delivery')
            : ($mayorista ? 'precio_mayor_planta' : 'precio_planta');

        $precioUnitario = round((float) $tarifa->{$campo}, 2);
        $unidadRegular = $delivery ? (float) $tarifa->precio_delivery : (float) $tarifa->precio_planta;

        return [
            'producto_id' => (int) $productoId,
            'cantidad' => $cantidad,
            'tipo_entrega' => $delivery ? 'delivery' : 'planta',
            'mayorista' => $mayorista,
            'limite_unidades' => (int) $configuracion->limite_unidades,
            'planta' => (float) $tarifa->precio_planta,
            'reparto' => (float) $tarifa->precio_delivery,
            'mayor_planta' => (float) $tarifa->precio_mayor_planta,
            'mayor_reparto' => (float) $tarifa->precio_mayor_delivery,
            'precio_unitario' => $precioUnitario,
            'descuento_volumen' => $mayorista ? max(0.0, round($unidadRegular - $precioUnitario, 2)) : 0.0,
        ];
    }

    public function resolverPrecio(int $productoId, int $cantidad, string $tipoEntrega, ?int $clienteId = null): float
    {
        $desglose = $this->resolverPrecioConDesglose($productoId, $cantidad, $tipoEntrega, $clienteId);

        return (float) $desglose['precio_unitario'];
    }
}
