<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categorias_insumo', function (Blueprint $table): void {
            $table->id();
            $table->string('codigo', 40)->unique();
            $table->string('nombre', 100);
            $table->string('descripcion', 500)->nullable();
            $table->boolean('permite_receta')->default(false);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('tipos_envase', function (Blueprint $table): void {
            $table->id();
            $table->string('codigo', 40)->unique();
            $table->string('nombre', 100);
            $table->decimal('capacidad_litros', 8, 3)->nullable();
            $table->string('material', 60)->nullable();
            $table->boolean('retornable')->default(true);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::table('inventarios', function (Blueprint $table): void {
            $table->foreignId('categoria_insumo_id')->nullable()->after('id')->constrained('categorias_insumo')->nullOnDelete();
            $table->foreignId('tipo_envase_id')->nullable()->after('categoria_insumo_id')->constrained('tipos_envase')->nullOnDelete();
            $table->string('naturaleza', 30)->default('MATERIA_PRIMA')->after('slug')->index();
            $table->boolean('controla_stock')->default(true)->after('es_reutilizable');
            $table->boolean('permite_receta')->default(true)->after('controla_stock');
            $table->boolean('requiere_lote')->default(true)->after('permite_receta');
            $table->boolean('requiere_vencimiento')->default(false)->after('requiere_lote');
            $table->boolean('activo')->default(true)->after('requiere_vencimiento')->index();
            $table->string('ubicacion', 100)->nullable()->after('activo');
        });

        Schema::table('productos', function (Blueprint $table): void {
            $table->foreignId('tipo_envase_id')->nullable()->after('categoria_id')->constrained('tipos_envase')->nullOnDelete();
            $table->string('modalidad_envase', 25)->default('SIN_ENVASE')->after('tipo_envase_id')->index();
            $table->decimal('cantidad_envases', 8, 3)->default(0)->after('modalidad_envase');
            $table->unsignedInteger('stock_maximo')->nullable()->after('stock_minimo');
        });

        Schema::table('movimientos_envases', function (Blueprint $table): void {
            $table->foreignId('tipo_envase_id')->nullable()->after('id')->constrained('tipos_envase')->nullOnDelete();
        });

        Schema::create('cliente_envases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->foreignId('tipo_envase_id')->constrained('tipos_envase')->restrictOnDelete();
            $table->unsignedInteger('cantidad')->default(0);
            $table->timestamps();
            $table->unique(['cliente_id', 'tipo_envase_id']);
        });

        $ahora = now();
        $categorias = [
            ['codigo' => 'MATERIA_PRIMA', 'nombre' => 'Materia prima', 'descripcion' => 'Material consumido directamente durante la producción.', 'permite_receta' => true],
            ['codigo' => 'EMPAQUE', 'nombre' => 'Empaque y sellado', 'descripcion' => 'Tapas, precintos, etiquetas y materiales de presentación.', 'permite_receta' => true],
            ['codigo' => 'ENVASE', 'nombre' => 'Envases', 'descripcion' => 'Envases nuevos o retornables controlados por presentación.', 'permite_receta' => true],
            ['codigo' => 'LIMPIEZA', 'nombre' => 'Limpieza y saneamiento', 'descripcion' => 'Detergentes, desinfectantes y materiales de limpieza.', 'permite_receta' => false],
            ['codigo' => 'EPP', 'nombre' => 'EPP y vestimenta', 'descripcion' => 'Equipos de protección y vestimenta para trabajadores.', 'permite_receta' => false],
            ['codigo' => 'MANTENIMIENTO', 'nombre' => 'Mantenimiento y repuestos', 'descripcion' => 'Repuestos, herramientas y materiales de mantenimiento.', 'permite_receta' => false],
            ['codigo' => 'ADMINISTRATIVO', 'nombre' => 'Administrativo', 'descripcion' => 'Útiles y suministros que no intervienen en producción.', 'permite_receta' => false],
        ];
        foreach ($categorias as $categoria) {
            DB::table('categorias_insumo')->insert([...$categoria, 'activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora]);
        }

        $tipoEnvase20 = DB::table('tipos_envase')->insertGetId([
            'codigo' => 'BIDON_20L',
            'nombre' => 'Bidón retornable 20 L',
            'capacidad_litros' => 20,
            'material' => 'Policarbonato / PET',
            'retornable' => true,
            'activo' => true,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ]);
        DB::table('tipos_envase')->insert([
            'codigo' => 'BIDON_13L',
            'nombre' => 'Bidón retornable 13 L',
            'capacidad_litros' => 13,
            'material' => 'Policarbonato / PET',
            'retornable' => true,
            'activo' => true,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ]);
        $categoriaIds = DB::table('categorias_insumo')->pluck('id', 'codigo');

        DB::table('inventarios')->update([
            'categoria_insumo_id' => $categoriaIds['MATERIA_PRIMA'],
            'naturaleza' => 'MATERIA_PRIMA',
            'controla_stock' => true,
            'permite_receta' => true,
            'requiere_lote' => true,
            'activo' => true,
        ]);
        DB::table('inventarios')->where(function ($query): void {
            $query->where('slug', 'like', '%tapa%')
                ->orWhere('slug', 'like', '%etiqueta%')
                ->orWhere('slug', 'like', '%precinto%')
                ->orWhere('slug', 'like', '%preforma%');
        })->update(['categoria_insumo_id' => $categoriaIds['EMPAQUE'], 'naturaleza' => 'EMPAQUE']);
        DB::table('inventarios')->whereIn('slug', ['envases_nuevos', 'envase_nuevo_20l'])->update([
            'categoria_insumo_id' => $categoriaIds['ENVASE'],
            'tipo_envase_id' => $tipoEnvase20,
            'naturaleza' => 'ENVASE_NUEVO',
            'permite_receta' => true,
            'requiere_lote' => true,
        ]);
        DB::table('inventarios')->where('slug', 'envases_planta')->update([
            'categoria_insumo_id' => $categoriaIds['ENVASE'],
            'tipo_envase_id' => $tipoEnvase20,
            'naturaleza' => 'CONTROL_ENVASE',
            'permite_receta' => false,
            'requiere_lote' => true,
        ]);

        $productosConEnvase = DB::table('receta_producto')
            ->join('inventarios', 'inventarios.id', '=', 'receta_producto.insumo_id')
            ->whereIn('inventarios.slug', ['envases_nuevos', 'envase_nuevo_20l'])
            ->select('receta_producto.producto_id', DB::raw('SUM(receta_producto.cantidad_consumida) as cantidad'))
            ->groupBy('receta_producto.producto_id')
            ->get();
        foreach ($productosConEnvase as $producto) {
            DB::table('productos')->where('id', $producto->producto_id)->update([
                'tipo_envase_id' => $tipoEnvase20,
                'modalidad_envase' => 'ENVASE_NUEVO',
                'cantidad_envases' => $producto->cantidad,
                'incluye_envase' => true,
            ]);
        }

        DB::table('movimientos_envases')->update(['tipo_envase_id' => $tipoEnvase20]);
        DB::table('clientes')->where('envases_en_poder', '>', 0)->orderBy('id')->each(function (object $cliente) use ($tipoEnvase20, $ahora): void {
            DB::table('cliente_envases')->insert([
                'cliente_id' => $cliente->id,
                'tipo_envase_id' => $tipoEnvase20,
                'cantidad' => $cliente->envases_en_poder,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cliente_envases');
        Schema::table('movimientos_envases', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('tipo_envase_id');
        });
        Schema::table('productos', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('tipo_envase_id');
            $table->dropColumn(['modalidad_envase', 'cantidad_envases', 'stock_maximo']);
        });
        Schema::table('inventarios', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('categoria_insumo_id');
            $table->dropConstrainedForeignId('tipo_envase_id');
            $table->dropColumn([
                'naturaleza', 'controla_stock', 'permite_receta', 'requiere_lote',
                'requiere_vencimiento', 'activo', 'ubicacion',
            ]);
        });
        Schema::dropIfExists('tipos_envase');
        Schema::dropIfExists('categorias_insumo');
    }
};
