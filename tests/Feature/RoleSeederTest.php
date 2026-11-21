<?php

declare(strict_types=1);

use App\Support\SystemRoles;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('crea todos los roles del catálogo del sistema, incluido el administrador de empresa', function (): void {
    $this->seed(RoleSeeder::class);

    foreach (SystemRoles::names() as $nombre) {
        expect(Role::query()->where('name', $nombre)->where('guard_name', 'web')->exists())->toBeTrue();
    }

    expect(Role::query()->where('name', SystemRoles::ADMINISTRADOR_EMPRESA)->exists())->toBeTrue();
});

it('es idempotente al ejecutarse más de una vez', function (): void {
    $this->seed(RoleSeeder::class);
    $total = Role::query()->count();

    $this->seed(RoleSeeder::class);

    expect(Role::query()->count())->toBe($total);
});
