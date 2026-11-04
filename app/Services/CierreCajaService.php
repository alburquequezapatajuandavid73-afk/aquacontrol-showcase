<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CierreCaja;
use App\Models\Sede;
use App\Models\User;
use App\Support\MetodoPago;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class CierreCajaService
{
    public function __construct(private readonly SedeOperativaService $sedesOperativas) {}

    public function cajaAbiertaDeSede(Sede|int $sede, bool $bloquear = false): ?CierreCaja
    {
        $query = CierreCaja::query()
            ->abierta()
            ->deSede($sede)
            ->with(['sede:id,nombre', 'usuario:id,usuario'])
            ->orderByDesc('abierto_at');

        if ($bloquear) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    public function abrirCaja(Sede $sede, User $usuario, string $turno, float $montoInicial): CierreCaja
    {
        return DB::transaction(function () use ($sede, $usuario, $turno, $montoInicial): CierreCaja {
            $sedeBloqueada = Sede::query()->lockForUpdate()->findOrFail($sede->getKey());
            if (! $sedeBloqueada->activo) {
                throw new RuntimeException('La sede seleccionada está inactiva y no puede abrir caja.');
            }

            $existente = $this->cajaAbiertaDeSede($sedeBloqueada, true);
            if ($existente) {
                $responsable = $existente->usuario?->usuario ?? 'otro usuario';
                throw new RuntimeException("Ya existe una caja abierta en {$sedeBloqueada->nombre}, turno {$existente->turno}, por {$responsable}.");
            }

            return CierreCaja::create([
                'fecha_cierre' => now('America/Lima')->toDateString(),
                'turno' => $turno,
                'monto_inicial' => $montoInicial,
                'estado' => 'ABIERTO',
                'abierto_at' => now(),
                'total_sistema' => 0,
                'total_real_entregado' => 0,
                'descuadrado' => 0,
                'user_id' => $usuario->getKey(),
                'sede_id' => $sedeBloqueada->getKey(),
            ]);
        }, 3);
    }

    /**
     * Resuelve la caja contable de una operación usando una sede explícita.
     * El responsable nunca se utiliza para escoger la caja.
     */
    public function resolverCajaParaOperacion(Sede|int $sede, User|int $actor, bool $bloquear = true): CierreCaja
    {
        $usuario = $actor instanceof User ? $actor : User::query()->findOrFail($actor);
        $sedeOperativa = $sede instanceof Sede ? $sede : Sede::query()->findOrFail($sede);

        if (! $sedeOperativa->activo) {
            throw new RuntimeException('La sede de la operación está inactiva y no puede recibir movimientos de caja.');
        }

        $this->sedesOperativas->autorizarOperacion($usuario, $sedeOperativa);
        $caja = $this->cajaAbiertaDeSede($sedeOperativa, $bloquear);
        if (! $caja) {
            throw new RuntimeException("Debe abrir la caja de {$sedeOperativa->nombre} antes de registrar o completar operaciones cobradas.");
        }

        return $caja;
    }

    /**
     * Compatibilidad temporal: resuelve exclusivamente por la sede base del
     * actor, sin búsquedas por cajero ni heurísticas entre varias sedes.
     */
    public function resolverCajaAbierta(int $actorId): CierreCaja
    {
        $usuario = User::query()->with('sede')->findOrFail($actorId);
        if (! $usuario->sede || ! $usuario->sede->activo) {
            throw new RuntimeException('El responsable no tiene una sede operativa activa para resolver la caja.');
        }

        return $this->resolverCajaParaOperacion($usuario->sede, $usuario);
    }

    /**
     * @return array{ventas: Collection, abonos: Collection, efectivo: float, yape: float, plin: float, digital_legacy: float, digital: float, transferencia: float, credito: float, total_sistema: float}
     */
    public function calcularTotales(CierreCaja $caja): array
    {
        $ventas = $caja->ventas()
            ->with(['cliente:id,nombre,documento', 'pedido:id,codigo_comprobante'])
            ->where('estadoVenta', '!=', 'ANULADO')
            ->orderBy('fechaVenta')
            ->get();
        $abonos = $caja->abonos()
            ->with('deuda.venta:id,serie,correlativo')
            ->orderBy('created_at')
            ->get();

        $totales = ['efectivo' => 0.0, 'yape' => 0.0, 'plin' => 0.0, 'digital_legacy' => 0.0, 'transferencia' => 0.0, 'credito' => 0.0];
        foreach ($ventas as $venta) {
            $this->acumular($totales, (string) $venta->metodoPago, $venta->pasarela_pago, (float) $venta->total);
        }
        foreach ($abonos as $abono) {
            $this->acumular($totales, (string) $abono->metodo_pago, $abono->pasarela_pago, (float) $abono->monto);
        }

        $digital = $totales['yape'] + $totales['plin'] + $totales['digital_legacy'];

        return [
            'ventas' => $ventas,
            'abonos' => $abonos,
            ...$totales,
            'digital' => $digital,
            'total_sistema' => $totales['efectivo'] + $digital + $totales['transferencia'] + $totales['credito'],
        ];
    }

    /**
     * Resumen actualizado que consume el modal de cierre. El efectivo contado
     * permanece manual para conservar la independencia del arqueo físico.
     *
     * @return array<string, int|float|string|null>
     */
    public function resumenParaCierre(CierreCaja $caja): array
    {
        $resumen = $this->calcularTotales($caja);

        return [
            'caja_id' => $caja->getKey(),
            'fecha_operativa' => optional($caja->abierto_at)->timezone('America/Lima')->toDateString()
                ?? now('America/Lima')->toDateString(),
            'turno' => (string) $caja->turno,
            'sede' => $caja->sede?->nombre,
            'abierta_por' => $caja->usuario?->usuario,
            'monto_inicial' => (float) $caja->monto_inicial,
            'efectivo' => $resumen['efectivo'],
            'yape' => $resumen['yape'],
            'plin' => $resumen['plin'],
            'digital_legacy' => $resumen['digital_legacy'],
            'digital' => $resumen['digital'],
            'transferencia' => $resumen['transferencia'],
            'credito' => $resumen['credito'],
            'total_sistema' => $resumen['total_sistema'],
            'efectivo_esperado' => round((float) $caja->monto_inicial + $resumen['efectivo'], 2),
            'cantidad_ventas' => $resumen['ventas']->count(),
            'cantidad_cobranzas' => $resumen['abonos']->count(),
            'actualizado_at' => now('America/Lima')->format('d/m/Y H:i:s'),
        ];
    }

    /**
     * Consolida cierres ya finalizados sin modificar su evidencia histórica.
     *
     * @return array<string, mixed>
     */
    public function consolidarDia(CarbonInterface $fecha, ?Sede $sede = null): array
    {
        $cierres = CierreCaja::query()
            ->with([
                'usuario:id,usuario',
                'cerradoPor:id,usuario',
                'sede:id,nombre',
                'ventas' => fn ($query) => $query
                    ->with(['cliente:id,nombre,documento', 'pedido:id,codigo_comprobante'])
                    ->where('estadoVenta', '!=', 'ANULADO')
                    ->orderBy('fechaVenta'),
                'abonos' => fn ($query) => $query
                    ->with('deuda.venta:id,serie,correlativo')
                    ->orderBy('created_at'),
            ])
            ->whereDate('fecha_cierre', $fecha->toDateString())
            ->where('estado', 'CERRADO')
            ->when($sede, fn ($query) => $query->where('sede_id', $sede->getKey()))
            ->orderBy('abierto_at')
            ->orderBy('id')
            ->get();

        $ventas = collect();
        $abonos = collect();
        foreach ($cierres as $cierre) {
            $ventas = $ventas->concat($cierre->ventas);
            $abonos = $abonos->concat($cierre->abonos);
        }

        $yape = (float) $cierres->sum('total_yape');
        $plin = (float) $cierres->sum('total_plin');
        $digital = (float) $cierres->sum('total_yape_plin');

        return [
            'fecha' => $fecha->toDateString(),
            'cierres' => $cierres,
            'ventas' => $ventas->sortBy('fechaVenta')->values(),
            'abonos' => $abonos->sortBy('created_at')->values(),
            'monto_inicial' => (float) $cierres->sum('monto_inicial'),
            'efectivo' => (float) $cierres->sum('total_efectivo'),
            'yape' => $yape,
            'plin' => $plin,
            'digital_legacy' => max(0.0, $digital - $yape - $plin),
            'digital' => $digital,
            'transferencia' => (float) $cierres->sum('total_transferencia'),
            'credito' => (float) $cierres->sum('total_credito'),
            'total_sistema' => (float) $cierres->sum('total_sistema'),
            'efectivo_esperado' => (float) $cierres->sum(
                fn (CierreCaja $cierre): float => (float) $cierre->monto_inicial + (float) $cierre->total_efectivo,
            ),
            'efectivo_contado' => (float) $cierres->sum('total_real_entregado'),
            'descuadre' => (float) $cierres->sum('descuadrado'),
        ];
    }

    /** @param array{efectivo: float, yape: float, plin: float, digital_legacy: float, transferencia: float, credito: float} $totales */
    private function acumular(array &$totales, string $metodoPago, ?string $pasarelaPago, float $monto): void
    {
        $categoria = MetodoPago::categoriaResumen($metodoPago, $pasarelaPago);
        if ($categoria === 'desconocido') {
            throw new RuntimeException("Método de liquidación no reconocido: {$metodoPago}.");
        }

        $totales[$categoria] += $monto;
    }
}
