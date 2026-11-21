<?php

namespace App\Support;

final class SystemPermissionCatalog
{
    /** @return array<string, array{description: string, permissions: array<string, array{label: string, description: string, active: bool}>}> */
    public static function groups(): array
    {
        return [
            'General' => [
                'description' => 'Acceso inicial y visión general del sistema.',
                'permissions' => [
                    'modulo dashboard' => [
                        'label' => 'Resumen',
                        'description' => 'Panel principal e indicadores operativos.',
                        'active' => true,
                    ],
                ],
            ],
            'Comercial' => [
                'description' => 'Atención al cliente, venta, cobranza y distribución.',
                'permissions' => [
                    'modulo ventas' => [
                        'label' => 'Ventas y caja · Punto de venta · Cobranzas',
                        'description' => 'Habilita las tres opciones comerciales mostradas en el menú.',
                        'active' => true,
                    ],
                    'modulo clientes' => [
                        'label' => 'Clientes',
                        'description' => 'Registro, direcciones y consulta de clientes.',
                        'active' => true,
                    ],
                    'modulo delivery' => [
                        'label' => 'Reparto',
                        'description' => 'Pedidos, lotes, rutas, sedes y zonas.',
                        'active' => true,
                    ],
                ],
            ],
            'Operaciones' => [
                'description' => 'Abastecimiento, almacén, producción y trazabilidad.',
                'permissions' => [
                    'modulo compras' => [
                        'label' => 'Abastecimiento · Proveedores · Insumos y suministros',
                        'description' => 'Agrupa las operaciones de compra y almacén de insumos.',
                        'active' => true,
                    ],
                    'modulo inventario' => [
                        'label' => 'Productos terminados · Control y Kardex',
                        'description' => 'Existencias terminadas, movimientos y control físico.',
                        'active' => true,
                    ],
                    'modulo produccion' => [
                        'label' => 'Catálogo de productos · Producción · Incidencias y mermas',
                        'description' => 'Recetas, procesos productivos y pérdidas operativas.',
                        'active' => true,
                    ],
                ],
            ],
            'Administración' => [
                'description' => 'Configuración comercial, institucional y de seguridad.',
                'permissions' => [
                    'modulo administrativo' => [
                        'label' => 'Tarifas',
                        'description' => 'Versiones, programación y publicación de precios.',
                        'active' => true,
                    ],
                    'modulo empresa' => [
                        'label' => 'Empresa',
                        'description' => 'Identidad, datos fiscales y configuración institucional.',
                        'active' => true,
                    ],
                    'modulo usuarios' => [
                        'label' => 'Usuarios',
                        'description' => 'Cuentas internas y configuración de repartidores.',
                        'active' => true,
                    ],
                    'modulo roles' => [
                        'label' => 'Roles y permisos',
                        'description' => 'Perfiles de acceso y facultades del personal.',
                        'active' => true,
                    ],
                ],
            ],
            'Alcance operativo' => [
                'description' => 'Delimita la consulta y la operación a la sucursal asignada al usuario.',
                'permissions' => [
                    'alcance sucursal' => [
                        'label' => 'Operar solo en su sucursal',
                        'description' => 'Restringe datos y acciones a la sucursal del usuario. El SuperAdmin y el Administrador de empresa conservan la visión completa.',
                        'active' => true,
                    ],
                ],
            ],
            'Acciones sensibles' => [
                'description' => 'Facultades adicionales dentro de un módulo ya autorizado.',
                'permissions' => [
                    'anular ventas' => [
                        'label' => 'Anular ventas',
                        'description' => 'Permite revertir una venta con sus controles asociados.',
                        'active' => true,
                    ],
                    'registrar cobranzas' => [
                        'label' => 'Registrar cobranzas',
                        'description' => 'Autoriza registrar pagos de operaciones a crédito.',
                        'active' => true,
                    ],
                    'ajustar inventario' => [
                        'label' => 'Ajustar inventario',
                        'description' => 'Autoriza ajustes, toma física y saldos iniciales controlados.',
                        'active' => true,
                    ],
                ],
            ],
            'Funciones reservadas' => [
                'description' => 'Permisos conservados por compatibilidad; actualmente no aparecen en el menú principal.',
                'permissions' => [
                    'modulo asistencia' => [
                        'label' => 'Asistencias',
                        'description' => 'Módulo reservado y oculto en la navegación actual.',
                        'active' => false,
                    ],
                    'modulo fichaje' => [
                        'label' => 'Mi fichaje',
                        'description' => 'Función reservada y oculta en la navegación actual.',
                        'active' => false,
                    ],
                    'modulo reportes' => [
                        'label' => 'Reportes',
                        'description' => 'Permiso reservado para un módulo futuro independiente.',
                        'active' => false,
                    ],
                    'modulo mantenimiento' => [
                        'label' => 'Mantenimiento',
                        'description' => 'Permiso reservado para una ampliación futura.',
                        'active' => false,
                    ],
                    'modulo kardex' => [
                        'label' => 'Control y Kardex (compatibilidad)',
                        'description' => 'Permiso histórico; el acceso visible actual depende de Productos terminados y Control y Kardex.',
                        'active' => false,
                    ],
                ],
            ],
        ];
    }

    /** @return list<string> */
    public static function names(): array
    {
        $names = [];
        foreach (self::groups() as $group) {
            $names = [...$names, ...array_keys($group['permissions'])];
        }

        return $names;
    }

    /** @return list<string> */
    public static function selectableNames(): array
    {
        $names = [];
        foreach (self::groups() as $group) {
            foreach ($group['permissions'] as $name => $permission) {
                if ($permission['active']) {
                    $names[] = $name;
                }
            }
        }

        return $names;
    }

    /**
     * Módulos incompletos quedan documentados en groups() para una etapa futura,
     * pero no se muestran ni se pueden asignar desde la interfaz actual.
     *
     * @return array<string, array{description: string, permissions: array<string, array{label: string, description: string, active: bool}>}>
     */
    public static function selectableGroups(): array
    {
        $groups = [];
        foreach (self::groups() as $name => $group) {
            $permissions = array_filter(
                $group['permissions'],
                fn (array $permission): bool => $permission['active'],
            );
            if ($permissions !== []) {
                $groups[$name] = [...$group, 'permissions' => $permissions];
            }
        }

        return $groups;
    }

    /** @return array{label: string, description: string, active: bool}|null */
    public static function find(string $permission): ?array
    {
        foreach (self::groups() as $group) {
            if (isset($group['permissions'][$permission])) {
                return $group['permissions'][$permission];
            }
        }

        return null;
    }

    public static function label(string $permission): string
    {
        return self::find($permission)['label'] ?? str($permission)->headline()->toString();
    }
}
