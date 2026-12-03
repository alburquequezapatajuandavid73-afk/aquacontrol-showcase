<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\HistorialInventario;
use Illuminate\Database\Eloquent\Model;

/** Fachada retrocompatible; KardexService es la única autoridad que modifica stock. */
final class InventarioService
{
    public function __construct(private readonly KardexService $kardex) {}

    public function registrarIngreso(Model $entidad, float $cantidad, string $concepto, ?string $lote = null, ?float $costoUnitario = null, ?int $userId = null, string $categoria = 'ENTREGA', ?string $referenciaTipo = null, ?int $referenciaId = null, ?int $loteProductoId = null): HistorialInventario
    {
        return $this->kardex->registrarIngreso($entidad, $cantidad, $concepto, $lote, $costoUnitario, $userId, $categoria, $referenciaTipo, $referenciaId, $loteProductoId);
    }

    public function registrarEgreso(Model $entidad, float $cantidad, string $concepto, ?string $lote = null, ?float $costoUnitario = null, ?int $userId = null, string $categoria = 'SALIDA', ?string $referenciaTipo = null, ?int $referenciaId = null, ?int $loteProductoId = null): HistorialInventario
    {
        return $this->kardex->registrarEgreso($entidad, $cantidad, $concepto, $lote, $costoUnitario, $userId, $categoria, $referenciaTipo, $referenciaId, $loteProductoId);
    }

    public function registrarAjuste(Model $entidad, float $stockFisico, string $justificacion, ?int $userId = null): HistorialInventario
    {
        return $this->kardex->registrarAjuste($entidad, $stockFisico, $justificacion, $userId);
    }

    public function registrarMermaDespachada(Model $entidad, float $cantidad, string $concepto, int $userId, string $referenciaTipo, int $referenciaId, ?float $costoUnitario = null): HistorialInventario
    {
        return $this->kardex->registrarMermaDespachada($entidad, $cantidad, $concepto, $userId, $referenciaTipo, $referenciaId, $costoUnitario);
    }
}
