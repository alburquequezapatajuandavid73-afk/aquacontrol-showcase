<?php

namespace App\Http\Controllers\Plataforma;

use App\Http\Controllers\Controller;
use App\Http\Requests\GuardarAparienciaRequest;
use App\Models\ConfiguracionPlataforma;
use App\Models\Empresa;
use App\Models\Sede;
use App\Services\AparienciaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Apariencia desde el panel de plataforma: la propia (formato base que heredan todas
 * las empresas) y la de cualquier empresa o sucursal, para dar soporte sin entrar a ella.
 */
class AparienciaController extends Controller
{
    public function __construct(private readonly AparienciaService $apariencia) {}

    public function edit(): View
    {
        $plataforma = ConfiguracionPlataforma::actual();

        return $this->editor([
            'ambito' => 'plataforma',
            'titulo' => 'Apariencia de la plataforma',
            'descripcion' => 'Se usa en tu panel y en la pantalla de acceso, y es el formato base de todas las empresas que no personalicen el suyo.',
            'accion' => route('plataforma.apariencia.update'),
            'plataforma' => $plataforma,
            'capa' => $this->apariencia->limpiar($plataforma->apariencia),
            'heredado' => AparienciaService::PREDETERMINADA,
            'origen' => 'el sistema',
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

    public function editEmpresa(Empresa $empresa): View
    {
        return $this->editor([
            'ambito' => 'empresa',
            'empresaSeleccionada' => $empresa,
            'titulo' => 'Apariencia de '.$this->nombre($empresa),
            'descripcion' => 'Lo mismo que la empresa ve en Administración › Apariencia. Lo que dejes en "Heredar" sigue el formato de la plataforma.',
            'accion' => route('plataforma.apariencia.empresa.update', $empresa),
            'restablecer' => $empresa->apariencia ? route('plataforma.apariencia.empresa.restablecer', $empresa) : null,
            'capa' => $this->apariencia->limpiar($empresa->apariencia),
            'heredado' => $this->apariencia->resolverPlataforma(),
            'origen' => 'la plataforma',
        ]);
    }

    public function updateEmpresa(GuardarAparienciaRequest $request, Empresa $empresa): RedirectResponse
    {
        $empresa->update(['apariencia' => $request->capa()]);

        return redirect()->route('plataforma.apariencia.empresa.edit', $empresa)
            ->with('success', 'Apariencia de '.$this->nombre($empresa).' actualizada.');
    }

    /** Devuelve una empresa al formato de la plataforma (sus sucursales conservan lo suyo). */
    public function restablecerEmpresa(Empresa $empresa): RedirectResponse
    {
        $empresa->update(['apariencia' => null]);

        return redirect()->route('plataforma.apariencia.empresa.edit', $empresa)
            ->with('success', $this->nombre($empresa).' vuelve a seguir el formato de la plataforma.');
    }

    public function editSucursal(Empresa $empresa, int $sede): View
    {
        $sucursal = $this->sucursal($empresa, $sede);

        return $this->editor([
            'ambito' => 'sucursal',
            'empresaSeleccionada' => $empresa,
            'sucursalSeleccionada' => $sucursal,
            'titulo' => 'Apariencia de '.$sucursal->nombre,
            'descripcion' => 'Sucursal de '.$this->nombre($empresa).'. Lo que dejes en "Heredar" sigue el formato de la empresa.',
            'accion' => route('plataforma.apariencia.sucursal.update', [$empresa, $sucursal->id]),
            'restablecer' => $sucursal->apariencia ? route('plataforma.apariencia.sucursal.restablecer', [$empresa, $sucursal->id]) : null,
            'capa' => $this->apariencia->limpiar($sucursal->apariencia),
            'heredado' => $this->apariencia->resolver($empresa),
            'origen' => 'la empresa',
        ]);
    }

    public function updateSucursal(GuardarAparienciaRequest $request, Empresa $empresa, int $sede): RedirectResponse
    {
        $sucursal = $this->sucursal($empresa, $sede);
        $sucursal->update(['apariencia' => $request->capa()]);

        return redirect()->route('plataforma.apariencia.sucursal.edit', [$empresa, $sucursal->id])
            ->with('success', "Apariencia de {$sucursal->nombre} actualizada.");
    }

    public function restablecerSucursal(Empresa $empresa, int $sede): RedirectResponse
    {
        $sucursal = $this->sucursal($empresa, $sede);
        $sucursal->update(['apariencia' => null]);

        return redirect()->route('plataforma.apariencia.sucursal.edit', [$empresa, $sucursal->id])
            ->with('success', "{$sucursal->nombre} vuelve a seguir el formato de la empresa.");
    }

    private function editor(array $datos): View
    {
        $sucursales = Sede::entreEmpresas()->orderByDesc('es_principal')->orderBy('nombre')
            ->get(['id', 'empresa_id', 'nombre', 'apariencia'])->groupBy('empresa_id');

        return view('plataforma.apariencia', [
            'empresaSeleccionada' => null,
            'sucursalSeleccionada' => null,
            'restablecer' => null,
            ...$datos,
            'empresas' => Empresa::query()->orderByDesc('activo')->orderBy('razon_social')
                ->get(['id', 'razon_social', 'nombre_comercial', 'activo', 'apariencia'])
                ->each(fn (Empresa $empresa) => $empresa->setRelation('sedes', $sucursales->get($empresa->id, collect()))),
        ]);
    }

    /** La sucursal debe pertenecer a la empresa de la URL, sin importar la empresa abierta en soporte. */
    private function sucursal(Empresa $empresa, int $sede): Sede
    {
        return Sede::entreEmpresas()->where('empresa_id', $empresa->id)->findOrFail($sede);
    }

    private function nombre(Empresa $empresa): string
    {
        return $empresa->nombre_comercial ?: $empresa->razon_social;
    }
}
