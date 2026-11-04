<?php

namespace App\Http\Controllers;

use App\Models\Categoria;
use App\Support\ReglaEmpresa;
use Illuminate\Http\Request;

class CategoriaController extends Controller
{
    public function index(Request $request)
    {
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'estado' => ['nullable', 'in:activa,inactiva'],
        ]);

        $categorias = Categoria::query()
            ->withCount('productos')
            ->when($filtros['buscar'] ?? null, function ($query, string $buscar): void {
                $query->where(function ($subquery) use ($buscar): void {
                    $subquery->where('nombre', 'like', "%{$buscar}%")
                        ->orWhere('descripcion', 'like', "%{$buscar}%");
                });
            })
            ->when(($filtros['estado'] ?? null) === 'activa', fn ($query) => $query->where('estado', true))
            ->when(($filtros['estado'] ?? null) === 'inactiva', fn ($query) => $query->where('estado', false))
            ->orderByDesc('estado')
            ->orderBy('nombre')
            ->paginate(20)
            ->withQueryString();

        $resumen = [
            'total' => Categoria::count(),
            'activas' => Categoria::where('estado', true)->count(),
            'inactivas' => Categoria::where('estado', false)->count(),
        ];

        return view('produccion.categorias.index', compact('categorias', 'resumen', 'filtros'));
    }

    // Guardar una nueva categoría desde la web
    public function store(Request $request)
    {
        $request->validate([
            'nombre' => ['required', 'string', 'max:255', ReglaEmpresa::unica('categorias', 'nombre')],
            'descripcion' => 'nullable|string',
        ]);

        Categoria::create([
            'nombre' => $request->nombre,
            'descripcion' => $request->descripcion,
        ]);

        return back()->with('success', 'Categoría creada correctamente.');
    }

    public function update(Request $request, $id)
    {
        $categoria = Categoria::findOrFail($id);

        $request->validate([
            'nombre' => ['required', 'string', 'max:255', ReglaEmpresa::unica('categorias', 'nombre')->ignore($id)],
            'descripcion' => 'nullable|string',
        ]);

        $categoria->update([
            'nombre' => $request->nombre,
            'descripcion' => $request->descripcion,
        ]);

        return redirect()->back()->with('success', 'Categoría actualizada correctamente.');
    }

    public function toggleEstado(int $id)
    {
        $categoria = Categoria::findOrFail($id);
        $categoria->update(['estado' => ! $categoria->estado]);

        return back()->with(
            'success',
            $categoria->estado ? 'Categoría habilitada correctamente.' : 'Categoría deshabilitada. Sus productos no fueron eliminados.',
        );
    }
}
