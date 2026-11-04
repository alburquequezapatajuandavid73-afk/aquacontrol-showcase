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

    public function registrarIngreso(Model $entidad, float $cantidad, string $concepto, ?string $lote = null, ?float $costoUnitario = null, ?int $userId = null, string $categoria = 'ENTREGA', ?string $referenciaTipo = null, ?int $referenciaId = null): HistorialInventario
    {
        return $this->mover($entidad, abs($cantidad), 'ingreso', $categoria, $concepto, $lote, $costoUnitario, $userId, $referenciaTipo, $referenciaId);
    }

    public function registrarEgreso(Model $entidad, float $cantidad, string $concepto, ?string $lote = null, ?float $costoUnitario = null, ?int $userId = null, string $categoria = 'SALIDA', ?string $referenciaTipo = null, ?int $referenciaId = null): HistorialInventario
    {
        return $this->mover($entidad, -abs($cantidad), 'egreso', $categoria, $concepto, $lote, $costoUnitario, $userId, $referenciaTipo, $referenciaId);
    }

    public function registrarAjuste(Model $entidad, float $stockFisico, string $justificacion, ?int $userId = null): HistorialInventario
    {
        if (mb_strlen(trim($justificacion)) < 10) {
            throw new InvalidArgumentException('La justificación del ajuste debe tener al menos 10 caracteres.');
        }

        return DB::transaction(function () use ($entidad, $stockFisico, $justificacion, $userId): HistorialInventario {
            $actorId = $this->resolverActor($userId);
            $columna = $this->columnaStock($entidad);
            $bloqueado = $entidad->newQuery()->lockForUpdate()->findOrFail($entidad->getKey());
            $anterior = (float) $bloqueado->{$columna};
            $diferencia = $stockFisico - $anterior;

            if ($diferencia === 0.0) {
                throw new InvalidArgumentException('El stock físico coincide con el sistema; no existe diferencia que ajustar.');
            }

            $bloqueado->forceFill([$columna => $stockFisico])->save();

            return $this->crearAsiento($bloqueado, abs($diferencia), 'ajuste', 'AJUSTE', $anterior, $stockFisico, $justificacion, null, null, $actorId, 'AJUSTE_FISICO', null);
        });
    }

    /**
     * Documenta una pérdida de unidades que ya salieron del stock. No modifica
     * nuevamente el saldo: reclasifica el egreso de ruta como merma auditable.
     */
    public function registrarMermaDespachada(Model $entidad, float $cantidad, string $concepto, int $userId, string $referenciaTipo, int $referenciaId, ?float $costoUnitario = null): HistorialInventario
    {
        if ($cantidad <= 0) {
            throw new InvalidArgumentException('La cantidad de merma debe ser mayor a cero.');
        }

        return DB::transaction(function () use ($entidad, $cantidad, $concepto, $userId, $referenciaTipo, $referenciaId, $costoUnitario): HistorialInventario {
            $actorId = $this->resolverActor($userId);
            $columna = $this->columnaStock($entidad);
            $bloqueado = $entidad->newQuery()->lockForUpdate()->findOrFail($entidad->getKey());
            $saldo = (float) $bloqueado->{$columna};

            return $this->crearAsiento(
                $bloqueado,
                $cantidad,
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

    private function mover(Model $entidad, float $delta, string $tipo, string $categoria, string $concepto, ?string $lote, ?float $costoUnitario, ?int $userId, ?string $referenciaTipo, ?int $referenciaId): HistorialInventario
    {
        if ($delta === 0.0) {
            throw new InvalidArgumentException('La cantidad del movimiento debe ser mayor a cero.');
        }
        $this->validarCategoria($categoria);

        return DB::transaction(function () use ($entidad, $delta, $tipo, $categoria, $concepto, $lote, $costoUnitario, $userId, $referenciaTipo, $referenciaId): HistorialInventario {
            $actorId = $this->resolverActor($userId);
            $columna = $this->columnaStock($entidad);
            $bloqueado = $entidad->newQuery()->lockForUpdate()->findOrFail($entidad->getKey());
            $anterior = (float) $bloqueado->{$columna};
            $posterior = $anterior + $delta;

            if ($posterior < 0) {
                throw new RuntimeException("Stock insuficiente para '{$this->nombre($bloqueado)}'. Disponible: {$anterior}.");
            }

            $bloqueado->forceFill([$columna => $posterior])->save();

            return $this->crearAsiento($bloqueado, abs($delta), $tipo, $categoria, $anterior, $posterior, $concepto, $lote, $costoUnitario, $actorId, $referenciaTipo, $referenciaId);
        });
    }

    private function crearAsiento(Model $entidad, float $cantidad, string $tipo, string $categoria, float $anterior, float $posterior, string $concepto, ?string $lote, ?float $costoUnitario, int $userId, ?string $referenciaTipo, ?int $referenciaId): HistorialInventario
    {
        $empresaId = (int) ($entidad->getAttribute('empresa_id') ?? app(EmpresaActual::class)->idParaRegistro());
        $secuencia = DB::table('kardex_secuencias')->lockForUpdate()->where('id', $empresaId)->first();
        if ($secuencia === null) {
            DB::table('kardex_secuencias')->insert(['id' => $empresaId, 'ultima_secuencia' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $secuencia = DB::table('kardex_secuencias')->lockForUpdate()->where('id', $empresaId)->first();
        }

        $costo = $costoUnitario ?? (float) ($entidad->precio_unitario ?? 0);
        $datos = [
            'secuencia' => ((int) $secuencia->ultima_secuencia) + 1,
            'hash_anterior' => $secuencia->ultimo_hash,
            'lote_codigo' => $lote,
            'tipo_entidad' => $entidad instanceof Producto ? 'producto' : 'insumo',
            'entidad_id' => $entidad->getKey(),
            'nombre_elemento' => $this->nombre($entidad),
            'tipo_movimiento' => $tipo,
            'categoria_movimiento' => $categoria,
            'cantidad' => abs($cantidad),
            'precio_unitario' => $costo,
            'precio_total' => abs($cantidad) * $costo,
            'stock_anterior' => $anterior,
            'stock_posterior' => $posterior,
            'concepto' => $concepto,
            'referencia_tipo' => $referenciaTipo,
            'referencia_id' => $referenciaId,
            'user_id' => $userId,
            'responsable_nombre' => User::query()->findOrFail($userId)->usuario,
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
        return hash('sha256', implode('|', [
            $datos['secuencia'], $hashAnterior ?? 'ORIGEN', $datos['tipo_entidad'], $datos['entidad_id'],
            $datos['categoria_movimiento'], number_format((float) $datos['cantidad'], 2, '.', ''),
            number_format((float) $datos['stock_anterior'], 2, '.', ''), number_format((float) $datos['stock_posterior'], 2, '.', ''),
            $datos['lote_codigo'] ?? '', $datos['concepto'], $datos['user_id'],
        ]));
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
