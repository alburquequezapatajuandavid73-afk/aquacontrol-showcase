<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Actividad;
use App\Models\ClienteEnvase;
use App\Models\HistorialInventario;
use App\Models\Inventario;
use App\Models\MovimientoEnvase;
use App\Models\TipoEnvase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Registra una única fotografía de apertura por presentación de envase. */
final class SaldoInicialEnvaseService
{
    public function __construct(
        private readonly EnvaseService $envases,
        private readonly LoteInventarioService $lotes,
    ) {}

    /** @return Collection<int, array<string, mixed>> */
    public function opciones(): Collection
    {
        return TipoEnvase::query()
            ->where('activo', true)
            ->orderBy('capacidad_litros')
            ->orderBy('nombre')
            ->get()
            ->map(fn (TipoEnvase $tipo): array => $this->estado($tipo));
    }

    /** @param array{tipo_envase_id: int, cantidad: int, costo_unitario?: float|null, fecha_inventario: string, justificacion: string} $datos */
    public function registrar(array $datos, int $actorId): Inventario
    {
        return DB::transaction(function () use ($datos, $actorId): Inventario {
            $tipo = TipoEnvase::query()
                ->where('activo', true)
                ->lockForUpdate()
                ->findOrFail((int) $datos['tipo_envase_id']);
            $estado = $this->estado($tipo, true);

            if (! $estado['habilitado']) {
                throw ValidationException::withMessages([
                    'tipo_envase_id' => "{$tipo->nombre} ya posee actividad operativa. Usa Toma física/Ajuste para corregir su saldo.",
                ]);
            }

            $fondo = $this->envases->inventarioPlanta((int) $tipo->id);
            $fondo = Inventario::query()->lockForUpdate()->findOrFail($fondo->id);
            $costo = (float) ($datos['costo_unitario'] ?? 0);
            $fondo->update(['precio_unitario' => $costo]);
            $codigo = 'APERTURA-ENV-'.$tipo->id.'-'.now()->format('YmdHisv');
            $concepto = sprintf(
                'Saldo de apertura de %s · Inventario físico del %s · %s',
                $tipo->nombre,
                $datos['fecha_inventario'],
                trim($datos['justificacion']),
            );

            $lote = $this->lotes->registrarIngresoConLote(
                $fondo,
                (float) $datos['cantidad'],
                $concepto,
                $codigo,
                $actorId,
                $costo,
                'APERTURA',
                'SALDO_APERTURA_ENVASE',
                (int) $tipo->id,
                $datos['fecha_inventario'],
            );

            Actividad::registrar(
                'inventario',
                'Saldo inicial de envases registrado',
                "{$tipo->nombre}: {$datos['cantidad']} UND · Lote {$lote->codigo_lote}",
                $actorId,
            );

            return $fondo->refresh();
        }, 3);
    }

    /** @return array<string, mixed> */
    private function estado(TipoEnvase $tipo, bool $bloquear = false): array
    {
        $fondoQuery = Inventario::query()
            ->where('naturaleza', 'CONTROL_ENVASE')
            ->where('tipo_envase_id', $tipo->id);
        if ($bloquear) {
            $fondoQuery->lockForUpdate();
        }
        $fondo = $fondoQuery->first();
        $motivos = [];

        if ($fondo) {
            if (abs((float) $fondo->stock_actual) > 0.0001) {
                $motivos[] = 'Tiene saldo físico registrado';
            }
            if ($fondo->lotes()->exists()) {
                $motivos[] = 'Tiene lotes históricos';
            }
            if (HistorialInventario::query()
                ->where('tipo_entidad', 'insumo')
                ->where('entidad_id', $fondo->id)
                ->exists()) {
                $motivos[] = 'Tiene movimientos en Kardex';
            }
        }
        if (MovimientoEnvase::query()->where('tipo_envase_id', $tipo->id)->exists()) {
            $motivos[] = 'Tiene movimientos de envases';
        }
        if (ClienteEnvase::query()->where('tipo_envase_id', $tipo->id)->where('cantidad', '>', 0)->exists()) {
            $motivos[] = 'Tiene envases en custodia de clientes';
        }

        return [
            'id' => (int) $tipo->id,
            'nombre' => $tipo->nombre,
            'codigo' => $tipo->codigo,
            'capacidad_litros' => (float) $tipo->capacidad_litros,
            'retornable' => (bool) $tipo->retornable,
            'stock_actual' => (float) ($fondo?->stock_actual ?? 0),
            'habilitado' => $motivos === [],
            'motivo' => $motivos === [] ? 'Sin operaciones: disponible para apertura' : implode(' · ', array_unique($motivos)),
        ];
    }
}
