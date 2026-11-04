<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\GuardarCompraRequest;
use App\Models\Compra;
use App\Models\Inventario;
use App\Models\Proveedor;
use App\Services\CompraService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class CompraController extends Controller
{
    public function __construct(private readonly CompraService $compraService) {}

    public function index(Request $request): View
    {
        $filtros = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'estado' => ['nullable', 'in:BORRADOR,RECIBIDA,ANULADA'],
        ]);
        $search = trim((string) ($filtros['search'] ?? ''));
        $estado = $filtros['estado'] ?? null;
        $compras = Compra::query()
            ->with(['proveedor', 'usuario', 'recibidoPor', 'detalles.inventario', 'detalles.lote'])
            ->when($search !== '', fn ($query) => $query->where(fn ($filtro) => $filtro
                ->where('serie_numero', 'like', "%{$search}%")
                ->orWhereHas('proveedor', fn ($proveedor) => $proveedor
                    ->where('razon_social', 'like', "%{$search}%")
                    ->orWhere('ruc_dni', 'like', "%{$search}%"))))
            ->when($estado, fn ($query) => $query->where('estado_compra', $estado))
            ->latest('fecha_compra')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('compras.index', compact('compras', 'search', 'estado'));
    }

    public function create(Request $request): View
    {
        $compra = new Compra;
        $proveedorId = $request->integer('proveedor');
        if ($proveedorId && Proveedor::query()->where('estado', true)->whereKey($proveedorId)->exists()) {
            $compra->proveedor_id = $proveedorId;
        }

        return $this->formulario($compra);
    }

    public function store(GuardarCompraRequest $request): RedirectResponse
    {
        $compra = $this->compraService->crear($request->validated(), (int) $request->user()->getKey());

        return redirect()->route('compras.index')->with(
            'success',
            $compra->estado_compra === Compra::RECIBIDA
                ? "Compra #{$compra->id} recibida; lotes, Kardex y costos actualizados."
                : "Compra #{$compra->id} guardada como borrador.",
        );
    }

    public function edit(int $compra): View
    {
        $compra = Compra::findOrFail($compra);
        abort_unless($compra->estado_compra === Compra::BORRADOR, 409, 'Solo se editan compras en borrador.');

        return $this->formulario($compra->load('detalles'));
    }

    public function update(GuardarCompraRequest $request, int $compra): RedirectResponse
    {
        $compra = Compra::findOrFail($compra);
        $compra = $this->compraService->actualizarBorrador(
            $compra,
            $request->validated(),
            (int) $request->user()->getKey(),
        );

        return redirect()->route('compras.index')->with(
            'success',
            $compra->estado_compra === Compra::RECIBIDA ? 'Borrador recibido y stock actualizado.' : 'Borrador actualizado.',
        );
    }

    public function recepcionar(Request $request, int $compra): RedirectResponse
    {
        $compra = Compra::findOrFail($compra);
        $this->compraService->recepcionar($compra, (int) $request->user()->getKey());

        return back()->with('success', "Compra {$compra->serie_numero} recibida correctamente.");
    }

    public function anular(Request $request, int $compra): RedirectResponse
    {
        $compra = Compra::findOrFail($compra);
        $data = $request->validate(['motivo' => ['required', 'string', 'min:10', 'max:500']]);
        $this->compraService->anular($compra, $data['motivo'], (int) $request->user()->getKey());

        return back()->with('success', "Compra {$compra->serie_numero} anulada con contra-asientos.");
    }

    private function formulario(Compra $compra): View
    {
        return view('compras.create', [
            'compra' => $compra,
            'proveedores' => Proveedor::query()->where('estado', true)->with('insumos:id')->orderBy('razon_social')->get(),
            'insumos' => Inventario::query()
                ->where('activo', true)
                ->where('controla_stock', true)
                ->where('naturaleza', '!=', 'CONTROL_ENVASE')
                ->with('categoria')
                ->orderBy('nombre_insumo')
                ->get(),
        ]);
    }
}
