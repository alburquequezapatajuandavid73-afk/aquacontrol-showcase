<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\ClienteDireccion;
use App\Models\MedioPagoEmpresa;
use App\Services\MediosCobroDisponiblesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class MediosCobroController extends Controller
{
    public function __construct(private readonly MediosCobroDisponiblesService $mediosCobro) {}

    public function index(Request $request): JsonResponse
    {
        $direccion = $this->direccionDelCliente($request);
        $resultado = $this->mediosCobro->resolver($direccion?->sede_id);

        return response()->json([
            'success' => true,
            'message' => $resultado['medios']->isEmpty()
                ? 'No hay medios de cobro digitales configurados por la empresa.'
                : 'Medios de cobro disponibles obtenidos.',
            'data' => [
                'sede' => $resultado['sede'] ? [
                    'id' => $resultado['sede']->id,
                    'nombre' => $resultado['sede']->nombre,
                ] : null,
                'direccion_id' => $direccion?->id,
                'medios' => $resultado['medios']->map(fn (MedioPagoEmpresa $medio): array => $this->datosMedio($request, $medio, $direccion?->id))->values(),
            ],
        ]);
    }

    public function qr(Request $request, MedioPagoEmpresa $medioPago): StreamedResponse
    {
        $direccion = $this->direccionDelCliente($request);
        $resultado = $this->mediosCobro->resolver($direccion?->sede_id);

        abort_unless(
            $medioPago->activo
            && $medioPago->qr_path
            && $resultado['medios']->contains('id', $medioPago->id)
            && Storage::disk('local')->exists($medioPago->qr_path),
            404,
        );

        return Storage::disk('local')->response(
            $medioPago->qr_path,
            basename($medioPago->qr_path),
            ['Content-Disposition' => 'inline'],
        );
    }

    private function direccionDelCliente(Request $request): ?ClienteDireccion
    {
        $direccionId = $request->integer('direccion_id') ?: null;
        if ($direccionId === null) {
            return null;
        }

        /** @var Cliente $cliente */
        $cliente = $request->user();
        $direccion = ClienteDireccion::query()
            ->whereKey($direccionId)
            ->where('cliente_id', $cliente->id)
            ->where('activo', true)
            ->first();

        if ($direccion === null) {
            throw ValidationException::withMessages([
                'direccion_id' => 'La dirección seleccionada no está disponible para tu cuenta.',
            ]);
        }

        return $direccion;
    }

    /** @return array<string, mixed> */
    private function datosMedio(Request $request, MedioPagoEmpresa $medio, ?int $direccionId): array
    {
        return [
            'id' => $medio->id,
            'codigo' => $medio->tipo,
            'nombre' => MedioPagoEmpresa::etiqueta($medio->tipo),
            'titular' => $medio->titular,
            'numero_celular' => $medio->numero_celular,
            'banco' => $medio->banco,
            'numero_cuenta' => $medio->numero_cuenta,
            'cci' => $medio->cci,
            'instrucciones' => $medio->instrucciones,
            // La app debe descargar este recurso autenticado con el token de cliente;
            // el archivo privado nunca queda expuesto en /storage.
            'qr_url' => $medio->qr_path
                ? route('api.medios-cobro.qr', ['medioPago' => $medio->id, 'direccion_id' => $direccionId])
                : null,
        ];
    }
}
