<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Categoria;
use App\Models\Producto;
use App\Models\ReservaStockPedido;
use App\Services\PrecioService;
use App\Services\StockDisponibleService;

class CatalogoController extends Controller
{
    public function __construct(
        private readonly PrecioService $precios,
        private readonly StockDisponibleService $stockDisponible,
    ) {}

    public function index()
    {
        $configuracionActiva = $this->precios->configuracionVigente();
        $limiteUnidades = $configuracionActiva ? $configuracionActiva->limite_unidades : 1;

        if (! $configuracionActiva) {
            return response()->json([
                'success' => true,
                'message' => 'Los productos existen, pero falta configurar y activar una tarifa vigente con precio de reparto.',
                'data' => [],
                'meta' => [
                    'motivo_vacio' => 'TARIFA_NO_CONFIGURADA',
                    'productos_activos' => Producto::query()->where('estado', true)->count(),
                    'productos_publicados' => 0,
                ],
            ]);
        }

        // 2. Obtenemos las categorías y sus productos con la tarifa activa
        $categorias = Categoria::query()
            ->where('estado', true)
            ->whereHas('productos', fn ($productos) => $productos
                ->where('estado', true)
                ->whereHas('tarifasProductos', fn ($tarifas) => $tarifas
                    ->where('configuracion_precio_id', $configuracionActiva->id)
                    ->where('precio_delivery', '>', 0)))
            ->with(['productos' => function ($query) use ($configuracionActiva): void {
                $query->where('estado', true)
                    ->whereHas('tarifasProductos', fn ($tarifas) => $tarifas
                        ->where('configuracion_precio_id', $configuracionActiva->id)
                        ->where('precio_delivery', '>', 0))
                    ->with(['tarifasProductos' => fn ($tarifas) => $tarifas
                        ->where('configuracion_precio_id', $configuracionActiva->id)])
                    ->withSum([
                        'reservasStock as stock_reservado' => fn ($reservas) => $reservas
                            ->where('estado', ReservaStockPedido::RESERVADA),
                    ], 'cantidad')
                    ->orderBy('id');
            }])
            ->orderBy('id', 'asc')
            ->get();

        // 3. Mapeamos los datos enfocándonos en las reglas de delivery
        $categoriasTransformadas = $categorias->map(function ($categoria) use ($limiteUnidades, $configuracionActiva) {
            return [
                'id' => $categoria->id,
                'nombre' => $categoria->nombre,
                'descripcion' => $categoria->descripcion,
                'productos' => $categoria->productos->map(function ($producto) use ($limiteUnidades, $configuracionActiva) {

                    $tarifa = $producto->tarifasProductos->sortByDesc('id')->first();

                    return [
                        'id' => $producto->id,
                        'nombreProducto' => $producto->nombreProducto,
                        'descripcion' => $producto->descripcion,
                        'estado' => $producto->estado,
                        'unidad_medida' => $producto->unidad_medida,
                        'stock_fisico' => (int) $producto->stock,
                        'stock_reservado' => (int) ($producto->stock_reservado ?? 0),
                        'stock' => $this->stockDisponible->calcular(
                            (int) $producto->stock,
                            (int) ($producto->stock_reservado ?? 0),
                        ),
                        'stock_minimo' => $producto->stock_minimo,
                        'tipoProducto' => $producto->tipoProducto,
                        'incluye_envase' => $producto->incluye_envase,
                        'imagen' => $producto->imagen,

                        // 🚀 PRECIOS DE DELIVERY Y REGLA MAYORISTA
                        'precio_delivery' => $tarifa ? $tarifa->precio_delivery : 0,
                        'precio_mayor_delivery' => $tarifa ? $tarifa->precio_mayor_delivery : 0,
                        'limite_unidades' => $limiteUnidades,
                        'mayorista_desde' => $limiteUnidades + 1,
                        'tarifa_version_id' => $configuracionActiva->id,
                        'tarifa_version' => $configuracionActiva->nombre_version,
                    ];
                }),
            ];
        });

        return response()->json([
            'success' => true,
            'message' => $categoriasTransformadas->isEmpty()
                ? 'No hay productos activos con precio de reparto positivo en la tarifa vigente.'
                : 'Catálogo obtenido correctamente.',
            'data' => $categoriasTransformadas,
            'meta' => [
                'motivo_vacio' => $categoriasTransformadas->isEmpty() ? 'PRODUCTOS_SIN_PRECIO_DELIVERY' : null,
                'productos_activos' => Producto::query()->where('estado', true)->count(),
                'productos_publicados' => $categoriasTransformadas->sum(fn (array $categoria): int => $categoria['productos']->count()),
                'tarifa_version_id' => $configuracionActiva->id,
                'tarifa_version' => $configuracionActiva->nombre_version,
                'limite_regular_hasta' => $limiteUnidades,
                'mayorista_desde' => $limiteUnidades + 1,
            ],
        ], 200);
    }
}
