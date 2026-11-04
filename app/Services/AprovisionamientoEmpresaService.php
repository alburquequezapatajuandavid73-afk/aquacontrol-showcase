<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CategoriaInsumo;
use App\Models\Empresa;
use App\Models\Sede;
use App\Models\TipoEnvase;
use App\Models\User;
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

    /** Permisos que solo administra la plataforma: los roles son un catálogo compartido. */
    private const PERMISOS_DE_PLATAFORMA = ['modulo roles'];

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
        ['codigo' => 'BIDON_13L', 'nombre' => 'Bidón retornable 13 L', 'capacidad_litros' => 13, 'material' => 'Policarbonato / PET', 'retornable' => true],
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

    /** Idempotente: puede ejecutarse sobre empresas existentes para completar su catálogo. */
    public function asegurarCatalogoBase(): void
    {
        foreach (self::CATEGORIAS_INSUMO as $categoria) {
            CategoriaInsumo::query()->firstOrCreate(['codigo' => $categoria['codigo']], [...$categoria, 'activo' => true]);
        }

        foreach (self::TIPOS_ENVASE as $tipo) {
            $tipoEnvase = TipoEnvase::query()->firstOrCreate(['codigo' => $tipo['codigo']], [...$tipo, 'activo' => true]);
            $this->envases->inventarioPlanta($tipoEnvase->id);
        }
    }

    /** Rol compartido por los administradores de cada empresa: todo salvo la gestión de la plataforma. */
    public static function rolAdministradorEmpresa(): Role
    {
        $permisos = collect(SystemPermissionCatalog::selectableNames())
            ->diff(self::PERMISOS_DE_PLATAFORMA)
            ->map(fn (string $permiso) => Permission::findOrCreate($permiso, 'web'));

        return tap(Role::findOrCreate(self::ROL_ADMINISTRADOR_EMPRESA, 'web'))->syncPermissions($permisos);
    }
}
