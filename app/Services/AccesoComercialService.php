<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CierreCaja;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Auth\Access\AuthorizationException;

final class AccesoComercialService
{
    public function __construct(
        private readonly SedeOperativaService $sedesOperativas,
    ) {}

    /**
     * Los documentos históricos permanecen disponibles para el personal de su
     * propia sede y para SuperAdmin, incluso si la sede fue desactivada después.
     */
    public function autorizarLecturaCierre(User $usuario, CierreCaja $cierre): void
    {
        $sedeId = $cierre->sede_id;

        if ($sedeId === null) {
            throw new AuthorizationException('El cierre no tiene una sede operativa verificable.');
        }

        if (! $usuario->tieneAlcanceGlobal() && (int) $usuario->sede_id !== (int) $sedeId) {
            throw new AuthorizationException('No tiene autorización para consultar documentos de esta sede.');
        }
    }

    public function autorizarLecturaVenta(User $usuario, Venta $venta): void
    {
        $cierre = $venta->relationLoaded('cierreCaja')
            ? $venta->cierreCaja
            : $venta->cierreCaja()->first();

        if (! $cierre instanceof CierreCaja) {
            throw new AuthorizationException('La venta no tiene una sede operativa verificable.');
        }

        $this->autorizarLecturaCierre($usuario, $cierre);
    }

    /**
     * Las modificaciones comerciales requieren una sede activa, además de la
     * pertenencia territorial que valida SedeOperativaService.
     */
    public function autorizarOperacionVenta(User $usuario, Venta $venta): void
    {
        $cierre = $venta->relationLoaded('cierreCaja')
            ? $venta->cierreCaja
            : $venta->cierreCaja()->first();

        if (! $cierre instanceof CierreCaja || $cierre->sede_id === null) {
            throw new AuthorizationException('La venta no tiene una sede operativa verificable.');
        }

        $this->sedesOperativas->autorizarOperacion($usuario, (int) $cierre->sede_id);
    }
}
