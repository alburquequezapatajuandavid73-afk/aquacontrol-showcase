<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CategoriaInsumo;
use App\Models\Cliente;
use App\Models\ClienteEnvase;
use App\Models\Inventario;
use App\Models\TipoEnvase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Reglas únicas para stock físico y custodia de envases por presentación. */
final class EnvaseService
{
    public function tipoPredeterminado(): TipoEnvase
    {
        return TipoEnvase::query()->firstOrCreate(
            ['codigo' => 'BIDON_20L'],
            ['nombre' => 'Bidón retornable 20 L', 'capacidad_litros' => 20, 'retornable' => true, 'activo' => true],
        );
    }

    public function tipoIdDeInsumo(Inventario $insumo): int
    {
        return (int) ($insumo->tipo_envase_id ?: $this->tipoPredeterminado()->id);
    }

    /**
     * Indica si un envase genera custodia en el cliente.
     *
     * Solo los envases retornables se recuperan y, por tanto, se controlan como
     * saldo en poder del cliente. Un envase descartable se vende y no se
     * devuelve: sale físicamente de la planta pero no debe sumar a la custodia.
     */
    public function generaCustodia(TipoEnvase|int|null $tipo): bool
    {
        $tipo = $tipo instanceof TipoEnvase
            ? $tipo
            : ($tipo !== null ? TipoEnvase::query()->find($tipo) : null);

        return $tipo !== null && (bool) $tipo->retornable;
    }

    public function inventarioPlanta(int $tipoEnvaseId): Inventario
    {
        $tipo = TipoEnvase::query()->findOrFail($tipoEnvaseId);
        $existente = Inventario::query()
            ->where('naturaleza', 'CONTROL_ENVASE')
            ->where('tipo_envase_id', $tipo->id)
            ->first();
        if ($existente) {
            return $existente;
        }

        $categoria = CategoriaInsumo::query()->where('codigo', 'ENVASE')->first();
        $slug = $tipo->codigo === 'BIDON_20L'
            ? 'envases_planta'
            : 'envases_planta_'.Str::slug($tipo->codigo, '_');

        return Inventario::query()->firstOrCreate(['slug' => $slug], [
            'categoria_insumo_id' => $categoria?->id,
            'tipo_envase_id' => $tipo->id,
            'nombre_insumo' => "Envases en planta · {$tipo->nombre}",
            'naturaleza' => 'CONTROL_ENVASE',
            'unidad_medida' => 'UND',
            'stock_actual' => 0,
            'stock_minimo_alerta' => 25,
            'es_reutilizable' => true,
            'controla_stock' => true,
            'permite_receta' => false,
            'requiere_lote' => true,
            'requiere_vencimiento' => false,
            'activo' => true,
            'precio_unitario' => 0,
        ]);
    }

    /**
     * Fondo unificado de envares retornables (Bloque C, P2): suma los inventarios
     * físicos de control del tipo envase en planta. Junto con ClienteEnvase
     * forma el total conservado para alcance de corrientes.
     */
    public function conservacionTotal(): array
    {
        return [
            'planta' => $this->totalPlanta(),
            'clientes' => (float) ClienteEnvase::query()->sum('cantidad'),
        ];
    }

    /**
     * Total físico autoritativo de envases dentro de la planta. Es la misma
     * fuente que usan la tarjeta gerencial y los controles de conservación.
     */
    public function totalPlanta(): float
    {
        return (float) Inventario::query()
            ->where('naturaleza', 'CONTROL_ENVASE')
            ->where('controla_stock', true)
            ->sum('stock_actual');
    }

    public function ajustarCustodiaCliente(Cliente $cliente, int $tipoEnvaseId, int $variacion): ClienteEnvase
    {
        return DB::transaction(function () use ($cliente, $tipoEnvaseId, $variacion): ClienteEnvase {
            $cliente = Cliente::query()->lockForUpdate()->findOrFail($cliente->id);
            if (! ClienteEnvase::query()->where('cliente_id', $cliente->id)->exists() && (int) $cliente->envases_en_poder > 0) {
                ClienteEnvase::query()->create([
                    'cliente_id' => $cliente->id,
                    'tipo_envase_id' => $this->tipoPredeterminado()->id,
                    'cantidad' => (int) $cliente->envases_en_poder,
                ]);
            }
            $saldo = ClienteEnvase::query()->lockForUpdate()->firstOrCreate(
                ['cliente_id' => $cliente->id, 'tipo_envase_id' => $tipoEnvaseId],
                ['cantidad' => 0],
            );
            $nuevo = (int) $saldo->cantidad + $variacion;
            if ($nuevo < 0) {
                throw ValidationException::withMessages(['envases' => 'El cliente no posee suficientes envases de esta presentación.']);
            }
            $saldo->update(['cantidad' => $nuevo]);
            $cliente->update([
                'envases_en_poder' => (int) ClienteEnvase::query()->where('cliente_id', $cliente->id)->sum('cantidad'),
            ]);

            return $saldo->fresh();
        });
    }
}
