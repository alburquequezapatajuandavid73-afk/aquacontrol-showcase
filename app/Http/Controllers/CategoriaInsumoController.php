<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Actividad;
use App\Models\CategoriaInsumo;
use App\Support\ReglaEmpresa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class CategoriaInsumoController extends Controller
{
    private const CATEGORIAS_SISTEMA = [
        'MATERIA_PRIMA', 'AGUA_TRATAMIENTO', 'EMPAQUE', 'ENVASE',
        'LIMPIEZA', 'EPP', 'MANTENIMIENTO', 'ADMINISTRATIVO',
    ];

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:100', ReglaEmpresa::unica('categorias_insumo', 'nombre')],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'permite_receta' => ['required', 'boolean'],
        ]);

        $base = Str::upper(Str::slug($data['nombre'], '_')) ?: 'CATEGORIA';
        $codigo = Str::limit($base, 40, '');
        $secuencia = 2;
        while (CategoriaInsumo::query()->where('codigo', $codigo)->exists()) {
            $sufijo = '_'.$secuencia++;
            $codigo = Str::limit($base, 40 - strlen($sufijo), '').$sufijo;
        }

        $categoria = CategoriaInsumo::query()->create([
            ...$data,
            'codigo' => $codigo,
            'activo' => true,
        ]);
        Actividad::registrar('inventario', 'Categoría de artículo creada', $categoria->nombre);

        return back()->with('success', 'Categoría creada. Ya puede utilizarse al registrar artículos.');
    }

    public function update(Request $request, int $categoria): RedirectResponse
    {
        $categoria = CategoriaInsumo::query()->findOrFail($categoria);
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:100', ReglaEmpresa::unica('categorias_insumo', 'nombre')->ignore($categoria->id)],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'permite_receta' => ['required', 'boolean'],
        ]);

        if ($this->esCategoriaSistema($categoria)) {
            $data['permite_receta'] = $categoria->permite_receta;
        }

        $categoria->update($data);
        Actividad::registrar('inventario', 'Categoría de artículo actualizada', $categoria->nombre);

        return back()->with('success', 'Categoría actualizada correctamente.');
    }

    public function toggleEstado(int $categoria): RedirectResponse
    {
        $categoria = CategoriaInsumo::query()->findOrFail($categoria);
        if ($this->esCategoriaSistema($categoria)) {
            return back()->with('error', 'Las categorías estructurales del sistema no pueden deshabilitarse.');
        }

        if ($categoria->activo && $categoria->insumos()->where('activo', true)->exists()) {
            return back()->with('error', 'No se puede deshabilitar una categoría con artículos activos. Reclasifícalos primero.');
        }

        $categoria->update(['activo' => ! $categoria->activo]);
        Actividad::registrar('inventario', 'Estado de categoría actualizado', $categoria->nombre);

        return back()->with('success', $categoria->activo ? 'Categoría habilitada.' : 'Categoría deshabilitada.');
    }

    private function esCategoriaSistema(CategoriaInsumo $categoria): bool
    {
        return in_array($categoria->codigo, self::CATEGORIAS_SISTEMA, true);
    }
}
