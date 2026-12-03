<?php

namespace App\Http\Controllers;

use App\Models\Actividad;
use App\Models\Categoria;
use App\Models\Inventario;
use App\Models\Producto;
use App\Models\TipoEnvase;
use App\Services\InventarioService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ProductoController extends Controller
{
    public function __construct(private readonly InventarioService $inventarioService) {}

    public function index(Request $request)
    {
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'categoria' => ['nullable', 'integer', 'exists:categorias,id'],
            'estado' => ['nullable', 'in:activo,inactivo'],
            'modalidad' => ['nullable', 'in:SIN_ENVASE,RECARGA_CAMBIO,ENVASE_NUEVO'],
        ]);

        $productos = Producto::query()
            ->with(['categoria:id,nombre', 'tipoEnvase:id,nombre,capacidad_litros', 'insumos:id,nombre_insumo,unidad_medida'])
            ->when($filtros['buscar'] ?? null, function ($query, string $buscar): void {
                $query->where(function ($subquery) use ($buscar): void {
                    $subquery->where('nombreProducto', 'like', "%{$buscar}%")
                        ->orWhere('descripcion', 'like', "%{$buscar}%");
                });
            })
            ->when($filtros['categoria'] ?? null, fn ($query, $categoria) => $query->where('categoria_id', $categoria))
            ->when(($filtros['estado'] ?? null) === 'activo', fn ($query) => $query->where('estado', true))
            ->when(($filtros['estado'] ?? null) === 'inactivo', fn ($query) => $query->where('estado', false))
            ->when($filtros['modalidad'] ?? null, fn ($query, $modalidad) => $query->where('modalidad_envase', $modalidad))
            ->orderByDesc('estado')
            ->orderBy('nombreProducto')
            ->paginate(20)
            ->withQueryString();

        $categorias = Categoria::query()
            ->where('estado', true)
            ->withCount('productos')
            ->orderBy('nombre')
            ->get();

        $envasePlanta = Inventario::where('slug', 'envases_planta')->first();
        $envaseRuta = Inventario::where('slug', 'envases_ruta')->first();

        $excluirIds = [];
        if ($envasePlanta) {
            $excluirIds[] = $envasePlanta->id;
        }
        if ($envaseRuta) {
            $excluirIds[] = $envaseRuta->id;
        }

        $insumos = Inventario::whereNotIn('id', $excluirIds)
            ->where('activo', true)
            ->where('permite_receta', true)
            ->orderBy('id', 'asc')
            ->get();
        $tiposEnvase = TipoEnvase::query()->where('activo', true)->orderBy('capacidad_litros')->get();

        $resumen = [
            'total' => Producto::count(),
            'activos' => Producto::where('estado', true)->count(),
            'sin_receta' => Producto::whereDoesntHave('insumos')->count(),
        ];

        return view('produccion.recetas', compact('productos', 'insumos', 'categorias', 'tiposEnvase', 'resumen', 'filtros'));
    }

    public function edit(int $id)
    {
        $producto = Producto::with('insumos')->findOrFail($id);
        $categorias = Categoria::where('estado', true)->orderBy('nombre', 'asc')->get();

        $envasePlanta = Inventario::where('slug', 'envases_planta')->first();
        $envaseRuta = Inventario::where('slug', 'envases_ruta')->first();

        $excluirIds = [];
        if ($envasePlanta) {
            $excluirIds[] = $envasePlanta->id;
        }
        if ($envaseRuta) {
            $excluirIds[] = $envaseRuta->id;
        }

        $insumos = Inventario::whereNotIn('id', $excluirIds)
            ->where('activo', true)
            ->where('permite_receta', true)
            ->orderBy('id', 'asc')
            ->get();
        $tiposEnvase = TipoEnvase::query()->where('activo', true)->orderBy('capacidad_litros')->get();

        return view('produccion.edit', compact('producto', 'insumos', 'categorias', 'tiposEnvase'));
    }

    public function store(Request $request)
    {
        $request->merge([
            'modalidad_envase' => $request->input('modalidad_envase', 'SIN_ENVASE'),
        ]);
        $this->normalizarCantidadEnvases($request);
        $this->normalizarVidaUtil($request);

        $request->validate([
            'nombreProducto' => 'required|string|max:255',
            'tipoProducto' => 'required|string',
            'unidad_medida' => 'required|string',
            'stock_minimo' => 'required|integer|min:0',
            'stock_maximo' => 'nullable|integer|gt:stock_minimo',
            'vida_util_dias' => 'nullable|integer|min:1|max:3650',
            'stock' => 'required|numeric|min:0',
            'categoria_id' => 'required|exists:categorias,id',
            'imagen' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048', // 👈 Validación de imagen
            'descripcion' => 'nullable|string',
            'modalidad_envase' => 'required|in:SIN_ENVASE,RECARGA_CAMBIO,ENVASE_NUEVO',
            'tipo_envase_id' => 'nullable|required_unless:modalidad_envase,SIN_ENVASE|exists:tipos_envase,id',
            'cantidad_envases' => 'exclude_if:modalidad_envase,SIN_ENVASE|required|integer|min:1',
        ]);

        try {
            DB::beginTransaction();

            // Manejo de la subida de imagen
            $imagenPath = null;
            if ($request->hasFile('imagen')) {
                $imagenPath = $request->file('imagen')->store('productos', 'public');
            }

            $stockInicial = (int) $request->input('stock', 0);
            $producto = Producto::create([
                'nombreProducto' => $request->input('nombreProducto'),
                'tipoProducto' => $request->input('tipoProducto'),
                'unidad_medida' => $request->input('unidad_medida'),
                'stock_minimo' => $request->input('stock_minimo'),
                'stock_maximo' => $request->input('stock_maximo'),
                'vida_util_dias' => $request->filled('vida_util_dias') ? (int) $request->input('vida_util_dias') : null,
                'stock' => 0,
                'incluye_envase' => $request->input('modalidad_envase') !== 'SIN_ENVASE',
                'categoria_id' => $request->input('categoria_id'),
                'tipo_envase_id' => $request->input('tipo_envase_id'),
                'modalidad_envase' => $request->input('modalidad_envase'),
                'cantidad_envases' => (int) $request->input('cantidad_envases', 0),
                'imagen' => $imagenPath, // 👈 Guardar ruta de imagen
                'descripcion' => $request->input('descripcion'),
            ]);

            $recetaData = [];
            if ($request->has('receta')) {
                foreach ($request->input('receta') as $insumoId => $valores) {
                    if (isset($valores['insumo_id'])) {
                        $insumo = Inventario::query()->where('activo', true)->where('permite_receta', true)->find($insumoId);
                        $cantidad = (float) ($valores['cantidad_consumida'] ?? 0);
                        if (! $insumo || $cantidad <= 0) {
                            throw ValidationException::withMessages(['receta' => 'La receta contiene un artículo no permitido o una cantidad inválida.']);
                        }
                        $recetaData[$insumoId] = [
                            'cantidad_consumida' => $cantidad,
                        ];
                    }
                }
            }

            if (! empty($recetaData)) {
                $producto->insumos()->sync($recetaData);
            }

            if ($stockInicial > 0) {
                $this->inventarioService->registrarIngreso(
                    $producto,
                    $stockInicial,
                    'Stock de apertura de producto terminado',
                    'APERTURA-PROD-'.$producto->id,
                    userId: (int) $request->user()->getKey(),
                    categoria: 'APERTURA',
                    referenciaTipo: 'APERTURA',
                    referenciaId: $producto->id,
                );
            }

            Actividad::registrar(
                'stock',
                'Producto y Receta creados',
                "Se creó el producto '{$producto->nombreProducto}' con su receta estructural"
            );

            DB::commit();

            return redirect()->route('produccion.recetas.index')->with('success', '¡Producto y receta estructural creados con éxito!');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->withErrors([
                'error' => 'Error al registrar el producto: '.$e->getMessage(),
            ])->withInput();
        }
    }

    public function update(Request $request, $id)
    {
        $producto = Producto::findOrFail($id);

        $request->merge([
            'modalidad_envase' => $request->input('modalidad_envase', $producto->modalidad_envase ?: 'SIN_ENVASE'),
        ]);
        $this->normalizarCantidadEnvases($request);
        $this->normalizarVidaUtil($request);

        $request->validate([
            'nombreProducto' => 'required|string|max:255',
            'tipoProducto' => 'required|string',
            'unidad_medida' => 'required|string',
            'stock_minimo' => 'required|integer|min:0',
            'stock_maximo' => 'nullable|integer|gt:stock_minimo',
            'vida_util_dias' => 'nullable|integer|min:1|max:3650',
            'categoria_id' => 'required|exists:categorias,id',
            'descripcion' => 'nullable|string',
            'imagen' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048', // Validación de imagen
            'modalidad_envase' => 'required|in:SIN_ENVASE,RECARGA_CAMBIO,ENVASE_NUEVO',
            'tipo_envase_id' => 'nullable|required_unless:modalidad_envase,SIN_ENVASE|exists:tipos_envase,id',
            'cantidad_envases' => 'exclude_if:modalidad_envase,SIN_ENVASE|required|integer|min:1',
        ]);

        // Preparamos los datos a actualizar
        $datosAActualizar = $request->only([
            'nombreProducto',
            'tipoProducto',
            'unidad_medida',
            'stock_minimo',
            'stock_maximo',
            'vida_util_dias',
            'categoria_id',
            'descripcion',
            'tipo_envase_id',
            'modalidad_envase',
            'cantidad_envases',
        ]);
        $datosAActualizar['incluye_envase'] = $request->input('modalidad_envase') !== 'SIN_ENVASE';
        $datosAActualizar['vida_util_dias'] = $request->filled('vida_util_dias') ? (int) $request->input('vida_util_dias') : null;
        if (! $datosAActualizar['incluye_envase']) {
            $datosAActualizar['tipo_envase_id'] = null;
            $datosAActualizar['cantidad_envases'] = 0;
        } else {
            $datosAActualizar['cantidad_envases'] = (int) $datosAActualizar['cantidad_envases'];
        }

        // Procesar si se subió una nueva imagen
        if ($request->hasFile('imagen')) {
            // Opcional: Eliminar la imagen anterior del disco si existe
            if ($producto->imagen && Storage::disk('public')->exists($producto->imagen)) {
                Storage::disk('public')->delete($producto->imagen);
            }

            // Guardar la nueva imagen
            $datosAActualizar['imagen'] = $request->file('imagen')->store('productos', 'public');
        }

        // Actualizamos el producto
        $producto->update($datosAActualizar);

        // Sincronización de la receta (insumos)
        $recetaData = [];
        if ($request->has('receta')) {
            foreach ($request->input('receta') as $insumoId => $valores) {
                if (isset($valores['insumo_id'])) {
                    $insumo = Inventario::query()->where('activo', true)->where('permite_receta', true)->find($insumoId);
                    $cantidad = (float) ($valores['cantidad_consumida'] ?? 0);
                    if (! $insumo || $cantidad <= 0) {
                        throw ValidationException::withMessages(['receta' => 'La receta contiene un artículo no permitido o una cantidad inválida.']);
                    }
                    $recetaData[$insumoId] = [
                        'cantidad_consumida' => $cantidad,
                    ];
                }
            }
        }

        $producto->insumos()->sync($recetaData);

        Actividad::registrar(
            'stock',
            'Receta actualizada',
            "Se modificó la receta/producto '{$producto->nombreProducto}'"
        );

        return redirect()->route('produccion.recetas.index')->with('success', '¡Producto y receta actualizados con éxito!');
    }

    /**
     * Un valor vacío significa "producto sin vencimiento" (NULL). Cualquier
     * otro valor se mantiene tal cual para que la regla "integer" lo valide.
     */
    private function normalizarVidaUtil(Request $request): void
    {
        $valor = trim((string) $request->input('vida_util_dias', ''));

        $request->merge([
            'vida_util_dias' => $valor === '' ? null : $valor,
        ]);
    }

    /**
     * Convierte la representación decimal heredada (1.000 o 1,000) a una
     * unidad entera antes de validar. Las fracciones reales se mantienen para
     * que la regla "integer" las rechace, sin redondeos silenciosos.
     */
    private function normalizarCantidadEnvases(Request $request): void
    {
        if ($request->input('modalidad_envase') === 'SIN_ENVASE') {
            $request->merge([
                'tipo_envase_id' => null,
                'cantidad_envases' => 0,
            ]);

            return;
        }

        $cantidad = trim((string) $request->input('cantidad_envases', ''));

        if (preg_match('/^(\d+)(?:[.,]0+)?$/', $cantidad, $coincidencias) === 1) {
            $request->merge(['cantidad_envases' => (int) $coincidencias[1]]);
        }
    }
}
