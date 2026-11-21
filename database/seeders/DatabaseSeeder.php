<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // El orden importa: primero la empresa, luego su sede y los roles, y
        // recién después el personal que los referencia.
        $this->call([
            EmpresaOperativaSeeder::class,
            SedeSeeder::class,
            RoleSeeder::class,
            PermissionSeeder::class,
            RolePermissionSeeder::class,
            AdminUserSeeder::class,
            SuperAdminSecundarioSeeder::class,
            AdministradorEmpresaSeeder::class,
            AdministradorSucursalSeeder::class,
            OperadoresPlantaSeeder::class,
            ZonaRepartoSeeder::class,
            ClienteSeeder::class,
        ]);
    }
}
