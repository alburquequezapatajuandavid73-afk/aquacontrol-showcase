<?php

declare(strict_types=1);

use App\Models\Cliente;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clientes', function (Blueprint $table): void {
            $table->string('acceso_app_estado', 30)->default(Cliente::ACCESO_ACTIVO)->after('estado');
            $table->timestamp('acceso_app_activado_at')->nullable()->after('acceso_app_estado');
            $table->boolean('creado_como_express')->default(false)->after('acceso_app_activado_at');
            $table->index(['acceso_app_estado', 'estado'], 'clientes_acceso_app_estado_idx');
        });

        Schema::create('cliente_activation_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->foreignId('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('requested_ip', 45)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();

            $table->index(['cliente_id', 'used_at', 'expires_at'], 'cliente_activation_lookup_idx');
        });

        $clientesInseguros = [];
        DB::table('clientes')->orderBy('id')->each(function (object $cliente) use (&$clientesInseguros): void {
            $usaDocumentoComoClave = filled($cliente->documento)
                && filled($cliente->password)
                && Hash::check((string) $cliente->documento, (string) $cliente->password);

            if ($usaDocumentoComoClave) {
                $clientesInseguros[] = (int) $cliente->id;
                DB::table('clientes')->where('id', $cliente->id)->update([
                    'password' => Hash::make(Str::random(64)),
                    'acceso_app_estado' => Cliente::ACCESO_PENDIENTE,
                    'acceso_app_activado_at' => null,
                    'creado_como_express' => true,
                    'updated_at' => now(),
                ]);

                return;
            }

            DB::table('clientes')->where('id', $cliente->id)->update([
                'acceso_app_estado' => Cliente::ACCESO_ACTIVO,
                'acceso_app_activado_at' => $cliente->created_at ?? now(),
            ]);
        });

        if ($clientesInseguros !== [] && Schema::hasTable('personal_access_tokens')) {
            DB::table('personal_access_tokens')
                ->where('tokenable_type', Cliente::class)
                ->whereIn('tokenable_id', $clientesInseguros)
                ->delete();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cliente_activation_tokens');

        Schema::table('clientes', function (Blueprint $table): void {
            $table->dropIndex('clientes_acceso_app_estado_idx');
            $table->dropColumn(['acceso_app_estado', 'acceso_app_activado_at', 'creado_como_express']);
        });
    }
};
