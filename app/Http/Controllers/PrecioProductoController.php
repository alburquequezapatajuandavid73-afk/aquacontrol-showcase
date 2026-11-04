<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\CrearTarifaBorradorRequest;
use App\Http\Requests\GuardarTarifaBorradorRequest;
use App\Models\ConfiguracionPrecio;
use App\Models\Producto;
use App\Services\PrecioService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class PrecioProductoController extends Controller
{
    public function __construct(private readonly PrecioService $precios) {}

    public function index(Request $request): View
    {
        $tarifaActiva = $this->precios->configuracionVigente(true);
        $borrador = ConfiguracionPrecio::query()
            ->where('estado', ConfiguracionPrecio::BORRADOR)
            ->with('detalles.producto.categoria')
            ->latest('id')
            ->first();
        $tarifaProgramada = ConfiguracionPrecio::query()
            ->where('estado', ConfiguracionPrecio::PROGRAMADA)
            ->orderBy('fecha_inicio')
            ->first();

        $productos = Producto::query()->where('estado', true)->with('categoria')->orderBy('nombreProducto')->get();
        $activosPorProducto = $tarifaActiva?->detalles->keyBy('producto_id') ?? collect();
        $borradorPorProducto = $borrador?->detalles->keyBy('producto_id') ?? collect();
        $pendientes = $borrador
            ? $productos->filter(fn (Producto $producto): bool => ! ($borradorPorProducto->get($producto->id)?->estaCompleta() ?? false))
            : $productos->filter(fn (Producto $producto): bool => ! ($activosPorProducto->get($producto->id)?->estaCompleta() ?? false));
        $historial = ConfiguracionPrecio::query()
            ->whereIn('estado', [
                ConfiguracionPrecio::ACTIVA,
                ConfiguracionPrecio::PROGRAMADA,
                ConfiguracionPrecio::HISTORICA,
            ])
            ->withCount('detalles')
            ->with([
                'creadoPor:id,usuario',
                'publicadoPor:id,usuario',
                'detalles.producto:id,nombreProducto',
            ])
            ->latest('id')
            ->paginate(12);

        return view('precios.index', compact(
            'tarifaActiva', 'tarifaProgramada', 'borrador', 'productos', 'activosPorProducto',
            'borradorPorProducto', 'pendientes', 'historial',
        ));
    }

    public function crearBorrador(CrearTarifaBorradorRequest $request): RedirectResponse
    {
        $borrador = $this->precios->crearBorrador($request->validated(), (int) $request->user()->getKey());

        return redirect()->route('precios.index')
            ->with('success', "Borrador \"{$borrador->nombre_version}\" creado con los precios vigentes precargados.")
            ->with('abrir_borrador', true);
    }

    public function guardarBorrador(GuardarTarifaBorradorRequest $request, ConfiguracionPrecio $configuracion): RedirectResponse
    {
        $actorId = (int) $request->user()->getKey();
        if ($request->string('accion')->toString() === 'publicar') {
            $tarifa = $this->precios->guardarYPublicar($configuracion, $request->validated(), $actorId);
            $mensaje = $tarifa->estado === ConfiguracionPrecio::PROGRAMADA
                ? "Tarifa guardada y programada para el {$tarifa->fecha_inicio->format('d/m/Y')}."
                : 'Tarifa guardada y publicada. POS y Flutter ya utilizan la nueva versión.';

            return redirect()->route('precios.index')->with('success', $mensaje);
        }

        $this->precios->guardarBorrador($configuracion, $request->validated(), $actorId);

        return redirect()->route('precios.index')
            ->with('success', 'Borrador guardado. La tarifa vigente todavía no fue modificada.')
            ->with('abrir_borrador', true);
    }

    public function descartarBorrador(Request $request, ConfiguracionPrecio $configuracion): RedirectResponse
    {
        $this->precios->descartarBorrador($configuracion, (int) $request->user()->getKey());

        return redirect()->route('precios.index')
            ->with('success', 'Borrador descartado. La tarifa vigente no fue modificada.');
    }

    public function publicar(Request $request, ConfiguracionPrecio $configuracion): RedirectResponse
    {
        $tarifa = $this->precios->publicar($configuracion, (int) $request->user()->getKey());
        $mensaje = $tarifa->estado === ConfiguracionPrecio::PROGRAMADA
            ? 'Tarifa validada y programada; la vigente continuará operando hasta la fecha de inicio.'
            : 'Tarifa publicada. POS y Flutter ya utilizan la nueva versión.';

        return redirect()->route('precios.index')->with('success', $mensaje);
    }

    /** Compatibilidad con el formulario anterior: crea, guarda y publica en una transacción lógica. */
    public function store(GuardarTarifaBorradorRequest $request): RedirectResponse
    {
        $datos = $request->validated();
        $borrador = $this->precios->crearBorrador($datos, (int) $request->user()->getKey());
        $this->precios->guardarBorrador($borrador, $datos, (int) $request->user()->getKey());
        $this->precios->publicar($borrador, (int) $request->user()->getKey());

        return redirect()->route('precios.index')->with('success', 'Nueva versión validada y publicada.');
    }

    /** Reactivar ya no muta el historial: genera un borrador revisable. */
    public function activar(Request $request, int $id): RedirectResponse
    {
        $origen = ConfiguracionPrecio::findOrFail($id);
        $nombreBase = preg_replace('/^(Reactivación de\s+|Nueva versión basada en\s+)+/iu', '', $origen->nombre_version)
            ?: $origen->nombre_version;
        $borrador = $this->precios->crearBorrador([
            'origen_id' => $origen->id,
            'nombre_version' => 'Nueva versión basada en '.$nombreBase,
            'limite_unidades' => $origen->limite_unidades,
        ], (int) $request->user()->getKey());

        return redirect()->route('precios.index')
            ->with('success', "Se creó el borrador \"{$borrador->nombre_version}\" para revisarlo antes de publicar.")
            ->with('abrir_borrador', true);
    }

    public function clonar(CrearTarifaBorradorRequest $request, int $id): RedirectResponse
    {
        $datos = [...$request->validated(), 'origen_id' => $id];
        $borrador = $this->precios->crearBorrador($datos, (int) $request->user()->getKey());

        return redirect()->route('precios.index')
            ->with('success', "Tarifa clonada como borrador \"{$borrador->nombre_version}\".")
            ->with('abrir_borrador', true);
    }
}
