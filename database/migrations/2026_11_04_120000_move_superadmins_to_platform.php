<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * El SuperAdmin deja de pertenecer a una empresa: es personal de soporte de la
 * plataforma y entra a cada empresa desde el panel de plataforma.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->whereIn('id', $this->superAdmins())->update(['empresa_id' => null]);
    }

    public function down(): void
    {
        $principal = DB::table('empresas')->orderBy('id')->value('id');
        DB::table('users')->whereIn('id', $this->superAdmins())->whereNull('empresa_id')->update(['empresa_id' => $principal]);
    }

    private function superAdmins(): array
    {
        return DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'SuperAdmin')
            ->whereIn('model_has_roles.model_type', ['App\\Models\\User', 'user'])
            ->pluck('model_has_roles.model_id')
            ->all();
    }
};
