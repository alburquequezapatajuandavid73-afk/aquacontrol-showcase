<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\RepartoLote;
use App\Models\RepartoUbicacion;
use App\Models\User;
use App\Services\SedeOperativaService;
use App\Support\DestinoPedido;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class RepartoMapaController extends Controller
{
    public function __construct(private readonly SedeOperativaService $sedesOperativas) {}

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sede_id' => ['nullable', 'integer', 'exists:sedes,id'],
            'repartidor_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $actor = $request->user();
        $sedeFiltro = $actor instanceof User ? $this->sedesOperativas->sedeFiltro($actor) : null;

        $maximoPuntos = max(10, min(500, (int) config('reparto.mapa.maximo_puntos_recorrido', 100)));
        $lotes = RepartoLote::query()
            ->with([
                'repartidor.sede',
                'repartidor.zonasReparto',
                'entregas.pedido:id,codigo_comprobante,cliente_direccion_id,direccion_alias,direccion_envio,referencia_entrega,sede_id,sede_nombre_entrega,zona_reparto_id,zona_nombre_entrega,distrito_entrega,sector_entrega,latitud_entrega,longitud_entrega,precision_entrega_metros,ubicacion_fuente_entrega,ubicacion_entrega_capturada_at,estado_verificacion_territorial,distancia_zona_entrega_km,radio_zona_entrega_km,estado_entrega',
                'entregas.pedido.sede:id,nombre',
                'entregas.pedido.zonaReparto:id,nombre',
                // No cargar todo el historial GPS en cada refresco del mapa. Los últimos
                // puntos son suficientes para la supervisión y mantienen acotada la consulta.
                'ubicaciones' => fn ($query) => $query->latest('capturado_at')->limit($maximoPuntos),
            ])
            ->where('estado', RepartoLote::EN_RUTA)
            ->when(isset($data['repartidor_id']), fn ($query) => $query->where('repartidor_id', $data['repartidor_id']))
            ->when(isset($data['sede_id']), fn ($query) => $query->whereHas('entregas.pedido', fn ($pedido) => $pedido->where('sede_id', $data['sede_id'])))
            ->when($sedeFiltro !== null, fn ($query) => $query->whereHas(
                'entregas.pedido',
                fn ($pedido) => $pedido->where('sede_id', $sedeFiltro),
            ))
            ->orderBy('iniciado_at')
            ->get();

        $ahora = now();
        $reciente = max(1, (int) config('reparto.mapa.ubicacion_reciente_minutos', 5));
        $atrasada = max($reciente, (int) config('reparto.mapa.ubicacion_atrasada_minutos', 15));

        $rutas = $lotes->map(function (RepartoLote $lote) use ($ahora, $reciente, $atrasada): array {
            /** @var RepartoUbicacion|null $ultima */
            $ultima = $lote->ubicaciones->sortByDesc('capturado_at')->first();
            $minutos = $ultima?->capturado_at?->diffInMinutes($ahora);
            $senal = $minutos === null ? 'sin_ubicacion' : ($minutos <= $reciente ? 'reciente' : ($minutos <= $atrasada ? 'atrasada' : 'sin_senal'));
            $pedidos = $lote->entregas->map(function ($entrega): array {
                $pedido = $entrega->pedido;
                $destino = $pedido ? DestinoPedido::desde($pedido) : null;

                return [
                    'id' => $pedido?->id,
                    'codigo' => $pedido?->codigo_comprobante,
                    'direccion' => $destino['direccion'] ?? null,
                    'estado' => $pedido?->estado_entrega,
                    'latitud' => $destino['latitud'] ?? null,
                    'longitud' => $destino['longitud'] ?? null,
                    'destino' => $destino,
                    // Visibilidad del estado de cobro dentro del lote activo: el reparto
                    // sabe si el destino fue pagado/verificado antes de salir a ruta.
                    'estado_pago' => $pedido?->estado_pago,
                    'estado_verificacion_pago' => $pedido?->estado_verificacion_pago,
                    'bloqueado_por_revision_pago' => $pedido?->bloqueadoPorRevisionPago(),
                ];
            })->values();

            return [
                'id' => $lote->id,
                'repartidor' => $lote->repartidor?->usuario,
                'repartidor_id' => $lote->repartidor_id,
                'vehiculo_placa' => $lote->vehiculo_placa,
                'capacidad_vehiculo_unidades' => $lote->repartidor?->capacidad_vehiculo_unidades,
                'disponible_reparto' => (bool) $lote->repartidor?->disponible_reparto,
                'sede' => $lote->repartidor?->sede?->nombre ?: $lote->entregas->first()?->pedido?->sede?->nombre,
                'zonas' => $lote->repartidor?->zonasReparto?->pluck('nombre')->values() ?? [],
                'iniciado_at' => $lote->iniciado_at?->toISOString(),
                'senal' => $senal,
                'minutos_sin_actualizar' => $minutos !== null ? (int) floor($minutos) : null,
                'ultima_ubicacion' => $ultima ? $this->ubicacion($ultima) : null,
                'recorrido' => $lote->ubicaciones->sortBy('capturado_at')->map(fn (RepartoUbicacion $ubicacion): array => $this->ubicacion($ubicacion))->values(),
                'pedidos' => $pedidos,
                'total_pedidos' => $pedidos->count(),
                'pedidos_pendientes' => $pedidos->where('estado', 'en_ruta')->count(),
            ];
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'Rutas activas obtenidas.',
            'data' => $rutas,
            'meta' => [
                'actualizado_at' => $ahora->toISOString(),
                'total' => $rutas->count(),
                'refresco_segundos' => max(30, (int) config('reparto.mapa.actualizacion_segundos', 60)),
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private function ubicacion(RepartoUbicacion $ubicacion): array
    {
        return [
            'latitud' => (float) $ubicacion->latitud,
            'longitud' => (float) $ubicacion->longitud,
            'precision_metros' => $ubicacion->precision_metros !== null ? (float) $ubicacion->precision_metros : null,
            'tipo' => $ubicacion->tipo,
            'pedido_id' => $ubicacion->pedido_id,
            'capturado_at' => $ubicacion->capturado_at?->toISOString(),
        ];
    }
}
