<?php

declare(strict_types=1);

namespace Database\Seeders\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

/**
 * Utilidades compartidas por los seeders que crean personal de una empresa.
 *
 * Todos los usuarios sembrados son idempotentes por correo o usuario: volver a
 * ejecutar `db:seed` actualiza sus datos de contacto sin reiniciar la
 * contraseña que el usuario ya haya cambiado.
 */
trait CreaUsuariosDeEmpresa
{
    /**
     * Crea o actualiza un usuario dentro de una empresa y su sede.
     *
     * @param  array{usuario: string, email: string, dni: string, password?: string, estado?: bool}  $datos
     */
    protected function usuarioDeEmpresa(array $datos, int $empresaId, int $sedeId): User
    {
        $password = (string) ($datos['password'] ?? '');
        unset($datos['password']);

        $usuario = User::entreEmpresas()
            ->where(function ($query) use ($datos): void {
                $query->where('email', $datos['email'])->orWhere('usuario', $datos['usuario']);
            })
            ->first() ?? new User();

        $usuario->fill([...$datos, 'sede_id' => $sedeId]);

        // empresa_id no es fillable: se asigna explícitamente para que el hook
        // de empresa no decida por nosotros.
        $usuario->forceFill(['empresa_id' => $empresaId]);

        if (! $usuario->exists) {
            $usuario->password = Hash::make($password);
        }

        $usuario->saveQuietly();

        return $usuario->refresh();
    }

    /** Asigna un rol del catálogo del sistema sin duplicarlo si ya lo tiene. */
    protected function asignarRolDeSistema(User $usuario, string $rol): void
    {
        $role = Role::findOrCreate($rol, 'web');

        if (! $usuario->hasRole($role)) {
            $usuario->assignRole($role);
        }
    }
}
