<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAjusteInventarioRequest;
use App\Models\Actividad;
use App\Models\AjusteInventario;
use App\Models\Inventario;
use App\Models\Producto;
use App\Services\InventarioService;
use App\Services\LoteInventarioService;
use Illuminate\Support\Facades\DB;

class AjusteInventarioController extends Controller
{
    public function __construct(
        private readonly InventarioService $service,
        private readonly LoteInventarioService $lotes,
    ) {}

    public function store(StoreAjusteInventarioRequest $request)
    {
        $data = $request->validated();

        DB::transaction(function () use ($data): void {
            $entidad = $data['tipo_entidad'] === 'insumo'
                ? Inventario::findOrFail($data['entidad_id']) : Producto::findOrFail($data['entidad_id']);
            $anterior = (float) ($entidad->stock_actual ?? $entidad->stock);
            $movimiento = $entidad instanceof Inventario
                ? $this->lotes->ajustar($entidad, (float) $data['stock_fisico'], $data['justificacion'], (int) auth()->id())
                : $this->service->registrarAjuste($entidad, (float) $data['stock_fisico'], $data['justificacion'], (int) auth()->id());
            AjusteInventario::create([
                ($data['tipo_entidad'] === 'insumo' ? 'inventario_id' : 'producto_id') => $entidad->id,
                'user_id' => auth()->id(), 'stock_sistema' => $anterior, 'stock_fisico' => $data['stock_fisico'],
                'diferencia' => (float) $data['stock_fisico'] - $anterior, 'justificacion' => $data['justificacion'],
            ]);
            Actividad::registrar('ajuste_stock', 'Ajuste físico de inventario', "Kardex #{$movimiento->secuencia}: {$data['justificacion']}", (int) auth()->id());
        });

        return redirect()->route('inventarios.historial')->with('success', 'Ajuste físico asentado de forma inmutable en el Kardex.');
    }
}
