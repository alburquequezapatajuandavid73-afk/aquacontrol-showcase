<?php

namespace App\Models;

// 1. IMPORTANTE: Heredamos del modelo de Spatie, NO del Model base de Laravel
use Spatie\Permission\Models\Role as SpatieRole;
class Rol extends SpatieRole
{
    /**
     * Spatie ya maneja internamente:
     * - El $table = 'roles'
     * - El $fillable = ['name', 'guard_name']
     * - La relación con los permisos ($this->permissions)
     */

    /*
     * RELACIÓN: Obtener los usuarios que tienen asignado este rol.
     * Como tu migración de usuarios no usa una columna directa 'role_id',
     * nos conectamos a través de la tabla intermedia polimórfica de Spatie.
     */
}
