<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\HistorialInventario;
use App\Models\Inventario;
use App\Models\Producto;
use App\Models\User;
use App\Support\EmpresaActual;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

final class KardexService
{
    public const CATEGORIAS = ['APERTURA', 'ENTREGA', 'SALIDA', 'MERMA', 'AJUSTE'];

    public function registrarIngreso(Model $entidad, float|int|string $cantidad, string $concepto, ?string $lote = null, float|int|string|null $costoUnitario = null, ?int $userId = null, string $categoria = 'ENTREGA', ?string $referenciaTipo = null, ?int $referenciaId = null, ?int $loteProductoId = null): HistorialInventario
    {
        return $this->mover($entidad, $this->absDecimal($cantidad, 3), 'ingreso', $categoria, $concepto, $lote, $costoUnitario, $userId, $referenciaTipo, $referenciaId, $loteProductoId);
    }

    public function registrarEgreso(Model $entidad, float|int|string $cantidad, string $concepto, ?string $lote = null, float|int|string|null $costoUnitario = null, ?int $userId = null, string $categoria = 'SALIDA', ?string $referenciaTipo = null, ?int $referenciaId = null, ?int $loteProductoId = null): HistorialInventario
    {
        return $this->mover(
            $entidad,
            '-'.$this->absDecimal($cantidad, 3),
            'egreso',
            $categoria,
            $concepto,
            $lote,
            $costoUnitario,
            $userId,
            $referenciaTipo,
            $referenciaId,
            $loteProductoId,
        );
    }

    public function registrarAjuste(Model $entidad, float|int|string $stockFisico, string $justificacion, ?int $userId = null): HistorialInventario
    {
        if (mb_strlen(trim($justificacion)) < 10) {
            throw new InvalidArgumentException('La justificación del ajuste debe tener al menos 10 caracteres.');
        }

        return DB::transaction(function () use ($entidad, $stockFisico, $justificacion, $userId): HistorialInventario {
            $actorId = $this->resolverActor($userId);
            $columna = $this->columnaStock($entidad);
            $bloqueado = $entidad->newQuery()->lockForUpdate()->findOrFail($entidad->getKey());
            $anterior = $this->decimal($bloqueado->{$columna}, 3);
            $stockFisicoDecimal = $this->decimal($stockFisico, 3);
            $diferencia = bcsub($stockFisicoDecimal, $anterior, 3);

            if (bccomp($diferencia, '0', 3) === 0) {
                throw new InvalidArgumentException('El stock físico coincide con el sistema; no existe diferencia que ajustar.');
            }

            $bloqueado->forceFill([$columna => $stockFisicoDecimal])->save();

            return $this->crearAsiento($bloqueado, $this->absDecimal($diferencia, 3), 'ajuste', 'AJUSTE', $anterior, $stockFisicoDecimal, $justificacion, null, null, $actorId, 'AJUSTE_FISICO', null);
        });
    }

    /**
     * Documenta una pérdida de unidades que ya salieron del stock. No modifica
     * nuevamente el saldo: reclasifica el egreso de ruta como merma auditable.
     */
    public function registrarMermaDespachada(Model $entidad, float|int|string $cantidad, string $concepto, int $userId, string $referenciaTipo, int $referenciaId, float|int|string|null $costoUnitario = null): HistorialInventario
    {
        if (bccomp($this->decimal($cantidad, 3), '0', 3) <= 0) {
            throw new InvalidArgumentException('La cantidad de merma debe ser mayor a cero.');
        }

        return DB::transaction(function () use ($entidad, $cantidad, $concepto, $userId, $referenciaTipo, $referenciaId, $costoUnitario): HistorialInventario {
            $actorId = $this->resolverActor($userId);
            $columna = $this->columnaStock($entidad);
            $bloqueado = $entidad->newQuery()->lockForUpdate()->findOrFail($entidad->getKey());
            $saldo = $this->decimal($bloqueado->{$columna}, 3);

            return $this->crearAsiento(
                $bloqueado,
                $this->decimal($cantidad, 3),
                'merma_despachada',
                'MERMA',
                $saldo,
                $saldo,
                $concepto,
                null,
                $costoUnitario,
                $actorId,
                $referenciaTipo,
                $referenciaId,
            );
        });
    }

    public function verificarIntegridad(): array
    {
        $hashAnterior = null;
        $errores = [];

        HistorialInventario::query()->orderBy('secuencia')->each(function (HistorialInventario $movimiento) use (&$hashAnterior, &$errores): void {
            $esperado = $this->calcularHash($movimiento->getAttributes(), $hashAnterior);
            if ($movimiento->hash_anterior !== $hashAnterior || ! hash_equals((string) $movimiento->hash_integridad, $esperado)) {
                $errores[] = $movimiento->id;
            }
            $hashAnterior = $movimiento->hash_integridad;
        });

        return ['valido' => $errores === [], 'asientos_con_error' => $errores];
    }

    public function estadoIntegridad(): bool
    {
        // Cada empresa mantiene su propia cadena de kardex; la fila de control usa el id de la empresa.
        $control = DB::table('kardex_secuencias')->where('id', app(EmpresaActual::class)->idParaRegistro())->first();
        $ultimo = HistorialInventario::query()->orderByDesc('secuencia')->first();

        return $control !== null
            && (int) $control->ultima_secuencia === (int) ($ultimo?->secuencia ?? 0)
            && $control->ultimo_hash === $ultimo?->hash_integridad;
    }

    private function mover(Model $entidad, float|int|string $delta, string $tipo, string $categoria, string $concepto, ?string $lote, float|int|string|null $costoUnitario, ?int $userId, ?string $referenciaTipo, ?int $referenciaId, ?int $loteProductoId = null): HistorialInventario
    {
        $delta = $this->decimal($delta, 3);
        if (bccomp($delta, '0', 3) === 0) {
            throw new InvalidArgumentException('La cantidad del movimiento debe ser mayor a cero.');
        }
        $this->validarCategoria($categoria);

        return DB::transaction(function () use ($entidad, $delta, $tipo, $categoria, $concepto, $lote, $costoUnitario, $userId, $referenciaTipo, $referenciaId, $loteProductoId): HistorialInventario {
            $actorId = $this->resolverActor($userId);
            $columna = $this->columnaStock($entidad);
            $bloqueado = $entidad->newQuery()->lockForUpdate()->findOrFail($entidad->getKey());
            $anterior = $this->decimal($bloqueado->{$columna}, 3);
            $posterior = bcadd($anterior, $delta, 3);

            if (bccomp($posterior, '0', 3) < 0) {
                throw new RuntimeException("Stock insuficiente para '{$this->nombre($bloqueado)}'. Disponible: {$anterior}.");
            }

            $costo = $this->decimal($costoUnitario ?? $this->costoPorDefecto($bloqueado), 4);
            $atributos = [$columna => $posterior];
            if ($bloqueado instanceof Producto && bccomp($delta, '0', 3) > 0 && bccomp($costo, '0', 4) > 0) {
                $atributos['costo_promedio'] = $this->promedioPonderado(
                    $bloqueado,
                    (float) $anterior,
                    (float) $posterior,
                    (float) $this->absDecimal($delta, 3),
                    (float) $costo,
                );
            }
            $bloqueado->forceFill($atributos)->save();

            return $this->crearAsiento($bloqueado, $this->absDecimal($delta, 3), $tipo, $categoria, $anterior, $posterior, $concepto, $lote, $costo, $actorId, $referenciaTipo, $referenciaId, $loteProductoId);
        });
    }

    private function crearAsiento(Model $entidad, string $cantidad, string $tipo, string $categoria, string $anterior, string $posterior, string $concepto, ?string $lote, float|int|string|null $costoUnitario, int $userId, ?string $referenciaTipo, ?int $referenciaId, ?int $loteProductoId = null): HistorialInventario
    {
        $empresaId = (int) ($entidad->getAttribute('empresa_id') ?? app(EmpresaActual::class)->idParaRegistro());
        $secuencia = DB::table('kardex_secuencias')->lockForUpdate()->where('id', $empresaId)->first();
        if ($secuencia === null) {
            DB::table('kardex_secuencias')->insert(['id' => $empresaId, 'ultima_secuencia' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $secuencia = DB::table('kardex_secuencias')->lockForUpdate()->where('id', $empresaId)->first();
        }

        $costo = $this->decimal($costoUnitario ?? $this->costoPorDefecto($entidad), 4);
        $cantidad = $this->absDecimal($cantidad, 3);
        $datos = [
            'secuencia' => ((int) $secuencia->ultima_secuencia) + 1,
            'hash_anterior' => $secuencia->ultimo_hash,
            'lote_codigo' => $lote,
            'tipo_entidad' => $entidad instanceof Producto ? 'producto' : 'insumo',
            'entidad_id' => $entidad->getKey(),
            'nombre_elemento' => $this->nombre($entidad),
            'tipo_movimiento' => $tipo,
            'categoria_movimiento' => $categoria,
            'cantidad' => $cantidad,
            'precio_unitario' => $costo,
            'precio_total' => bcmul($cantidad, $costo, 4),
            'stock_anterior' => $anterior,
            'stock_posterior' => $posterior,
            'concepto' => $concepto,
            'referencia_tipo' => $referenciaTipo,
            'referencia_id' => $referenciaId,
            'lote_producto_id' => $loteProductoId,
            'user_id' => $userId,
            'responsable_nombre' => User::query()->findOrFail($userId)->usuario,
            'hash_version' => 2,
        ];
        $datos['hash_integridad'] = $this->calcularHash($datos, $secuencia->ultimo_hash);

        $movimiento = HistorialInventario::forceCreate([...$datos, 'empresa_id' => $empresaId]);
        DB::table('kardex_secuencias')->where('id', $empresaId)->update([
            'ultima_secuencia' => $datos['secuencia'], 'ultimo_hash' => $datos['hash_integridad'], 'updated_at' => now(),
        ]);

        return $movimiento;
    }

    private function calcularHash(array $datos, ?string $hashAnterior): string
    {
        return ((int) ($datos['hash_version'] ?? 1)) >= 2
            ? $this->calcularHashV2($datos, $hashAnterior)
            : $this->calcularHashV1($datos, $hashAnterior);
    }

    /** Algoritmo original: se conserva para validar los asientos históricos. */
    private function calcularHashV1(array $datos, ?string $hashAnterior): string
    {
        return hash('sha256', implode('|', [
            $datos['secuencia'], $hashAnterior ?? 'ORIGEN', $datos['tipo_entidad'], $datos['entidad_id'],
            $datos['categoria_movimiento'], number_format((float) $datos['cantidad'], 2, '.', ''),
            number_format((float) $datos['stock_anterior'], 2, '.', ''), number_format((float) $datos['stock_posterior'], 2, '.', ''),
            $datos['lote_codigo'] ?? '', $datos['concepto'], $datos['user_id'],
        ]));
    }

    /** v2 cubre costos, tipo de movimiento y referencias auditables. */
    private function calcularHashV2(array $datos, ?string $hashAnterior): string
    {
        return hash('sha256', implode('|', [
            'v2', $datos['secuencia'], $hashAnterior ?? 'ORIGEN',
            $datos['tipo_entidad'], $datos['entidad_id'], $datos['tipo_movimiento'],
            $datos['categoria_movimiento'],
            number_format((float) $datos['cantidad'], 3, '.', ''),
            number_format((float) $datos['stock_anterior'], 3, '.', ''),
            number_format((float) $datos['stock_posterior'], 3, '.', ''),
            number_format((float) $datos['precio_unitario'], 4, '.', ''),
            number_format((float) $datos['precio_total'], 4, '.', ''),
            $datos['lote_codigo'] ?? '', $datos['concepto'], $datos['user_id'],
            $datos['referencia_tipo'] ?? '', $datos['referencia_id'] ?? '',
            $datos['responsable_nombre'] ?? '',
        ]));
    }

    private function decimal(float|int|string|null $valor, int $scale): string
    {
        $valor = $valor ?? 0;
        $texto = (string) $valor;
        if (! is_numeric($texto)) {
            throw new InvalidArgumentException("Cantidad numérica no válida: {$texto}.");
        }

        return bcadd($texto, '0', $scale);
    }

    private function absDecimal(float|int|string $valor, int $scale): string
    {
        $decimal = $this->decimal($valor, $scale);

        return bccomp($decimal, '0', $scale) < 0 ? bcsub('0', $decimal, $scale) : $decimal;
    }

    private function costoPorDefecto(Model $entidad): float
    {
        return match (true) {
            $entidad instanceof Producto => (float) ($entidad->costo_promedio ?? 0),
            $entidad instanceof Inventario => (float) ($entidad->precio_unitario ?? 0),
            default => 0.0,
        };
    }

    private function promedioPonderado(
        Producto $producto,
        float $stockAnterior,
        float $stockPosterior,
        float $cantidadIngresada,
        float $costoIngreso,
    ): float {
        if ($stockPosterior <= 0) {
            return (float) $producto->costo_promedio;
        }

        $promedioActual = (float) $producto->costo_promedio;
        if ($promedioActual <= 0) {
            return round($costoIngreso, 4);
        }

        $valorAnterior = max(0.0, $stockAnterior) * $promedioActual;
        $valorIngreso = $cantidadIngresada * $costoIngreso;

        return round(($valorAnterior + $valorIngreso) / $stockPosterior, 4);
    }

    private function resolverActor(?int $userId): int
    {
        $actorId = $userId ?? (Auth::user() instanceof User ? (int) Auth::id() : null);
        if ($actorId === null || ! User::query()->whereKey($actorId)->where('estado', true)->exists()) {
            throw new DomainException('El Kardex requiere un operador real, autenticado y activo.');
        }

        return $actorId;
    }

    private function validarCategoria(string $categoria): void
    {
        if (! in_array($categoria, self::CATEGORIAS, true)) {
            throw new InvalidArgumentException('Categoría de movimiento no permitida.');
        }
    }

    private function columnaStock(Model $entidad): string
    {
        return match (true) {
            $entidad instanceof Inventario => 'stock_actual',
            $entidad instanceof Producto => 'stock',
            default => throw new InvalidArgumentException('Entidad no soportada por el Kardex.'),
        };
    }

    private function nombre(Model $entidad): string
    {
        return (string) ($entidad->nombre_insumo ?? $entidad->nombreProducto ?? "#{$entidad->getKey()}");
    }
}
