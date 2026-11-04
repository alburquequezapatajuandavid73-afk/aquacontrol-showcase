<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::firstOrCreate(

            [
                'usuario' => 'Administrador'
            ],

            [
                'email' => 'admin@admin.com',
                'dni' => '12345678',
                'password' => Hash::make((string) env('SEED_ADMIN_PASSWORD', '12345678')),
                'estado' => true,
            ]
        );

        $rolAdmin = Role::where('name', 'SuperAdmin')->first();

        if ($rolAdmin && !$admin->hasRole($rolAdmin)) {

            $admin->assignRole($rolAdmin);

        }

        // El SuperAdmin es personal de plataforma: no pertenece a ninguna empresa.
        $admin->forceFill(['empresa_id' => null])->saveQuietly();
    }
}
