<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\HistorialInventario;
use App\Models\Inventario;
use App\Models\Producto;
use App\Models\User;
use App\Services\KardexReportService;
use App\Services\KardexService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

final class KardexController extends Controller
{
    public function __construct(
        private readonly KardexService $kardex,
        private readonly KardexReportService $reportes,
    ) {}

    public function index(Request $request): View
    {
        $filtros = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'fecha_desde' => ['nullable', 'date'],
            'fecha_hasta' => ['nullable', 'date', 'after_or_equal:fecha_desde'],
            'categoria' => ['nullable', 'in:APERTURA,ENTREGA,SALIDA,MERMA,AJUSTE'],
            'entidad' => ['nullable', 'in:insumo,producto'],
        ]);

        $movimientos = HistorialInventario::query()->with('usuario:id,usuario')
            ->filtrar($filtros)->orderByDesc('secuencia')->paginate(30)->withQueryString();
        $hoy = HistorialInventario::query()->whereDate('created_at', today())->get();

        return view('kardex.index', [
            'movimientos' => $movimientos,
            'filtros' => $filtros,
            'productos' => Producto::query()->orderBy('nombreProducto')->get(['id', 'nombreProducto', 'stock']),
            'insumos' => Inventario::query()->orderBy('nombre_insumo')->get(['id', 'nombre_insumo', 'stock_actual', 'unidad_medida']),
            'metricas' => [
                'movimientos' => $hoy->count(),
                'entradas' => (float) $hoy->where('tipo_movimiento', 'ingreso')->sum('cantidad'),
                'salidas' => (float) $hoy->where('tipo_movimiento', 'egreso')->sum('cantidad'),
                'incidencias' => $hoy->whereIn('categoria_movimiento', ['MERMA', 'AJUSTE'])->count(),
            ],
            'integridadValida' => $this->kardex->estadoIntegridad(),
            'ultimaSecuencia' => (int) (HistorialInventario::query()->max('secuencia') ?? 0),
        ]);
    }

    public function feed(Request $request): JsonResponse
    {
        $data = $request->validate(['despues_de' => ['nullable', 'integer', 'min:0']]);
        $movimientos = HistorialInventario::query()->with('usuario:id,usuario')
            ->where('secuencia', '>', $data['despues_de'] ?? 0)->orderBy('secuencia')->limit(50)->get();

        return response()->json([
            'success' => true,
            'message' => $movimientos->isEmpty() ? 'Sin movimientos nuevos.' : 'Kardex sincronizado.',
            'data' => $movimientos->map(fn (HistorialInventario $item) => [
                'id' => $item->id,
                'secuencia' => $item->secuencia,
                'fecha' => $item->created_at->format('d/m/Y H:i:s'),
                'categoria' => $item->categoria_movimiento,
                'tipo' => $item->tipo_movimiento,
                'entidad' => $item->tipo_entidad,
                'elemento' => $item->nombre_elemento,
                'cantidad' => (float) $item->cantidad,
                'anterior' => (float) $item->stock_anterior,
                'posterior' => (float) $item->stock_posterior,
                'delta' => (float) $item->stock_posterior - (float) $item->stock_anterior,
                'lote' => $item->lote_codigo,
                'concepto' => $item->concepto,
                'responsable' => $item->responsable_nombre,
                'pdf_url' => route('kardex.movimientos.pdf', $item),
            ])->values(),
        ]);
    }

    public function movimientoPdf(int $movimiento): Response
    {
        /** @var User $usuario */
        $usuario = request()->user();
        $asiento = HistorialInventario::query()->findOrFail($movimiento);

        return $this->reportes->movimiento($asiento, $usuario)
            ->download("kardex-movimiento-{$asiento->secuencia}.pdf");
    }

    public function diarioPdf(Request $request): Response
    {
        $data = $request->validate(['fecha' => ['required', 'date']]);
        /** @var User $usuario */
        $usuario = $request->user();
        $fecha = Carbon::parse($data['fecha']);

        return $this->reportes->diario($fecha, $usuario)
            ->download('kardex-diario-'.$fecha->format('Y-m-d').'.pdf');
    }
}
