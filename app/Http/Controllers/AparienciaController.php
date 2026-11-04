<?php

namespace App\Http\Controllers;

use App\Http\Requests\GuardarAparienciaRequest;
use App\Models\Sede;
use App\Services\AparienciaService;
use App\Support\EmpresaActual;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Apariencia de la empresa y de cada sucursal. La empresa hereda de la plataforma;
 * cada sucursal sigue a la empresa salvo en lo que personalice.
 */
class AparienciaController extends Controller
{
    public function __construct(
        private readonly AparienciaService $apariencia,
        private readonly EmpresaActual $empresaActual,
    ) {}

    public function edit(): View
    {
        $empresa = $this->empresaActual->modelo();

        return view('apariencia.edit', [
            'empresa' => $empresa,
            'capa' => $this->apariencia->limpiar($empresa->apariencia),
            'heredado' => $this->apariencia->resolverPlataforma(),
            'sucursales' => Sede::query()->orderByDesc('es_principal')->orderBy('nombre')->get(),
        ]);
    }

    public function update(GuardarAparienciaRequest $request): RedirectResponse
    {
        $this->empresaActual->modelo()->update(['apariencia' => $request->capa()]);

        return redirect()->route('apariencia.edit')->with('success', 'Apariencia de la empresa actualizada.');
    }

    public function editSucursal(Sede $sede): View
    {
        return view('apariencia.sucursal', [
            'sede' => $sede,
            'capa' => $this->apariencia->limpiar($sede->apariencia),
            'heredado' => $this->apariencia->resolver($this->empresaActual->modelo()),
        ]);
    }

    public function updateSucursal(GuardarAparienciaRequest $request, Sede $sede): RedirectResponse
    {
        $sede->update(['apariencia' => $request->capa()]);

        return redirect()->route('apariencia.edit')->with('success', "Apariencia de {$sede->nombre} actualizada.");
    }

    /** La sucursal vuelve a seguir por completo el formato de la empresa. */
    public function destroySucursal(Sede $sede): RedirectResponse
    {
        $sede->update(['apariencia' => null]);

        return redirect()->route('apariencia.edit')->with('success', "{$sede->nombre} vuelve a seguir el formato de la empresa.");
    }
}
