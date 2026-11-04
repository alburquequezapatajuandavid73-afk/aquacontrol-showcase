<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

final class OperadoresPlantaSeeder extends Seeder
{
    public function run(): void
    {
        $password = (string) env('SEED_PLANTA_PASSWORD', 'Planta2026!');
        $operadores = [
            ['usuario' => 'Jefe de Planta', 'email' => 'jefe.planta@aquacontrol.local', 'dni' => '70000001', 'rol' => 'Jefe de Planta'],
            ['usuario' => 'Almacenero PTAP', 'email' => 'almacen@aquacontrol.local', 'dni' => '70000002', 'rol' => 'Almacenero'],
        ];

        foreach ($operadores as $datos) {
            $rol = $datos['rol'];
            unset($datos['rol']);
            $usuario = User::firstOrCreate(['email' => $datos['email']], [
                ...$datos, 'password' => Hash::make($password), 'estado' => true,
            ]);
            $usuario->assignRole($rol);
        }
    }
}
