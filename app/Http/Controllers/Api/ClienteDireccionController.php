<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\GuardarClienteDireccionRequest;
use App\Models\Cliente;
use App\Models\ClienteDireccion;
use App\Services\ClasificacionTerritorialService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ClienteDireccionController extends Controller
{
    public function __construct(private readonly ClasificacionTerritorialService $direcciones) {}

    public function index(Request $request): JsonResponse
    {
        /** @var Cliente $cliente */
        $cliente = $request->user();
        $items = $cliente->direcciones()->with(['sede', 'zonaReparto'])
            ->where('activo', true)->get()->map(fn (ClienteDireccion $direccion): array => $this->datos($direccion));

        return response()->json(['success' => true, 'message' => 'Direcciones obtenidas.', 'data' => $items]);
    }

    public function store(GuardarClienteDireccionRequest $request): JsonResponse
    {
        /** @var Cliente $cliente */
        $cliente = $request->user();
        $direccion = $this->direcciones->crearDireccion($cliente, $request->validated());

        return response()->json(['success' => true, 'message' => $this->mensajeGuardado($direccion, 'registrada'), 'data' => $this->datos($direccion)], 201);
    }

    public function update(GuardarClienteDireccionRequest $request, ClienteDireccion $direccion): JsonResponse
    {
        $this->autorizar($request, $direccion);
        $actualizada = $this->direcciones->actualizarDireccion($direccion, $request->validated());

        return response()->json(['success' => true, 'message' => $this->mensajeGuardado($actualizada, 'actualizada'), 'data' => $this->datos($actualizada)]);
    }

    public function predeterminada(Request $request, ClienteDireccion $direccion): JsonResponse
    {
        $this->autorizar($request, $direccion);
        $actualizada = $this->direcciones->marcarPredeterminada($direccion);

        return response()->json(['success' => true, 'message' => 'Dirección predeterminada actualizada.', 'data' => $this->datos($actualizada->load(['sede', 'zonaReparto']))]);
    }

    public function destroy(Request $request, ClienteDireccion $direccion): JsonResponse
    {
        $this->autorizar($request, $direccion);
        $this->direcciones->desactivarDireccion($direccion);

        return response()->json(['success' => true, 'message' => 'Dirección desactivada.', 'data' => null]);
    }

    private function autorizar(Request $request, ClienteDireccion $direccion): void
    {
        abort_unless((int) $direccion->cliente_id === (int) $request->user()?->getKey(), 404);
    }

    /** @return array<string, mixed> */
    private function datos(ClienteDireccion $direccion): array
    {
        $requiereClasificacion = $direccion->estado_clasificacion !== ClienteDireccion::CLASIFICADA
            || $direccion->zona_reparto_id === null
            || $direccion->sede_id === null;

        return [
            'id' => $direccion->id,
            'alias' => $direccion->alias,
            'direccion' => $direccion->direccion,
            'referencia' => $direccion->referencia,
            'distrito' => $direccion->distrito,
            'sector' => $direccion->sector,
            'zona' => $direccion->zonaReparto ? ['id' => $direccion->zonaReparto->id, 'nombre' => $direccion->zonaReparto->nombre] : null,
            'sede' => $direccion->sede ? ['id' => $direccion->sede->id, 'nombre' => $direccion->sede->nombre] : null,
            'latitud' => $direccion->latitud !== null ? (float) $direccion->latitud : null,
            'longitud' => $direccion->longitud !== null ? (float) $direccion->longitud : null,
            'precision_metros' => $direccion->precision_metros !== null ? (float) $direccion->precision_metros : null,
            'ubicacion_fuente' => $direccion->ubicacion_fuente,
            'ubicacion_capturada_at' => $direccion->ubicacion_capturada_at?->toISOString(),
            'estado_verificacion_territorial' => $direccion->estado_verificacion_territorial,
            'distancia_zona_km' => $direccion->distancia_zona_km !== null ? (float) $direccion->distancia_zona_km : null,
            'radio_zona_evaluado_km' => $direccion->radio_zona_evaluado_km !== null ? (float) $direccion->radio_zona_evaluado_km : null,
            'estado_clasificacion' => $direccion->estado_clasificacion,
            'es_predeterminada' => (bool) $direccion->es_predeterminada,
            // Una dirección sin zona puede originar un pedido pendiente. La falta de
            // clasificación bloquea su asignación al lote, no la compra del cliente.
            'puede_pedir' => true,
            'puede_enviar_pedido' => true,
            'requiere_clasificacion' => $requiereClasificacion,
            'estado_operativo' => $requiereClasificacion ? 'PENDIENTE_CLASIFICACION' : 'LISTA_PARA_REPARTO',
            'mensaje_cobertura' => $requiereClasificacion
                ? 'Puedes enviar el pedido. La planta confirmará la cobertura antes de asignarlo a reparto.'
                : $this->mensajeVerificacion($direccion->estado_verificacion_territorial),
            'requiere_revision_territorial' => in_array($direccion->estado_verificacion_territorial, [
                ClienteDireccion::VERIFICACION_SIN_ZONA,
                ClienteDireccion::VERIFICACION_CERCA_LIMITE,
                ClienteDireccion::VERIFICACION_FUERA_ZONA,
            ], true),
            'revision_territorial_obligatoria' => in_array($direccion->estado_verificacion_territorial, [
                ClienteDireccion::VERIFICACION_SIN_ZONA,
                ClienteDireccion::VERIFICACION_FUERA_ZONA,
            ], true),
        ];
    }

    private function mensajeGuardado(ClienteDireccion $direccion, string $accion): string
    {
        return "Dirección {$accion}. ".$this->mensajeVerificacion($direccion->estado_verificacion_territorial);
    }

    private function mensajeVerificacion(string $estado): string
    {
        return match ($estado) {
            ClienteDireccion::VERIFICACION_COHERENTE => 'La ubicación es coherente con la zona seleccionada.',
            ClienteDireccion::VERIFICACION_CERCA_LIMITE => 'La ubicación está cerca del límite orientativo; la planta podrá revisarla.',
            ClienteDireccion::VERIFICACION_FUERA_ZONA => 'La ubicación está fuera del radio orientativo y requiere revisión administrativa.',
            ClienteDireccion::VERIFICACION_SIN_ZONA => 'La ubicación está registrada y queda pendiente de clasificación.',
            ClienteDireccion::VERIFICACION_SIN_UBICACION => 'Se utilizarán la dirección escrita y la referencia.',
            default => 'La ubicación queda pendiente de verificación territorial.',
        };
    }
}
