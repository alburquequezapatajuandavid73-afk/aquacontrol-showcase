<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Actividad;
use App\Models\Sede;
use App\Models\User;
use App\Services\SedeOperativaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class SedeOperativaController extends Controller
{
    public function __construct(private readonly SedeOperativaService $sedes) {}

    public function update(Request $request): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $this->sedes->autorizarCambioContexto($usuario);

        $data = $request->validate([
            'sede_id' => ['required', 'integer', Rule::exists('sedes', 'id')->where('activo', true)],
        ]);
        $sede = Sede::query()->activas()->find($data['sede_id']);

        if (! $sede) {
            // La sede existe en la base pero no en la empresa del actor.
            abort(403, 'No tiene autorización para operar en esta sede.');
        }

        $this->sedes->seleccionar($request, $usuario, $sede);

        Actividad::registrar(
            'Usuario',
            'Sede operativa seleccionada',
            "{$usuario->usuario} cambió el contexto de su sesión a {$sede->nombre}.",
            sedeId: (int) $sede->getKey(),
            sujetoType: User::class,
            sujetoId: (int) $usuario->getKey(),
        );

        return back()->with('success', "Ahora estás operando en {$sede->nombre}.");
    }

    public function destroy(Request $request): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $sede = $this->sedes->restablecer($request, $usuario);
        $nombre = $sede?->nombre ?? 'la sede habitual pendiente de configurar';

        Actividad::registrar(
            'Usuario',
            'Sede operativa restablecida',
            "{$usuario->usuario} restableció el contexto de su sesión a {$nombre}.",
            sedeId: $sede?->getKey() !== null ? (int) $sede->getKey() : null,
            sujetoType: User::class,
            sujetoId: (int) $usuario->getKey(),
        );

        return back()->with('success', "Sede operativa restablecida a {$nombre}.");
    }
}
