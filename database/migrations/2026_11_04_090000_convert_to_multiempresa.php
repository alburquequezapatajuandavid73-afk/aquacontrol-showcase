<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Convierte la operación de empresa única en SaaS multiempresa.
 *
 * Todos los datos existentes se asignan a la empresa principal (la más antigua) sin
 * eliminar información. Las tablas de detalle (detalle_ventas, pedido_detalles, etc.)
 * heredan la empresa de su documento principal y no necesitan columna propia.
 */
return new class extends Migration
{
    /** Tablas de negocio que se consultan directamente y deben aislarse por empresa. */
    private const TABLAS = [
        'sedes', 'users', 'clientes', 'cliente_direcciones', 'cliente_dispositivos', 'cliente_envases',
        'categorias', 'productos', 'inventarios', 'categorias_insumo', 'tipos_envase', 'proveedores',
        'configuracion_precios', 'compras', 'producciones', 'lotes_inventario', 'historial_inventarios',
        'ajustes_inventario', 'mermas', 'ventas', 'deuda_clientes', 'abonos_deuda', 'cierre_cajas',
        'pedidos', 'reservas_stock_pedidos', 'deliveries', 'reparto_lotes', 'reparto_ubicaciones',
        'incidencias_reparto', 'tracking_eventos', 'zonas_reparto', 'movimientos_envases',
        'prestamo_envases', 'operaciones_idempotentes', 'actividades', 'asistencias',
    ];

    /** Índices únicos globales que pasan a ser únicos dentro de cada empresa. */
    private const UNICOS = [
        'clientes' => [['documento'], ['email']],
        'sedes' => [['codigo']],
        'zonas_reparto' => [['codigo']],
        'inventarios' => [['slug']],
        'categorias_insumo' => [['codigo']],
        'tipos_envase' => [['codigo']],
        'proveedores' => [['ruc_dni']],
        'pedidos' => [['codigo_comprobante']],
        'historial_inventarios' => [['secuencia']],
    ];

    public function up(): void
    {
        Schema::table('empresas', function (Blueprint $table): void {
            $table->string('codigo', 40)->nullable()->unique()->after('id');
            $table->boolean('activo')->default(true)->index()->after('codigo');
        });

        $principal = $this->asegurarEmpresaPrincipal();

        foreach (DB::table('empresas')->whereNull('codigo')->orderBy('id')->get(['id', 'nombre_comercial', 'razon_social']) as $empresa) {
            DB::table('empresas')->where('id', $empresa->id)->update([
                'codigo' => $this->codigoDisponible((string) ($empresa->nombre_comercial ?: $empresa->razon_social), (int) $empresa->id),
            ]);
        }

        $conClavesForaneas = DB::connection()->getDriverName() !== 'sqlite';
        foreach (self::TABLAS as $tabla) {
            if (! Schema::hasTable($tabla) || Schema::hasColumn($tabla, 'empresa_id')) {
                continue;
            }

            Schema::table($tabla, function (Blueprint $table) use ($conClavesForaneas): void {
                $columna = $table->foreignId('empresa_id')->nullable()->after('id');
                if ($conClavesForaneas) {
                    $columna->constrained('empresas')->restrictOnDelete();
                } else {
                    $table->index('empresa_id');
                }
            });

            DB::table($tabla)->whereNull('empresa_id')->update(['empresa_id' => $principal]);
        }

        foreach (self::UNICOS as $tabla => $indices) {
            Schema::table($tabla, function (Blueprint $table) use ($indices): void {
                foreach ($indices as $columnas) {
                    $table->dropUnique($columnas);
                    $table->unique(['empresa_id', ...$columnas]);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::UNICOS as $tabla => $indices) {
            Schema::table($tabla, function (Blueprint $table) use ($indices): void {
                foreach ($indices as $columnas) {
                    $table->dropUnique(['empresa_id', ...$columnas]);
                    $table->unique($columnas);
                }
            });
        }

        $conClavesForaneas = DB::connection()->getDriverName() !== 'sqlite';
        foreach (self::TABLAS as $tabla) {
            if (! Schema::hasColumn($tabla, 'empresa_id')) {
                continue;
            }

            Schema::table($tabla, function (Blueprint $table) use ($conClavesForaneas): void {
                if ($conClavesForaneas) {
                    $table->dropConstrainedForeignId('empresa_id');
                } else {
                    $table->dropIndex(['empresa_id']);
                    $table->dropColumn('empresa_id');
                }
            });
        }

        Schema::table('empresas', function (Blueprint $table): void {
            $table->dropUnique(['codigo']);
            $table->dropIndex(['activo']);
            $table->dropColumn(['codigo', 'activo']);
        });
    }

    /** La operación existente necesita una empresa dueña de sus datos. */
    private function asegurarEmpresaPrincipal(): int
    {
        $id = DB::table('empresas')->orderBy('id')->value('id');
        if ($id !== null) {
            return (int) $id;
        }

        return (int) DB::table('empresas')->insertGetId([
            'razon_social' => 'Empresa principal',
            'nombre_comercial' => 'AquaControl PTAP',
            'ruc' => '00000000000',
            'direccion' => 'Dirección por configurar',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function codigoDisponible(string $nombre, int $id): string
    {
        $base = Str::limit(Str::slug($nombre) ?: 'empresa', 30, '');
        $codigo = $base;
        $intento = 1;
        while (DB::table('empresas')->where('codigo', $codigo)->where('id', '!=', $id)->exists()) {
            $codigo = $base.'-'.(++$intento);
        }

        return $codigo;
    }
};
