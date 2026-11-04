<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $productosFraccionarios = DB::table('productos')
            ->select(['id', 'cantidad_envases'])
            ->orderBy('id')
            ->get()
            ->filter(static function (object $producto): bool {
                $cantidad = (float) $producto->cantidad_envases;

                return abs($cantidad - round($cantidad)) > 0.000001;
            });

        if ($productosFraccionarios->isNotEmpty()) {
            $ids = $productosFraccionarios->pluck('id')->implode(', ');

            throw new RuntimeException(
                "No se puede convertir cantidad_envases a entero: revise los productos {$ids}."
            );
        }

        Schema::table('productos', function (Blueprint $table): void {
            $table->unsignedInteger('cantidad_envases')->default(0)->change();
        });
    }

    public function down(): void
    {
        Schema::table('productos', function (Blueprint $table): void {
            $table->decimal('cantidad_envases', 8, 3)->default(0)->change();
        });
    }
};
