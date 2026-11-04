<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Empresa;
use App\Models\MedioPagoEmpresa;
use App\Models\Sede;
use App\Support\EmpresaActual;
use Illuminate\Support\Collection;

/**
 * Resuelve los medios de cobro que puede ver un cliente sin replicar reglas
 * en controladores, checkout o aplicaciones móviles.
 *
 * Etapa vigente: la configuración es única para toda la empresa (alcance
 * GENERAL). El parámetro $sedeId se conserva para no romper el contrato de la
 * API móvil, pero no altera los medios: una configuración por sede queda
 * reservada para una etapa futura y hoy se ignora a propósito.
 */
final class MediosCobroDisponiblesService
{
    /**
     * @return array{empresa: ?Empresa, sede: ?Sede, medios: Collection<int, MedioPagoEmpresa>}
     */
    public function resolver(?int $sedeId = null): array
    {
        $empresa = app(EmpresaActual::class)->modelo();
        if ($empresa === null) {
            return ['empresa' => null, 'sede' => null, 'medios' => collect()];
        }

        // La sede solo se informa como contexto del destino; no filtra medios.
        $sede = $sedeId === null
            ? null
            : Sede::query()->activas()->find($sedeId);

        $medios = MedioPagoEmpresa::query()
            ->where('empresa_id', $empresa->id)
            ->where('alcance_clave', 'GENERAL')
            ->where('activo', true)
            ->get()
            ->sortBy(fn (MedioPagoEmpresa $medio): int => array_search($medio->tipo, MedioPagoEmpresa::TIPOS, true))
            ->values();

        return [
            'empresa' => $empresa,
            'sede' => $sede,
            'medios' => $medios,
        ];
    }
}
