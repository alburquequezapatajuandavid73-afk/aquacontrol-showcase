<?php

namespace App\Http\Controllers\Plataforma;

use App\Http\Controllers\Controller;
use App\Http\Requests\GuardarAparienciaRequest;
use App\Models\ConfiguracionPlataforma;
use App\Services\AparienciaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Marca y apariencia de la plataforma: es el formato que heredan todas las empresas
 * que no personalicen el suyo.
 */
class AparienciaController extends Controller
{
    public function __construct(private readonly AparienciaService $apariencia) {}

    public function edit(): View
    {
        $plataforma = ConfiguracionPlataforma::actual();

        return view('plataforma.apariencia', [
            'plataforma' => $plataforma,
            'capa' => $this->apariencia->limpiar($plataforma->apariencia),
            'heredado' => AparienciaService::PREDETERMINADA,
        ]);
    }

    public function update(GuardarAparienciaRequest $request): RedirectResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:80'],
            'icono' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:min_width=64,min_height=64,ratio=1/1'],
            'eliminar_icono' => ['nullable', 'boolean'],
        ]);
        $plataforma = ConfiguracionPlataforma::actual();
        $icono = $plataforma->icono;

        if ($request->hasFile('icono') || $request->boolean('eliminar_icono')) {
            if ($icono) {
                Storage::disk('public')->delete($icono);
            }
            $icono = $request->hasFile('icono') ? $request->file('icono')->store('plataforma', 'public') : null;
        }

        $plataforma->update(['nombre' => $datos['nombre'], 'icono' => $icono, 'apariencia' => $request->capa()]);

        return redirect()->route('plataforma.apariencia.edit')->with('success', 'Marca y apariencia de la plataforma actualizadas.');
    }
}
