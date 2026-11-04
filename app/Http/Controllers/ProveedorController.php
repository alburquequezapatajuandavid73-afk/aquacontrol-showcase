<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\GuardarProveedorRequest;
use App\Models\Actividad;
use App\Models\Compra;
use App\Models\Inventario;
use App\Models\Proveedor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class ProveedorController extends Controller
{
    public function index(Request $request): View
    {
        $filtros = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'estado' => ['nullable', 'in:activo,inactivo'],
            'categoria' => ['nullable', 'in:materia_prima,envases,empaques,limpieza,epp,mantenimiento,administrativo,mixto'],
        ]);
        $search = trim((string) ($filtros['search'] ?? ''));
        $estado = $filtros['estado'] ?? null;
        $categoria = $filtros['categoria'] ?? null;
        $proveedores = Proveedor::query()
            ->buscar($search)
            ->when($estado, fn ($query) => $query->where('estado', $estado === 'activo'))
            ->when($categoria, fn ($query) => $query->where('categoria_insumo', $categoria))
            ->with('insumos:id,nombre_insumo,unidad_medida')
            ->withCount(['compras as compras_recibidas_count' => fn ($query) => $query->where('estado_compra', Compra::RECIBIDA)])
            ->withSum(['compras as total_comprado' => fn ($query) => $query->where('estado_compra', Compra::RECIBIDA)], 'total')
            ->withSum(['compras as credito_pendiente' => fn ($query) => $query
                ->where('estado_compra', Compra::RECIBIDA)
                ->where('estado_pago', 'CREDITO')], 'total')
            ->withMax(['compras as ultima_compra' => fn ($query) => $query->where('estado_compra', Compra::RECIBIDA)], 'fecha_compra')
            ->orderBy('razon_social')
            ->paginate(20)
            ->withQueryString();

        return view('proveedores.index', [
            'proveedores' => $proveedores,
            'insumos' => Inventario::query()
                ->where('activo', true)
                ->where('naturaleza', '!=', 'CONTROL_ENVASE')
                ->with('categoria')
                ->orderBy('nombre_insumo')
                ->get(),
            'search' => $search,
            'estado' => $estado,
            'categoria' => $categoria,
        ]);
    }

    public function show(int $proveedor): View
    {
        $proveedor = Proveedor::findOrFail($proveedor);
        $proveedor->load('insumos');
        $compras = $proveedor->compras()
            ->with(['usuario', 'recibidoPor', 'detalles.inventario', 'detalles.lote'])
            ->latest('fecha_compra')
            ->latest('id')
            ->paginate(20);
        $recibidas = $proveedor->compras()->where('estado_compra', Compra::RECIBIDA);
        $metricas = [
            'cantidad' => (clone $recibidas)->count(),
            'total' => (float) (clone $recibidas)->sum('total'),
            'credito' => (float) (clone $recibidas)->where('estado_pago', 'CREDITO')->sum('total'),
        ];

        return view('proveedores.show', compact('proveedor', 'compras', 'metricas'));
    }

    public function store(GuardarProveedorRequest $request): RedirectResponse
    {
        $proveedor = $this->guardar(new Proveedor, $request->validated(), (int) $request->user()->getKey());

        return back()->with('success', "Proveedor {$proveedor->razon_social} registrado.");
    }

    public function update(GuardarProveedorRequest $request, int $proveedor): RedirectResponse
    {
        $proveedor = Proveedor::findOrFail($proveedor);
        $proveedor = $this->guardar($proveedor, $request->validated(), (int) $request->user()->getKey());

        return back()->with('success', "Proveedor {$proveedor->razon_social} actualizado.");
    }

    /** @param array<string, mixed> $data */
    private function guardar(Proveedor $proveedor, array $data, int $actorId): Proveedor
    {
        return DB::transaction(function () use ($proveedor, $data, $actorId): Proveedor {
            $esNuevo = ! $proveedor->exists;
            $insumos = $data['insumos'] ?? [];
            $proveedor->fill([
                ...collect($data)->except('insumos')->all(),
                'estado' => (bool) ($data['estado'] ?? false),
            ])->save();
            $proveedor->insumos()->sync($insumos);
            Actividad::registrar(
                'proveedor',
                $esNuevo ? 'Proveedor registrado' : 'Proveedor actualizado',
                $proveedor->razon_social,
                $actorId,
            );

            return $proveedor;
        });
    }
}
