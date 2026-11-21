<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CategoriaInsumo;
use App\Models\Empresa;
use App\Models\Sede;
use App\Models\TipoEnvase;
use App\Models\User;
use App\Services\SedeOperativaService;
use App\Support\EmpresaActual;
use App\Support\SystemPermissionCatalog;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Deja lista una empresa nueva: sucursal principal, catálogo técnico base
 * (categorías de insumo, presentaciones de envase y fondo de envases en planta)
 * y, opcionalmente, su primer administrador.
 */
final class AprovisionamientoEmpresaService
{
    public const ROL_ADMINISTRADOR_EMPRESA = 'Administrador de empresa';

    /** Perfil operativo por sucursal creado en la Fase 2B del plan multiempresa. */
    public const ROL_ADMINISTRADOR_SUCURSAL = 'Administrador de sucursal';

    /**
     * Permisos que solo administra la plataforma o que no corresponden al
     * administrador de empresa: el alcance por sucursal se asigna a perfiles
     * operativos, nunca al administrador que debe ver toda la empresa.
     */
    private const PERMISOS_EXCLUIDOS_ADMIN_EMPRESA = ['modulo roles', 'alcance sucursal'];

    /**
     * Módulos operativos base del administrador de sucursal: atiende, cobra y
     * despacha desde su propia sucursal. No incluye administración de
     * plataforma ni catálogos corporativos que exceden el territorio.
     *
     * Inventario, compras, producción y ajustes de inventario quedan fuera a
     * propósito: sus tablas son de alcance empresa (no tienen sede_id), por lo
     * que otorgarlos expondría datos de todas las sucursales. Solo se sumarán
     * cuando esos módulos incorporen el filtro por sede.
     */
    private const MODULOS_OPERATIVOS_ADMINISTRADOR_SUCURSAL = [
        'modulo dashboard',
        'modulo clientes',
        'modulo ventas',
        'registrar cobranzas',
        'modulo delivery',
        'modulo usuarios',
    ];

    private const CATEGORIAS_INSUMO = [
        ['codigo' => 'MATERIA_PRIMA', 'nombre' => 'Materia prima', 'descripcion' => 'Material consumido directamente durante la producción.', 'permite_receta' => true],
        ['codigo' => 'AGUA_TRATAMIENTO', 'nombre' => 'Agua y tratamiento', 'descripcion' => 'Agua cruda, medios filtrantes e insumos asociados al tratamiento y purificación.', 'permite_receta' => true],
        ['codigo' => 'EMPAQUE', 'nombre' => 'Empaque y sellado', 'descripcion' => 'Tapas, precintos, etiquetas y materiales de presentación.', 'permite_receta' => true],
        ['codigo' => 'ENVASE', 'nombre' => 'Envases', 'descripcion' => 'Envases nuevos o retornables controlados por presentación.', 'permite_receta' => true],
        ['codigo' => 'LIMPIEZA', 'nombre' => 'Limpieza y saneamiento', 'descripcion' => 'Detergentes, desinfectantes y materiales de limpieza.', 'permite_receta' => false],
        ['codigo' => 'EPP', 'nombre' => 'EPP y vestimenta', 'descripcion' => 'Equipos de protección y vestimenta para trabajadores.', 'permite_receta' => false],
        ['codigo' => 'MANTENIMIENTO', 'nombre' => 'Mantenimiento y repuestos', 'descripcion' => 'Repuestos, herramientas y materiales de mantenimiento.', 'permite_receta' => false],
        ['codigo' => 'ADMINISTRATIVO', 'nombre' => 'Administrativo', 'descripcion' => 'Útiles y suministros que no intervienen en producción.', 'permite_receta' => false],
    ];

    private const TIPOS_ENVASE = [
        ['codigo' => 'BIDON_20L', 'nombre' => 'Bidón retornable 20 L', 'capacidad_litros' => 20, 'material' => 'Policarbonato / PET', 'retornable' => true],
    ];

    public function __construct(
        private readonly EmpresaActual $empresaActual,
        private readonly EnvaseService $envases,
    ) {}

    /**
     * @param  array{codigo: string, nombre: string, direccion: string, distrito: string}  $sucursal
     * @param  array{usuario: string, email: string, dni: string, password: string}|null  $administrador
     */
    public function crear(array $datosEmpresa, array $sucursal, ?array $administrador = null): Empresa
    {
        return DB::transaction(function () use ($datosEmpresa, $sucursal, $administrador): Empresa {
            $empresa = Empresa::create([...$datosEmpresa, 'activo' => true]);

            $this->empresaActual->ejecutarComo($empresa->id, function () use ($sucursal, $administrador): void {
                $sede = Sede::create([...$sucursal, 'activo' => true, 'es_principal' => true]);
                $this->asegurarCatalogoBase();

                if ($administrador !== null) {
                    $usuario = User::create([...$administrador, 'estado' => true, 'sede_id' => $sede->id]);
                    $usuario->assignRole(self::rolAdministradorEmpresa());
                }
            });

            return $empresa;
        });
    }

    /**
     * Idempotente: puede ejecutarse sobre empresas existentes para completar su catálogo.
     *
     * `$incluirFondoEnvases` permite sembrar solo el catálogo técnico sin crear
     * los registros de inventario de envases en planta. Los seeders de
     * demostración lo desactivan para no fabricar stock: esos registros se
     * crean bajo demanda en la primera venta, compra o entrega.
     */
    public function asegurarCatalogoBase(bool $incluirFondoEnvases = true): void
    {
        foreach (self::CATEGORIAS_INSUMO as $categoria) {
            CategoriaInsumo::query()->firstOrCreate(['codigo' => $categoria['codigo']], [...$categoria, 'activo' => true]);
        }

        foreach (self::TIPOS_ENVASE as $tipo) {
            $tipoEnvase = TipoEnvase::query()->firstOrCreate(['codigo' => $tipo['codigo']], [...$tipo, 'activo' => true]);

            if ($incluirFondoEnvases) {
                $this->envases->inventarioPlanta($tipoEnvase->id);
            }
        }
    }

    /** Rol compartido por los administradores de cada empresa: todo salvo la gestión de la plataforma. */
    public static function rolAdministradorEmpresa(): Role
    {
        $role = Role::findOrCreate(self::ROL_ADMINISTRADOR_EMPRESA, 'web');

        if ($role->permissions()->doesntExist()) {
            $permisos = collect(SystemPermissionCatalog::selectableNames())
                ->diff(self::PERMISOS_EXCLUIDOS_ADMIN_EMPRESA)
                ->map(fn (string $permiso) => Permission::findOrCreate($permiso, 'web'));

            $role->syncPermissions($permisos);
        }

        return $role;
    }

    /** Rol operativo de sucursal con alcance limitado a su propia sede. */
    public static function rolAdministradorSucursal(): Role
    {
        $role = Role::findOrCreate(self::ROL_ADMINISTRADOR_SUCURSAL, 'web');

        if ($role->permissions()->doesntExist()) {
            $permisos = collect([
                ...self::MODULOS_OPERATIVOS_ADMINISTRADOR_SUCURSAL,
                SedeOperativaService::PERMISO_ALCANCE_SUCURSAL,
            ])
                ->unique()
                ->map(fn (string $permiso) => Permission::findOrCreate($permiso, 'web'))
                ->all();

            $role->syncPermissions($permisos);
        }

        return $role;
    }
}
