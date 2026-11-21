# AquaControl PTAP — Sistema de Gestión Integral

ERP web para una planta embotelladora de agua: comercial, reparto, abastecimiento, inventario, producción, tarifas, usuarios y auditoría, con modelo **multiempresa** y **multisede**.

- **Framework:** Laravel 13 · PHP 8.3+
- **Frontend:** Blade + Alpine.js + Tailwind CSS + Vite
- **Base de datos:** MySQL (operación) · SQLite `:memory:` (pruebas)
- **App móvil:** Flutter (repositorio externo) consumiendo la API Laravel

> Documentación funcional completa: [PROJECT_PLAN.md](./PROJECT_PLAN.md)  
> Historial de cambios: [CHANGELOG.md](./CHANGELOG.md)

## Puesta en marcha

```bash
# 1. Dependencias y entorno
composer install
copy .env.example .env        # Linux/macOS: cp .env.example .env
php artisan key:generate

# 2. Base de datos y datos de demostración
php artisan migrate:fresh --seed

# 3. Frontend
npm install
npm run build                 # o `npm run dev` en desarrollo

# 4. Servidor
php artisan serve
```

Atajo equivalente: `composer run setup` y luego `composer run dev` (servidor, cola, scheduler y Vite en paralelo).

### Credenciales de demostración

| Perfil | Correo | Contraseña |
|---|---|---|
| SuperAdmin de plataforma | `Superadmin@admin.com` | `12345678` |
| SuperAdmin secundario | `superadmin2@aquacontrol.local` | `SuperAdmin2026!` |
| Administrador de empresa | `admin.empresa@aquacontrol.local` | `Empresa2026!` |
| Administrador de sucursal | `admin.sucursal@aquacontrol.local` | `Sucursal2026!` |
| Jefe de Planta | `jefe.planta@aquacontrol.local` | `Planta2026!` |
| Almacenero | `almacen@aquacontrol.local` | `Planta2026!` |
| Cajero/Vendedor | `caja@aquacontrol.local` | `Planta2026!` |
| Repartidor | `reparto@aquacontrol.local` | `Planta2026!` |

Cada contraseña se puede sobrescribir con `SEED_ADMIN_PASSWORD`, `SEED_SUPERADMIN_PASSWORD`, `SEED_ADMIN_EMPRESA_PASSWORD`, `SEED_ADMIN_SUCURSAL_PASSWORD` y `SEED_PLANTA_PASSWORD`. **No uses estas cuentas en producción sin cambiarlas.**

## Modelo de acceso

| Perfil | Alcance | Puede |
|---|---|---|
| **SuperAdmin** | Todas las empresas | Panel de plataforma, empresas, equipo de soporte, marca, roles y todos los módulos |
| **Administrador de empresa** | Su empresa | Todos los módulos de su empresa, sedes, usuarios y personal operativo; no administra roles ni el panel de plataforma |
| **Administrador de sucursal** | Solo su sede | Operación comercial, clientes, reparto y usuarios de su sede; no crea sedes ni asigna roles administrativos |
| **Perfiles operativos** | Su sede | Jefe de Planta, Almacenero, Cajero/Vendedor y Repartidor según sus permisos |

- El catálogo de roles es **compartido por todas las empresas** y solo lo administra el SuperAdmin.
- Los permisos activos y sus etiquetas viven en `app/Support/SystemPermissionCatalog.php`.
- Los roles canónicos viven en `app/Support/SystemRoles.php`.
- Las cuentas de plataforma no pertenecen a ninguna empresa ni sede.
- El permiso `alcance sucursal` restringe datos y acciones a la sede del usuario.

## Comandos útiles

```bash
php artisan migrate:fresh --seed        # Recrear base con datos de demostración (destructivo)
php artisan db:seed                     # Reejecutar seeders (idempotente)
php artisan test --compact              # Suite completa sobre SQLite en memoria
php artisan view:cache                  # Compilar vistas Blade
php artisan route:list                  # Ver rutas registradas
```

## Estructura relevante

```text
app/
├── Http/Controllers/            # Módulos web (Ventas, Clientes, Reparto, Inventario…)
│   └── Plataforma/              # Empresas, equipo de soporte y apariencia
├── Http/Middleware/             # Empresa, sede, estado de cuenta y API
├── Models/                      # Dominio en español
├── Services/                    # Lógica transaccional y alcance territorial
└── Support/                     # EmpresaActual, SystemRoles, SystemPermissionCatalog

database/seeders/                # Empresa, sede, roles, personal, zona y clientes
resources/views/                 # Blade por módulo
routes/                          # web.php, api.php, auth.php
tests/Feature/                   # Cobertura funcional y de seguridad
```

## Pruebas

```bash
php artisan test --compact
```

La suite usa SQLite en memoria; `tests/TestCase.php` bloquea cualquier otra conexión para no tocar la base de desarrollo.

## Pendientes conocidos

- Ejecutar `php artisan migrate:fresh --seed` sobre MySQL y validar los perfiles en el navegador.
- La app Flutter aún no envía la cabecera `X-Empresa`; no activar una segunda empresa hasta actualizarla.
- Inventario, compras, producción y ajustes requieren `sede_id` para habilitarse al Administrador de sucursal.
- MFA/doble aprobación y alta de SuperAdmins por CLI quedan para una etapa posterior.
