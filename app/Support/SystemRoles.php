<?php

declare(strict_types=1);

namespace App\Support;

use Spatie\Permission\Models\Role;

/**
 * Catálogo central de los roles que el sistema crea y consume por nombre.
 *
 * Estos roles son la base de las listas blancas de asignación, del alcance por
 * sucursal y del aprovisionamiento de empresas. Renombrarlos o deshabilitarlos
 * desde la interfaz rompería esas reglas, por lo que se administran únicamente
 * desde seeders y servicios del sistema.
 */
final class SystemRoles
{
    public const PLATAFORMA = 'SuperAdmin';

    public const ADMINISTRADOR_EMPRESA = 'Administrador de empresa';

    public const ADMINISTRADOR_SUCURSAL = 'Administrador de sucursal';

    public const JEFE_PLANTA = 'Jefe de Planta';

    public const ALMACENERO = 'Almacenero';

    public const CAJERO_VENDEDOR = 'Cajero/Vendedor';

    public const REPARTIDOR = 'Repartidor';

    /**
     * @return array<string, array{label: string, description: string, scope: string, assignable_by: list<string>, protected: bool}>
     */
    public static function all(): array
    {
        return [
            self::PLATAFORMA => [
                'label' => 'SuperAdministrador de plataforma',
                'description' => 'Acceso total al sistema y a todas las empresas. Se asigna solo desde el panel de plataforma.',
                'scope' => 'Plataforma',
                'assignable_by' => ['Panel de plataforma'],
                'protected' => true,
            ],
            self::ADMINISTRADOR_EMPRESA => [
                'label' => 'Administrador de empresa',
                'description' => 'Administra su empresa, sus sedes y su personal. No administra roles ni el alcance por sucursal.',
                'scope' => 'Empresa',
                'assignable_by' => ['SuperAdmin'],
                'protected' => true,
            ],
            self::ADMINISTRADOR_SUCURSAL => [
                'label' => 'Administrador de sucursal',
                'description' => 'Administra usuarios y operación de su propia sede. No cambia de contexto ni crea pares.',
                'scope' => 'Sucursal',
                'assignable_by' => ['SuperAdmin', 'Administrador de empresa'],
                'protected' => true,
            ],
            self::JEFE_PLANTA => [
                'label' => 'Jefe de Planta',
                'description' => 'Perfil operativo de producción, inventario y compras.',
                'scope' => 'Operativo',
                'assignable_by' => ['SuperAdmin', 'Administrador de empresa', 'Administrador de sucursal'],
                'protected' => true,
            ],
            self::ALMACENERO => [
                'label' => 'Almacenero',
                'description' => 'Perfil operativo de almacén e inventario.',
                'scope' => 'Operativo',
                'assignable_by' => ['SuperAdmin', 'Administrador de empresa', 'Administrador de sucursal'],
                'protected' => true,
            ],
            self::CAJERO_VENDEDOR => [
                'label' => 'Cajero/Vendedor',
                'description' => 'Perfil operativo de ventas, caja y cobranzas.',
                'scope' => 'Operativo',
                'assignable_by' => ['SuperAdmin', 'Administrador de empresa', 'Administrador de sucursal'],
                'protected' => true,
            ],
            self::REPARTIDOR => [
                'label' => 'Repartidor',
                'description' => 'Perfil operativo de reparto. No administra territorio ni usuarios.',
                'scope' => 'Operativo',
                'assignable_by' => ['SuperAdmin', 'Administrador de empresa', 'Administrador de sucursal'],
                'protected' => true,
            ],
        ];
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_keys(self::all());
    }

    /** @return array{label: string, description: string, scope: string, assignable_by: list<string>, protected: bool}|null */
    public static function find(string $name): ?array
    {
        return self::all()[$name] ?? null;
    }

    public static function isSystem(string $name): bool
    {
        return isset(self::all()[$name]);
    }

    public static function label(string $name): string
    {
        return self::find($name)['label'] ?? $name;
    }

    /**
     * Nombre que ve la empresa. Si el SuperAdmin definió uno, se usa ese;
     * si no, la etiqueta del catálogo o el nombre técnico.
     */
    public static function visibleName(Role|string $role): string
    {
        if ($role instanceof Role) {
            $visible = trim((string) ($role->nombre_visible ?? ''));

            return $visible !== ''
                ? $visible
                : (self::find($role->name)['label'] ?? $role->name);
        }

        return self::find($role)['label'] ?? $role;
    }

    /** Los roles personalizados solo los asigna el SuperAdmin para evitar escaladas de privilegios. */
    public static function assignableBy(string $name): string
    {
        return implode(', ', self::find($name)['assignable_by'] ?? ['SuperAdmin']);
    }
}
