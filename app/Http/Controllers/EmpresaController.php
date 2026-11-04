<?php

namespace App\Http\Controllers;

use App\Models\Empresa;
use App\Models\MedioPagoEmpresa;
use App\Support\EmpresaActual;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class EmpresaController extends Controller
{
    public function edit()
    {
        $empresa = $this->empresaActual();

        return view('empresa.edit', compact('empresa'));
    }

    public function update(Request $request)
    {
        $request->validate([
            'razon_social' => 'required|string|max:255',
            'nombre_comercial' => 'nullable|string|max:255',
            'ruc' => 'required|string|size:11',
            'direccion' => 'required|string|max:255',
            'logo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'icono_marca' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048|dimensions:min_width=128,min_height=128,max_width=2048,max_height=2048,ratio=1/1',
            'eliminar_icono_marca' => 'nullable|boolean',
            'serie_nota_venta' => 'required|string|max:10',
            'serie_boleta' => 'required|string|max:10',
            'serie_factura' => 'required|string|max:10',
        ]);
        $empresa = $this->empresaActual();
        $data = $request->except(['logo', 'icono_marca', 'eliminar_icono_marca']);

        // Procesar la subida del nuevo logo si se adjuntó uno
        if ($request->hasFile('logo')) {
            // Eliminar el logo anterior si existe para no acumular basura en el servidor
            if ($empresa->logo && Storage::disk('public')->exists($empresa->logo)) {
                Storage::disk('public')->delete($empresa->logo);
            }

            // Guardar la nueva imagen en la carpeta storage/app/public/logos
            $path = $request->file('logo')->store('logos', 'public');
            $data['logo'] = $path;
        }

        $nuevoIcono = $request->hasFile('icono_marca')
            ? $request->file('icono_marca')->store('identidad', 'public')
            : null;

        if ($request->boolean('eliminar_icono_marca') || $nuevoIcono) {
            if ($empresa->icono_marca && Storage::disk('public')->exists($empresa->icono_marca)) {
                Storage::disk('public')->delete($empresa->icono_marca);
            }

            $data['icono_marca'] = $nuevoIcono;
        }

        $empresa->update($data);

        return redirect()->route('empresa.edit')->with('success', 'Datos e identidad visual de la empresa actualizados correctamente.');
    }

    /**
     * Configuración única de medios de cobro para toda la empresa.
     *
     * La tabla conserva la columna de sede para una etapa futura, pero hoy el
     * panel y la API trabajan exclusivamente con el alcance GENERAL.
     */
    public function editMediosCobro()
    {
        $empresa = $this->empresaActual();

        $medios = $empresa->mediosPago()
            ->where('alcance_clave', 'GENERAL')
            ->get()
            ->keyBy('tipo');

        return view('empresa.medios-cobro', compact('empresa', 'medios'));
    }

    public function updateMediosCobro(Request $request)
    {
        $request->validate([
            'medios' => ['required', 'array'],
            'medios.*.activo' => ['nullable', 'boolean'],
            'medios.*.titular' => ['nullable', 'string', 'max:255'],
            'medios.*.numero_celular' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+()\s-]+$/'],
            'medios.*.banco' => ['nullable', 'string', 'max:100'],
            'medios.*.numero_cuenta' => ['nullable', 'string', 'max:80'],
            'medios.*.cci' => ['nullable', 'string', 'max:30', 'regex:/^[0-9\s-]+$/'],
            'medios.*.instrucciones' => ['nullable', 'string', 'max:500'],
            'medios.*.qr' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ]);

        $mediosRecibidos = $request->input('medios', []);
        foreach (MedioPagoEmpresa::TIPOS as $tipo) {
            $medio = $mediosRecibidos[$tipo] ?? [];
            $activo = (bool) ($medio['activo'] ?? false);

            if (! $activo) {
                continue;
            }

            if (blank($medio['titular'] ?? null)) {
                return back()->withErrors(["medios.{$tipo}.titular" => 'Indica el titular para activar este medio.'])->withInput();
            }

            if (in_array($tipo, [MedioPagoEmpresa::YAPE, MedioPagoEmpresa::PLIN], true)
                && blank($medio['numero_celular'] ?? null)) {
                return back()->withErrors(["medios.{$tipo}.numero_celular" => 'Indica el número asociado para activar este medio.'])->withInput();
            }

            if ($tipo === MedioPagoEmpresa::TRANSFERENCIA_BANCARIA
                && (blank($medio['banco'] ?? null) || (blank($medio['numero_cuenta'] ?? null) && blank($medio['cci'] ?? null)))) {
                return back()->withErrors(["medios.{$tipo}.banco" => 'Indica el banco y por lo menos un número de cuenta o CCI para activar transferencias.'])->withInput();
            }
        }

        $empresa = $this->empresaActual();

        DB::transaction(function () use ($request, $empresa, $mediosRecibidos): void {
            foreach (MedioPagoEmpresa::TIPOS as $tipo) {
                $datos = $mediosRecibidos[$tipo] ?? [];
                $medioPago = MedioPagoEmpresa::firstOrNew([
                    'empresa_id' => $empresa->id,
                    'alcance_clave' => 'GENERAL',
                    'tipo' => $tipo,
                ]);

                $medioPago->fill([
                    'sede_id' => null,
                    'activo' => (bool) ($datos['activo'] ?? false),
                    'titular' => filled($datos['titular'] ?? null) ? trim($datos['titular']) : null,
                    'numero_celular' => filled($datos['numero_celular'] ?? null) ? trim($datos['numero_celular']) : null,
                    'banco' => filled($datos['banco'] ?? null) ? trim($datos['banco']) : null,
                    'numero_cuenta' => filled($datos['numero_cuenta'] ?? null) ? trim($datos['numero_cuenta']) : null,
                    'cci' => filled($datos['cci'] ?? null) ? trim($datos['cci']) : null,
                    'instrucciones' => filled($datos['instrucciones'] ?? null) ? trim($datos['instrucciones']) : null,
                    'actualizado_por_user_id' => $request->user()->id,
                ]);

                if ($request->hasFile("medios.{$tipo}.qr")) {
                    if ($medioPago->qr_path && Storage::disk('local')->exists($medioPago->qr_path)) {
                        Storage::disk('local')->delete($medioPago->qr_path);
                    }

                    $medioPago->qr_path = $request->file("medios.{$tipo}.qr")->store('medios-cobro/qr', 'local');
                }

                $medioPago->save();
            }
        });

        return redirect()->route('empresa.medios-cobro.edit')
            ->with('success', 'Medios de cobro actualizados. La app móvil los usará en el checkout.');
    }

    public function verQr(MedioPagoEmpresa $medioPago)
    {
        abort_unless($medioPago->empresa_id === $this->empresaActual()->id && $medioPago->qr_path, 404);
        abort_unless(Storage::disk('local')->exists($medioPago->qr_path), 404);

        return Storage::disk('local')->response(
            $medioPago->qr_path,
            basename($medioPago->qr_path),
            ['Content-Disposition' => 'inline'],
        );
    }

    private function empresaActual(): Empresa
    {
        // Cada empresa edita únicamente sus propios datos fiscales y medios de cobro.
        $empresa = app(EmpresaActual::class)->modelo();
        abort_if($empresa === null, 404, 'No hay una empresa configurada.');

        return $empresa;
    }
}
