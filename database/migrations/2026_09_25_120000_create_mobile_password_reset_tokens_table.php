<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mobile_password_reset_tokens', function (Blueprint $table): void {
            $table->id();
            $table->string('perfil', 20);
            $table->string('email');
            $table->string('token_hash');
            $table->unsignedTinyInteger('intentos')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->string('requested_ip', 45)->nullable();
            $table->timestamps();

            $table->index(['perfil', 'email', 'created_at'], 'mobile_password_reset_lookup');
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_password_reset_tokens');
    }
};
