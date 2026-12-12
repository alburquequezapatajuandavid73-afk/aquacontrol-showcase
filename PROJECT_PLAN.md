# 🏭 Plan del Proyecto — Sistema de Gestión en Planta de Agua

> **Nombre del Proyecto:** Sistema de Gestión Integral para Planta de Agua  
> **Framework:** Laravel 13.32 (PHP 8.3+)  
> **Base de Datos:** MySQL (operación y desarrollo) — SQLite aislado para pruebas automatizadas  
> **Fecha de inicio del desarrollo:** Mayo 2026  
> **Última actualización de este documento:** 18 de noviembre de 2026

---

## 🔐 Plataforma, acceso total y seeders operativos (18 de noviembre de 2026)

### Objetivo

Cerrar la puesta a punto del modelo multiempresa: el SuperAdmin opera la plataforma y cualquier empresa sin fricción, cada rol tiene un alcance explícito, el sembrado deja la instalación operable y las cuentas de plataforma se crean con re-autenticación y auditoría.

### Jerarquía de acceso vigente

| Perfil | Alcance | Panel de plataforma | Roles y permisos | Sucursales | Asigna roles |
|---|---|---|---|---|---|
| **SuperAdmin** | Todas las empresas | Sí | Sí (único) | Todas; crea desde el panel o con una empresa en contexto | Todos, salvo el rol de plataforma |
| **Administrador de empresa** | Su empresa | No | No | Crea y administra las de su empresa | Administrador de sucursal y perfiles operativos |
| **Administrador de sucursal** | Solo su sede (`alcance sucursal`) | No | No | No crea; administra las zonas de su sede | Solo perfiles operativos |
| **Jefe de Planta / Almacenero / Cajero-Vendedor / Repartidor** | Su sede u operación asignada | No | No | No | No |

- **No existe el rol «Soporte»**: es redundante con **Administrador de empresa**. El equipo desarrollador usa esa cuenta para acompañar al cliente y una cuenta de plataforma propia cuando necesita administrar empresas.
- El **Administrador de empresa** recibe todos los permisos activos del catálogo **excepto** `modulo roles` y `alcance sucursal`; así ve todos los módulos de su empresa sin poder administrar el catálogo compartido ni limitarse a una sede.
- El **Administrador de sucursal** recibe `modulo dashboard`, `modulo clientes`, `modulo ventas`, `registrar cobranzas`, `modulo delivery`, `modulo usuarios` y `alcance sucursal`. **Inventario, compras, producción y ajuste de inventario quedan fuera** porque sus tablas son de alcance empresa (no tienen `sede_id`): otorgarlos expondría datos de otras sucursales. Incorporarlos requiere una etapa con migración de `sede_id`.
- Las cuentas de plataforma **no pertenecen a ninguna empresa ni sede** (`empresa_id` y `sede_id` nulos). Su acceso total proviene del rol `SuperAdmin` (`User::tieneAlcanceGlobal()`), no de una sede base.

### Modo plataforma

`ResolverEmpresaActual` decide la empresa de cada petición:

1. Si el SuperAdmin **eligió una empresa** desde el panel (`plataforma.empresas.entrar`), opera esa empresa y ve sus módulos.
2. Si está en `plataforma.*`, `profile.*` o `roles.*`, entra en **modo plataforma**: sin empresa en contexto, con la marca de la plataforma y el bloque «Módulos de empresa» del sidebar.
3. Si abre un módulo de empresa **sin elegir una**, se usa la empresa activa más antigua (`EmpresaActual::predeterminadaId()`); si no hay ninguna activa, responde `503`.
4. El personal de empresa y los clientes operan siempre con su propia empresa; una empresa inactiva responde `403`.

- `EmpresaActual::establecerModoPlataforma()` limpia el contexto de empresa; el sidebar separa visualmente «Plataforma» de «Módulos de empresa» y recuerda cuál es la empresa abierta en soporte.
- El panel de plataforma incluye **Empresas**, **Equipo de soporte**, **Marca y apariencia** (por empresa y sucursal) y el acceso a **Roles y permisos**.
- Al iniciar sesión, un SuperAdmin aterriza en `plataforma.dashboard`; el resto del personal entra al panel de su empresa.

### Catálogo de roles

`App\Support\SystemRoles` es la única fuente de verdad. `RoleSeeder` siembra los siete roles que el código consume por nombre:

| Rol | Permisos iniciales | Notas |
|---|---|---|
| `SuperAdmin` | Todo el catálogo activo | Se sincroniza en cada ejecución del seeder; solo lectura en la interfaz |
| `Administrador de empresa` | Catálogo activo menos `modulo roles` y `alcance sucursal` | Solo lo asigna el SuperAdmin |
| `Administrador de sucursal` | `modulo dashboard`, `modulo clientes`, `modulo ventas`, `registrar cobranzas`, `modulo delivery`, `modulo usuarios`, `alcance sucursal` | Invariante: debe conservar `alcance sucursal` |
| `Jefe de Planta` | `modulo dashboard`, `modulo produccion`, `modulo inventario`, `modulo compras`, `ajustar inventario` | Perfil operativo |
| `Almacenero` | `modulo dashboard`, `modulo inventario`, `modulo compras`, `ajustar inventario` | Perfil operativo |
| `Cajero/Vendedor` | `modulo dashboard`, `modulo clientes`, `modulo ventas`, `registrar cobranzas` | Perfil operativo |
| `Repartidor` | `dashboard`, `delivery` | Sin administración de territorio ni usuarios |

- Los seeders usan **siembra inicial**: asignan los permisos canónicos solo cuando el rol no tiene ninguno. Los ajustes que haga el SuperAdmin desde la interfaz no se sobrescriben en la siguiente ejecución; `SuperAdmin` es la excepción y siempre conserva el catálogo completo.
- El **nombre visible** (`roles.nombre_visible`) permite renombrar lo que ve la empresa sin tocar la clave técnica que usan middleware, listas blancas y consultas.
- El índice de roles muestra un aviso de gobierno («El SuperAdmin administra los permisos») y las etiquetas activas del catálogo por rol, sin exponer claves internas. Muestra hasta cuatro etiquetas y un resumen «+N más».

### Seeders de la instalación

`DatabaseSeeder` ejecuta en este orden, porque cada paso referencia al anterior:

| # | Seeder | Qué deja listo |
|---|---|---|
| 1 | `EmpresaOperativaSeeder` | Empresa demo `aquacontrol` y catálogo técnico base (categorías de insumo y el bidón retornable de 20 L) **sin inventario fabricado** |
| 2 | `SedeSeeder` | Sucursal principal `PTAP-01` |
| 3 | `RoleSeeder` | Los siete roles de `SystemRoles` |
| 4 | `PermissionSeeder` | Permisos activos del catálogo central |
| 5 | `RolePermissionSeeder` | Permisos canónicos e idempotentes por rol |
| 6 | `AdminUserSeeder` | SuperAdmin principal |
| 7 | `SuperAdminSecundarioSeeder` | Segunda cuenta de plataforma |
| 8 | `AdministradorEmpresaSeeder` | Administrador de la empresa demo |
| 9 | `AdministradorSucursalSeeder` | Administrador de la sucursal principal |
| 10 | `OperadoresPlantaSeeder` | Jefe de Planta, Almacenero, Cajero/Vendedor y Repartidor |
| 11 | `ZonaRepartoSeeder` | Zona `ZONA-PTAP-01`, asignada como principal al repartidor |
| 12 | `ClienteSeeder` | Clientes de demostración |

- Todos los seeders de personal son **idempotentes por correo o usuario** y **no reinician contraseñas** ya cambiadas.
- El catálogo base se siembra con `asegurarCatalogoBase(incluirFondoEnvases: false)`: los registros de inventario nacen en la primera venta, compra o entrega, no con el sembrado.
- La presentación inicial de envase es **solo el bidón retornable de 20 L**; el 13 L se retiró del sembrado y de la migración base. En bases existentes, `2026_11_18_090000_retirar_presentacion_envase_13l.php` elimina la presentación 13 L solo si no tiene referencias, y otras presentaciones se agregan desde Almacén → Tipos de envase.
- `EmpresaActual::ejecutarComo()` garantiza que cada registro quede en la empresa correcta aunque el seeder se ejecute desde consola.

**Credenciales de demostración** (cada una se puede sobrescribir con la variable de entorno indicada):

| Cuenta | Usuario / correo | Contraseña | Variable |
|---|---|---|---|
| SuperAdmin principal | `Superadmin@admin.com` | `<definida en el entorno>` | `SEED_ADMIN_PASSWORD` |
| SuperAdmin secundario | `superadmin2@aquacontrol.local` | `<definida en el entorno>` | `SEED_SUPERADMIN_PASSWORD` |
| Administrador de empresa | `admin.empresa@aquacontrol.local` | `<definida en el entorno>` | `SEED_ADMIN_EMPRESA_PASSWORD` |
| Administrador de sucursal | `admin.sucursal@aquacontrol.local` | `<definida en el entorno>` | `SEED_ADMIN_SUCURSAL_PASSWORD` |
| Personal operativo | `jefe.planta@`, `almacen@`, `caja@`, `reparto@aquacontrol.local` | `<definida en el entorno>` | `SEED_PLANTA_PASSWORD` |

> Las credenciales son solo para desarrollo y demostración. En producción deben cambiarse o sembrarse con variables de entorno seguras.

### Seguridad de las cuentas de plataforma

- Crear otro SuperAdmin desde la interfaz exige **re-autenticación**: `CrearSuperAdminRequest` valida `current_password` además de usuario, correo, DNI únicos y `Password::defaults()` (mínimo 10 caracteres, mayúsculas, minúsculas y números). Un intento fallido no crea la cuenta ni deja auditoría.
- El alta, la desactivación y la reactivación se registran con `Actividad::registrarPlataforma()`: tipo `plataforma`, `empresa_id` y `sede_id` nulos, sujeto afectado y valores anteriores/nuevos.
- Un SuperAdmin **no puede desactivar su propia cuenta** y siempre debe quedar **al menos una persona activa** en el equipo de soporte.
- La creación de cuentas de plataforma por CLI y la doble aprobación/MFA quedan para una etapa posterior.
- **No se implementa «iniciar sesión como el cliente»**: es una decisión de producto para no exponer sesiones de terceros.

### Verificación

- Suite Laravel completa: **359 pruebas / 2.684 aserciones aprobadas** (`php artisan test --compact`).
- `tests/Feature/PlataformaModoTest.php`, `tests/Feature/SuperAdminSecurityTest.php` y `tests/Feature/DatabaseSeederTest.php`: **18 pruebas / 125 aserciones** para modo plataforma, re-autenticación, auditoría, jerarquía de seeders e idempotencia.
- `tests/Feature/RoleManagementGuardTest.php` y `tests/Feature/RolePermissionCatalogTest.php` cubren el aviso de gobierno y las etiquetas del índice de roles.
- `php artisan view:cache` correcto sobre todas las vistas.

### Puesta en marcha

```bash
# Base nueva de desarrollo (borra y vuelve a sembrar)
php artisan migrate:fresh --seed

# Base existente: agrega columnas de auditoría, nombre visible de roles
# y retira la presentación 13 L si no está en uso
php artisan migrate

# Verificación completa
php artisan test --compact
```

### Pendiente

- **Ejecutar `migrate:fresh --seed` en MySQL**: las pruebas corren sobre SQLite `:memory:`; la base real debe confirmarse en el navegador con los cuatro perfiles.
- **App móvil multiempresa**: Flutter aún no envía `X-Empresa`; no activar una segunda empresa hasta actualizarlo.
- **`sede_id` en inventario, compras, producción y ajustes** para habilitar esos módulos al Administrador de sucursal.
- **MFA / doble aprobación y alta por CLI** de SuperAdmins.

---

## 🔐 Multiempresa — Fase 2A: alcance operativo por sucursal (11 de noviembre de 2026)

### Objetivo y estado

La Fase 2A blinda los módulos operativos para que un usuario con alcance limitado solo vea y opere los datos de **su propia sucursal**. La restricción se implementó como un **permiso** (`alcance sucursal`), no por nombre de rol, para que la Fase 2B pueda asignarlo al futuro rol **Administrador de sucursal** sin tocar los controladores.

- **SuperAdmin** nunca queda restringido.
- **Administrador de empresa** no recibe el permiso y conserva la visión consolidada de todas las sedes.
- Los usuarios actuales no cambian de comportamiento mientras no tengan el permiso.

### Capa central: `SedeOperativaService`

| Método | Comportamiento |
|---|---|
| `limitadoASuSede($usuario)` | `true` solo si tiene el permiso `alcance sucursal` y no es SuperAdmin. |
| `sedeLimite($usuario)` | Sede activa del usuario, o `null` si no está limitado / no tiene sede activa. |
| `sedeFiltro($usuario)` | `null` = visión completa; id positivo = filtrar por esa sede; `-1` (`SEDE_SIN_ASIGNAR`) = limitado sin sede activa, no debe ver datos. |
| `aplicarAlcance($query, $usuario, $columna)` | Aplica el filtro de sede o fuerza conjunto vacío con `-1`. |
| `limitarSedes($query, $usuario)` | Reduce el catálogo de sedes a la propia. |
| `autorizarSedeDe($usuario, $sedeId)` | Lanza `AuthorizationException` si el registro es de otra sede o no tiene sede. |

### Módulos cubiertos

- **Pedidos y reparto:** listado, panel, conteos, resumen operativo, listas de sedes/repartidores, incidencias, mapa de rutas activas. Las acciones `actualizarCobertura`, `cancelar`, `verComprobantePago`, `confirmarComprobantePago` y `asignarLote` autorizan la sede del pedido y del repartidor. Un usuario limitado sin sede activa ve bandejas vacías y no puede asignar lotes.
- **Territorio (Empresa):** el listado de sedes/zonas se reduce a la sucursal propia; no puede crear sedes; ver/editar/activar sedes y zonas de otra sucursal responde `403`.
- **Clientes:** listado, ficha, edición, baja, direcciones, reenvío de activación y búsqueda API quedan filtrados por sede. Al crear/editar se fuerza la sede propia y se rechazan zonas de otra sucursal. Las direcciones nuevas o editadas también rechazan zonas ajenas.
- **Ventas / POS:** el formulario carga solo clientes, sedes y zonas de la sucursal. `store` rechaza clientes de otra sede y zonas ajenas, y el alta Express se crea forzada a la sede del operador. Los pedidos de reparto heredan la sede del cliente cuando la dirección no tiene zona clasificada.
- **Usuarios:** el directorio y las operaciones ya estaban acotados por sede; se mantiene y se cubre con pruebas.

### Decisiones operativas vigentes

1. El Administrador de sucursal **podrá crear usuarios** (Fase 2B), solo de su sede y solo con roles operativos.
2. **Podrá gestionar zonas de reparto** de su sede, no de otras.
3. Clientes y pedidos **sin sede** son invisibles para el Administrador de sucursal.
4. La auditoría registra solo **cambios**, no lecturas.

### Correcciones de integridad incluidas

- `ClasificacionTerritorialService::sincronizarLegacy()` ya no borra la sede del cliente cuando la dirección queda sin zona: conserva la sucursal ya asignada.
- `resolverDestinoPedido()` hereda la sede del cliente cuando no hay zona clasificada, para que el pedido no quede huérfano ni desaparezca del alcance de su sucursal.

### Verificación

- Nueva suite `tests/Feature/SedeScopeIsolationTest.php`: **11 pruebas y 142 aserciones**, con dos sucursales, operador limitado, administrador consolidado y caso de usuario limitado sin sede activa. Cubre pedidos, panel, acciones, mapa, territorio, clientes, direcciones, ventas/POS, incidencias, usuarios y el servicio central.
- Suite Laravel completa: **316 pruebas y 2.367 aserciones aprobadas**.
- `php -l` sin errores en los archivos modificados y `php artisan view:cache` correcto.
- Cambios del repositorio Laravel **sin commitear**.

### Pendiente

- **App móvil multiempresa:** Flutter aún no envía la cabecera `X-Empresa`. Con una sola empresa activa (`aquacontrol`) todo opera normal. **Regla vigente: no activar una segunda empresa hasta actualizar la app móvil.**
- Las fases 2B, 2C y 2D ya están implementadas y documentadas en las secciones siguientes.

---

## 🔐 Multiempresa — Fase 2B: rol Administrador de sucursal (13 de noviembre de 2026)

### Alcance

El **SuperAdmin** administra la plataforma y es el único que crea o asigna el rol **Administrador de empresa**. El **Administrador de empresa** opera su propia empresa, crea administradores de sucursal y personal operativo, y no puede crear pares de su mismo nivel ni roles de plataforma. El **Administrador de sucursal** solo administra usuarios y zonas de su sede, crea únicamente perfiles operativos y no puede cambiar de contexto.

### Implementación

- `AprovisionamientoEmpresaService::rolAdministradorSucursal()` crea el rol con `modulo dashboard`, `modulo clientes`, `modulo ventas`, `modulo delivery`, `modulo usuarios` y `alcance sucursal`. El seeder es idempotente: volver a ejecutarlo no duplica roles ni permisos.
- `UserController::nombresRolesAsignables()` centraliza la lista blanca:
  - SuperAdmin: todos los roles, salvo el rol de plataforma.
  - Administrador de empresa: `Administrador de sucursal`, `Jefe de Planta`, `Almacenero`, `Cajero/Vendedor`, `Repartidor`.
  - Administrador de sucursal: solo los cuatro perfiles operativos.
  - Cualquier otro actor conserva acceso de lectura al directorio si tiene `modulo usuarios`, pero la lista de asignables queda vacía y toda escritura responde `403`.
- Crear o editar con un rol fuera de la lista blanca responde `403` antes de tocar la base. También se valida la sede: un actor limitado no puede asignar usuarios a otra sucursal.
- El Administrador de sucursal no puede cambiar de sede (`contexto.sede.update` responde `403`). El Administrador de empresa sí puede alternar entre las sedes activas de su empresa.
- Una sede de otra empresa responde `403`, no `404`, para no revelar la existencia de registros ajenos.

### Verificación

- `tests/Feature/AdministradorSucursalTest.php`: **10 pruebas** con la matriz completa (creación permitida, escalada bloqueada, matrices de empresa/sucursal, contexto y aislamiento entre empresas).
- `tests/Feature/UserOperationalAssignmentTest.php` y `OperatingSiteContextTest` siguen en verde.

---

## 🗂️ Multiempresa — Fase 2C: auditoría por sede (13 de noviembre de 2026)

### Modelo de datos

La migración `2026_11_13_120000_add_sede_and_context_to_actividades_table.php` agrega a `actividades`:

| Columna | Uso |
|---|---|
| `sede_id` | Sucursal donde ocurrió el cambio. Índice compuesto con `created_at`. |
| `sujeto_type` / `sujeto_id` | Registro afectado. Índice compuesto. |
| `datos_anteriores` / `datos_nuevos` | Valores previos y nuevos en JSON. |

No se declara FK explícita para mantener compatibilidad al agregar columnas sobre SQLite; la integridad se conserva con el alcance global de empresa.

### Registro

`Actividad::registrar()` mantiene compatibilidad con las llamadas posicionales de cuatro argumentos y añade argumentos nombrados: `sedeId`, `sujetoType`, `sujetoId`, `anteriores`, `nuevos`. La sede se toma del contexto operativo de la petición y, si no existe, de la sede base del actor.

Se auditan, entre otros: alta/edición/estado de usuarios, cambio y restablecimiento de sede operativa, alta/edición/estado de sedes y zonas, ventas y anulaciones, apertura/cierre de caja, creación/cancelación de pedidos, verificación/descarte de comprobantes, asignación e inicio de lotes, incidencias y avance de pedidos.

### Pantalla

- Ruta `GET /actividades` (`actividades.index`) protegida con `permission:modulo usuarios`.
- `ActividadController@index` limita por `SedeOperativaService::sedeFiltro()`: un Administrador de sucursal nunca ve otra sede ni eventos sin sede, aunque manipule el filtro; el Administrador de empresa ve todas las sedes de su empresa y puede filtrar una.
- Vista `resources/views/actividades/index.blade.php` con filtros por sede, tipo, rango de fechas y texto, y columnas de actor, sede y valores anteriores/nuevos.
- El registro es solo de cambios, no de lecturas.

### Verificación

- `tests/Feature/AuditoriaSedeTest.php`: **5 pruebas / 32 aserciones** para aislamiento por sede, visión consolidada, exclusión de otra empresa, valores de usuario y cambios de sucursal.

---

## 🧭 Multiempresa — Fase 2D: menús y vistas por perfil (13 de noviembre de 2026)

### Ajustes

- `User::puedeAdministrarTerritorio()` concentra la regla de acceso a sucursales y zonas:
  - SuperAdmin, Administrador de empresa (`modulo empresa`) y administradores con `modulo usuarios` pueden administrar.
  - Los perfiles de reparto con supervisión (`modulo delivery`) conservan el acceso heredado.
  - El **Repartidor operativo** queda excluido.
- El sidebar muestra **Sucursales y zonas** al Administrador de sucursal, aunque no tenga `modulo empresa`; “Empresa” y “Apariencia” siguen ocultos para él.
- El enlace “Sucursales y zonas” del centro de reparto se oculta al Repartidor.
- En las vistas de territorio, los enlaces “Empresa”, “Medios de cobro” y “+ Nueva sucursal” se muestran solo a quien puede usarlos. El administrador de sucursal no ve el alta de sucursales porque el backend también la bloquea.
- Todos los endpoints de `EmpresaTerritorioController` verifican la capacidad antes de resolver la sede; un Repartidor recibe `403` incluso entrando por URL directa.
- El panel ahora filtra indicadores comerciales por sede (ventas, clientes, pedidos, cartera y actividades) y conserva catálogo, inventario y producción como datos corporativos.

### Verificación

- `tests/Feature/NavegacionPorPerfilTest.php`: **2 pruebas** para Administrador de sucursal y Repartidor.
- `tests/Feature/SedeScopeIsolationTest.php` incorpora el caso de indicadores del panel y el gráfico mensual.
- `tests/Feature/OperationalVisualContextTest.php` refleja que un perfil sin `modulo empresa` no ve el enlace a datos de la empresa.
- `php artisan view:cache` correcto.
- Suite Laravel completa: **334 pruebas / 2.468 aserciones aprobadas**.

### Pendiente de esta fase

- **Migración en la base real:** ejecutar `php artisan migrate` para agregar las columnas de auditoría a `actividades` en MySQL. En pruebas (SQLite en memoria) ya corre automáticamente.
- **Verificación manual en navegador** de los cuatro perfiles (SuperAdmin, Administrador de empresa, Administrador de sucursal y Personal operativo). La cobertura automatizada existe, pero conviene confirmar visualmente menús y acciones con datos reales.
- **App móvil multiempresa:** sigue pendiente el envío de `X-Empresa` desde Flutter.

---

## 🔐 Seguridad — Fase 2E: endurecimiento del módulo de roles (13 de noviembre de 2026)

### Objetivo

Dejar el módulo **Roles y permisos** listo para producción: evitar que un cambio accidental rompa las reglas de acceso del sistema y garantizar trazabilidad completa de cada alta, edición y cambio de estado.

### Implementación

- `app/Support/SystemRoles.php` es el catálogo central de los roles que el sistema consume por nombre: `SuperAdmin`, `Administrador de empresa`, `Administrador de sucursal`, `Jefe de Planta`, `Almacenero`, `Cajero/Vendedor` y `Repartidor`. Incluye etiqueta, descripción, alcance y quién puede asignarlos.
- **Nombre visible separado de la clave interna:** la migración `2026_11_13_130000_add_nombre_visible_to_roles_table.php` agrega `roles.nombre_visible`. El SuperAdmin puede cambiar el nombre que ve la empresa (`Jefe de Planta` → `Supervisor de Planta`) sin tocar la clave técnica que usan middleware, listas blancas, seeders y consultas.
- **SuperAdmin (equipo desarrollador) administra los permisos** de todos los roles del sistema. También edita el nombre visible. La clave interna y el estado siguen bloqueados porque el código depende de ellos. El único rol de solo lectura total es `SuperAdmin`, para evitar dejar la plataforma sin administración.
- Los roles del sistema no se pueden renombrar técnicamente ni deshabilitar (`destroy` responde `403`). Los roles personalizados se crean, renombran y editan por completo.
- **Invariantes de seguridad:** el Administrador de sucursal debe conservar `alcance sucursal`; el Administrador de empresa no puede recibirlo; el Repartidor debe conservar `modulo delivery`. Un intento de romperlos se rechaza con validación.
- Crear un rol con un nombre técnico reservado se rechaza con un error de validación claro.
- El permiso `modulo roles` aparece deshabilitado y marcado «Solo SuperAdmin» en el selector. Enviarlo por petición manipulada también se rechaza: nunca otorga acceso a un rol personalizado.
- **Semántica segura de deshabilitación:** un rol con usuarios activos no se puede deshabilitar. Primero deben reasignarse; así se evita la falsa sensación de que el acceso quedó revocado.
- **Auditoría completa:** `store`, `update` y `destroy` registran el rol afectado (`sujeto_type`/`sujeto_id`) y los valores anteriores y nuevos de clave, nombre visible, estado y permisos. Solo se registra si hubo cambios reales.
- **Seeders con siembra inicial:** `RolePermissionSeeder` y `AprovisionamientoEmpresaService` asignan los permisos canónicos solo cuando el rol no tiene ninguno. Así los ajustes hechos por el SuperAdmin desde la interfaz no se sobrescriben en la siguiente ejecución. `SuperAdmin` sí se sincroniza siempre con todo el catálogo.
- Los formularios de usuarios y el directorio muestran el **nombre visible** del rol, manteniendo la clave interna para validaciones y asignaciones.
- La vista de detalle muestra tipo, alcance, quién puede asignar el rol y la lista de usuarios activos con su sede y empresa.
- Las vistas muestran mensajes de éxito, error y advertencia; antes los `with('success')` del controlador no se veían.
- Advertencias de configuración: `alcance sucursal` sin módulos operativos, combinado con `modulo empresa`, o sin sede asignada.

### Verificación

- `tests/Feature/RoleManagementGuardTest.php`: **10 pruebas** para catálogo sincronizado, rol raíz protegido, claves y estados bloqueados, edición de permisos, nombre visible, persistencia tras re-sembrar, invariantes de alcance, nombres reservados, permiso de roles, auditoría, deshabilitación con usuarios y visibilidad de usuarios.
- `tests/Feature/RolePermissionCatalogTest.php` continúa en verde sin cambios funcionales.
- Suite Laravel completa: **344 pruebas / 2.576 aserciones aprobadas**.
- `php artisan view:cache` correcto.

### Criterio de producción

- El módulo solo es accesible con el doble candado `permission:modulo roles` + `role:SuperAdmin`; el Administrador de empresa y el de sucursal no entran.
- El SuperAdmin puede ajustar permisos y nombre visible de los roles del sistema sin tocar su clave interna ni su estado.
- El rol `SuperAdmin` es de solo lectura y siempre conserva todo el catálogo.
- Un rol personalizado solo lo asigna el SuperAdmin, evitando escaladas desde administradores de empresa o sucursal.
- Todo cambio queda auditado con valores previos y nuevos.

---

## 📋 Descripción General

Sistema web de gestión empresarial (ERP) diseñado para una **planta embotelladora de agua**, que integra todas las operaciones del negocio:

- **Comercial:** punto de venta, cobranzas, clientes con direcciones y zonas, y reparto con planificación por lotes.
- **Operaciones:** abastecimiento, proveedores, insumos, inventario y kardex, producción por recetas, mermas e incidencias.
- **Administración:** tarifas, datos fiscales, sucursales y zonas, usuarios, roles y auditoría por sede.
- **Plataforma:** alta y soporte de empresas, equipo de SuperAdmins y personalización de marca por empresa y sucursal.
- **App móvil:** catálogo, pedidos, comprobantes y reparto para clientes y repartidores.

### Modelo de acceso y multiempresa

- **Multiempresa por `empresa_id`:** cada registro operativo pertenece a una empresa y las consultas se filtran con el contexto de `EmpresaActual`.
- **Sucursales por `sede_id`:** la operación diaria se acota a una sede; el permiso `alcance sucursal` restringe datos y acciones a la sede del usuario.
- **Personal de plataforma sin empresa ni sede:** los SuperAdmins administran todas las empresas y pueden entrar en modo soporte a cualquiera sin pertenecer a ella.
- **Roles centralizados en `SystemRoles`:** siete perfiles con permisos canónicos, nombre visible editable y clave interna protegida.
- **Auditoría transversal:** `actividades` registra cambios con empresa, sede, actor, sujeto y valores anteriores/nuevos; los eventos de plataforma se guardan sin empresa ni sede.
- **Aislamiento de pruebas:** la suite usa SQLite en memoria y la base de desarrollo es MySQL.
- **Vigencia (18/11/2026):** el criterio histórico de «SuperAdmin con sede habitual» queda reemplazado. Las cuentas de plataforma no tienen empresa ni sede y operan cualquier sucursal activa mediante su alcance global; la sección de noviembre de 2026 al inicio del documento prevalece sobre los apartados anteriores.

## Reparto — lote acumulativo por capacidad (30 de octubre de 2026)

### Regla operativa vigente

Un repartidor **puede recibir pedidos** si está activo, tiene el rol Repartidor, su interruptor manual `disponible_reparto` está encendido, **no inició ruta** y **le queda cupo** en su vehículo. La capacidad se mide en **unidades de producto** (`SUM(pedido_detalles.cantidad)`), no en cantidad de pedidos.

| Estado | Cálculo | ¿Recibe pedidos? | ¿Puede iniciar ruta? |
|---|---|---|---|
| **Libre** | Sin lote activo | Sí | — |
| **Preparando lote (X/Y)** | Lote `asignado` con cupo | Sí, se agregan al mismo lote | Sí |
| **Lote lleno (Y/Y)** | Lote `asignado` sin cupo | No | Sí |
| **En ruta** | Lote `en_ruta` | No | Ya inició |
| **No disponible** | Interruptor manual apagado o usuario inactivo | No | — |

### Implementación

- **Modelo (`User`)**: `scopeDisponiblesParaReparto()` excluye únicamente lotes `en_ruta`. `lotePendiente()` devuelve el lote `asignado`; `loteEnRuta()` el lote en curso. `unidadesEnLotePendiente()` suma las cantidades de las entregas del lote preparado, `cupoRestante()` calcula el saldo y `estadoReparto()` devuelve `libre`, `preparando`, `lleno`, `en_ruta` o `no_disponible`. Si `capacidad_vehiculo_unidades` es `null`, no hay límite y solo la ruta bloquea.
- **Servicio (`DeliveryService::asignarLote`)**: bloquea al repartidor con `lockForUpdate`, busca un lote `asignado` o `en_ruta`, rechaza si ya está en ruta, suma las unidades previas y las nuevas, y valida el cupo acumulado antes de insertar. Si no existe lote, lo crea; si existe, agrega las entregas al mismo lote y conserva la placa. Registra actividad distinguiendo lote nuevo de pedidos agregados y expone `ultimaAsignacion()` para que el panel explique el resultado.
- **Planificación (`PlanificacionRepartoService`)**: `sugerencias()` y `resumen()` reciben `$unidadesComprometidas`; la sugerencia solo preselecciona pedidos que caben en el cupo restante. El resumen devuelve `unidades_comprometidas`, `capacidad` y `cupo_restante`.
- **Panel**: `PedidoController@index` carga `lotePendiente.entregas.pedido.detalles` y `loteEnRuta`, calcula las unidades comprometidas y filtra `repartidoresDisponibles` por cupo. Las tarjetas del planificador muestran el estado real y el avance `X/Y`; el botón cambia a **Agregar al lote** y el resumen de la propuesta suma las unidades ya comprometidas. El KPI `repartidores_disponibles` cuenta solo a quienes pueden recibir.
- **API móvil**: `GET /api/repartidor/resumen` añade `estado_operativo` (`en_ruta`, `con_lote`, `disponible`, `no_disponible`), `estado_reparto`, `unidades_en_lote` y `cupo_restante`; `GET /api/repartidor/lotes` añade `unidades` y `capacidad`. La tarjeta del lote en Flutter muestra `X/Y unidades`, **LOTE LLENO** y el aviso de cupo restante. El contrato anterior se conserva para versiones móviles previas.
- **Cierre del lote**: al iniciar ruta desde la app el lote pasa a `en_ruta` y el repartidor deja de ser elegible. Al completarse todas las entregas el lote se cierra y recupera su cupo para el siguiente lote.
- **Diagrama**: `docs/diagramas/diagrama-flujo-reparto-aquavida.html` (versión navegable con la explicación de cambios), `docs/diagramas/diagrama-flujo-reparto-aquavida.svg` (vectorial) y `docs/diagramas/diagrama-flujo-reparto-aquavida.png` (imagen). Mantiene los 4 carriles originales, incluye inicio/fin, simbología y las decisiones de pago, stock, clasificación territorial y reparto; marca con números los 5 puntos actualizados de capacidad, lote e inicio de ruta.

### Verificación

- Nuevas pruebas en `DeliveryTerritoryTest`: agregar pedidos al mismo lote, validar cupo acumulado, bloquear al iniciar ruta y descontar unidades comprometidas en la sugerencia.
- Suite backend completa: **259 pruebas aprobadas, 0 fallos**. Flutter: `flutter analyze` sin incidencias y **51 pruebas aprobadas**.

## Medios de cobro digitales y evidencia de pago — Etapas 1 a 4 completadas el 21 de octubre de 2026

### Fuente única de datos comerciales

- El módulo **Empresa** concentra la configuración de Yape, Plin y Transferencia bancaria. No se duplica en Tarifas ni en Reparto, porque esos módulos consumen la información comercial ya aprobada.
- `medios_pago_empresa` conserva titular, número móvil, banco, cuenta, CCI, QR e indicaciones; la tabla se relaciona con `empresas` y opcionalmente con `sedes` para habilitar configuraciones particulares en una operación multisede.
- La configuración general es el valor por defecto; una configuración activa de sede prevalece para ese medio cuando el negocio utilice cuentas o QR distintos. Los medios sin configuración propia conservan el valor general.

### Seguridad y límites de esta etapa

- Los QR se guardan en `storage/app/private/medios-cobro/qr` y no se exponen como archivos públicos. El panel los sirve mediante una ruta autenticada protegida con `modulo empresa`.
- Activar Yape o Plin exige titular y número asociado. Activar transferencia exige titular, banco y al menos cuenta o CCI. No se permite configurar sedes inactivas.
- La configuración no altera caja, reservas, ventas ni comprobantes internos. El checkout ya utiliza estos datos y captura evidencia; la confirmación administrativa y su regla de asignación a lote pertenecen a la siguiente etapa.

### Verificación aplicada

- La migración `2026_10_21_120000_create_medios_pago_empresa_table.php` fue aplicada en MySQL sin reiniciar ni eliminar información existente.
- Se verificaron rutas web, compilación de vistas Blade y sintaxis PHP. Las pruebas dirigidas quedaron incorporadas para configuración general, QR protegido y configuración por sede.

### API móvil de medios disponibles — Etapa 2

- `GET /api/medios-cobro?direccion_id={id}` está protegido por Sanctum y el rol Cliente. Devuelve solo configuraciones digitales activas y los datos necesarios para que Flutter los muestre: titular, número asociado, banco, cuenta, CCI, indicaciones y URL autenticada del QR.
- Cuando el cliente proporciona una dirección propia y activa, Laravel deriva la sede desde esa dirección y aplica primero el medio configurado para esa sede; si no existe una configuración propia, usa la general de Empresa. Sin dirección, se usa la configuración general.
- `GET /api/medios-cobro/{medioPago}/qr` conserva el QR en almacenamiento privado. La descarga exige token, propiedad de la dirección indicada y que el medio forme parte del resultado autorizado; no expone datos de otra sede ni de otro cliente.
- Consultar esta ruta no cambia la creación de pedidos ni declara pagado ningún pedido. La interfaz Flutter la consume desde la Etapa 3 y utiliza su resultado para validar el medio enviado en la Etapa 4.

### Flutter — presentación de medios de pago — Etapa 3

- Al elegir una dirección, `OrdersView` obtiene los medios configurados para su sede y presenta solo las opciones digitales habilitadas. Efectivo continúa disponible como alternativa sin configuración bancaria.
- La tarjeta del medio muestra titular, número móvil, banco, cuenta o CCI, indicaciones y botones para copiar los datos. El código QR se solicita como bytes al endpoint autenticado, por lo que no queda expuesto mediante `Image.network` ni `/storage`.
- Si el servidor no retorna una configuración digital válida, la app no permite seleccionar Yape, Plin ni Transferencia. Esta es una protección de experiencia; Laravel conserva la validación final al crear el pedido.
- La pantalla mantiene el campo de número de operación para el contrato actual. La captura y revisión se detallan en la etapa siguiente; ningún medio digital se considera pagado por el solo hecho de mostrar estos datos.

### Evidencia de pago móvil — Etapa 4

- Para Yape, Plin y Transferencia, Flutter exige referencia y captura de pago (JPG, PNG o WebP, máximo 5 MB); permite usar cámara o galería y previsualizar la evidencia antes de confirmar. Efectivo no acepta esos campos.
- La app transmite el pedido como `multipart/form-data` únicamente cuando hay evidencia. Laravel mantiene JSON para efectivo, valida ambos contratos y almacena las capturas en `storage/app/private/comprobantes-pago`, fuera de `public/storage`.
- `pedidos` incorpora `comprobante_pago_path`, `estado_verificacion_pago`, fecha de carga, fecha/usuario de revisión y observación. Todo pago digital móvil queda en `pendiente / PENDIENTE_REVISION`; no genera una confirmación automática, venta, caja ni comprobante final.
- Antes de almacenar la evidencia, Laravel vuelve a resolver los medios activos para la sede de la dirección. Por tanto, una app desactualizada o una llamada directa no puede enviar un medio que Empresa haya deshabilitado.
- La migración incremental `2026_10_21_140000_add_payment_evidence_to_pedidos_table.php` fue aplicada en MySQL como lote 23. La prueba Laravel dirigida aprobó 3 pruebas / 18 aserciones y Flutter finalizó con análisis limpio y 51 pruebas aprobadas.

### Revisión administrativa y bloqueo de planificación — Etapa 5

- En **Reparto → Pendientes**, los pedidos digitales pendientes se distinguen con una marca violeta y el botón **Ver comprobante**. El visor se entrega por una ruta web autenticada con `modulo delivery`; usa disco privado, no publica la captura en `/storage` y responde con caché privada/no almacenada.
- El encargado contrasta la captura y el número de operación y presiona **Confirmar comprobante**. `VerificacionPagoPedidoService` bloquea el pedido, verifica que la evidencia exista, registra fecha y usuario responsable, cambia el estado a `VERIFICADO` y el pago a `pagado`; no crea venta, no descuenta stock y no altera el ciclo de entrega.
- Mientras el estado sea `PENDIENTE_REVISION` u `OBSERVADO`, `DeliveryService` impide crear un lote incluso si se envía una solicitud directa. El planificador excluye esos pedidos de la sugerencia automática; por tanto, solo quedan preseleccionados destinos compatibles, válidos y con pago verificado cuando corresponde.
- El resumen operativo incorpora **Pagos por verificar**, el panel de lote añade su contador y el filtro **Pagos por verificar** permite revisar estos casos antes de asignar. Si el pago no es válido, el pedido conserva la acción **Descartar** con motivo obligatorio, que libera su reserva según el flujo existente.
- Verificación final: el recorrido pedido digital → voucher privado → bloqueo de lote → confirmación auditada → asignación fue cubierto junto con regresión territorial y operativa: 32 pruebas / 360 aserciones aprobadas.

### Alcance vigente: una sola configuración para toda la empresa — 29 de octubre de 2026

- La operación actual usa **una única configuración de medios de cobro** (alcance `GENERAL`). El panel de Empresa ya no ofrece selector de sede: guarda siempre en el alcance general con `sede_id = null`, aunque la petición incluya una sede.
- `MediosCobroDisponiblesService` resuelve exclusivamente medios generales activos. La sede de la dirección se conserva en la respuesta como contexto del destino, pero **no filtra ni reemplaza** medios.
- Se corrigió la fusión de configuraciones: `merge()` sobre una colección Eloquent fusiona por clave primaria, no por tipo, y devolvía el medio general junto con el de la sede. La API ahora entrega una sola entrada por medio, sin duplicados.
- El contrato móvil se mantiene (`data.sede`, `data.medios`, `qr_url`) y el QR continúa en almacenamiento privado, servido solo para medios resueltos del cliente.
- La columna `sede_id` y el alcance `SEDE:{id}` permanecen en `medios_pago_empresa` para una etapa futura. Si más adelante cada local necesita cuentas distintas, se habilitará la precedencia por sede corrigiendo la fusión y la semántica de desactivación.
- La app Flutter (`C:\appMovil_project`) ya consume el contrato general: consulta `GET /api/medios-cobro` con `direccion_id`, refresca al cambiar de dirección, muestra los datos y descarga el QR con el token del cliente. Se ajustaron los textos del checkout a la configuración general y se agregó una validación previa al envío para rechazar un medio que el panel haya deshabilitado. `flutter analyze` sin incidencias y **51 pruebas** aprobadas.
- Verificación en runtime sobre el servidor real: con `direccion_id=1` (sede 2) y `direccion_id=6` (sin sede) la API devolvió los mismos `YAPE` y `PLIN` generales; el QR respondió `200 image/jpeg` con token y `401` sin token.
- Verificación: `EmpresaMediosCobroTest` y `MediosCobroApiTest` aprobaron **6 pruebas y 33 aserciones**; la regresión de pagos móviles, flujo operativo, cancelación y marca de empresa aprobó **19 pruebas y 260 aserciones**; la suite completa quedó en **255 pruebas y 1913 aserciones aprobadas**; Vite y vistas Blade compilados.

## Reparto — centro de asignación por repartidor (27 de octubre de 2026)

### Una sola pantalla para asignar rápido

- **Pendientes** es el centro de asignación: el resumen general funciona como navegación por bandejas y cada tarjeta cambia la vista sin abandonar la pantalla. **Descartados** abre la bandeja de cancelados y conserva su auditoría.
- El resumen se rediseñó como tarjetas `rounded-xl` con separación, borde suave, hover elevado e iconos de 7×7. La bandeja activa ya no se pinta en negro: usa un tinte suave con anillo del color de cada bandeja —ámbar, violeta, sky, emerald, rose o slate— e icono relleno, por lo que la selección se distingue sin resultar brusca.
- **Atención** resume en una tarjeta degradada ámbar los pedidos con revisión territorial y los pagos por verificar. **Ver mapa** queda como píldora blanca con borde sky, sin superponerse al detalle de la tarjeta.

### Orden de la bandeja al elegir repartidor

1. **Pagos por verificar** primero, porque un comprobante pendiente bloquea la asignación del lote.
2. **Zonas configuradas del repartidor** —principal y apoyo— agrupadas por zona y preseleccionadas según la capacidad del vehículo.
3. **Sin clasificar** al final, para que el administrador confirme la zona o descarte el pedido por fraude.
4. Los pedidos de la **misma sede fuera de cobertura** y de **otra sede** no se listan en esta vista; siguen disponibles al navegar sin repartidor o con otros filtros.

- Al elegir repartidor se fuerza `origen=todos`, porque su zona puede contener pedidos POS que también deben entrar al lote. El filtro App/POS se recalcula y descarta selecciones que dejan de ser visibles.
- Confirmar el comprobante desde el visor privado deja el pedido en la bandeja como compatible y seleccionado por la propuesta automática; el bloqueo de lote se mantiene en `DeliveryService` mientras la verificación siga pendiente.
- Sin repartidor seleccionado, la bandeja conserva la agrupación territorial completa por zona, de modo que el operador puede revisar la carga antes de decidir a quién asignarla.

### Alcance y verificación

- El cambio es exclusivamente de vistas: `pedidos/index.blade.php`, `pedidos/partials/resumen-general-peiddos.blade.php`, `pedidos/partials/planificador-pendientes.blade.php` y `pedidos/partials/tarjeta-asignacion.blade.php`. No se modificaron controladores, rutas, servicios ni reglas de negocio.
- `DeliveryTerritoryTest` aprobó **21 pruebas y 172 aserciones**; la regresión de delivery, pagos, POS y cancelación aprobó **33 pruebas y 281 aserciones**.
- Vistas Blade compiladas y `npm run build` correctos. La prueba `OperationalVisualContextTest` mantiene un fallo previo por el texto «Configurar sedes y zonas», que no existe en las vistas y no guarda relación con este rediseño.

## Catálogo móvil y disponibilidad real de productos — completado el 9 de octubre de 2026

### Contrato único Laravel → Flutter

- `GET /api/catalogo` publica la disponibilidad neta calculada como stock físico en racks menos reservas activas. También conserva `stock_fisico`, `stock_reservado` y `stock_minimo` para el contrato interno, sin presentar esos detalles administrativos al cliente.
- Laravel continúa siendo la autoridad de inventario, precios y publicación. Flutter no calcula disponibilidad a partir de valores históricos ni confirma pedidos únicamente con el estado local del carrito.
- El carrito móvil conserva una fotografía de disponibilidad por producto y actualiza sus límites cuando recibe un catálogo más reciente.

### Experiencia de catálogo y carrito

- Las tarjetas muestran estados comprensibles: **Disponible**, **Solo quedan N** o **Agotado temporalmente**.
- No se puede agregar ni incrementar una cantidad por encima de la disponibilidad conocida. El mismo límite se aplica en catálogo, carrito y confirmación.
- El catálogo se actualiza al iniciar la app, volver del segundo plano, abrir el carrito, entrar al checkout y ejecutar la actualización manual. Las solicitudes simultáneas se deduplican para evitar respuestas superpuestas.
- Antes de enviar, Flutter vuelve a consultar disponibilidad. Si cambió, reduce cantidades, retira productos agotados o no publicados, recalcula totales y presenta un único resumen de cambios para revisión; no envía silenciosamente un pedido distinto.

### Concurrencia y autoridad transaccional

- La revalidación móvil mejora la experiencia, pero no sustituye el bloqueo transaccional del servidor. `StockDisponibleService` valida nuevamente dentro del proceso de creación.
- `StockInsuficienteException` permite que `PedidoController` responda con `code: STOCK_INSUFICIENTE` y la disponibilidad vigente cuando otra operación consumió stock entre la consulta y el envío.
- Flutter reconoce ese código, refresca el catálogo y reconcilia automáticamente el carrito. El usuario revisa el resultado antes de intentar confirmar otra vez.
- Esta solución evita cantidades negativas, pedidos parcialmente alterados, mensajes genéricos y dobles diálogos, sin exponer movimientos internos de racks o reservas.

### Verificación

- Flutter: análisis estático limpio y **49 pruebas aprobadas**.
- Laravel: prueba dirigida de integridad aprobada con **17 aserciones** y validación sintáctica PHP sin errores en los archivos modificados.

## Estado documental consolidado — corte del 9 de octubre de 2026

Este documento y `CHANGELOG.md` cubren el avance coordinado de los siguientes componentes:

| Componente | Alcance vigente documentado |
|---|---|
| Laravel web y backend | Usuarios, roles y permisos; sedes y zonas; clientes y direcciones; tarifas; catálogo y recetas; productos terminados; proveedores, insumos, compras e inventario/Kardex; producción y mermas; POS, caja, cobranzas y documentos internos; pedidos, lotes, incidencias, planificación y mapa de reparto. |
| Flutter cliente | Registro en dos etapas, autenticación y recuperación, Mi cuenta, múltiples direcciones, zona opcional, captura GPS o mapa, catálogo/tarifas, disponibilidad, carrito, checkout, pedidos, tracking, comprobantes e integración con Laravel. |
| Flutter repartidor | Perfil operativo, lotes, inicio de ruta, ubicación periódica mientras la app está en uso, entregas, incidencias, historial, llamada, WhatsApp y navegación externa hacia el destino. |
| Firebase | Firestore funciona como proyección de tracking y Firebase Cloud Messaging como canal de notificaciones. Laravel sigue siendo la fuente de verdad y utiliza Outbox/colas para publicar sin alterar la transacción comercial. |
| MySQL | Base operativa local del sistema. La consulta `migrate:status` del 9 de octubre confirma todas las migraciones aplicadas hasta `2026_10_09_150000_add_zone_distance_to_delivery_destinations` (lote 21). |
| SQLite | Motor aislado de pruebas automatizadas Laravel. No sustituye MySQL en operación ni se conecta directamente con Firebase. |
| Integraciones futuras | Boleta/factura electrónica y navegación embebida o rastreo GPS comercial permanecen preparadas o delimitadas, pero no se documentan como servicios productivos ya activados. |

Los apartados con fechas anteriores conservan la evolución histórica. Ante una diferencia, prevalecen este estado consolidado y las secciones de implementación más recientes.

## Operación territorial por sedes — Paso 1 (3 de octubre de 2026)

### Modelo territorial consolidado

- `sedes` es el catálogo territorial único. Una sola sede activa mantiene la condición `es_principal`; no se crean catálogos paralelos en Caja, Usuarios ni Reparto.
- `users.sede_id` representa la sede operativa base de cualquier usuario interno. Ser SuperAdmin concede alcance global, pero no elimina su sede base para operaciones cotidianas.
- Un usuario sin sede es un registro pendiente de configuración; esta condición es distinta del alcance global y puede consultarse explícitamente.
- `Sede::usuarios()` incluye a todo el personal asignado. `Sede::repartidores()` incluye exclusivamente usuarios con rol `Repartidor`, evitando inflar los indicadores logísticos con vendedores, administradores o almaceneros.
- Sedes y zonas continúan administrándose en `Reparto → Configuración logística`; los módulos siguientes consumirán la misma información territorial.
- Una sede con usuarios internos activos no puede desactivarse. Esta protección complementa las restricciones existentes por zonas, pedidos y rutas.

### Puesta en marcha aplicada

- La migración incremental `2026_10_03_090000_consolidate_primary_operational_site.php` normaliza una única sede principal activa y asigna los usuarios existentes a ella.
- En la base de trabajo, los seis usuarios existentes quedaron asociados a `Planta AquaVida – San Jacinto`; no se eliminaron ni recrearon registros.
- La migración no inventa una sede cuando el catálogo está vacío. En una instalación nueva, la primera sede se seguirá creando desde la configuración logística.
- La reversión no borra asignaciones territoriales, porque hacerlo destruiría información operativa incorporada después del despliegue.

### Paso 2 — Usuarios vinculados a su sede operativa

- Crear y Editar usuario exigen una sede activa para cualquier rol interno. La sede aparece en una sección permanente de **Asignación operativa** y la sede principal se propone inicialmente al crear una cuenta.
- SuperAdmin conserva alcance global, pero mantiene una sede habitual para las operaciones que requieren contexto territorial.
- El bloque **Configuración logística del repartidor** continúa oculto y deshabilitado hasta elegir el rol Repartidor. Solo entonces se solicitan zona principal, zonas de apoyo, disponibilidad, vehículo y capacidad aproximada.
- Cambiar de Repartidor a otro rol conserva su sede operativa y limpia zonas, vehículo, capacidad y disponibilidad de reparto, evitando datos residuales.
- Todos los datos recibidos son validados en backend: no se aceptan sedes inactivas, zonas inactivas, una zona principal fuera de la cobertura ni zonas pertenecientes a otra sede.
- Un repartidor con lote `asignado` o `en_ruta` no puede cambiar de sede, perder el rol Repartidor ni ser deshabilitado. Al completar la ruta, esos cambios vuelven a estar disponibles.
- Las actualizaciones y cambios de estado generan actividad con rol, sede, estado y usuario responsable, sin registrar contraseñas.

### Paso 3 — Contexto central de sede operativa

- `SedeOperativaService` es la fuente única para resolver y autorizar la sede de una operación. Los controladores siguientes no deben leer directamente `users.sede_id` ni confiar en un `sede_id` enviado por formularios.
- Para un usuario interno o repartidor se resuelve exclusivamente su sede base activa. Un valor de sesión manipulado es eliminado e ignorado.
- SuperAdmin puede seleccionar temporalmente otra sede activa para su sesión y restablecer posteriormente su sede habitual. Esta selección no modifica `users.sede_id`.
- Los endpoints `PATCH /contexto-operativo/sede` y `DELETE /contexto-operativo/sede` están protegidos en backend, validan el estado de la sede y auditan selección/restablecimiento.
- `ResolveSedeOperativa` carga el contexto en cada petición web autenticada sin bloquear todavía los módulos heredados. La sede queda disponible como atributo de la petición y para los layouts.
- `EnsureSedeOperativa` queda preparado como barrera reutilizable para rutas que, en los siguientes pasos, deban impedir operaciones sin sede activa.
- `puedeOperarEn` y `autorizarOperacion` aplican la regla territorial: usuarios ordinarios solo en su sede; SuperAdmin en cualquier sede activa; ninguna cuenta puede operar sobre una sede inactiva.
- La resolución se limita a `App\Models\User`; una sesión autenticada mediante el modelo Cliente no recibe capacidades administrativas territoriales.

### Paso 4 — Caja compartida por sede y turno

- Cada `cierre_cajas` conserva `user_id` como responsable de apertura e incorpora `sede_id` y `cerrado_por_user_id`. De esta manera abrir, operar y cerrar son responsabilidades independientes y auditables.
- Una sede solo puede mantener una caja abierta al mismo tiempo. La apertura bloquea transaccionalmente la fila de la sede y vuelve a comprobar el estado antes de crear el turno, evitando aperturas concurrentes duplicadas.
- Cualquier usuario autorizado de la misma sede consulta la misma caja y puede ejecutar el cierre; una cuenta de otra sede no puede previsualizar ni cerrar esa caja.
- Sedes diferentes pueden trabajar con cajas abiertas independientes y sus historiales, resúmenes y PDF diarios se consolidan dentro del contexto territorial correspondiente.
- La vista de Ventas y caja informa sede, turno, quién abrió y la condición **Compartida por sede**. Los historiales y PDF muestran sede, responsable de apertura y responsable de cierre.
- Una cuenta sin sede activa recibe un bloqueo explícito al intentar abrir, consultar o cerrar caja.
- La migración incremental `2026_10_03_120000_scope_cash_registers_by_operational_site.php` vinculó los cierres históricos con la sede del responsable. Para cierres anteriores sin actor de cierre separado se conservó al responsable histórico como mejor evidencia disponible.
- Compatibilidad: si código anterior crea un cierre sin `sede_id`, el modelo intenta derivarlo de la sede del responsable de apertura; las nuevas aperturas oficiales siempre escriben la sede explícitamente.

### Aplicación en la base de trabajo

- Los 5 cierres históricos y la caja actualmente abierta quedaron vinculados a `Planta AquaVida – San Jacinto`.
- La caja abierta mantiene a `Administrador` como responsable de apertura y continúa abierta; no se cerró ni se recalcularon importes durante la migración.

### Paso 5 — Consumidores financieros vinculados a la caja territorial

- `CierreCajaService::resolverCajaParaOperacion()` es la única resolución oficial para operaciones cobradas: recibe una sede explícita, autoriza al responsable y bloquea la caja abierta de ese establecimiento dentro de la transacción.
- El POS de recojo en planta usa la sede operativa de la sesión. Un vendedor puede utilizar la caja compartida que abrió otro usuario de su sede, pero nunca una caja de otro establecimiento.
- Cobranzas registra cada `AbonoDeuda` en la caja de la sede operativa aunque el cobrador no sea quien abrió el turno. La existencia de cajas simultáneas en otras sedes no produce ambigüedad.
- La entrega móvil usa `pedidos.sede_id` como origen territorial autoritativo. Antes de crear venta, comprobante o movimiento financiero comprueba que la sede esté activa, que el repartidor pueda operar allí y que su caja esté abierta.
- Un pedido sin sede clasificada no puede convertirse en venta; debe corregirse en Planificación antes de ser entregado. Esta barrera evita liquidaciones sin pertenencia territorial.
- La compatibilidad `resolverCajaAbierta()` dejó de buscar una caja por `user_id` o elegir heurísticamente la única caja global: ahora resuelve estrictamente la sede base activa del actor.
- Las operaciones conservan dos responsabilidades distintas: `ventas.user_id` / `abonos_deuda.user_id` identifican quién ejecutó la acción y `cierre_caja_id` identifica el turno territorial que recibe la liquidación.
- Se añadieron pruebas con cajas simultáneas, operadores distintos al aperturador y bloqueo cruzado. Suite completa: **190 pruebas y 1257 aserciones** aprobadas.

### Paso 6 — Administración de usuarios organizada por sede

- El índice de Usuarios se convirtió en una vista territorial: SuperAdmin puede seleccionar una sede o consultar la vista global; un administrador ordinario queda restringido a su sede base.
- El selector de sede actualiza listado, métricas y el enlace de alta. Crear usuario recibe la sede seleccionada como propuesta inicial, evitando elegirla repetidamente.
- La tabla muestra únicamente información común —identidad, contacto, sede, rol y estado—. La cobertura, placa, capacidad y disponibilidad permanecen dentro de Editar y solo aparecen para el rol Repartidor.
- Se incorporaron métricas de usuarios totales, activos, inactivos y repartidores dentro del alcance seleccionado, además de búsqueda y filtros combinables por rol y estado.
- La separación no depende de la interfaz: Crear, Editar, Actualizar y Habilitar/Deshabilitar validan en backend que un administrador local solo actúe sobre personal de su sede. SuperAdmin mantiene alcance global.
- Las sedes disponibles en los formularios también se restringen por autoridad, de modo que manipular `sede_id` no permite crear o trasladar usuarios hacia otro establecimiento.
- La interfaz reutiliza el sistema visual local de AquaVida y no requiere librerías, CDN ni componentes externos adicionales.
- Verificación acumulada: **192 pruebas y 1275 aserciones** aprobadas.

### Paso 7 — Organización visual definitiva del módulo Usuarios

- El filtro territorial muestra exclusivamente sedes activas. Una sede inactiva no aparece en el selector, en los accesos rápidos ni dentro de **Todas las sedes activas**.
- SuperAdmin dispone de las vistas **Todas las sedes activas**, cada sede individual, **Sin sede** y **Globales**. Un administrador local conserva **Mi sede** como alcance obligatorio y no recibe opciones globales.
- Los accesos rápidos presentan conteos reales por sede, usuarios pendientes de configuración y cuentas con alcance global, sin crear tablas independientes por establecimiento.
- La tabla definitiva muestra Usuario, Rol, Sede operativa, Estado, Último acceso y Acciones. Correo y DNI permanecen agrupados bajo la identidad para ahorrar espacio.
- `users.ultimo_acceso_at` registra el último inicio de sesión exitoso tanto desde Laravel web como desde la app del repartidor. Los usuarios históricos sin evidencia muestran **Nunca ingresó**; no se fabrican fechas.
- La migración incremental `2026_10_03_150000_add_last_access_to_users_table.php` agrega el dato de acceso sin alterar usuarios, contraseñas, roles ni asignaciones existentes.
- Los detalles de cobertura, zonas, vehículo, capacidad y disponibilidad permanecen en la ficha condicional del repartidor, no en el listado general.
- El control visual tiene respaldo completo en consultas y autorizaciones backend; manipular `vista` o `sede_id` no permite ampliar el alcance de una cuenta ordinaria.
- Verificación acumulada: **193 pruebas y 1289 aserciones** aprobadas.

### Continuidad multisede completada

- El Paso 8 uniformó el contexto visual de sede en el encabezado general, Punto de venta, Caja, Cobranzas y Reparto.
- El Paso 9 cerró la regresión integral, permisos y documentación de la operación territorial. Los detalles y verificaciones permanecen registrados en las secciones finales de este plan y en `CHANGELOG.md`.

## Pedidos móviles con cobertura pendiente (1 de octubre de 2026)

- Una dirección móvil `SIN_CLASIFICAR` ya no provoca la pérdida del pedido: Flutter permite confirmarlo y Laravel lo registra como `pendiente` con su dirección, referencia y zona sugerida.
- La confirmación y el seguimiento informan que la planta debe validar la cobertura antes de asignar el despacho.
- El pedido permanece visible en la bandeja de Reparto como destino sin clasificar. `DeliveryService` continúa impidiendo incorporarlo a un lote hasta que tenga sede y zona activas.
- Las direcciones clasificadas conservan sin cambios el flujo directo `pendiente → lote → asignado → en_ruta`.
- Verificación: Flutter sin incidencias estáticas; Laravel **39 pruebas y 225 aserciones** del bloque territorial, reparto, tracking y notificaciones.

## Unificación POS y planificación de reparto (30 de septiembre de 2026)

### Paso 1 — Reglas compartidas consolidadas

- Todo despacho `delivery` creado desde el POS ingresa como pedido `pendiente`, igual que un pedido originado en Flutter.
- El POS no selecciona repartidor, no crea un lote individual y no registra `Delivery`; formar lotes y asignarlos sigue siendo responsabilidad del módulo de Reparto.
- Crear el pedido reserva existencias, pero no genera venta, caja, comprobante ni salida definitiva. `CompletarPedidoAction` conserva la responsabilidad exclusiva de esos efectos al entregar.
- La dirección o zona determina la sede. Sede, distrito, sector, placa y repartidor enviados desde el formulario no son fuentes territoriales autoritativas.
- Un pedido sin clasificación puede registrarse y permanecer visible en Pendientes, pero `DeliveryService` impide asignarlo mientras exista cobertura territorial activa y no tenga sede/zona válidas.
- El ciclo verificado es `POS → pendiente → planificación → lote → asignado → en_ruta → entregado`.

### Paso 2 — Punto de Venta contextual

- Recojo en planta solicita únicamente identificación comercial y conserva la venta inmediata; no crea direcciones ficticias para clientes Express.
- Ruta de reparto permite seleccionar una dirección activa del cliente o crear una nueva sin abandonar el POS.
- Un cliente Express de reparto se registra junto con su primera `ClienteDireccion`; Persona exige DNI de 8 dígitos, Empresa exige RUC de 11 y el teléfono de coordinación tiene 9 dígitos.
- Una nueva dirección exige alias y domicilio. La zona se selecciona cuando existe cobertura; si el catálogo no la contiene, el operador describe el sector y el domicilio queda `SIN_CLASIFICAR` para revisión en Reparto.
- Cliente, dirección, pedido, detalles y reservas pertenecen a una sola transacción. La dirección queda disponible para operaciones futuras.
- Una dirección guardada no puede ser reemplazada mediante campos territoriales manipulados: `PedidoService` copia su fotografía autoritativa.
- El POS ya no carga ni muestra repartidores, placas o sedes seleccionables, y su confirmación dirige a `Pendientes`.
- Verificación del bloque POS/direcciones/reparto: **44 pruebas y 410 aserciones**.

### Paso 3 — Clientes y destinos reutilizables

- El catálogo resume la dirección principal, el total de direcciones activas y cuántas necesitan clasificación territorial.
- La ficha del cliente administra alta, edición, dirección predeterminada, desactivación y reactivación sin borrar trazabilidad.
- Reactivar un domicilio cuya zona dejó de estar disponible lo convierte en `SIN_CLASIFICAR`; nunca conserva silenciosamente una cobertura inválida.
- Un cliente con pedidos abiertos no puede desactivarse. Cuando la desactivación es válida, se revocan sus tokens móviles para impedir accesos posteriores.
- Documento y correo se mantienen únicos; el teléfono utiliza 9 dígitos en panel, POS y API móvil. Versiones móviles anteriores que no envían alias continúan usando `Casa`.
- El modal Express del POS separa identidad y destino, adapta sus campos al canal y conserva una presentación responsive y desplazable.
- Verificación acumulada del ecosistema relacionado: **56 pruebas y 501 aserciones**.

### Estado posterior de implementación

1. ✅ Pendientes incorpora un dashboard permanente y planificación asistida por cobertura y capacidad para formar lotes.
2. ✅ La operación ordinaria conserva `pedido pendiente → planificación → lote`; no se agrega silenciosamente un pedido a una ruta iniciada.
3. ✅ La matriz financiera, territorial, móvil, de inventario y cancelación segura quedó ejecutada en las etapas posteriores de Reparto y POS.

### Planificación asistida de lotes (1 de octubre de 2026)

- La bandeja abre con el dashboard de pedidos y la revisión territorial visibles. Al seleccionar un repartidor se recalculan compatibilidad, prioridad y preselección, sin ocultar urgencias ni destinos problemáticos.
- `PlanificacionRepartoService` clasifica y ordena: zona principal, zona de apoyo, misma sede fuera de cobertura, otra sede y sin clasificar.
- Solo principal y apoyo son seleccionables. La propuesta inicial aplica un llenado seguro por orden de prioridad sin superar `capacidad_vehiculo_unidades`.
- El operador mantiene control humano: puede retirar pedidos, restaurar la propuesta y confirmar después de revisar el total de pedidos y unidades.
- El cliente web bloquea combinaciones que exceden capacidad, pero no constituye la frontera de seguridad. `DeliveryService::asignarLote()` valida nuevamente dentro de una transacción la cuenta, disponibilidad, lote activo, estados, sede, zonas, clasificación y carga física.
- Los pedidos fuera de cobertura o sin clasificar no se modifican ni se asignan silenciosamente; permanecen disponibles para elegir otro repartidor o corregir su zona.

## Consolidación de sedes y zonas (30 de septiembre de 2026)

Esta etapa establece el catálogo territorial autoritativo sobre el que se construirán la asignación asistida y el seguimiento de reparto. No crea sedes ni zonas ficticias: la empresa registra sus puntos y coberturas reales desde la interfaz.

### Experiencia operativa

- La pantalla principal usa una tabla de sedes con dirección, estado, cantidad de zonas, repartidores activos, pedidos abiertos y rutas activas. Un buscador y el filtro de estado trabajan en servidor.
- **Ver zonas** abre una vista independiente de la sede, con navegación de retorno, resumen operativo, buscador y tabla propia de zonas. Así el catálogo de sedes no se mezcla con la administración de su cobertura.
- La vista de una sede muestra sus zonas con distrito, sector, ubicación, radio orientativo, prioridad operativa y carga actual.
- Alta y edición se realizan en modales reutilizables. Sedes y zonas pueden ubicarse haciendo clic en el mapa o usando la ubicación autorizada del navegador; el trabajador no escribe coordenadas técnicas.
- La primera sede activa se convierte en principal. El usuario puede transferir esa condición explícitamente, manteniendo una sola sede principal.
- La prioridad de zona (`ALTA`, `NORMAL`, `BAJA`) y el radio son datos de apoyo para recomendaciones futuras; todavía no asignan pedidos automáticamente.

### Integridad y auditoría

- `TerritorioRepartoService` centraliza alta, actualización y cambio de estado bajo transacciones y bloqueo de fila. Los controladores no contienen reglas territoriales duplicadas.
- No existen eliminaciones. Desactivar una sede se bloquea si es principal o conserva zonas, repartidores, pedidos o rutas activas. Reactivar una zona exige que su sede esté activa.
- Una zona que ya tiene repartidores o pedidos no puede trasladarse a otra sede, evitando alterar la trazabilidad histórica. Sus demás datos sí pueden corregirse.
- Creación, edición, activación y desactivación quedan registradas en `actividades` con usuario, IP, navegador y valores anteriores relevantes.
- Editar y cambiar estado están disponibles en cada fila. Activar o desactivar exige una confirmación interna con SweetAlert2 y los bloqueos del servidor regresan como mensajes operativos visibles.
- La migración incremental `2026_09_30_150000_consolidate_delivery_territories.php` agrega sede principal y metadatos geográficos de zona sin modificar operaciones anteriores.

Esta etapa no modifica Flutter, inicio de ruta ni frecuencia GPS. El siguiente bloque utilizará esta base para asociar formalmente la cobertura de repartidores y pedidos antes de estabilizar el rastreo móvil.

## Arquitectura de tarifas comerciales (30 de septiembre de 2026)

### Flujo operativo

1. Una nueva tarifa nace como `BORRADOR` y hereda los cuatro precios de la versión vigente. Solo puede existir un borrador operativo; debe continuarse o descartarse antes de crear otro.
2. Los productos creados después de la última publicación se incorporan con precios pendientes y no se ofrecen todavía en POS o Flutter.
3. El operador modifica únicamente lo necesario, puede filtrar por categoría/cambio y aplicar porcentajes por canal sobre las filas visibles.
4. El usuario revisa un resumen y confirma una sola acción. El backend guarda el formulario visible y después publica dentro del mismo flujo, evitando fechas o precios antiguos.
5. Publicar valida que todos los productos activos tengan precios positivos. **Aplicar al publicar** genera `ACTIVA`; **Programar fecha** genera `PROGRAMADA`. Las vigencias futuras no pueden superponerse.
6. El scheduler ejecuta la transición de versiones programadas y vencidas. En producción debe ejecutarse `php artisan schedule:run` cada minuto o mantenerse `php artisan schedule:work` mediante el gestor de procesos del hosting.

### Contrato único de precios

- `PrecioService` es la fuente autoritativa para POS, API y demás operaciones internas.
- Cada producto conserva precio regular/mayorista para planta y reparto. `limite_unidades` representa la última cantidad regular; el mayorista comienza desde `limite_unidades + 1`.
- `/api/catalogo` publica además `tarifa_version_id`, nombre de versión y `mayorista_desde`. Flutter refresca los artículos existentes del carrito para evitar cobrar una versión anterior.
- Un producto incompleto queda fuera de los canales comerciales hasta una publicación válida; no se inventan valores ni se recuperan tarifas antiguas como fallback.

### Integridad y escalabilidad

- Existe una línea única por combinación tarifa/producto y el nombre del producto queda registrado como fotografía histórica.
- Las versiones publicadas no se editan: para reutilizarlas se crea un nuevo borrador enlazado a su origen.
- La base de datos impide borrar productos con historial tarifario. La operación correcta es desactivarlos, preservando ventas, auditoría y reportes.
- Se registran creador, publicador, motivo y momento de publicación. El modelo admite nuevas fechas, canales o reglas sin modificar precios históricos.

## Puesta en marcha: saldo inicial de envases (29 de septiembre de 2026)

- El inventario físico que existía antes de adoptar AquaVida se registra por presentación desde **Insumos y suministros → Saldo inicial de envases**. No se crea una compra histórica ficticia ni se afectan proveedor, caja, deuda o comprobantes.
- Cada registro crea el fondo técnico `CONTROL_ENVASE`, un lote de apertura y un asiento inmutable de Kardex clasificado como `APERTURA`, con fecha del conteo, costo histórico opcional, justificación y responsable.
- La apertura es única por tipo de envase. Cualquier saldo, lote, asiento de Kardex, movimiento físico o custodia de cliente convierte la presentación en **Ya operativa** y bloquea nuevas aperturas.
- Después de comenzar operaciones, los ingresos reales se gestionan mediante Compras o devoluciones; cualquier diferencia se concilia desde **Control y Kardex → Ajustes y toma física**.
- Solo usuarios con permiso `ajustar inventario` pueden visualizar y ejecutar la acción. No se necesitan migraciones adicionales.
- En la interfaz, Categorías y Tipos de envase se agrupan bajo **Configuración**; las acciones diarias visibles son **Registrar compra** y **Nuevo artículo**.
- La invitación para registrar saldo inicial solo aparece mientras exista al menos una presentación habilitada. Al completar todas las aperturas desaparece automáticamente, aunque la consulta permanece disponible desde Configuración.

## Custodia física de envases y bajas de lote (5 de diciembre de 2026)

- El fondo `CONTROL_ENVASE` es el total físico real de envases dentro de la planta (vacíos y llenos). Producción no lo altera; solo una venta/despacho con envase nuevo, una merma por rotura o un ajuste autorizado lo modifican.
- `EnvaseService::totalPlanta()` es la fuente autoritativa de la tarjeta "Envases en planta" y de los controles de conservación.
- Los lotes `FISICO-*` del fondo físico no tienen fecha de fabricación ni vencimiento: representan custodia, no un insumo perecedero. Las compras de envase nuevo conservan su vencimiento solo en la dimensión asignable a recetas.
- La baja por vencimiento se rechaza para `CONTROL_ENVASE`. Si se da de baja un lote `ENVASE_NUEVO`, se descuenta la misma cantidad del fondo físico y se registra `MovimientoEnvase` tipo `BAJA_FISICA`.
- Un lote dado de baja no se elimina: queda con `saldo_actual = 0` y `estado = 'AGOTADO'` como evidencia. La merma se vincula con `referencia_tipo = 'LOTE_INVENTARIO'` y `referencia_id`.
- Las roturas de envases físicos se registran como merma del fondo `CONTROL_ENVASE`; el consumo se aplica una sola vez y se crea el movimiento de envase.
- `inventario:marcar-vencidos`, `inventario:alertas` e `InventarioAlertasService` excluyen los lotes de `CONTROL_ENVASE`.
- La migración `2026_12_05_010000_normalizar_lotes_fondo_envases.php` limpia fechas y devuelve a `DISPONIBLE` solo los lotes activos. Los lotes históricos con saldo cero no se modifican.
- Las 91 unidades históricas dadas de baja antes de esta corrección no se revierten automáticamente: quedan como evidencia. Si siguen físicamente en planta, se restauran con toma física/ajuste autorizado.

## Integridad de presentaciones del catálogo (29 de septiembre de 2026)

- `productos.cantidad_envases` representa unidades físicas indivisibles y por ello se almacena como entero sin signo, con valor `0` para productos sin envase.
- Alta y edición validan `integer|min:1` cuando la modalidad requiere envase. El controlador acepta transitoriamente representaciones antiguas equivalentes a un entero (`1.000` o `1,000`), pero nunca redondea una fracción real.
- Cambiar la modalidad a `SIN_ENVASE` elimina de manera autoritativa el tipo asociado y fija la cantidad en cero, evitando relaciones residuales aunque se manipule el formulario.
- La migración incremental valida todos los registros antes de cambiar el tipo de columna y se cancela si encuentra alguna cantidad fraccionaria que requiera decisión humana.

## Reparto territorial asistido — Etapa 1 previa al GPS (28 de septiembre de 2026)

La primera etapa organiza la asignación por conocimiento operativo de la zona sin automatizar decisiones ni rastrear personas.

### Modelo territorial

- `sedes` representa cada local o punto real de despacho. Dirección y coordenadas son opcionales; estas últimas solo preparan una integración GPS futura.
- `zonas_reparto` es un catálogo flexible por sede. Puede representar distrito, urbanización, sector o ruta conocida sin fijar una división geográfica rígida.
- Cada repartidor pertenece opcionalmente a una sede y puede tener una zona `PRINCIPAL` y varias zonas de `APOYO`. La placa habitual es una preferencia logística, no una asignación permanente del vehículo.
- Clientes y pedidos conservan sede, zona, distrito, sector y coordenadas opcionales. El pedido guarda su propia fotografía logística para que un cambio posterior en la ficha del cliente no altere una entrega ya creada.
- Los pedidos antiguos o enviados por una versión móvil sin zona continúan operativos como **Sin clasificar**; el operador puede clasificarlos desde la bandeja.

### Flujo del operador

1. Configura sedes y zonas desde `Reparto → Sedes y zonas`.
2. En la ficha del usuario repartidor establece sede, cobertura principal/de apoyo y placa habitual.
3. El pedido hereda la cobertura del cliente o acepta `zona_reparto_id` desde Flutter/POS; si no existe, permanece visible y sin clasificar.
4. La bandeja conserva `Pendientes`, `Asignados`, `En ruta`, `Entregados` y `Reprogramar`, ahora con conteos, búsqueda y filtros de sede, zona, repartidor y coincidencia.
5. Al elegir un repartidor, los pedidos compatibles se priorizan; los no clasificados y los de otra zona no se ocultan. Una excepción manual sigue permitida y se presenta con advertencia.
6. La selección de pedidos comienza vacía. Solo los pedidos marcados explícitamente se incorporan al lote.
7. Asignados y En ruta se presentan agrupados visualmente por lote, con repartidor y placa.
8. En el POS, seleccionar un repartidor completa su sede, zona principal y placa habitual; sus zonas de apoyo permanecen visibles y cambiar a una zona no cubierta genera una advertencia sin bloquear la excepción operativa.

### Contratos e integridad

- `PedidoService` sigue siendo la entrada compartida de Flutter y POS y ahora captura el contexto territorial.
- `GET /api/reparto/cobertura` publica a clientes autenticados el catálogo activo para integraciones móviles progresivas.
- La API del repartidor añade sede, zona, distrito y sector a cada entrega sin romper los campos existentes.
- Desactivar sustituye a eliminar. Una sede con zonas/repartidores activos o una zona con pedidos abiertos/repartidores activos queda protegida.
- Esta etapa **no modifica asistencia**, horarios, nómina ni significado de `users.estado`: continúa indicando si la cuenta puede acceder.
- Esta etapa **no implementa GPS ni seguimiento en tiempo real**. Las coordenadas son opcionales y la segunda etapa requerirá consentimiento, permisos móviles, política de retención, frecuencia de muestreo y mapa operativo.

Migración incremental: `2026_09_28_120000_add_delivery_territories.php`. Verificación vigente: **105 pruebas Laravel y 678 aserciones**.

## Experiencia del catálogo y racks (28 de septiembre de 2026)

- **Catálogo unificado, tareas separadas:** Productos y Categorías comparten contexto y navegación, pero cada uno dispone de su propia ruta y pantalla. Así el operador no mezcla clasificación con formulación.
- **Categorías administrables:** búsqueda, filtro por estado, cantidad de productos y activación/desactivación reversible sin borrar relaciones.
- **Productos compactos:** filtros por categoría, estado y modalidad de envase; tabla de alta densidad en escritorio, resumen móvil y detalle de receta solo cuando se solicita.
- **Alta guiada:** el producto se configura en cuatro etapas con validación progresiva y previsualización de imagen; la confirmación resume presentación y cantidad de insumos antes del registro.
- **Racks operativos:** Productos terminados muestra primero los niveles críticos y concentra fotografía, stock, mínimo, máximo y estado. Las recetas permanecen en Catálogo y no se duplican en la consulta diaria.
- **Escalabilidad:** ambos listados están paginados (20 productos/categorías y 25 posiciones de rack) y filtran en servidor, evitando cargar todo el catálogo en el navegador.
- **Compatibilidad:** el cambio es exclusivamente de aplicación e interfaz; no altera tablas, movimientos previos, producción, inventario ni Kardex.

### Confirmaciones financieras consistentes

El módulo de Cobranzas confirma los abonos mediante un modal interno centrado, sin diálogos nativos del navegador. Antes de registrar presenta cliente, documento de venta, método, referencia e importe; identifica la cancelación total y bloquea envíos repetidos. El modal no sustituye las validaciones ni modifica la transacción de deuda y caja del servidor.

## Arquitectura operativa de planta (26 de septiembre de 2026)

El dominio de Operaciones se organiza por tareas del trabajador, no por tablas internas:

1. **Abastecimiento:** proveedor → borrador de compra → recepción → lote → costo promedio → Kardex.
2. **Almacén de insumos y suministros:** clasificación, ubicación, mínimos, lote y vencimiento. Limpieza, EPP, mantenimiento y administrativos no aparecen en recetas salvo habilitación explícita.
3. **Productos y recetas:** define qué se produce, sus consumos y su modalidad de envase. La cantidad de envases es explícita y nunca se deduce del nombre del producto.
4. **Producción:** consume lotes FEFO/FIFO, registra controles de calidad, crea producto terminado y valoriza mermas.
5. **Productos terminados:** muestra stock real, mínimo y capacidad máxima únicamente cuando fue configurada; la receta se consume al producir, no al vender.
6. **Incidencias y mermas:** descuenta insumos o productos terminados y genera Kardex; una baja de envase también afecta el fondo físico de su presentación.
7. **Control y Kardex:** auditoría inmutable para supervisores, con referencia, responsable, saldo anterior/posterior y costo.

### Envases escalables

- `tipos_envase` es un catálogo abierto. La instalación siembra **solo el bidón retornable de 20 L**, que es la presentación estándar de la planta; el usuario puede crear 7 L, 10 L, 13 L, 15.5 L u otra presentación desde Almacén sin migraciones ni cambios de código.
- Cada artículo `ENVASE_NUEVO`, producto, movimiento físico y saldo del cliente referencia un `tipo_envase_id`.
- `productos.cantidad_envases` admite productos unitarios o paquetes con varios envases.
- La planta mantiene un fondo físico separado por presentación mediante artículos internos `CONTROL_ENVASE`; `EnvaseService` evita mezclar presentaciones de distinto tamaño.
- `cliente_envases` conserva la cantidad en custodia por cliente y presentación; `clientes.envases_en_poder` queda como total resumido para pantallas y API.

### Inicio limpio

`DatabaseSeeder` no crea materia prima, suministros ni stock. Después de `php artisan migrate:fresh --seed`, la instalación queda con el tipo de envase estándar de 20 L; el operador agrega otras presentaciones y artículos desde Almacén, vincula proveedores, registra la primera compra y crea productos/recetas. Las categorías estructurales sí se crean mediante migración porque forman parte del modelo de dominio.

### Clasificación del agua de pozo

- El agua que ingresa desde el pozo se registra como **Agua cruda de pozo**, categoría **Agua y tratamiento**, naturaleza controlada `MATERIA_PRIMA` y unidad `LTS`.
- La categoría es estructural y admite artículos de receta; no genera existencias ni costos por sí sola.
- El catálogo de categorías de insumos admite extensiones administrables, mientras las naturalezas permanecen cerradas porque determinan reglas de recetas, envases y uso interno.
- Las categorías estructurales conservan código y comportamiento protegido. Las personalizadas pueden editarse y deshabilitarse cuando no contienen artículos activos.
- `tipo_envase_id` pertenece exclusivamente a artículos `ENVASE_NUEVO` y fondos técnicos `CONTROL_ENVASE`. Reclasificar un artículo limpia automáticamente esa asociación tanto en interfaz como en servidor.
- **Reutilización productiva:** un artículo de naturaleza `MATERIA_PRIMA`, `EMPAQUE` o `ENVASE_NUEVO` puede declararse recuperable solo cuando su categoría y el artículo admiten recetas. La cantidad recuperada se informa durante producción y reduce el consumo de material nuevo. Esta característica no transfiere custodia al cliente; la custodia sigue gobernada exclusivamente por la modalidad del producto y `tipos_envase`.
- Las naturalezas de uso interno (`LIMPIEZA`, `EPP`, `MANTENIMIENTO`, `ADMINISTRATIVO`) no pueden habilitar receta ni reutilización productiva, incluso si se altera manualmente la petición.
- Los catálogos auxiliares **Categorías** y **Tipos de envase** permanecen como acciones secundarias visibles en el encabezado de Insumos y suministros. Ambos usan administradores compactos; los tipos de envase admiten alta y edición, pero no eliminación para preservar trazabilidad.
- Un tipo sin uso permite corregir todos sus datos. Después de vincularlo, su código, capacidad y condición retornable quedan protegidos; solo nombre y material pueden ajustarse sin alterar el significado de movimientos anteriores.
- La etapa futura de transformación `agua cruda → agua purificada a granel` se implementará como proceso intermedio cuando se requiera medir rendimiento y pérdidas de filtrado; esta ampliación no altera todavía la producción estable de productos terminados.

## Estado del plan de robustecimiento (8 fases)

Implementado el 13 de septiembre de 2026 sobre una migración incremental compatible con el esquema existente.

Migraciones de esta actualización: `2026_09_13_120000_expand_operational_modules.php` y `2026_09_13_130000_finalize_incremental_compatibility.php`.

| Fase | Estado | Componentes principales |
|---|---|---|
| 1. Compras y proveedores | ✅ | Recepción única mediante `CompraService`, lotes FEFO/FIFO, proveedor–insumo, costo promedio, envases y Kardex |
| 2. Producción y mermas | ✅ | Consumos en `detalle_produccions`, mermas valorizadas por lote, pH/TDS/turbidez y operador |
| 3. Inventarios y retornables | ✅ | `InventarioService`, `movimientos_envases`, toma física y alerta global de stock crítico |
| 4. Tarifas | ✅ | `PrecioService`, vigencias y clonación de listas |
| 5. Ventas, crédito y caja | ✅ | Apertura/cierre de turno, deudas, abonos y anulación con reversión |
| 6. Delivery y API | ✅ | Sanctum, precios de servidor, `deliveries`, puente pedido-venta y tracking |
| 7. Seguridad y auditoría | ✅ | Roles estándar, permisos específicos, correlativos de `Empresa`, IP y user-agent |
| 8. Verificación | ✅ | Pruebas integradas de compra, producción, pedido móvil, delivery y caja |

## Fase 1 — Autenticación móvil y reparto por lotes (23 de septiembre de 2026)

La aplicación móvil queda limitada a clientes y repartidores. El administrador conserva la asignación operativa exclusivamente en el panel web Laravel; `SuperAdmin`, `Administrador` y los demás roles internos no reciben tokens móviles.

### Autenticación y aislamiento

- `POST /api/login` recibe `perfil: cliente|repartidor` y consulta únicamente el dominio seleccionado: clientes desde `clientes` y repartidores activos desde `users` con rol Spatie `Repartidor`. Esto resuelve de forma determinista documentos y contraseñas coincidentes sin conceder roles desde Flutter; por compatibilidad, clientes antiguos sin `perfil` conservan el valor predeterminado `cliente`.
- La respuesta común contiene `usuario`, `role`, `token` y `token_type`; `cliente` se conserva temporalmente como alias retrocompatible.
- Los tokens Sanctum incluyen `role:cliente` o `role:repartidor`. `api.role` comprueba modelo, rol vigente, capacidad y estado activo.
- Pedidos, tracking, comprobantes, Firebase y dispositivos pertenecen exclusivamente al grupo cliente. Los lotes, inicio de ruta, entrega e incidencias pertenecen exclusivamente al grupo repartidor.
- Flutter persiste el rol y restaura `MainLayoutView` para clientes o `RepartidorPanelView` para repartidores. Todo rol diferente vuelve al login.

### Modelo incremental de reparto

- La migración `2026_09_23_160000_create_reparto_lotes_and_incidencias.php` crea lotes e incidencias. Las migraciones incrementales `2026_09_23_180000_harden_delivery_incident_retries.php`, `2026_09_24_090000_add_incident_context_to_tracking_events.php`, `2026_09_24_100000_expand_delivery_status_for_rescheduling.php` y `2026_09_24_110000_expand_tracking_status_for_rescheduling.php` habilitan intentos múltiples, mermas de producto terminado, contexto mínimo para tracking y estados extensibles; no se modifican migraciones históricas.
- `RepartoLote` agrupa entregas por repartidor, administrador asignador, vehículo y fechas de asignación, inicio y cierre.
- `IncidenciaReparto` registra motivo, línea del pedido, cantidad, responsable, efecto de inventario y procesamiento.
- La cantidad de bidones se deriva de `pedido_detalles`; no se persiste un total redundante.

### Máquina de estados y autoridad operativa

```text
pendiente → asignado → en_ruta → entregado
                               ↘ reprogramacion_pendiente → asignado → en_ruta → entregado
```

- El panel web crea el lote y realiza únicamente `pendiente → asignado` mediante `DeliveryService::asignarLote()`.
- El repartidor autenticado inicia su propio lote completo mediante `DeliveryService::iniciarLote()`. En ese momento se consumen reservas, stock, Kardex y custodia de envases una sola vez.
- Solo el repartidor propietario puede confirmar una entrega o reportar una incidencia de un pedido `en_ruta`.
- Una rotura o fuga crea `IncidenciaReparto` y `Merma`, reclasifica en Kardex las unidades afectadas ya despachadas sin segundo egreso, y reintegra las unidades sanas. El costo usa los insumos de la receta vigente del producto.
- `cliente_ausente` no es merma: reintegra todo el pedido al stock y queda registrado con `afecta_inventario = false`.
- `CON_INCIDENCIA` termina solo el intento de entrega; el pedido conserva código, pago y detalles en `reprogramacion_pendiente`. El panel crea un nuevo `Delivery` numerado y auditable al reasignarlo.
- El lote se completa cuando todos sus intentos terminan en `ENTREGADO` o `CON_INCIDENCIA`; venta, caja y comprobante se generan una sola vez, únicamente después de la entrega efectiva.
- No existen triggers de inventario; todas las escrituras se ejecutan dentro de servicios transaccionales con bloqueos.
- `delivery:reconciliar-incidencias-antiguas` migra de forma idempotente incidencias previas al nuevo modelo. En la base operativa se conciliaron `PED-000020` y `PED-000021`: ambos quedaron pendientes de reprogramación y con merma enlazada, sin doble descuento.

### Interfaz y verificación

- La entrada web `/` redirige a la autenticación institucional basada en `layouts/guest.blade.php`; se retiró la portada `welcome.blade.php` duplicada y el acceso muestra el Nombre Comercial configurado, con respaldo en Razón Social y `AquaControl`.
- Empresa administra un `icono_marca` cuadrado e independiente del logotipo fiscal. El icono actualiza favicon, acceso y menú web, y se publica en `/api/empresa/identidad` para el splash y login móvil. Flutter normaliza URLs locales, conserva una copia en almacenamiento de soporte y mantiene la gota predeterminada como respaldo sin conexión.
- La bandeja web incorpora la pestaña Asignados, selector obligatorio de repartidor activo, placa opcional y asignación masiva atómica.
- Flutter presenta lotes en tarjetas compactas con cliente, llamada/WhatsApp, dirección, referencia, nota adicional, líneas de producto, cantidades, subtotales, condición de cobro, operación digital y total. Antes de salir solo habilita **Iniciar Ruta** y, ya en ruta, **Entregado** o **Incidencia**.
- El formulario de incidencia usa una hoja inferior adaptable al teclado, permite seleccionar la línea exacta y valida entre 1 y la cantidad solicitada; `cliente_ausente` omite producto y cantidad. Laravel vuelve a validar pertenencia y límites antes de tocar inventario.
- La hoja de incidencia envía a Laravel sin cerrarse, muestra progreso y errores del servidor, y solo después de una confirmación exitosa retira el foco y se desmonta. La ruta se refresca al finalizar la animación, evitando la aserción `dependents.isEmpty`.
- El panel del repartidor usa navegación inferior con **Ruta**, **Historial** y **Mi cuenta**. La ruta muestra progreso del lote, pendientes y efectivo por cobrar; el historial pagina y filtra por hoy, semana o todos; la cuenta presenta identidad, placa y resumen diario.
- Al confirmar entrega o incidencia, la API excluye inmediatamente ese pedido de la ruta activa y lo conserva en el historial. No se elimina trazabilidad mientras el resto del lote continúa `en_ruta`.
- La bienvenida móvil consulta `GET /api/empresa/identidad` y muestra el nombre comercial configurado en Empresa. Si está vacío usa la razón social y, sin configuración o conexión, el respaldo local `AquaVida`; el endpoint no publica RUC ni datos fiscales.
- El tracking del cliente muestra asignación, ruta, incidencia, reposición pendiente, número de reintento y entrega final. Firestore/FCM envía una explicación breve y aclara que no debe crear ni pagar otro pedido.
- Validación final: 86 pruebas Laravel con 529 aserciones; 12 pruebas Flutter; `flutter analyze` sin incidencias.

### Recuperación segura de contraseñas

- El personal web solicita un enlace de un solo uso, válido durante 30 minutos. La respuesta es idéntica exista o no el correo, y tanto la solicitud como la confirmación poseen límites de frecuencia.
- Cliente y repartidor usan en Flutter el mismo selector de perfil del login y un código de seis dígitos enviado al correo registrado. El código vence en 10 minutos, admite hasta cinco intentos, se persiste únicamente como hash y queda inutilizado después del cambio.
- La migración `2026_09_25_120000_create_mobile_password_reset_tokens_table.php` conserva perfil, correo normalizado, hash, intentos, vencimiento, uso e IP de solicitud para trazabilidad sin almacenar el código legible.
- Un restablecimiento correcto revoca todos los tokens Sanctum; para usuarios internos/repartidores también elimina sesiones web y rota `remember_token`. Los cambios se registran como actividades de seguridad.
- Las contraseñas nuevas requieren al menos 10 caracteres, mayúscula, minúscula y número. Los nuevos clientes deben registrar un correo válido para disponer de recuperación autónoma.
- Las notificaciones se procesan por cola para evitar diferencias de tiempo que permitan enumerar cuentas. En producción son obligatorios un SMTP real, `APP_URL` público correcto y un trabajador `queue:work`; `MAIL_MAILER=log` solo sirve para desarrollo.
- Los mensajes encolados implementan cifrado de carga útil, evitando que códigos o enlaces legibles queden expuestos en la tabla `jobs`; los enlaces web se fuerzan a HTTPS cuando `APP_ENV=production` y `APP_URL` utiliza `https://`.
- El programador elimina diariamente tokens web vencidos y registros móviles caducados con más de un día, reduciendo la retención de datos de seguridad.
- `DEPLOYMENT_HOSTING.md` documenta variables, migraciones, permisos, cachés, SMTP, cola, cron, DNS de correo, verificación y compilación Flutter con la URL pública.

### Métodos de pago y trazabilidad de operaciones

- Desde el 25 de septiembre de 2026 los registros nuevos separan `metodo_pago` (categoría) de `pasarela_pago` (Yape o Plin) y `nro_operacion`/`nro_operacion_pago` (referencia). La migración incremental `2026_09_25_150000_separate_payment_methods_and_gateways.php` no reescribe ventas anteriores.
- El punto de venta Laravel admite Efectivo, Yape, Plin, Transferencia y Crédito. Flutter admite únicamente Efectivo, Yape, Plin y Transferencia; Crédito y cualquier valor no permitido son rechazados por la API aunque se manipule la aplicación.
- Yape y Plin se guardan como `BILLETERA_DIGITAL` con pasarela explícita; Transferencia conserva su categoría propia. Las referencias se normalizan a mayúsculas, conservan ceros iniciales, admiten de 3 a 32 caracteres alfanuméricos o guiones y no son únicas globalmente.
- Efectivo y Crédito prohíben una referencia. Yape, Plin y Transferencia la exigen tanto en navegador como en Laravel y Flutter.
- Ventas, cierre individual y PDF diario muestran método/pasarela y operación/referencia. Los resúmenes de caja separan Efectivo, Yape, Plin, Transferencias y Crédito sin duplicar importes.
- La validación final de esta actualización registra 88 pruebas Laravel con 581 aserciones y 14 pruebas Flutter; `flutter analyze` no presenta incidencias. Los dos PDF se renderizaron en A4 y se revisaron visualmente con referencias de longitud máxima.

## Localización integral de la interfaz web Laravel

Implementado el 15 de septiembre de 2026 con alcance exclusivo sobre el panel web Laravel y los mensajes que este presenta al usuario. No modifica contratos de la API móvil, reglas de negocio, valores persistidos ni flujos transaccionales.

- Se auditaron las 77 vistas Blade y los recursos JavaScript del panel para retirar textos en inglés o mezclados en autenticación, perfil, panel principal, ventas, caja, clientes, pedidos, tarifas, compras, cobranzas, roles y navegación.
- El idioma predeterminado y de respaldo es `es`; los datos de demostración usan la variante `es_PE`. Se eliminó la configuración duplicada que terminaba activando inglés en el entorno local.
- `lang/es` centraliza mensajes de autenticación, recuperación de contraseña, paginación y todas las reglas automáticas de validación, incluyendo nombres legibles para campos operativos.
- `EtiquetaOperacion` transforma exclusivamente para presentación valores técnicos como `delivery`, `EN_RUTA`, `NOTA_VENTA` y `CREDITO`, sin alterar las claves que consumen la base de datos y los servicios.
- Las respuestas de error del navegador 401, 403, 404, 405, 419, 422, 429, 500 y 503 disponen de pantallas propias en español.
- La cobertura automatizada verifica idioma activo, traducciones de validación, recuperación de contraseña, errores web y etiquetas operativas.

## Integración Flutter — catálogo y comprobantes (16 de septiembre de 2026)

- El catálogo móvil publica exclusivamente productos activos con una tarifa activa, vigente y con `precio_delivery > 0`. La base auditada contiene cuatro productos activos, pero ninguna configuración ni detalle de tarifas; por esta razón segura `/api/catalogo` devuelve una colección vacía hasta registrar precios reales.
- La respuesta del catálogo incluye metadatos operativos (`motivo_vacio`, productos activos y publicados) y un mensaje comprensible para que Home diferencie falta de tarifas de una falla de conexión.
- Flutter presenta ahora el mensaje del backend cuando el catálogo está vacío, conservando la política de no exhibir ni vender productos sin precio autorizado.
- `mis-comprobantes` obtiene el cliente exclusivamente desde Sanctum y entrega `pdf_path` además de `pdf_url`. La app descarga y abre el PDF mediante su cliente autenticado, enviando Bearer token y normalizando URLs locales contra `API_BASE_URL`.
- Cada acceso a la pestaña **Documentos** fuerza una consulta nueva; un ticket publicado después de una entrega o cobranza aparece durante la misma sesión sin reiniciar la aplicación.
- Solo aparecen comprobantes con `comprobante_disponible_at` y estado `COMPLETADA` o `CANCELADA`: pedidos pagados al entregar se publican inmediatamente; créditos se publican después de cancelar totalmente la deuda.

## Producción — consumo trazable de envases nuevos (16 de septiembre de 2026)

- `Envases Nuevos de Bidones 20L` mantiene un saldo asignable a recetas, separado del fondo físico `Envases en Planta` que reúne envases vacíos y llenos dentro de la instalación.
- La recepción de compra crea dos trazas coordinadas: lote de materia prima para producción y lote físico para custodia en planta. No representan dos activos físicos, sino las dimensiones **uso pendiente** y **ubicación física** del mismo envase.
- Una producción cuya receta incluye el insumo consume la cantidad exacta por FEFO/FIFO, reduce su saldo asignable, registra `consumos_lotes`, `detalle_produccions` y un egreso Kardex asociado a la orden. El total físico en planta permanece sin cambios mientras el producto siga en racks.
- La salida comercial de ese producto consume únicamente el fondo físico de planta y transfiere la custodia hacia ruta/cliente. Los productos recargables sin ese insumo en la receta no trasladan envases nuevos.
- La corrección se aplica a operaciones nuevas después de reconstruir la base. No se incorporan migraciones de reparación histórica ni se reinterpretan compras o producciones anteriores.

## Caja diaria — conciliación de POS, Delivery y Cobranzas (16 de septiembre de 2026)

- Cada venta se vincula mediante `ventas.cierre_caja_id` al turno que recibe su liquidación. `user_id` continúa identificando al operador que ejecutó la venta o entrega, sin utilizarlo como sustituto de la caja contable.
- Las ventas POS se asignan a la caja del cajero. Al completar un delivery se usa la caja abierta del operador o, si existe una sola caja activa en planta, esa caja central; sin caja disponible la entrega cobrada se rechaza atómicamente.
- El cierre calcula exclusivamente las ventas y los abonos relacionados con su identificador, evitando exclusiones por operador y evitando que dos cierres contabilicen el mismo pedido.
- El efectivo esperado se define como `monto_inicial + efectivo_recaudado`. Yape, Plin y transferencias se presentan por separado y no se suman al conteo físico de la gaveta.
- El PDF presenta fondo inicial, apertura/cierre, totales por método, crédito, efectivo esperado/contado, diferencia y un anexo auditable de ventas POS, pedidos delivery y cobranzas.

## Caja diaria automatizada y consolidado gerencial (17 de septiembre de 2026)

- El modal consulta al abrirse un resumen actualizado de la caja autenticada mediante `ventas.cajaActiva.resumen`; presenta fondo inicial, Efectivo, Yape, Plin, Transferencia, Crédito, total operativo y efectivo esperado.
- Fecha operativa y turno ya no se aceptan desde el formulario: el backend los obtiene de la apertura bloqueada de la caja, evitando que una manipulación del navegador cierre un turno o una fecha distintos.
- El único dato financiero manual es el efectivo contado. La interfaz calcula la diferencia en tiempo real, exige confirmación SweetAlert2 y bloquea el botón durante el procesamiento para prevenir envíos dobles.
- El cierre compara bajo bloqueo el identificador y el efectivo esperado previsualizados con el cálculo definitivo. Si ingresó otra venta o cobranza mientras el modal estaba abierto, rechaza el resumen obsoleto y exige revisar y contar nuevamente.
- El historial muestra exclusivamente cajas cerradas. Cada comprobante por turno conserva su valor como evidencia primaria y ahora incorpora el membrete fiscal de `Empresa`.
- `CierreCajaService::consolidarDia()` suma únicamente cierres `CERRADO` de la fecha solicitada, incluidos los turnos mañana/tarde y diferentes responsables, sin modificar registros ni crear un cierre artificial.
- La acción **PDF diario** usa el día seleccionado en la vista y genera un informe gerencial con totales por método, fondos iniciales, efectivo esperado/contado, descuadre, cierres incluidos y anexos de ventas, pedidos delivery y cobranzas.
- El informe diario es deliberadamente de solo lectura: no reemplaza la apertura y cierre individual de cada turno, preservando la trazabilidad contable y la rendición por responsable.

## Tracking Firebase de solo mensajería (17 de septiembre de 2026)

- Laravel continúa como única fuente de verdad para pedidos, stock, Kardex, envases, ventas, caja, crédito y comprobantes. Los flujos existentes Flutter → Laravel y Laravel → Flutter para pedidos y PDFs no fueron reemplazados.
- Firestore recibe exclusivamente una proyección visual en `pedido_tracking/{pedido_id}` con `pedido_id`, `cliente_id`, `tracking_identity`, estado, mensaje, paso activo, versión, canal y fecha de actualización. No se publican precios, pagos, existencias ni datos administrativos. La identidad deriva de la creación concreta del pedido y evita aceptar documentos residuales si una base reiniciada reutiliza el mismo ID.
- La migración incremental `2026_09_17_180000_create_tracking_eventos_outbox_table.php` incorpora `pedidos.tracking_version` y una Outbox `tracking_eventos` con versión única por pedido, intentos, estado de publicación y diagnóstico de error.
- `TrackingOutboxService` se ejecuta dentro de la misma transacción del pedido. Registra `PENDIENTE` al crear, `EN_RUTA` después del egreso de stock/Kardex y `ENTREGADO` después de completar venta, envases y pago o crédito.
- `PublicarTrackingPedido` publica después del commit mediante la cola `tracking`, evita versiones obsoletas, serializa trabajos por pedido y reintenta fallos sin revertir la operación comercial.
- La conexión utiliza la API REST oficial de Firestore y `google/auth`; se evitó la dependencia nativa gRPC no disponible en PHP 8.5 para Windows. `tracking:verificar-firebase` valida credencial y conectividad sin crear datos.
- Las dependencias compatibles de Laravel, Symfony, CommonMark y Dompdf se actualizaron a revisiones corregidas; la auditoría de Composer quedó sin avisos conocidos y la suite integral siguió aprobada.
- El endpoint Sanctum `POST /api/firebase/custom-token` emite un token temporal asociado al `cliente_id`. Las reglas de `firebase/firestore.rules` permiten al cliente leer únicamente su propio documento y prohíben escrituras desde Flutter.
- El endpoint REST de respaldo reutiliza la misma proyección de mensaje, paso activo y versión que Firestore para evitar divergencias visuales durante una reconexión.
- La credencial privada reside en `app/firebase/service-account.json`, está excluida de Git y nunca se expone mediante respuestas, logs o vistas.

### Integración Flutter verificada (18 de septiembre de 2026)

- FlutterFire quedó configurado para Android con el proyecto `ptap-aquacontrol`, el paquete `com.example.appmovil_project` y la inicialización tipada de `firebase_options.dart`.
- La sesión comercial continúa autenticándose con Sanctum. Después del acceso, Flutter solicita en segundo plano un Custom Token a Laravel; si Firebase no responde, el ingreso y los pedidos siguen operativos y el seguimiento utiliza el endpoint REST de respaldo.
- `PedidoTrackingService` mantiene una sola escucha activa por pedido, reconecta al recuperar red y descarta versiones repetidas, atrasadas o que pretendan retroceder el paso visual.
- La pantalla **Mis Pedidos** consume los nombres reales del contrato Laravel (`estado_entrega`, `codigo_comprobante`, `created_at`) y permite abrir el seguimiento tanto desde el historial como después de crear el pedido.
- El checkout móvil ofrece únicamente Efectivo, Yape, Plin y Transferencia, y traduce estos valores al contrato validado por `StorePedidoMovilRequest`; se retiró la opción Tarjeta que Laravel rechazaba correctamente.
- Firestore y `GET /api/pedidos/{id}/tracking` comparten `pedido_id`, `cliente_id`, `tracking_identity`, estado, mensaje, paso, versión, canal y fecha de actualización. Flutter obtiene primero la representación autoritativa de Laravel y solo acepta eventos Firestore con la misma identidad; esto permite alternar de fuente sin confundir pedidos distintos que hayan reutilizado un ID numérico.
- `firebase.json` y `.firebaserc` hacen reproducible el despliegue de `firebase/firestore.rules`; estas reglas autorizan únicamente lectura del documento propio y niegan toda escritura desde Flutter.
- La cobertura Flutter valida normalización, coerción segura de enteros y bloqueo de eventos atrasados/regresivos. La validación integral exige `flutter test`, `flutter analyze` y compilación APK de depuración.
- Verificación final del tracking: conexión Laravel–Firestore correcta, reglas compiladas y desplegadas en `ptap-aquacontrol`, análisis Dart sin incidencias y APK de depuración generado.
- Existe una advertencia preventiva del SDK: algunos plugins FlutterFire aún aplican el complemento Kotlin tradicional. La versión actual compila; la migración a Built-in Kotlin se realizará cuando dichos plugins publiquen soporte estable, evitando cambios prematuros de Gradle.
- Operación local con `QUEUE_CONNECTION=database`: mantener activos `php artisan queue:work --queue=tracking,default` para publicar eventos y `php artisan schedule:work` para recuperar automáticamente publicaciones pendientes o fallidas.
- Los eventos recién despachados usan el estado intermedio `ENCOLADO`. El reconciliador no vuelve a insertarlos mientras esperan al worker y evita así crecimiento artificial de la tabla `jobs`.
- Si una cola se pierde o se limpia de manera controlada, `php artisan tracking:publicar-pendientes --recuperar-en-cola` reconstruye sus trabajos desde la Outbox. Esta opción es de recuperación operativa y no debe ejecutarse al mismo tiempo que existen workers procesando esa cola.
- Las publicaciones y notificaciones antiguas se marcan `OMITIDO` cuando existe una versión posterior. Firestore y FCM procesan únicamente el estado vigente, evitando regresiones visuales y avisos históricos tardíos.
- Un envío FCM sin dispositivos activos también queda `OMITIDO` con diagnóstico explícito. `PUBLICADO` significa desde ahora que FCM aceptó al menos un mensaje dirigido a un token registrado.
- Auditoría de recuperación del 30 de septiembre de 2026: los pedidos 3, 4 y 5 fueron leídos directamente desde Firestore con HTTP 200, `ENTREGADO` y versión 4; la cola `tracking` y `failed_jobs` finalizaron vacías.

### Notificaciones push FCM y Pedidos interactivo (18 de septiembre de 2026)

- La migración incremental `2026_09_18_120000_add_push_notifications_for_clients.php` crea `cliente_dispositivos` y añade a `tracking_eventos` el estado, intentos, fecha y diagnóstico independiente de cada envío push. La migración fue aplicada correctamente en la base local.
- Flutter obtiene el token de instalación con `firebase_messaging`, lo registra mediante `POST /api/dispositivos/token` y lo desactiva mediante `DELETE /api/dispositivos/token` al cerrar sesión. Ambos endpoints están protegidos por Sanctum y nunca aceptan un `cliente_id` enviado por el dispositivo.
- Cada token se identifica mediante SHA-256 para búsquedas y unicidad; el token FCM completo queda oculto en serializaciones. Una renovación de Firebase actualiza de forma idempotente la instalación y los tokens rechazados como `UNREGISTERED` se desactivan automáticamente.
- `NotificarEstadoPedido` se despacha después del commit desde la misma Outbox que origina Firestore. Utiliza FCM HTTP v1, cola `tracking`, bloqueo por pedido, cinco reintentos y versionado para no enviar un estado anterior después de uno más reciente.
- Las notificaciones visibles son: **Pedido recibido** para `PENDIENTE`, **Pedido en camino** para `EN_RUTA` y **Pedido entregado** para `ENTREGADO`. El payload contiene únicamente pedido, estado, paso y versión; no expone precios, pagos, stock ni datos administrativos.
- Android incorpora permiso `POST_NOTIFICATIONS`, canal de alta prioridad `pedidos_channel`, recepción con la aplicación abierta, minimizada o cerrada y apertura contextual de la pestaña Pedidos al tocar el aviso. Las notificaciones en primer plano se presentan mediante `flutter_local_notifications`.
- La pestaña **Pedidos** prioriza el pedido activo (`PENDIENTE` o `EN_RUTA`) y renderiza dentro del `MainLayoutView` una línea de progreso animada sin ocultar la barra inferior. Al recibir `ENTREGADO`, muestra el cierre verde durante cuatro segundos y vuelve automáticamente a la vista normal **Ver Catálogo**.
- `PedidoTrackingService` conserva Firestore como vía inmediata y consulta el endpoint Laravel cada ocho segundos. Este respaldo corrige la pantalla incluso si el worker está temporalmente detenido, manteniendo a Laravel como autoridad del estado.
- `tracking:verificar-push` confirmó en vivo que FCM HTTP v1 está habilitado y que la cuenta de servicio posee autorización. `tracking:verificar-firebase` confirmó que el alcance OAuth combinado mantiene operativa la lectura/escritura administrativa de Firestore.
- Validación final conjunta: **63 pruebas Laravel y 420 aserciones**, **7 pruebas Flutter**, `flutter analyze` sin incidencias y APK debug generado correctamente con Firebase Messaging.
- Requisito operativo: ejecutar `php artisan queue:work --queue=tracking,default --tries=5` y `php artisan schedule:work`. En Android 13 o superior el usuario debe conceder el permiso visible de notificaciones; el emulador debe usar una imagen con Google Play o Google APIs.

## Compras — captura por importe total de línea

Implementado el 15 de septiembre de 2026 manteniendo el contrato contable existente de `detalle_compras`.

- El operario ingresará `cantidad` y `costo_total` de cada insumo; la interfaz mostrará en modo informativo el costo por unidad calculado como `costo_total / cantidad`.
- El importe de línea, expresado sin IGV mientras el formulario conserve el campo separado `igv`, será la autoridad financiera para `detalle_compras.subtotal` y para la suma de la cabecera.
- `CompraService`, y no Alpine.js, derivará y redondeará `costo_unitario` a cuatro decimales. El navegador solo ofrecerá una previsualización inmediata.
- Se conservarán `detalle_compras.costo_unitario` y `detalle_compras.subtotal`; por ello no se requiere migración y siguen funcionando costo promedio ponderado, lotes FEFO/FIFO, producción, mermas, Kardex y reportes.
- La transición debe aceptar temporalmente el contrato anterior basado en `costo_unitario` para no romper pruebas, borradores o integraciones existentes, aunque la nueva vista enviará `costo_total`.
- Caso de precisión obligatorio: cantidad `3` e importe `S/ 10.00` debe persistir subtotal `10.00` y costo unitario `3.3333`, sin reconstruir el subtotal como fuente financiera.
- La suite verifica la exactitud financiera, la derivación a cuatro decimales, la propagación al lote y al costo promedio, además de conservar solicitudes anteriores basadas en costo unitario.

## Auditoría del circuito de envases retornables — 16 de septiembre de 2026

Diagnóstico inicial y corrección funcional sobre Compras, Materias Primas, Producción, Ventas, Delivery, lotes, Kardex y custodia del cliente. No se alteraron manualmente saldos existentes.

- `Envases Nuevos de Bidones 20L` funciona actualmente como concepto de adquisición: el detalle de compra conserva este insumo, pero `CompraService` dirige cantidad, lote y costo al fondo físico único `envases_planta` para evitar duplicidad.
- Las compras examinadas son coherentes: dos recepciones de 50 unidades a S/ 20.0000 elevaron `envases_planta` desde 50 hasta 150 y generaron Kardex y `MovimientoEnvase` de proveedor a planta.
- El costo S/ 0.0000 mostrado originalmente en la fila `Envases Nuevos` era un error de proyección. La vista calcula ahora el promedio ponderado de sus lotes de compra disponibles.
- El costo promedio vigente de `envases_planta` es S/ 13.3300 porque existen 50 unidades de apertura a costo cero y 100 compradas a S/ 20.0000; el costo cero de apertura se conserva por decisión del usuario.
- Antes de la corrección, Producción consumía `envases_planta` y la tarjeta representaba solo vacíos. Ahora Planta conserva el total físico y la producción solo asigna lógicamente los envases nuevos a racks.
- Antes de la corrección, mostrador buscaba texto “envase” y Delivery dependía de `incluye_envase`. Ambos utilizan ahora exclusivamente el insumo `Envases Nuevos` presente en la receta.
- `Envases Nuevos` no mantiene un segundo stock físico. Es un insumo de compra y marcador de receta; sus salidas reales se ejecutan contra stock y lotes de `envases_planta` al vender o despachar.
- La tarjeta gerencial `Envases en Planta` fue definida como total físico de vacíos y llenos dentro de la instalación.

### Decisiones implementadas

- La tarjeta `Envases en Planta` representa un único total físico de vacíos y llenos dentro de la instalación. Producción no modifica este fondo porque el envase continúa dentro de Planta.
- Únicamente la presencia explícita de `Envases Nuevos de Bidones 20L` en la receta determina `envases por unidad` y autoriza su transferencia al cliente. `incluye_envase` no provoca movimientos por sí solo.
- Mostrador y salida a ruta descuentan el fondo físico y sus lotes; la entrega aumenta la custodia del cliente y la anulación de venta devuelve el envase a Planta. Delivery conserva en `MovimientoEnvase::SALIDA_RUTA` la cantidad calculada al despachar.
- `Envases Nuevos de Bidones 20L` permanece como insumo seleccionable en Compras. Su fila muestra saldo de lotes comprados incorporados a Planta y costo promedio ponderado de adquisición, sin crear un segundo stock físico.
- El saldo de apertura conserva costo cero por decisión operativa; por ello el costo promedio del fondo físico puede diferir del promedio de adquisición mostrado en el insumo de compra.
- Una receta de recarga que no incluya `Envases Nuevos` no mueve Planta ni Cliente: representa el canje del mismo bidón. El flujo adicional de devoluciones queda fuera de esta intervención.
- Producción valida la asignación física: envases nuevos ya contenidos en racks más los requeridos por la nueva orden no pueden superar el total existente en Planta. Esta reserva lógica evita fabricar o vender más envases nuevos que los comprados/iniciales.

## Kardex unificado, reportes y operación inicial

Implementado el 14 de septiembre de 2026 mediante la migración incremental `2026_09_14_200000_harden_unified_kardex.php`.

- `KardexService` es la autoridad final para todo cambio de stock. `InventarioService` se conserva como fachada retrocompatible y delega íntegramente en este servicio.
- Cada asiento exige un usuario activo, conserva el nombre del responsable, secuencia monotónica, clasificación `ENTREGA`, `SALIDA`, `MERMA` o `AJUSTE`, stock anterior/resultante, lote, concepto y referencia operativa.
- Los asientos están protegidos contra edición/eliminación por Eloquent y forman una cadena SHA-256 mediante `hash_anterior` y `hash_integridad`; `kardex_secuencias` serializa la numeración bajo bloqueo transaccional.
- El monitor web `/inventarios/historial` incorpora filtros, KPIs diarios, semáforos, feed incremental cada seis segundos y una pestaña de toma física con justificación y confirmación SweetAlert2.
- Los comprobantes técnicos se descargan por movimiento y por jornada. El consolidado diario incluye membrete fiscal, operaciones cronológicas, mermas/ajustes y último stock histórico de cada elemento.
- `DatabaseSeeder` es repetible e incorpora roles, permisos, operadores reales de demostración, empresa, catálogo, lotes de apertura y asientos coherentes sin sobrescribir stock existente.

## Auditoría profunda del módulo de Inventario — 14 de septiembre de 2026

Alcance revisado: inventario de productos terminados, materias primas, lotes FEFO/FIFO, mermas, ajustes físicos, Kardex, envases retornables, rutas, permisos, vistas Blade y pruebas de integración. Esta sección registra diagnóstico y propuesta; no autoriza correcciones directas de saldos sin un ajuste físico formal.

### Estado comprobado

- La suite vigente protege compras, producción, delivery y Kardex; `KardexService` es la única escritura directa localizada sobre `inventarios.stock_actual` y `productos.stock`.
- Los seis registros de materias primas existentes cuadran entre `stock_actual` y la suma de `lotes_inventario.saldo_actual`; no existen lotes vencidos con saldo.
- Existe un descuadre histórico pendiente de regularización: `envases_planta.stock_actual = 9,499`, mientras su último asiento de Kardex termina en `10,050`. Debe resolverse mediante acta/toma física y contra-asiento, nunca mediante actualización SQL directa.
- Los cinco productos actuales tienen `incluye_envase = false`, incluso los tipos `bidon_retornable`; por ello el cálculo de envases llenos, en tránsito y en poder del cliente no tiene una fuente maestra confiable.
- La pantalla de racks usa una capacidad supuesta de 100 porque `productos.stock_maximo` no existe, aunque la interfaz la presenta como capacidad real.

### Riesgos y mejoras priorizadas

| Prioridad | Hallazgo | Mejora propuesta | Criterio de aceptación |
|---|---|---|---|
| **P0** | Mermas independientes descuentan stock/Kardex, pero no consumen `saldo_actual` del lote. | Enrutar toda merma por un servicio de movimientos por lote, FEFO/FIFO o lote seleccionado, enlazando `merma`, `consumo_lote` y asiento Kardex. | Después de cada merma: `stock_actual = Σ saldos de lotes` y el costo proviene de los lotes realmente afectados. |
| **P0** | El ajuste físico modifica el stock agregado, pero no los lotes; un ajuste negativo puede bloquear producción y uno positivo crea luego un lote automático sin acta. | Crear `AjusteInventarioService` con conteo por lote, lote de regularización explícito, causa, evidencia y cuarentena cuando corresponda. Eliminar `crearLoteParaSaldoSinTrazar()`. | Ningún consumo fabrica lotes implícitos; todo diferencial tiene ajuste, responsable y referencia Kardex. |
| **P0** | El último Kardex de `envases_planta` no coincide con el stock físico persistido. | Incorporar conciliación stock–último asiento–lotes y ejecutar una regularización autorizada para el saldo histórico detectado. | Cero diferencias entre stock, último asiento y lotes para cada entidad. |
| **P0** | El ciclo de retornables depende de `incluye_envase`, recetas y búsquedas por texto/slug inconsistentes. | Crear catálogo `tipos_envase` y campos explícitos `tipo_envase_id`, `envases_por_unidad`, `es_retornable`; centralizar transferencias de custodia en `EnvaseService`. | Se cumple y reporta: totales = vacíos planta + llenos rack + tránsito + clientes + bajas justificadas. |
| **P1** | Precisión desigual: stock e historial usan 2 decimales, lotes/recetas 3 y costos 4; el stock mínimo sigue siendo entero. | Migración incremental a cantidades `decimal(14,3)`, costos `decimal(14,4)` y totales `decimal(16,2)`, con política única de redondeo. | KG/L/ML mantienen exactamente el mismo saldo en receta, lote, Kardex y reporte. |
| **P1** | Alta inicial de insumo permite stock sin crear lote; la configuración inicial de envases vive en Producción. | Prohibir stock directo en el catálogo y crear un flujo único “Saldo de apertura” dentro de Inventario, con lote, conteo, Kardex y permiso específico. | Todo stock positivo tiene origen de compra, producción, devolución o apertura auditada. |
| **P1** | Eliminar un insumo sólo valida stock y recetas; puede fallar por lotes/historial y destruye identidad de catálogo. | Sustituir borrado por `estado`/archivado, conservar slug e historial, y bloquear desactivación con operaciones pendientes. | Los identificadores históricos nunca se reutilizan ni desaparecen de reportes. |
| **P1** | Rutas de lotes, catálogo y devolución de envases dependen de `modulo produccion`; `modulo kardex` existe pero no protege rutas. | Reorganizar permisos por capacidades: ver inventario, administrar catálogo, ajustar, auditar Kardex y gestionar retornables. | Un almacenero opera inventario sin obtener permisos innecesarios de Producción. |
| **P1** | La vista de racks no pagina ni busca, consulta insumos que no muestra y anuncia tiempo real sin actualizar stock. | Crear un centro de inventario con pestañas Racks/Insumos/Envases, filtros server-side, paginación, actualización incremental y accesos directos a lotes/Kardex. | La pantalla escala a cientos de SKU y refleja movimientos sin recarga completa. |
| **P1** | `stock_maximo` no existe; porcentaje, capacidad y umbral del 20 % son valores visuales supuestos. | Añadir capacidad física, ubicación/rack, lead time, consumo promedio y punto de reposición calculado. | Los porcentajes y alertas derivan exclusivamente de datos configurados. |
| **P2** | El composer global consulta alertas y empresa durante el renderizado de layouts/componentes. | Mover indicadores a un servicio cacheado e invalidar caché tras movimientos; evitar el composer `*`. | Cantidad constante y mínima de consultas por página. |
| **P2** | KPIs y reporte de stock final cargan colecciones completas en PHP. | Agregaciones SQL y consulta “último movimiento por entidad” mediante subconsulta/window function; cachear o encolar PDFs grandes. | Tiempo y memoria estables al superar cientos de miles de asientos. |
| **P2** | El feed del Kardex ignora filtros activos y puede insertar filas ajenas a la búsqueda. | Enviar filtros validados al endpoint o usar eventos broadcast con filtrado por suscripción. | La actualización en vivo nunca rompe el conjunto filtrado mostrado. |
| **P2** | La inmutabilidad del Kardex es Eloquent y el hash omite costo, referencia, fecha y nombre preservado. | Añadir protección de base de datos donde sea portable y firmar todos los campos materiales; crear comando periódico de conciliación. | Una alteración directa de cualquier dato auditable es detectada y notificada. |

### Secuencia de implementación recomendada

1. **Integridad de saldos:** conciliador, regularización histórica y movimientos de lote para ajustes/mermas.
2. **Retornables:** catálogo tipado y servicio de custodia con ecuación de conservación.
3. **Modelo operativo:** precisión decimal, saldos de apertura, estados de catálogo, ubicaciones y capacidades.
4. **UX y permisos:** centro unificado, búsqueda/paginación, alertas accionables y actualización realmente dinámica.
5. **Escalabilidad:** consultas agregadas, caché, reportes en cola y pruebas de concurrencia/invariantes.

## Plan de estabilización funcional integral — previo al reinicio de base de datos

> **Objetivo:** dejar una única fuente de verdad por dominio y evitar que una pantalla, API o proceso operativo pueda confirmar información que otro módulo no pueda reproducir. Este plan se centra en comportamiento transaccional; los saldos de demostración existentes no se consideran datos a migrar.

### Diagnóstico transversal confirmado

| Dominio | Estado actual | Riesgo de sincronización | Decisión de estabilización |
|---|---|---|---|
| Compras → insumos → lotes | `CompraService` recibe bajo transacción, crea Kardex y lote. | Bajo en la recepción normal; el alta inicial aún puede crear stock sin lote. | Mantener Compras como puerta única y crear un flujo explícito de apertura que cree simultáneamente asiento y lote. |
| Producción → consumo → racks | Producción usa FEFO/FIFO para los consumos de recetas y registra el producto terminado en Kardex. | Una merma registrada desde su pantalla independiente descuenta sólo el agregado, no el lote. | Unificar todo consumo y merma en el servicio de lotes; prohibir el egreso agregado para insumos loteables. |
| Toma física → Kardex → lotes | El ajuste genera asiento inmutable y acta de ajuste. | El saldo del inventario cambia sin repartir la diferencia entre lotes. | Reemplazarlo por `AjusteInventarioService`: conteo/regularización por lote y lote de ajuste explícito, sin lotes implícitos posteriores. |
| Venta/POS → stock → caja → crédito | Venta, caja, deuda y cobro se agrupan en transacciones; crédito se reconcilia mediante `CobranzaService`. | Bajo en el camino normal; se requiere prueba de reversión ante fallo entre cada escritura. | Conservar servicios y ampliar pruebas de rollback, idempotencia y concurrencia de correlativos/caja. |
| Pedido móvil → ruta → entrega | El precio se resuelve en servidor; `DeliveryService` bloquea el pedido y sólo admite avance lineal. | Medio para envases: la salida de stock está trazada, pero el número de envases depende de un booleano de producto insuficiente. | Incorporar tipificación de envase y un servicio de custodia; no basar activos retornables en texto, receta o `incluye_envase` aislado. |
| Envases planta/ruta/cliente | Existen movimientos y contadores de cliente. | Alto: no hay una entidad maestra que permita demostrar la ecuación de conservación en cada operación. | Crear `EnvaseService` y un catálogo de tipo de envase, con transferencias origen/destino y reporte de conservación. |
| Pantallas/refresh de datos | El Kardex tiene feed incremental; racks, materias primas, ventas y dashboard dependen en gran parte de recarga. | Medio: el dato persistido es transaccional, pero las vistas abiertas pueden presentar información vencida. | Eventos de dominio después de `commit`, broadcast/polling filtrado y una versión de inventario para refrescar sólo los componentes afectados. |

### Arquitectura objetivo de sincronización

```text
Comando/FormRequest/API
        ↓
Servicio de dominio (transacción + lockForUpdate)
        ↓
Estado maestro + Kardex + lote/custodia + auditoría
        ↓ afterCommit
Evento de dominio → Broadcast / invalidación de caché → paneles y API actualizados
```

Reglas que se aplicarán en todos los servicios:

1. Un comando se procesa una sola vez o se revierte por completo; no habrá actualizaciones parciales visibles.
2. Para cada insumo loteable debe cumplirse `stock_actual = suma(saldo_actual de sus lotes disponibles y controlados)`.
3. Para cada producto terminado, el stock de racks y el último asiento Kardex deben coincidir.
4. Para cada tipo de envase retornable debe poder calcularse `planta vacío + rack lleno + tránsito + clientes + bajas = total adquirido/regularizado`.
5. Los eventos que refrescan interfaces se emiten únicamente tras `commit`; una transacción revertida jamás dispara una actualización visual.

### Ejecución por etapas y criterios de salida

| Etapa | Trabajo | No se hará | Criterio para continuar |
|---|---|---|---|
| **E0 — Contrato de datos** | Inventario de entidades, claves, estados y responsables; retirar rutas/controladores legados no alcanzables o convertirlos en redirecciones seguras. | No se migrarán saldos de prueba. | Cada mutación tiene propietario de servicio, `FormRequest` y prueba de autorización. |
| **E1 — Saldos y lotes** | `AjusteInventarioService`, movimientos de ajuste por lote, merma FEFO/FIFO, apertura auditada y comando de conciliación sólo lectura. | No se crearán lotes `SALDO-INICIAL-*` durante un consumo. | Pruebas de invariante en compra, producción, merma, ajuste y rollback. |
| **E2 — Envases** | Tipos de envase, `EnvaseService`, transferencias de custodia y reporte de conservación. | No se inferirán retornables con `str_contains` ni booleanos ambiguos. | Prueba integral compra → producción → ruta → canje → baja/anulación. |
| **E3 — Comercial y delivery** | Endurecer idempotencia, bloqueos de concurrencia, reversos permitidos y emisión documental post-pago. | No se mezclará el estado financiero con el logístico. | Pruebas de fallo inyectado y doble solicitud para venta, abono y entrega. |
| **E4 — Sincronización de interfaces** | Eventos `afterCommit`, feed filtrado, caché invalidable y polling/broadcast para racks, insumos, dashboard, pedidos y cobranzas. | No se usará un refresh global como sustituto de consistencia. | Dos sesiones abiertas observan el resultado confirmado sin mostrar datos contradictorios. |
| **E5 — Base limpia y demostración** | Migrar desde cero, seeders mínimos coherentes, datos operativos opcionales y recorrido E2E. | No se ejecutará `migrate:fresh` sobre una base con información real sin respaldo/autorización expresa. | `php artisan migrate:fresh --seed`, suite, build y escenarios de tesis aprobados. |

### Cambios prioritarios detectados en código

- `MermaController::store` debe delegar en `LoteInventarioService` para que Kardex, `consumos_lotes`, costo y `saldo_actual` se actualicen como una sola operación.
- `AjusteInventarioController` debe dejar de modificar sólo el agregado; requiere una distribución de diferencias por lote o un lote de regularización identificado, con acta y responsable.
- `LoteInventarioService::crearLoteParaSaldoSinTrazar()` debe desaparecer: un consumo no puede inventar trazabilidad retrospectiva.
- `ProduccionController::storeInsumo` y la configuración de stock inicial deben pasar al flujo de apertura, para no crear stock sin lote ni asociar inventario a Producción por razones administrativas.
- La asignación de envases en `DeliveryService`, `CompletarPedidoAction`, POS, devoluciones y mermas debe concentrarse en un único servicio de custodia.
- El feed del Kardex debe recibir y respetar los filtros visibles; racks, materias primas, pedidos, cobranzas y dashboard deben suscribirse a eventos confirmados o consultar una versión de datos.

### Verificación antes de habilitar operación real

1. Migración desde una base vacía y seed mínimo idempotente.
2. Pruebas automáticas por invariante y por rollback, además de los flujos web/API ya existentes.
3. Prueba de dos solicitudes simultáneas para el mismo stock, compra, pedido, cobranza y correlativo.
4. Prueba de dos sesiones: una opera y la otra visualiza; sólo se actualiza después de confirmada la transacción.
5. Comando de auditoría diario en modo lectura que reporte diferencias sin autocorregirlas; la corrección siempre será una operación autorizada de Kardex.

## Auditoría posterior al reinicio de base — 14 de septiembre de 2026

La base `planta_agua` fue revisada después de aplicar las migraciones. Se encontraron las 40 migraciones en lote inicial, una empresa, tres usuarios activos, seis inventarios, cuatro lotes de apertura y cuatro asientos Kardex. La cadena de integridad está válida, todos los asientos tienen usuario, no existen deudas ni detalles de pedidos huérfanos, y la suma de lotes coincide con el stock de los inventarios existentes.

También se ejecutaron satisfactoriamente la suite de pruebas (`42` pruebas, `263` aserciones), la caché de vistas Blade y el build de Vite. Esto confirma que el esquema puede arrancar sin excepción, pero **no constituye todavía autorización para operación productiva**: los siguientes hallazgos requieren implementación antes de registrar pedidos, ventas y movimientos reales.

| Severidad | Hallazgo confirmado | Impacto operativo | Corrección requerida |
|---|---|---|---|
| **Bloqueante** | El seeder crea insumos y empresa, pero no categorías, productos, proveedores, configuración de precios ni tarifas activas. En la base nueva hay `0` productos y `0` tarifas activas. | `/api/catalogo` responde correctamente pero sin artículos; Flutter no puede mostrar ni pedir productos. | Crear un seeder mínimo comercial idempotente o un asistente de puesta en marcha que obligue a crear categoría, producto activo, tarifa vigente y precio delivery antes de habilitar la API. |
| **Bloqueante** | `CatalogoController` publica categorías y productos sin filtrar `estado`, disponibilidad o tarifa válida; ante datos incompletos puede exponer productos inactivos o precio `0`. | Riesgo de catálogo incorrecto y pedidos rechazados posteriormente. | Publicar sólo productos activos, con tarifa vigente y precio delivery positivo; devolver una causa operativa explícita si no existe catálogo publicable. |
| **Bloqueante** | El pedido móvil sólo comprueba `productos.stock` al crearse; el stock se descuenta recién al entrar a ruta. Dos pedidos simultáneos pueden comprometer el mismo stock. | Sobreventa: ambos pedidos se aceptan y uno falla al despachar. | Crear reserva de stock por pedido, calcular disponibilidad como rack menos reservas activas y liberar/consumir la reserva de forma atómica en ruta, rechazo o expiración. |
| **Bloqueante** | La merma independiente y el ajuste físico cambian el stock agregado/Kardex sin afectar `lotes_inventario`; el consumidor FEFO crea un lote automático si detecta saldo agregado sin lote. | Se rompe el costo real por lote y, más adelante, Producción puede detenerse por falta ficticia de lotes. | Implementar ajuste/merma por lote en un servicio único y eliminar la creación implícita `SALDO-INICIAL-*` durante consumo. |
| **Bloqueante** | La custodia de envases se calcula de forma distinta: POS infiere la receta por texto; delivery/anulación dependen de `incluye_envase`; devoluciones incrementan planta sin representar lote. | No se puede garantizar la conservación de envases ni coincidir stock/lotes después de canjes o bajas. | `EnvaseService`, tipo de envase explícito, movimientos de custodia y reglas únicas para mostrador, delivery, devolución, merma y anulación. |
| **Alta** | El stock de apertura de insumos/envases puede crearse desde controladores administrativos sin una apertura por lote unificada. | Nueva divergencia entre inventario y lotes al iniciar una operación real. | Sustituir ambos endpoints por una única apertura de inventario con acta, lote, Kardex, actor y permiso dedicado. |
| **Alta** | La creación de código de pedido deriva de `max(id)+1`; no es un generador seguro frente a dos inserciones simultáneas. | Colisión de `codigo_comprobante` o error 500 bajo carga móvil. | Usar secuencia/contador bloqueado, UUID operativo o reintento controlado con índice único. |
| **Alta** | Las actividades originadas por app móvil no preservan un `user_id` de personal, porque el token pertenece a `Cliente`; algunas actividades web también delegan implícitamente en `Auth`. | La bitácora no identifica inequívocamente cliente origen y responsable de planta. | Añadir actor polimórfico o `cliente_id` al evento, y exigir siempre el usuario de planta al confirmar/despachar/cobrar. |
| **Media** | Las pantallas fuera de Kardex no reciben eventos después de confirmar una transacción. | Una sesión abierta puede mostrar información vencida aunque la base sea coherente. | Emitir eventos `afterCommit`, invalidar caché y actualizar componentes filtrados por polling/broadcast. |
| **Media** | Venta mostrador y entrega delivery contienen reglas similares, pero separadas, para producto, envase y comprobante. | Cambios futuros pueden corregir un canal y romper el otro. | Extraer servicios para venta/comprobante y envases, dejando controladores como adaptadores HTTP. |

### Resultado de disponibilidad actual

El núcleo técnico inicia y las relaciones persistidas existentes son coherentes; sin embargo, el catálogo comercial está vacío por configuración inicial, no por una caída de API. En consecuencia, antes de conectar Flutter a esta base debe completarse el bloque de catálogo/precios o incorporarse el seeder mínimo indicado. A partir de allí, los cuatro bloqueantes de consistencia se implementarán antes de cargar operaciones reales.

## Mejoras básicas y compatibles para la vista de Inventario

Alcance: `resources/views/inventarios/index.blade.php` y su consulta de lectura. Las siguientes mejoras son incrementales y no cambian los movimientos de stock, Kardex, lotes, recetas, ventas ni delivery.

### Prioridad inmediata, sin migración

- Mostrar únicamente productos activos mediante un scope `activos()` y ordenar por nombre. Esto evita presentar racks dados de baja sin eliminar información histórica.
- Eliminar de `InventarioController::index` la consulta `$insumos`, porque la vista actual no la utiliza, y retirar `whereNotIn('id', [0])`, que no filtra ningún registro real.
- Añadir búsqueda GET por nombre/tipo y filtro `normal`, `bajo` o `sin stock`; mantener los filtros con `withQueryString()`.
- Paginar el listado en lugar de ejecutar `get()`, evitando que la pantalla crezca indefinidamente cuando existan muchos productos.
- Sustituir los textos “tiempo real”, “EN LÍNEA” y “Sincronizado” por “Actualizado al abrir la pantalla” mientras no exista polling o broadcasting real.
- Mostrar tres métricas obtenidas con consultas agregadas: productos activos, productos con stock bajo y productos sin stock.
- Reutilizar `x-erp.status-badge` para normalizar los estados y añadir accesos directos a Kardex y Producción según permisos.

### Mejora opcional de base de datos, incremental

- Agregar a `productos` columnas anulables `stock_maximo` y `ubicacion_rack`. Al ser anulables y añadirse mediante una nueva migración, no afectan datos ni procesos existentes.
- No calcular porcentaje de capacidad cuando `stock_maximo` sea nulo. La vista actual usa `100` como capacidad supuesta; en ese caso debe mostrar sólo stock actual y mínimo configurado.
- Incorporar un índice compuesto `productos(estado, nombreProducto)` si el catálogo crece; es una mejora de lectura sin alterar reglas de negocio.

### Criterios de aceptación

1. La vista no escribe ni recalcula existencias.
2. Todo stock mostrado continúa procediendo de `productos.stock`, actualizado únicamente por `KardexService`.
3. No se presenta capacidad o sincronización como real cuando no existe configuración o actualización automática.
4. La pantalla funciona con cero productos, cientos de productos y filtros combinados.
5. No se eliminan columnas, rutas ni relaciones existentes.

### Corrección de presentación de envases nuevos

- `Envases Nuevos de Bidones 20L` se conserva como concepto de adquisición; una compra recibida traslada el lote una sola vez al fondo físico `envases_planta` para impedir el doble conteo del activo.
- La pantalla de Materias Primas muestra ahora el saldo disponible de los lotes originados en compras de envases nuevos, aunque el registro contable de adquisición mantenga `stock_actual = 0`.
- Las recetas pueden seleccionar `envases_nuevos` para señalar que el producto transfiere un envase al cliente. `envases_planta` queda fuera del editor de recetas y sólo se descuenta al vender o despachar dicho producto.
- Invariante: una compra de 50 envases crea 50 unidades físicas, un lote y un movimiento `COMPRA_NUEVO`; nunca 50 en adquisición más 50 en planta.

## Cierre de integridad lógica del backend — 15 de septiembre de 2026

Se reforzaron los caminos de escritura detectados durante la auditoría sin alterar los contratos comerciales principales:

- `LoteInventarioService` rechaza consumos cuando el stock agregado no coincide con los lotes; ya no crea lotes retrospectivos durante producción.
- Mermas independientes consumen FEFO/FIFO, valorizan los lotes realmente afectados y emiten Kardex con categoría `MERMA`.
- Ajustes físicos de insumos concilian el stock objetivo con los saldos por lote dentro de la misma transacción. Los ingresos por apertura y retornos de envases crean lote y Kardex conjuntamente.
- El alta de productos terminados parte de stock cero y cualquier stock inicial se registra mediante Kardex. La edición de recetas ya no puede sobrescribir `productos.stock`.
- Los productos retornables derivan `incluye_envase` desde su tipo comercial para evitar que mostrador y delivery omitan la custodia por una bandera sin configurar.
- Los pedidos móviles normalizan identificadores, rechazan líneas duplicadas y crean reservas de stock bajo bloqueo. El stock físico se descuenta al entrar a ruta y la reserva cambia a `CONSUMIDA` en esa misma transacción.
- `pedido_secuencias` sustituye `max(id)+1` para evitar colisiones de comprobante bajo solicitudes simultáneas.
- El catálogo sólo publica categorías/productos activos con tarifa delivery positiva y vigente; el campo `stock` representa disponibilidad física menos reservas.
- Registro, login y consulta documental tienen límites de frecuencia. El perfil móvil usa una lista explícita de campos y no expone observaciones internas.
- El buscador web de clientes requiere permisos de Clientes o Ventas; los errores inesperados de pedidos se registran en servidor y no entregan detalles técnicos a Flutter.

### Invariantes reforzados

1. `inventarios.stock_actual = suma(lotes_inventario.saldo_actual)` después de compra, apertura, devolución, consumo, merma o ajuste.
2. `productos.stock disponible = productos.stock físico - reservas RESERVADA` para creación y publicación de pedidos.
3. Una reserva sólo pasa de `RESERVADA` a `CONSUMIDA` al asentarse el egreso de Kardex para salida a ruta.
4. Ningún formulario de catálogo puede modificar stock existente sin Kardex.
5. La API sólo devuelve datos del cliente autenticado y campos expresamente públicos.

La conciliación incremental de aperturas heredadas sólo completa lotes cuando existe stock positivo ya respaldado por Kardex. No modifica el stock agregado, no crea un segundo asiento y aborta si los lotes superan el stock o si falta evidencia histórica.

### Corrección de alerta y seeders de insumos

- `envases_nuevos` es un concepto de compra y no una ubicación física. Se excluye del monitor global de stock crítico; el activo comprado se alerta únicamente mediante `envases_planta`.
- La compra `F001-003` fue comprobada como `RECIBIDA`: 50 unidades en el lote `Lote 001`. Junto con 50 unidades de apertura, el stock físico de planta es 100 y los lotes suman exactamente 100.
- `InventarioSeeder` fue eliminado y `DatabaseSeeder` no crea materias primas ni suministros. El catálogo operativo se configura desde Almacén después de una instalación limpia.
- Los saldos reales deben originarse exclusivamente en Compras, Producción, devoluciones o ajustes autorizados.

### Invariantes operativas vigentes

- Todo cambio de `inventarios.stock_actual` o `productos.stock` se realiza mediante `KardexService` —directamente o a través de la fachada `InventarioService`— y produce un asiento inmutable en `historial_inventarios`.
- Toda adquisición de materia prima nace en `compras`; únicamente el estado `RECIBIDA` crea lotes e incrementa stock mediante `CompraService`.
- Producción consume saldos de `lotes_inventario` por FEFO cuando existe vencimiento y por FIFO en los demás casos; cada asignación queda en `consumos_lotes`.
- Un envase nuevo comprado se incorpora una sola vez al fondo físico `envases_planta`; el SKU de adquisición no duplica el activo.
- Los precios comerciales se resuelven únicamente con `PrecioService`; los campos de precio enviados por Flutter se ignoran.
- Un pedido descuenta racks una sola vez al entrar a ruta (`stock_despachado_at`) y sólo puede avanzar `pendiente → en_ruta → entregado`.
- El ciclo de envases registra origen y destino (`PROVEEDOR`, `PLANTA`, `RACK_LLENO`, `TRANSITO`, `CLIENTE`).
- El POS exige una fila `cierre_cajas` en estado `ABIERTO`; los abonos se vinculan al turno que los recibió.
- Los correlativos fiscales se bloquean y actualizan en el registro único de `empresas` dentro de la transacción.

### API Flutter vigente

| Método | Endpoint | Autenticación | Uso |
|---|---|---|---|
| POST | `/api/clientes` | Pública | Registro y emisión de token |
| POST | `/api/login` | Pública | Login unificado de cliente o repartidor y renovación de `flutter_app` |
| GET | `/api/catalogo` | Pública | Catálogo informativo y tarifas delivery |
| GET | `/api/empresa/identidad` | Pública | Nombre comercial visible, sin datos fiscales |
| GET | `/api/perfil` | Sanctum | Perfil y rol móvil autenticado |
| POST | `/api/logout` | Sanctum | Revocación del token actual |
| POST | `/api/pedidos/crear` | Sanctum + cliente | Pedido con precio de servidor; efectivo, Yape, Plin o transferencia |
| GET | `/api/mis-pedidos` | Sanctum + cliente | Historial propio |
| GET | `/api/pedidos/{id}/tracking` | Sanctum + cliente | Preparación, asignación, ruta o cierre del pedido propio |
| GET | `/api/mis-comprobantes` | Sanctum + cliente | Solo comprobantes financieramente liberados del cliente autenticado |
| GET | `/api/ventas/pdf/{id}` | Sanctum + cliente | PDF propio, liberado y protegido contra IDOR |
| GET | `/api/repartidor/lotes` | Sanctum + repartidor | Lotes propios con únicamente entregas activas, progreso y cantidades derivadas |
| GET | `/api/repartidor/historial` | Sanctum + repartidor | Entregas terminales propias, filtradas y paginadas |
| GET | `/api/repartidor/resumen` | Sanctum + repartidor | Conteos diarios, pendientes, efectivo por cobrar y placa activa |
| POST | `/api/repartidor/lotes/{lote}/iniciar` | Sanctum + repartidor | Inicio atómico de la ruta completa |
| PATCH | `/api/repartidor/pedidos/{pedido}/estado` | Sanctum + repartidor | Confirmación de una entrega propia en ruta |
| POST | `/api/repartidor/pedidos/{pedido}/incidencias` | Sanctum + repartidor | Incidencia propia con conciliación de stock |

Las respuestas JSON ordinarias y de error usan `{ success, message, data }`.

- **Producción** — Control de recetas, llenado de productos, compra de materia prima y registro de mermas.
- **Inventario** — Gestión de insumos (materia prima) y productos terminados en racks, con trazabilidad por lotes e historial de movimientos.
- **Ventas** — Punto de despacho con emisión de comprobantes (Nota de Venta, Boleta, Factura), cierre de caja y generación de tickets/PDF.
- **Pedidos / Delivery** — Gestión de pedidos provenientes de una app móvil (Flutter), con flujo de estados (pendiente → en_ruta → entregado) y conversión automática a venta.
- **Clientes** — CRM con tipos (Persona/Empresa), consulta de documentos (DNI/RUC vía APIs de RENIEC y SUNAT), gestión de envases prestados y condiciones de pago.
- **Finanzas** — Sistema de tarifas y configuración de precios (planta/delivery, minorista/mayorista) con versionado histórico.
- **RRHH** — Asistencias de personal con fichaje autónomo (entrada/salida) y panel administrativo.
- **Seguridad** — Roles y permisos granulares con Spatie Laravel Permission, middleware de verificación de cuenta activa.
- **Empresa** — Configuración de datos fiscales, series de comprobantes y logo institucional.
- **Dashboard** — Panel central con indicadores operativos y gráficos de ventas mensuales.
- **API REST** — Endpoints para la app móvil Flutter (catálogo, autenticación de clientes, pedidos, comprobantes).

---

## 🛠️ Stack Tecnológico

### Backend
| Tecnología | Versión | Propósito |
|---|---|---|
| **PHP** | ^8.3 | Lenguaje del servidor |
| **Laravel** | ^13.7 | Framework MVC principal |
| **Laravel Breeze** | ^2.4 | Scaffolding de autenticación (login, registro, perfil) |
| **Laravel Sanctum** | ^4.0 | Autenticación de API (tokens para app móvil) |
| **Spatie Laravel Permission** | ^7.4 | Gestión de roles y permisos |
| **Barryvdh DomPDF** | ^3.1 | Generación de PDFs (tickets, cierres de caja) |
| **Doctrine DBAL** | ^4.4 | Soporte para modificación de columnas en migraciones |
| **Laravel Tinker** | ^3.0 | REPL interactivo para depuración |
| **Pest** | ^4.7 | Framework de testing |

### Frontend
| Tecnología | Versión | Propósito |
|---|---|---|
| **Blade** | (Integrado en Laravel) | Motor de plantillas del servidor |
| **Tailwind CSS** | ^3.1.0 | Framework de utilidades CSS |
| **Alpine.js** | ^3.4.2 | Interactividad reactiva sin SPA |
| **Vite** | ^8.0.0 | Bundler y dev server para assets |
| **Axios** | ^1.16.0 | Peticiones HTTP asíncronas (AJAX) |

### App Móvil (Externa)
| Tecnología | Propósito |
|---|---|
| **Flutter** | App unificada con experiencia de cliente y operación autorizada del repartidor |
| Consume la **API REST** de este sistema |

### Infraestructura de Desarrollo
| Herramienta | Propósito |
|---|---|
| **Laragon** | Entorno de desarrollo local (Apache/Nginx + PHP + DB) |
| **MySQL** | Base de datos operativa del entorno local |
| **SQLite `:memory:`** | Entorno aislado y protegido para pruebas automatizadas Laravel |
| **Concurrently** | Ejecutar server + queue + logs + vite en paralelo (`composer dev`) |

---

## 🌳 Árbol Estructural del Proyecto

```
planta_agua/
├── app/
│   ├── Actions/
│   │   └── CompletarPedidoAction.php       # Lógica "Puente de Oro": Pedido → Venta
│   │
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Api/
│   │   │   │   ├── CatalogoController.php      # API: Catálogo de productos para Flutter
│   │   │   │   └── ClienteAuthController.php   # API: Registro, login y consulta DNI/RUC
│   │   │   ├── Auth/                           # Controllers de autenticación (Breeze)
│   │   │   ├── Plataforma/
│   │   │   │   ├── DashboardController.php     # Panel de plataforma: empresas y actividad
│   │   │   │   ├── EmpresasController.php      # Alta, edición, estado y "entrar en soporte"
│   │   │   │   ├── EquipoController.php        # SuperAdmins: alta con re-autenticación y auditoría
│   │   │   │   └── AparienciaController.php    # Marca por empresa y sucursal
│   │   │   ├── ActividadController.php         # Auditoría por empresa y sede
│   │   │   ├── AsistenciaController.php        # RRHH: Asistencias y fichaje (reservado en menú)
│   │   │   ├── CategoriaController.php         # Producción: CRUD categorías de productos
│   │   │   ├── ClienteController.php           # CRM: CRUD de clientes
│   │   │   ├── DashboardController.php         # Panel central + gráficos
│   │   │   ├── DeliveryController.php          # (Reservado) Gestión de repartidores
│   │   │   ├── DetalleProduccionController.php # (Reservado) Detalle de órdenes de producción
│   │   │   ├── DetalleVentaController.php      # (Reservado) Líneas de detalle de venta
│   │   │   ├── DeudaClienteController.php      # (Reservado) Deudas de clientes
│   │   │   ├── EmpresaController.php           # Config: Datos fiscales de la empresa
│   │   │   ├── InventarioController.php        # Inventario: Racks, lotes, devolución envases
│   │   │   ├── MermaController.php             # Producción: Registro de pérdidas/mermas
│   │   │   ├── PedidoController.php            # Delivery: Gestión de pedidos (despacho, rutas)
│   │   │   ├── PrecioProductoController.php    # Finanzas: Configuración de tarifas
│   │   │   ├── PrestamoEnvaseController.php    # (Reservado) Préstamo de envases
│   │   │   ├── ProduccionController.php        # Producción: Materia prima, llenado, abastecimiento
│   │   │   ├── ProductoController.php          # Producción: Recetas (productos + insumos)
│   │   │   ├── ProfileController.php           # Perfil: Editar datos del usuario logueado
│   │   │   ├── RolController.php               # Seguridad: CRUD de roles y permisos
│   │   │   ├── UserController.php              # Seguridad: CRUD de usuarios del sistema
│   │   │   └── VentaController.php             # Ventas: POS, tickets, cierre de caja, PDFs
│   │   │
│   │   ├── Middleware/
│   │   │   ├── CheckEstado.php             # Bloquea acceso a cuentas desactivadas (estado=0)
│   │   │   ├── ResolverEmpresaActual.php   # Empresa por petición + modo plataforma
│   │   │   ├── ResolveSedeOperativa.php    # Sede operativa de la sesión
│   │   │   ├── EnsureSedeOperativa.php     # Exige sede operativa cuando aplica
│   │   │   └── EnsureApiRole.php           # Limita la API a clientes y repartidores
│   │   │
│   │   └── Requests/
│   │       ├── Auth/                       # Form Requests de autenticación
│   │       ├── CrearSuperAdminRequest.php  # Alta de plataforma con contraseña actual
│   │       └── ProfileUpdateRequest.php    # Validación de actualización de perfil
│   │
│   ├── Models/
│   │   ├── Actividad.php           # Log de actividades del sistema
│   │   ├── Asistencia.php          # Registro de asistencia de personal
│   │   ├── Categoria.php           # Categorías de productos (Ej: "Bidones", "Botellas")
│   │   ├── CierreCaja.php          # Cierre de caja diario/por turno
│   │   ├── Cliente.php             # Clientes (Authenticatable para login desde app)
│   │   ├── ConfiguracionPrecio.php # Versión de tarifa (cabecera con límite mayorista)
│   │   ├── Delivery.php            # (Reservado) Datos del repartidor
│   │   ├── DetalleProduccion.php   # (Reservado) Líneas de una orden de producción
│   │   ├── DetalleVenta.php        # Líneas de detalle de cada venta
│   │   ├── DeudaCliente.php        # (Reservado) Control de deudas por cliente
│   │   ├── Empresa.php             # Datos fiscales, series, logo, apariencia
│   │   ├── ConfiguracionPlataforma.php # Marca y apariencia de la plataforma
│   │   ├── Sede.php                # Sucursales por empresa (principal y activas)
│   │   ├── ZonaReparto.php         # Zonas de cobertura por sede
│   │   ├── MedioPagoEmpresa.php    # Medios de cobro digitales por empresa
│   │   ├── HistorialInventario.php # Trazabilidad de movimientos de inventario
│   │   ├── Inventario.php          # Insumos/materia prima (stock, alertas, reutilizable)
│   │   ├── Merma.php               # Pérdidas registradas por insumo
│   │   ├── MovimientoEnvase.php    # Movimientos de envases (préstamo/devolución)
│   │   ├── Pedido.php              # Pedidos delivery (desde app Flutter)
│   │   ├── PedidoDetalle.php       # Líneas de cada pedido
│   │   ├── PrestamoEnvase.php      # (Reservado) Préstamos de envases
│   │   ├── Produccion.php          # Órdenes de producción (llenado)
│   │   ├── Producto.php            # Productos terminados (con receta de insumos)
│   │   ├── Rol.php                 # Extiende Spatie Role
│   │   ├── TarifaProducto.php      # Precio por producto dentro de una versión de tarifa
│   │   ├── Trabajador.php          # (Reservado) Datos extendidos del trabajador
│   │   └── User.php                # Usuarios del sistema (HasRoles de Spatie)
│   │
│   ├── Services/
│   │   ├── AprovisionamientoEmpresaService.php # Empresa nueva: sucursal, catálogo y administrador
│   │   ├── SedeOperativaService.php            # Alcance por sucursal y contexto operativo
│   │   └── ...                                 # Ventas, caja, cobranzas, reparto, envases
│   │
│   ├── Support/
│   │   ├── EmpresaActual.php           # Contexto de empresa y modo plataforma
│   │   ├── SystemRoles.php             # Catálogo central de roles
│   │   └── SystemPermissionCatalog.php # Catálogo central de permisos y etiquetas
│   │
│   ├── Providers/
│   │   └── AppServiceProvider.php  # Comparte $empresaGlobal a todas las vistas
│   │
│   └── View/
│       └── Components/
│           ├── AppLayout.php       # Layout principal de la app autenticada
│           └── GuestLayout.php     # Layout de páginas públicas (login, registro)
│
├── database/
│   ├── database.sqlite             # Archivo local auxiliar; las pruebas oficiales usan SQLite :memory:
│   ├── factories/                  # Factories para tests
│   ├── migrations/                 # Historial incremental completo de la base MySQL y compatibilidad de pruebas
│   └── seeders/
│       ├── Concerns/
│       │   └── CreaUsuariosDeEmpresa.php # Alta idempotente de personal por empresa/sede
│       ├── DatabaseSeeder.php            # Orden: empresa → sede → roles → personal → zona → clientes
│       ├── EmpresaOperativaSeeder.php    # Empresa demo y catálogo técnico base sin inventario
│       ├── SedeSeeder.php                # Sucursal principal PTAP-01
│       ├── RoleSeeder.php                # Los siete roles de SystemRoles
│       ├── PermissionSeeder.php          # Permisos del catálogo central
│       ├── RolePermissionSeeder.php      # Permisos canónicos idempotentes por rol
│       ├── AdminUserSeeder.php           # SuperAdmin principal de plataforma
│       ├── SuperAdminSecundarioSeeder.php # Segunda cuenta de plataforma
│       ├── AdministradorEmpresaSeeder.php # Administrador de la empresa demo
│       ├── AdministradorSucursalSeeder.php # Administrador de la sede principal
│       ├── OperadoresPlantaSeeder.php    # Jefe de Planta, Almacenero, Cajero y Repartidor
│       ├── ZonaRepartoSeeder.php         # Zona ZONA-PTAP-01 asignada al repartidor
│       └── ClienteSeeder.php             # Clientes de demostración
│
├── resources/
│   ├── css/                        # Estilos CSS (Tailwind)
│   ├── js/                         # Alpine.js + Axios + app.js
│   └── views/
│       ├── layouts/
│       │   ├── app.blade.php           # Layout maestro (head, body, @yield)
│       │   ├── guest.blade.php         # Layout para visitantes/login
│       │   ├── navigation.blade.php    # Barra de navegación superior
│       │   └── sidebar.blade.php       # Menú lateral con permisos dinámicos
│       │
│       ├── components/                 # Blade components reutilizables (13 componentes)
│       │   ├── modal.blade.php
│       │   ├── primary-button.blade.php
│       │   ├── dropdown.blade.php
│       │   └── ... (input, label, nav-link, etc.)
│       │
│       ├── dashboard.blade.php         # 📈 Panel central con KPIs y gráficos
│       ├── welcome.blade.php           # 🏠 Página de bienvenida pública
│       │
│       ├── ventas/
│       │   ├── index.blade.php         # Listado de ventas del día + cierre de caja
│       │   ├── create.blade.php        # POS: Crear nueva venta
│       │   ├── ticket.blade.php        # Comprobante de venta para impresión
│       │   └── pdf_cierre.blade.php    # PDF de cierre de caja
│       │
│       ├── pedidos/
│       │   ├── index.blade.php         # Panel de gestión de pedidos delivery
│       │   └── ticket.blade.php        # Ticket de pedido entregado
│       │
│       ├── produccion/
│       │   ├── index.blade.php         # Panel de llenado/abastecimiento
│       │   ├── edit.blade.php          # Editar orden de producción
│       │   ├── materiaprima.blade.php  # Gestión de compra de insumos
│       │   ├── recetas.blade.php       # Definición de recetas (producto ↔ insumos)
│       │   └── mermas.blade.php        # Registro de pérdidas/desperdicios
│       │
│       ├── inventarios/
│       │   ├── index.blade.php         # Vista de racks e inventario actual
│       │   └── historial.blade.php     # Historial de movimientos de inventario
│       │
│       ├── clientes/
│       │   ├── index.blade.php         # Listado CRUD de clientes
│       │   └── show.blade.php          # Detalle del cliente (envases, historial)
│       │
│       ├── precios/
│       │   └── index.blade.php         # Configuración de tarifas y precios
│       │
│       ├── roles/
│       │   ├── index.blade.php         # Listado de roles + aviso y etiquetas de permisos
│       │   ├── create.blade.php        # Crear rol con permisos
│       │   ├── edit.blade.php          # Editar rol
│       │   ├── show.blade.php          # Detalle de permisos de un rol
│       │   └── partials/
│       │       └── permission-selector.blade.php # Selector agrupado con etiquetas
│       │
│       ├── plataforma/
│       │   ├── dashboard.blade.php     # Panel de plataforma
│       │   ├── empresas/               # Listado, alta y edición de empresas
│       │   ├── equipo.blade.php        # Equipo de soporte (SuperAdmins)
│       │   └── apariencia.blade.php    # Marca de plataforma, empresas y sucursales
│       │
│       ├── actividades/
│       │   └── index.blade.php         # Auditoría filtrable por sede, tipo y fecha
│       │
│       ├── usuarios/
│       │   ├── index.blade.php         # Listado CRUD de usuarios
│       │   ├── create.blade.php        # Crear usuario con rol
│       │   └── edit.blade.php          # Editar usuario
│       │
│       ├── asistencias/
│       │   ├── index.blade.php         # Panel admin de asistencias
│       │   └── fichar.blade.php        # Fichaje autónomo del trabajador
│       │
│       ├── empresa/
│       │   ├── edit.blade.php          # Configuración de la empresa
│       │   └── sedes/                  # Sucursales y zonas de reparto
│       │
│       ├── auth/                       # Vistas de autenticación (Breeze)
│       └── profile/                    # Editar perfil del usuario logueado
│
├── routes/
│   ├── web.php         # Rutas web protegidas con auth + check.estado + permisos
│   ├── api.php         # Endpoints REST para la app Flutter
│   ├── auth.php        # Rutas de autenticación (Breeze)
│   └── console.php     # Comandos artisan personalizados
│
├── composer.json       # Dependencias PHP
└── package.json        # Dependencias Node.js/Frontend
```

---

## 🗄️ Estructura de Base de Datos

### Diagrama de Relaciones (ER Simplificado)

```mermaid
erDiagram
    USERS ||--o{ VENTAS : "registra"
    USERS ||--o{ PRODUCCIONES : "crea"
    USERS ||--o{ ASISTENCIAS : "ficha"
    USERS ||--o{ HISTORIAL_INVENTARIOS : "ejecuta"
    USERS ||--o{ MERMAS : "reporta"
    USERS ||--o{ ACTIVIDADES : "genera"
    USERS ||--o{ CIERRE_CAJAS : "procesa"
    USERS }o--o{ ROLES : "model_has_roles"
    ROLES }o--o{ PERMISSIONS : "role_has_permissions"

    CLIENTES ||--o{ VENTAS : "compra"
    CLIENTES ||--o{ PEDIDOS : "solicita"
    CLIENTES ||--o{ MOVIMIENTOS_ENVASES : "registra"

    CATEGORIAS ||--o{ PRODUCTOS : "agrupa"
    PRODUCTOS ||--o{ DETALLE_VENTAS : "vendido en"
    PRODUCTOS ||--o{ PEDIDO_DETALLES : "pedido en"
    PRODUCTOS ||--o{ PRODUCCIONES : "producido como"
    PRODUCTOS }o--o{ INVENTARIOS : "receta_producto"
    PRODUCTOS ||--o{ TARIFAS_PRODUCTOS : "precio en"

    VENTAS ||--o{ DETALLE_VENTAS : "contiene"
    PEDIDOS ||--o{ PEDIDO_DETALLES : "contiene"

    CONFIGURACION_PRECIOS ||--o{ TARIFAS_PRODUCTOS : "versiona"
    INVENTARIOS ||--o{ MERMAS : "afectado por"
    INVENTARIOS ||--o{ HISTORIAL_INVENTARIOS : "rastreado en"

    EMPRESAS ||--o{ SEDES : "tiene"
    EMPRESAS ||--o{ USERS : "emplea"
    EMPRESAS ||--o{ CLIENTES : "atiende"
    EMPRESAS ||--o{ ACTIVIDADES : "audita"
    SEDES ||--o{ USERS : "adscribe"
    SEDES ||--o{ ZONAS_REPARTO : "cubre"
    SEDES ||--o{ CIERRE_CAJAS : "opera"
    SEDES ||--o{ ACTIVIDADES : "contextualiza"
    ZONAS_REPARTO }o--o{ USERS : "cobertura_repartidor"
```

### Tablas del Sistema

| Tabla | Descripción | Relaciones Clave |
|---|---|---|
| `users` | Usuarios internos; el personal de plataforma no tiene empresa ni sede | → roles (Spatie), → empresa, → sede, → ventas |
| `clientes` | Clientes (Persona/Empresa), autenticables desde app | → empresa, → pedidos, → ventas, → movimientos_envases |
| `categorias` | Categorías de productos | → productos |
| `productos` | Productos terminados (bidones, botellas, etc.) | → categoría, ↔ inventarios (receta), → tarifas |
| `inventarios` | Insumos/materia prima (agua, envases, tapas, etc.) | ↔ productos (receta), → mermas, → historial |
| `receta_producto` | Tabla pivot: qué insumos y cantidad requiere cada producto | FK: producto_id, insumo_id |
| `proveedores` | Maestro de proveedores y especialidad principal | → compras, ↔ inventarios |
| `compras` | Cabecera de adquisición con estados BORRADOR/RECIBIDA/ANULADA | → proveedor, → responsables, → detalles |
| `detalle_compras` | Materias primas, cantidades, costos y datos declarados del lote | → compra, → inventario, → lote |
| `proveedor_inventario` | Catálogo de insumos autorizados por proveedor | FK: proveedor_id, inventario_id |
| `lotes_inventario` | Existencias por lote, fabricación, vencimiento, saldo y costo | → detalle_compra, → inventario |
| `consumos_lotes` | Asignaciones FEFO/FIFO consumidas por producción o merma | → lote, → producción, → user |
| `ventas` | Ventas realizadas (POS + delivery completado) | → cliente, → user, → detalles, FK: pedido_id |
| `detalle_ventas` | Líneas de cada venta | → venta, → producto |
| `pedidos` | Pedidos de delivery (desde app Flutter) | → cliente, → detalles |
| `pedido_detalles` | Líneas de cada pedido | → pedido, → producto |
| `producciones` | Órdenes de producción/llenado | → producto, → user |
| `detalle_produccions` | (Reservado) Detalle de producción por insumo | |
| `configuracion_precios` | Versiones de tarifa (cabecera) | → tarifas_productos |
| `tarifas_productos` | Precio por producto en cada versión | → configuracion_precio, → producto |
| `historial_inventarios` | Log de todos los movimientos de inventario | → user, polimórfico (tipo_entidad) |
| `mermas` | Pérdidas/desperdicios de insumos | → inventario, → user |
| `cierre_cajas` | Cierres de caja por turno | → user |
| `asistencias` | Asistencia del personal (hora entrada/salida) | → user, → registrado_por (user) |
| `actividades` | Auditoría de cambios con empresa, sede, actor, sujeto y valores anteriores/nuevos | → user, → sede, polimórfico (`sujeto_type`/`sujeto_id`) |
| `movimientos_envases` | Movimientos de envases prestados | → cliente, → user |
| `empresas` | Inquilinos del SaaS: datos fiscales, series, marca y apariencia | → sedes, → usuarios, → clientes |
| `sedes` | Sucursales por empresa; una sola principal activa | → empresa, → usuarios, → zonas, → actividades |
| `zonas_reparto` | Zonas de cobertura por sede | → sede, ↔ repartidores (prioridad principal/apoyo) |
| `medios_pago_empresa` | Medios de cobro digitales por empresa | → empresa |
| `configuracion_plataforma` | Marca y apariencia de la plataforma | Singleton (fuera de empresas) |
| `deliveries` | (Reservado) Datos de repartidores | |
| `prestamo_envases` | (Reservado) Préstamos de envases a clientes | |
| `deuda_clientes` | (Reservado) Deudas pendientes por cliente | |
| `trabajadores` | (Reservado) Datos extendidos de trabajadores | |
| `roles` | Roles del sistema (Spatie) | ↔ permissions, ↔ users |
| `permissions` | Permisos del sistema (Spatie) | ↔ roles |
| `model_has_roles` | Pivot Spatie: user ↔ rol | |
| `model_has_permissions` | Pivot Spatie: user ↔ permiso directo | |
| `role_has_permissions` | Pivot Spatie: rol ↔ permisos | |
| `personal_access_tokens` | Tokens de Sanctum para API | |
| `cache` / `jobs` | Infraestructura Laravel | |

---

## 🧩 Módulos del Sistema — Estado Actual

### ✅ Módulos Completamente Implementados

#### 1. 📈 Dashboard Central
- **Permiso:** `modulo dashboard`
- **Controller:** `DashboardController`
- **Vista:** `dashboard.blade.php`
- **Funcionalidades:**
  - KPIs principales del negocio
  - Gráfico de ventas mensuales (endpoint AJAX: `ventas.grafico-mensual`)
  - Feed de actividades recientes

#### 2. 🛒 Ventas (Punto de Despacho)
- **Permiso:** `modulo ventas`
- **Controller:** `VentaController` (25.6 KB — el más complejo)
- **Vistas:** `ventas/index`, `ventas/create`, `ventas/ticket`, `ventas/pdf_cierre`
- **Funcionalidades:**
  - POS: Crear venta con múltiples productos, búsqueda de cliente
  - Tipo documental vigente: Nota de venta interna. Boleta y Factura se muestran como arquitectura preparada, pero permanecen deshabilitadas hasta integrar emisión electrónica.
  - Series automáticas configurables desde la empresa (NV01, B001, F001)
  - Correlativos automáticos por serie
  - Métodos de pago: Efectivo, Yape, Plin, Transferencia y Crédito autorizado internamente
  - Tipo de entrega: planta / delivery
  - Tipo de cliente: minorista / mayorista (según límite de unidades configurado)
  - Descuento automático de stock de productos e insumos por receta
  - Control de envases prestados/devueltos
  - Ticket de venta imprimible
  - Cierre de caja por turno con PDF descargable
  - API: `misComprobantes/{cliente_id}` y `ventas/pdf/{id}` para la app

#### 3. 🛵 Pedidos / Delivery
- **Permiso:** `modulo delivery`
- **Controllers:** `PedidoController` (13.1 KB)
- **Action:** `CompletarPedidoAction` (lógica "Puente de Oro")
- **Vistas:** `pedidos/index`, `pedidos/ticket`
- **Funcionalidades:**
  - Recepción de pedidos de la app Flutter
  - Panel con estados: Pendiente → En Ruta → Entregado
  - Despacho individual con asignación de trabajador
  - Puesta en ruta masiva de múltiples pedidos
  - **Puente de Oro:** Al marcar "entregado", se genera automáticamente una Venta con todos los detalles migrados (dentro de una transacción DB)
  - Ticket de pedido entregado

#### 4. 🏭 Producción
- **Permiso:** `modulo produccion`
- **Controllers:** `ProduccionController` (21.1 KB), `ProductoController` (6.7 KB), `CategoriaController`, `MermaController`
- **Vistas:** `produccion/index`, `produccion/edit`, `produccion/materiaprima`, `produccion/recetas`, `produccion/mermas`
- **Funcionalidades:**
  - **Materia prima:** CRUD de catálogo y consulta de stock, proveedores, alertas y lotes; sin ingresos valorizados paralelos
  - **Recetas:** Definición de qué insumos y cantidades requiere cada producto (tabla pivot `receta_producto`)
  - **Categorías:** Agrupación de productos (Ej: Bidones, Botellas, Sobres)
  - **Llenado/Abastecimiento:** Proceso que consume recetas por FEFO/FIFO, registra costos por lote y genera stock terminado
  - **Configuración de stock inicial:** Setup de cantidades base
  - **Mermas:** Registro de pérdidas con categoría, motivo, etapa del proceso y observaciones

#### 5. 📦 Inventario Central
- **Permiso:** `modulo inventario`
- **Controller:** `InventarioController`
- **Vistas:** `inventarios/index`, `inventarios/historial`
- **Funcionalidades:**
  - Vista de racks con stock actual de insumos y productos
  - Alertas de stock mínimo
  - Recepción de lotes exclusivamente desde el módulo de Compras
  - Devolución de envases
  - Historial completo de movimientos (polimórfico por tipo_entidad)
  - Trazabilidad por código de lote

#### 6. 🤝 Clientes (CRM)
- **Permiso:** `modulo clientes`
- **Controller:** `ClienteController` (Resource CRUD)
- **Vistas:** `clientes/index`, `clientes/show`
- **Funcionalidades:**
  - CRUD completo de clientes
  - Tipos: Persona / Empresa
  - Consulta automática de DNI/RUC (APIs RENIEC/SUNAT)
  - Condición de pago: Contado / Crédito
  - Comprobante predeterminado
  - Control de envases en poder del cliente
  - Búsqueda AJAX de clientes activos (`clientes/buscar-activos`)
  - Autenticación desde app móvil (el modelo `Cliente` extiende `Authenticatable`)

#### 7. 💰 Configuración de Precios y Tarifas
- **Permiso:** `modulo administrativo`
- **Controller:** `PrecioProductoController`
- **Vista:** `precios/index`
- **Funcionalidades:**
  - Versiones de tarifa (ej: "Tarifa Verano 2026", "Tarifa Invierno 2026")
  - 4 precios por producto: planta normal, planta mayorista, delivery normal, delivery mayorista
  - Límite de unidades para considerar precio mayorista
  - Activación/desactivación de versiones (solo una activa a la vez)
  - Historial de tarifas anteriores

#### 8. 🛡️ Seguridad (Roles y Permisos)
- **Permiso:** `modulo roles` + rol `SuperAdmin` (doble candado)
- **Controller:** `RolController` (Resource CRUD)
- **Vistas:** `roles/index`, `roles/create`, `roles/edit`, `roles/show`
- **Funcionalidades:**
  - Catálogo **compartido por todas las empresas**: solo el SuperAdmin lo administra
  - CRUD de roles con asignación de permisos agrupados y etiquetas del catálogo central
  - Los roles del sistema conservan clave interna y estado bloqueados; se editan nombre visible y permisos
  - Invariantes de alcance (`alcance sucursal`, `modulo delivery`) y rechazo de permisos inventados
  - Deshabilitación solo si el rol no tiene usuarios activos
  - Auditoría de cada alta, edición y cambio de estado con valores anteriores/nuevos
  - Middleware `check.estado` para bloquear cuentas desactivadas
  - Sidebar dinámico según permisos del usuario logueado

#### 9. 👥 Gestión de Usuarios
- **Permiso:** `modulo usuarios`
- **Controller:** `UserController` (Resource CRUD)
- **Vistas:** `usuarios/index`, `usuarios/create`, `usuarios/edit`
- **Funcionalidades:**
  - CRUD de usuarios internos acotado a la empresa y a la sede operativa
  - Listas blancas de roles según el actor (SuperAdmin, Administrador de empresa, Administrador de sucursal)
  - Asignación de sede y visualización del nombre visible del rol
  - Campos: usuario, email, DNI, password, estado (activo/inactivo)
  - Auditoría de alta, edición, estado y cambio de sede

#### 10. 📋 Asistencias y Fichaje (reservado en la navegación actual)
- **Permisos:** `modulo asistencia` (admin), `modulo fichaje` (trabajador) — ambos `active: false` en el catálogo y no asignables desde la interfaz
- **Controller:** `AsistenciaController`
- **Vistas:** `asistencias/index`, `asistencias/fichar`
- **Funcionalidades:**
  - Panel admin: Ver y editar asistencias de todos los trabajadores
  - Fichaje autónomo: El trabajador marca su entrada/salida
  - Estados: Presente, Ausente, Permiso, Vacaciones
  - Registro de quién marcó la asistencia (`registrado_por`)

#### 11. 🏢 Configuración de Empresa
- **Permiso:** `modulo empresa`
- **Controller:** `EmpresaController`
- **Vista:** `empresa/edit`
- **Funcionalidades:**
  - Editar datos fiscales: Razón social, RUC, dirección, teléfono, correo
  - Nombre comercial
  - Configurar series de comprobantes (Nota de Venta, Boleta, Factura)
  - Subir logo de la empresa
  - Mensaje institucional para pie de tickets
  - Los datos se comparten globalmente a todas las vistas via `AppServiceProvider`
  - **Sucursales y zonas:** `EmpresaTerritorioController` administra sedes y cobertura de reparto; el Administrador de empresa es el creador habitual de sucursales y el de sucursal solo opera las de su sede

#### 12. 📱 API REST (para App Flutter)
- **Rutas en:** `routes/api.php`
- **Controllers:** `Api\CatalogoController`, `Api\ClienteAuthController`, `PedidoController@store`, `VentaController`
- **Endpoints:**

| Método | Ruta | Descripción |
|---|---|---|
| `POST` | `/api/clientes` | Registro de nuevo cliente |
| `POST` | `/api/login` | Login de cliente por documento + password |
| `GET` | `/api/consultar-documento/{numero}` | Consulta DNI (RENIEC) o RUC (SUNAT) |
| `GET` | `/api/catalogo` | Catálogo de productos con precios delivery |
| `POST` | `/api/pedidos/crear` | Crear nuevo pedido desde la app |
| `GET` | `/api/mis-comprobantes` | Historial autenticado de comprobantes liberados |
| `GET` | `/api/ventas/pdf/{id}` | Descargar PDF de una venta |

#### 13. 🌐 Panel de Plataforma
- **Acceso:** rol `SuperAdmin` (personal de plataforma, sin empresa ni sede)
- **Controllers:** `Plataforma\DashboardController`, `Plataforma\EmpresasController`, `Plataforma\EquipoController`, `Plataforma\AparienciaController`
- **Rutas:** prefijo `/plataforma` con middleware `role:SuperAdmin`
- **Funcionalidades:**
  - **Panel:** empresas por ventas del mes, actividad y accesos rápidos
  - **Empresas:** alta (con sucursal principal, catálogo base y primer administrador), edición, activación/desactivación y «entrar en soporte»
  - **Equipo de soporte:** alta de SuperAdmins con contraseña actual y auditoría; activación/desactivación con la regla de al menos una cuenta activa
  - **Marca y apariencia:** configuración de la plataforma y personalización por empresa y sucursal, con restablecimiento
  - Navegación separada de los módulos de empresa; el sidebar recuerda la empresa abierta en soporte
  - Acceso a **Roles y permisos**, exclusivo del SuperAdmin

---

### 🔮 Módulos Reservados (Modelos/Tablas creados, pendientes de implementación completa)

| Módulo | Modelo | Tabla | Estado |
|---|---|---|---|
| **Delivery / Repartidores** | `Delivery` | `deliveries` | Tabla y modelo creados, sin controller/vistas |
| **Préstamo de Envases** | `PrestamoEnvase` | `prestamo_envases` | Tabla y modelo creados, sin lógica |
| **Deudas de Clientes** | `DeudaCliente` | `deuda_clientes` | Tabla y modelo creados, sin lógica |
| **Detalle de Producción** | `DetalleProduccion` | `detalle_produccions` | Tabla y modelo creados, sin uso activo |
| **Trabajadores (datos extendidos)** | `Trabajador` | `trabajadores` | Tabla y modelo creados, sin uso activo |

---

## 🔐 Sistema de Permisos

Los permisos se gestionan con **Spatie Laravel Permission** y se verifican mediante middleware por grupo de rutas. La cadena base de toda petición web es `auth` → `check.estado` → `ResolverEmpresaActual` → `ResolveSedeOperativa`; encima se aplican `permission:` y, en el catálogo compartido de roles, el doble candado `permission:modulo roles` + `role:SuperAdmin`.

La fuente única es `App\Support\SystemPermissionCatalog`. Sus **etiquetas** son las que se muestran en el sidebar y en el módulo de roles; las claves técnicas se usan solo en código y validaciones.

### Catálogo activo (visible y asignable)

| Grupo | Permiso técnico | Etiqueta |
|---|---|---|
| General | `modulo dashboard` | Resumen |
| Comercial | `modulo ventas` | Ventas y caja · Punto de venta · Cobranzas |
| Comercial | `modulo clientes` | Clientes |
| Comercial | `modulo delivery` | Reparto |
| Operaciones | `modulo compras` | Abastecimiento · Proveedores · Insumos y suministros |
| Operaciones | `modulo inventario` | Productos terminados · Control y Kardex |
| Operaciones | `modulo produccion` | Catálogo de productos · Producción · Incidencias y mermas |
| Administración | `modulo administrativo` | Tarifas |
| Administración | `modulo empresa` | Empresa |
| Administración | `modulo usuarios` | Usuarios |
| Administración | `modulo roles` | Roles y permisos |
| Alcance operativo | `alcance sucursal` | Operar solo en su sucursal |
| Acciones sensibles | `anular ventas` | Anular ventas |
| Acciones sensibles | `registrar cobranzas` | Registrar cobranzas |
| Acciones sensibles | `ajustar inventario` | Ajustar inventario |

### Permisos reservados (compatibilidad, no visibles)

`modulo asistencia`, `modulo fichaje`, `modulo reportes`, `modulo mantenimiento` y `modulo kardex` se conservan en el catálogo con `active: false` y no se pueden asignar desde la interfaz. Los módulos de asistencias y fichaje siguen en el código como reserva, pero no aparecen en la navegación actual.

### Reglas de gobierno

- **`alcance sucursal`** no se evalúa por nombre de rol sino como permiso: `SedeOperativaService::limitadoASuSede()` lo exige y `ResolverEmpresaActual` nunca se lo aplica al SuperAdmin. El Administrador de empresa no puede recibirlo (invariante validada al editar roles).
- **El catálogo de roles es compartido por todas las empresas**: solo el SuperAdmin lo administra. Los administradores de empresa y sucursal asignan roles existentes, nunca crean ni modifican permisos.
- **Listas blancas de asignación** (`UserController::nombresRolesAsignables()`): SuperAdmin asigna todos los roles salvo el de plataforma; Administrador de empresa asigna Administrador de sucursal y perfiles operativos; Administrador de sucursal solo perfiles operativos.
- **Roles del sistema**: se crean y sincronizan desde `RoleSeeder` y `AprovisionamientoEmpresaService`; la clave interna y el estado están bloqueados en la interfaz. Solo su nombre visible y sus permisos son editables.
- **Invariantes**: el Administrador de sucursal conserva `alcance sucursal`; el Administrador de empresa no lo recibe; el Repartidor conserva `modulo delivery`.
- **Roles personalizados**: solo los asigna el SuperAdmin para evitar escaladas de privilegios desde una empresa.

---

## 🔄 Patrones y Convenciones del Proyecto

### Arquitectura
- **MVC por capas** con Blade para presentación y controladores HTTP delgados
- **Services y Actions** para lógica transaccional (`CobranzaService`, `DashboardService`, `InventarioService`, `PrecioService`, `CompletarPedidoAction`)
- **Form Requests** para autorización, validación y mensajes de entrada (`RegistrarAbonoRequest`, `CrearSuperAdminRequest`)
- **View Composers** para datos globales (empresa en todas las vistas)
- **Contexto multiempresa** con `EmpresaActual` (empresa y modo plataforma) y `SedeOperativaService` (sede y alcance)
- **Catálogos centrales** en `App\Support`: `SystemRoles`, `SystemPermissionCatalog`
- **Middleware personalizado** para control de acceso (`CheckEstado`, `ResolverEmpresaActual`, `ResolveSedeOperativa`, `EnsureSedeOperativa`, `EnsureApiRole`)
- **Componentes Blade ERP** para métricas, badges semánticos y botones con estado de carga

### Nomenclatura
- **Modelos:** Singular en español (`Producto`, `Venta`, `Pedido`)
- **Tablas:** Plural en español (`productos`, `ventas`, `pedidos`)
- **Controllers:** PascalCase en español (`VentaController`, `PedidoController`)
- **Vistas:** Organizadas por módulo (`ventas/index`, `produccion/recetas`)
- **Rutas:** Nombradas con dot notation (`ventas.store`, `pedidos.despachar`)

### Flujo de Datos Clave
1. **Producción:** Compra de insumos → Definir receta → Llenado (consume insumos, genera producto) → Stock en rack
2. **Venta en planta:** Cliente llega → POS (create) → Selección de productos → Descuento automático de stock → Ticket
3. **Venta delivery:** Cliente usa app Flutter → API crea pedido → Panel web gestiona estados → Entregado → "Puente de Oro" genera venta automática
4. **Precios:** Se crea versión de tarifa → Se asignan 4 precios por producto → Se activa la versión → Las ventas usan la tarifa activa
5. **Cobranza:** Venta a crédito → Cuenta `PENDIENTE` → Abonos parciales (`PARCIAL`) → Pago total (`PAGADA`) → Venta/pago del pedido `CANCELADO` → Comprobante disponible en Flutter

### Máquina de estados de Delivery

- `DeliveryService` centraliza todas las transiciones; los controladores no escriben directamente `pedidos.estado_entrega`.
- Transiciones operativas: `pendiente/reprogramacion_pendiente → asignado → en_ruta → entregado`, con salida alternativa `en_ruta → reprogramacion_pendiente` que cierra el intento fallido y conserva abierto el pedido.
- Repetir un estado, saltar directamente a entregado o solicitar cualquier retroceso produce `ValidationException`.
- `CompletarPedidoAction` verifica nuevamente que el pedido esté `en_ruta`, evitando que una llamada interna eluda la máquina.
- El avance masivo recibe IDs explícitos, rechaza vacíos/duplicados y bloquea todos los pedidos con `lockForUpdate()`.
- El lote se valida completamente antes de descontar stock o generar ventas; el fallo de un elemento revierte el conjunto mediante `DB::transaction()`.
- La bandeja web separa Pendientes, Reprogramar, Asignados, En ruta y Entregados; solo el administrador reasigna y solo el repartidor inicia o cierra cada intento desde Flutter.
- El botón maestro actúa sobre los pedidos seleccionados de la página actual y muestra una confirmación irreversible antes de enviar.

### Integridad Clientes, Ventas y Cobranzas

- `deuda_clientes.saldo` es la fuente de verdad para la deuda pendiente mostrada en el perfil del cliente.
- Todo abono exige un turno de caja abierto y se registra dentro de una única `DB::transaction` con bloqueos pesimistas sobre caja, deuda y venta.
- Un pago parcial conserva la venta como `PENDIENTE`; al llegar exactamente a saldo cero, la deuda pasa a `PAGADA`, la venta a `CANCELADO` y `pedidos.estado_pago` a `CANCELADO`. `estado_entrega` no cambia.
- `ventas.metodo_pago_origen` conserva `CREDITO`; `ventas.metodoPago` registra el medio definitivo y `nro_operacion_pago` su referencia digital.
- `cobrado_por_user_id`, `cancelado_at` y `comprobante_disponible_at` preservan operador, fecha de liquidación y momento de publicación móvil.
- La app móvil admite únicamente `efectivo`, `yape`, `plin` y `transferencia`; Yape, Plin y transferencia requieren `nro_operacion`. Crédito, tarjeta y otros medios son rechazados por Laravel.
- Una venta a crédito pendiente puede imprimir su nota de despacho de 80 mm, pero no aparece en `/api/mis-comprobantes` ni permite descargar PDF mediante la API.
- Al pagar totalmente, `CobranzaService` libera el comprobante. Desde ese instante aparece en documentos de Flutter y `/api/ventas/pdf/{id}` permite su visualización nativa.
- Cobranzas admite `?search=` por nombre/documento y `?estado=`; ambos filtros se conservan al paginar.
- La trazabilidad de cobranza muestra el canal comercial, el usuario que originó el crédito y el usuario que registró el último abono.
- Todo ticket comercial muestra comprobante, fecha, cliente/documento, usuario procesador real, canal, método, operación y estado. Las notas crediticias muestran además el saldo pendiente.

### Indicadores gerenciales en tiempo real

- Ventas válidas del día, excluyendo anulaciones, desglosadas por `planta` y `delivery`.
- Cartera total separada entre crédito vigente y crédito vencido según `fecha_limite`.
- Stock acumulado de productos terminados y listas de productos/insumos por debajo de su mínimo operativo.
- Los cálculos están encapsulados en `DashboardService` y usan agregaciones SQL, selección limitada de columnas y carga ansiosa de relaciones.
- Semáforo único: verde para completado/pagado, amarillo para pendiente/en ruta y rojo para mora/anulación/merma crítica.

---

## Integración POS → Reparto

El Punto de Venta posee dos ramas explícitas y no intercambiables:

- **Recojo en planta:** mantiene el flujo inmediato existente `Venta → stock → caja → ticket` y exige una caja abierta del operador.
- **Ruta de reparto:** ejecuta `PedidoService → reserva → DeliveryService/asignación`; no crea venta, movimiento de caja ni comprobante mientras el pedido no esté entregado.

### Responsabilidades y fuentes de verdad

- `PedidoService` es la única entrada compartida para crear pedidos desde Flutter o el POS. Calcula precios en servidor, genera detalles y reservas, asigna correlativo y emite el primer evento de tracking.
- `pedidos.origen` distingue `APP_MOVIL` y `POS`; `creado_por_user_id` registra al operador interno y `referencia_entrega` conserva la referencia propia de ese pedido.
- El POS asigna inmediatamente un repartidor activo y crea un lote en estado `asignado`; la app del repartidor inicia la ruta y consume la reserva al efectuar la salida física.
- `CompletarPedidoAction` permanece como único conversor de pedido entregado a venta. Allí se generan una sola vez venta, caja, comprobante e historial.
- Crédito es una autorización interna disponible para pedidos POS. `StorePedidoMovilRequest` rechaza Crédito y cualquier medio fuera de Efectivo, Yape, Plin o Transferencia.
- Incidencias y reintentos no crean otro pedido: conservan el código original y siguen las reglas generales de merma, Kardex, reintegro y reprogramación.

### Contrato de interfaz

- En reparto, el POS exige repartidor y dirección; referencia, nota y placa son opcionales.
- Tras crear el pedido, el navegador abre la bandeja `Asignados`; no abre ticket porque todavía no existe una venta.
- La bandeja identifica el origen y la app muestra `Crédito autorizado — NO COBRAR` para operaciones internas a crédito.

### Verificación vigente

- Laravel: **92 pruebas, 609 aserciones**.
- Flutter: **14 pruebas** y análisis estático sin observaciones.
- Caso crítico cubierto: reserva sin descuento al crear, descuento único al iniciar ruta y una sola venta/caja al entregar.

---

## 📐 Guía para Añadir Nuevos Módulos

### Checklist para un nuevo módulo:

1. **Migración:** Crear tabla(s) con `php artisan make:migration` — incluir `empresa_id` (y `sede_id` cuando el dato sea territorial)
2. **Modelo:** Crear con `php artisan make:model` — definir `$fillable`, `$casts`, relaciones y el trait `PerteneceAEmpresa`
3. **Controller:** Crear en `app/Http/Controllers/` con los métodos necesarios y aplicar el alcance de sede cuando corresponda
4. **Vistas:** Crear directorio en `resources/views/{modulo}/` con vistas Blade
5. **Rutas:** Agregar grupo en `routes/web.php` protegido con `middleware(['permission:modulo {nombre}'])`
6. **Permiso:** Declararlo en `app/Support/SystemPermissionCatalog` (grupo, etiqueta, descripción y `active`) y ejecutar `php artisan db:seed --class=PermissionSeeder`; luego asignarlo en `RolePermissionSeeder` o en el aprovisionamiento de empresa
7. **Sidebar:** Agregar el enlace en `resources/views/layouts/sidebar.blade.php` con la directiva `@can('modulo {nombre}')`
8. **Roles:** Revisar si el permiso debe integrar `SystemRoles`/listas blancas o si expone datos de alcance empresa a un administrador de sucursal
9. **Pruebas:** Cubrir autorización, aislamiento por empresa/sede y el caso de usuario sin sede
10. **Registrar en CHANGELOG.md** todos los archivos creados/modificados

### Convenciones a respetar:
- Usar **Blade + Alpine.js** para interactividad (NO crear SPAs)
- Usar **Tailwind CSS** para estilos
- Proteger rutas con el permiso correspondiente
- Resolver la empresa con `EmpresaActual` y la sede con `SedeOperativaService`; no leer IDs de empresa o sede desde el formulario sin validarlos
- Registrar movimientos importantes en `Actividad::registrar()` (con `sedeId`, `sujetoType`/`sujetoId` y valores anteriores/nuevos cuando aplique)
- Registrar movimientos de inventario en `HistorialInventario`
- Usar transacciones DB para operaciones que afecten múltiples tablas
- Los seeders deben ser idempotentes y no reiniciar contraseñas ni fabricar inventario
- Las tablas con nombres en español deben declarar `$table` explícitamente en el modelo

---

## 🎨 Sistema de Diseño AquaControl

La interfaz administrativa utiliza un lenguaje visual sobrio, operativo y responsive. La identidad se apoya en azul petróleo (`#10283f`) para navegación, cian para acciones primarias y una escala slate para contenido y superficies. Los colores semánticos se reservan para éxito, alerta, error e información; no deben usarse como decoración.

### Estructura global

- `layouts/app.blade.php`: shell autenticado, alertas globales y contenedor de contenido.
- `layouts/sidebar.blade.php`: navegación agrupada por Comercial, Operaciones y Administración, filtrada por permisos.
- `layouts/navigation.blade.php`: título contextual, fecha, estado del sistema y menú de usuario.
- `layouts/guest.blade.php`: experiencia institucional para autenticación.
- `components/sidebar-link.blade.php`: enlace de navegación con iconografía y estado activo uniforme.
- `resources/css/app.css`: tokens y componentes reutilizables (`surface`, `btn-*`, `data-table`, `status-*`, `metric-*`, campos y encabezados).

### Criterios para nuevas pantallas

1. Usar `page-title`, `page-subtitle` y, cuando corresponda, `page-kicker` para la jerarquía del encabezado.
2. Agrupar contenido relacionado con `surface`; evitar gradientes múltiples, sombras intensas y radios mayores a `rounded-2xl`.
3. Usar `btn-primary`, `btn-secondary` y `btn-danger` según la consecuencia de la acción.
4. Presentar estados con `status-pill` más una variante semántica; el color nunca debe ser la única señal.
5. Mantener texto operativo en `text-sm` o superior, foco visible, etiquetas explícitas y tablas con desplazamiento horizontal en móvil.
6. Respetar `prefers-reduced-motion` y evitar animaciones continuas en indicadores no críticos.

---

## 📦 Comandos Útiles

```bash
# Desarrollo
composer dev                          # Levanta server + queue + logs + vite en paralelo
php artisan serve                     # Solo el server
npm run dev                           # Solo Vite

# Base de datos
php artisan migrate                   # Ejecutar migraciones pendientes
php artisan migrate:fresh --seed      # Recrear BD completa con datos de prueba (destructivo)
php artisan db:seed                   # Ejecutar todos los seeders (idempotente)
php artisan db:seed --class=PermissionSeeder     # Sincronizar permisos del catálogo
php artisan db:seed --class=RolePermissionSeeder # Re-sembrar permisos canónicos por rol

# Pruebas y vistas
php artisan test --compact            # Suite completa sobre SQLite en memoria
php artisan view:cache                # Compilar todas las vistas Blade

# Generación de código
php artisan make:model NombreModelo -m   # Modelo + migración
php artisan make:controller NombreController  # Controller

# Mantenimiento
php artisan cache:clear
php artisan config:clear
php artisan route:list                # Ver todas las rutas registradas
```
## Reparto — etapa 2, Plan 1 (implementado el 28/09/2026)

- Seguimiento sin costo por **última ubicación conocida**, sin vigilancia permanente en segundo plano.
- Flutter registra puntos al iniciar ruta, confirmar entrega, reportar incidencia, actualizar manualmente y cada dos minutos mientras la app del repartidor permanece visible y existe un lote `en_ruta`.
- El seguimiento se pausa al minimizar o abandonar la app, evita capturas simultáneas y se reanuda con un punto inmediato al volver; no solicita ubicación permanente ni trabaja en segundo plano.
- Si el GPS tarda, puede reutilizar una última posición de hasta diez minutos. La falta de permiso, señal o internet nunca bloquea entregas ni incidencias.
- La ubicación es tolerante a fallos: nunca bloquea una entrega, incidencia, venta, caja ni movimiento de inventario.
- Laravel conserva el recorrido por lote, repartidor, pedido, tipo de evento, precisión y fecha de captura.
- La pestaña **En ruta** alterna entre mapa y lista; su leyenda identifica repartidor, lote, placa, sede, zonas, carga pendiente y vigencia de señal.
- El mapa se refresca mientras la pestaña del navegador está visible, representa la precisión aproximada, diferencia destinos pendientes/entregados y consulta como máximo los últimos 100 puntos por lote.
- Semáforo operativo: verde hasta 5 minutos, ámbar hasta 15, rojo después de 15 y gris cuando todavía no existe un punto.
- La asignación territorial es estricta cuando el repartidor tiene cobertura configurada: pedidos clasificados, una sola sede y únicamente zonas asignadas.
- Futuro Plan 2: proveedor con SLA, geocodificación, optimización automática, alertas de desvío y seguimiento en segundo plano; no forma parte de esta etapa.

## Reparto — etapa 1.2, cobertura operativa de repartidores (implementado el 30/09/2026)

- La ficha del usuario muestra la configuración logística únicamente al elegir el rol **Repartidor**.
- Cada repartidor operativo requiere sede base, una zona principal y puede tener varias zonas de apoyo; placa y capacidad aproximada son opcionales.
- **Usuario activo** controla el acceso al sistema y **Disponible para reparto** controla si puede recibir un lote. Ninguno de estos valores representa asistencia laboral.
- **Ocupado** se deriva de la existencia de un lote asignado o en ruta. **Sin conexión** se deriva de la antigüedad de la última ubicación y nunca se edita manualmente.
- Reparto y POS usan la misma consulta de repartidores disponibles; el servicio de asignación vuelve a validar rol, acceso, disponibilidad y ausencia de otro lote activo dentro de la transacción.
- Cambiar el rol a uno distinto de Repartidor elimina sede, zonas, placa, capacidad y disponibilidad logística para evitar datos residuales.
- La API móvil expone el perfil operativo sin cambiar el contrato existente de lotes, entregas ni incidencias.

## Reparto — etapa 1.3, fundamento territorial de clientes y pedidos (implementado el 30/09/2026)

- `cliente_direcciones` permite múltiples domicilios activos por cliente, con alias, dirección, referencia, zona, sede derivada, coordenadas, clasificación y una dirección predeterminada.
- La sede nunca se acepta como decisión del cliente: `ClasificacionTerritorialService` la obtiene exclusivamente desde una zona activa perteneciente a una sede activa.
- Una dirección sin zona se conserva como `SIN_CLASIFICAR`; puede utilizarse como dato del cliente, pero un pedido territorial deberá clasificarse antes de asignarlo a un repartidor con cobertura.
- Cada pedido puede referenciar la dirección utilizada y siempre conserva su propia fotografía de dirección, referencia, distrito, sector, zona, sede y coordenadas.
- Los pedidos históricos no se enlazan retroactivamente a la dirección actual del cliente, porque no existe garantía de que haya sido el domicilio usado originalmente.
- Clientes existentes con información domiciliaria reciben una dirección `Principal` durante la migración. Los campos antiguos permanecen temporalmente para compatibilidad durante la transición de Laravel y Flutter.
- El registro móvil crea la primera dirección con alias, zona activa, domicilio y referencia. La sede se deriva en Laravel y nunca se elige ni se envía como autoridad desde Flutter.
- El alta y edición web siguen el mismo contrato: el operador no escribe sede, distrito ni sector. Selecciona una zona y el backend toma esos tres datos desde la configuración territorial.
- Los alias de domicilio combinan opciones rápidas (Casa, Negocio y Trabajo) con la opción Otro, que exige un nombre personalizado; el contrato es idéntico en Laravel y Flutter.
- Si el cliente no encuentra su zona, puede describir el sector y guardar la dirección como `SIN_CLASIFICAR`. La dirección permanece visible y editable y puede originar un pedido `pendiente`; no puede incorporarse a un lote hasta que el panel Laravel valide una zona activa.
- Crear, actualizar, predeterminar y desactivar direcciones se ejecuta transaccionalmente. Desactivar conserva la trazabilidad y promueve otra dirección activa cuando corresponde.
- Al desactivar una zona, sus direcciones activas quedan `SIN_CLASIFICAR`; al reactivarla recuperan la sede y clasificación sin modificar pedidos históricos.
- La API REST permite listar, crear, editar, predeterminar y desactivar únicamente direcciones del cliente autenticado.
- Clientes web muestra el domicilio histórico y administra sus direcciones; el POS permite escogerlas al crear una ruta de reparto.
- Flutter incorpora **Mis direcciones** en la cuenta y un selector compacto en el checkout. Una dirección sin clasificación se conserva y permite enviar el pedido a revisión; la planificación impide asignarlo hasta completar su clasificación territorial.
- El pedido conserva alias y fotografía territorial aunque la dirección se edite o desactive después. Reparto presenta alias, referencia y acceso a coordenadas cuando existen.
- Compatibilidad de puesta en marcha: la clasificación es estricta desde que existe la primera sede/zona activa; una instalación todavía sin cobertura configurada mantiene temporalmente el flujo heredado.

## Reparto — etapa 1.4, planificación asistida de lotes (implementado el 30/09/2026)

- El encargado inicia la planificación seleccionando un repartidor; la bandeja aplica automáticamente **Solo compatibles** y carga hasta 200 pedidos de sus zonas en una única vista operativa.
- Los destinos se agrupan por zona y se prioriza primero la zona principal, seguida de las zonas de apoyo configuradas en la ficha del repartidor.
- **Seleccionar sugeridos** propone pedidos compatibles hasta completar la capacidad aproximada del vehículo; nunca confirma ni despacha automáticamente.
- El operador puede retirar pedidos de la propuesta, revisar unidades y confirmar expresamente la creación del lote.
- Los pedidos sin clasificar o fuera de cobertura permanecen consultables mediante filtros, pero no pueden marcarse para ese repartidor.
- Un repartidor ocupado o no disponible se muestra como tal y no puede recibir otro lote activo.
- `DeliveryService` vuelve a calcular en servidor las unidades de todos los detalles y rechaza transaccionalmente cualquier lote que exceda la capacidad configurada, aunque se manipule el formulario.
- El límite visual y del endpoint permanece en 200 pedidos por lote para mantener una operación acotada y predecible.

## App móvil — Mi cuenta unificada (implementado el 03/10/2026)

- Cliente y repartidor consumen el mismo contrato autenticado: `GET/PATCH /api/perfil` y `PATCH /api/perfil/password`.
- **Mi cuenta** es una vista de consulta. La edición de nombre, correo y teléfono se realiza en una pantalla exclusiva con su propio botón **Guardar cambios**.
- Cambiar el correo exige la contraseña actual, porque el correo es el canal de recuperación de acceso. El documento, rol, estado y datos territoriales no pueden modificarse desde la app.
- La contraseña se cambia en una pantalla separada que exige contraseña actual, confirmación y la política segura global. La nueva clave debe ser diferente.
- Después de cambiar la contraseña se conservan el token y la sesión del celular actual, y se revocan las demás sesiones móviles.
- El cliente administra destinos únicamente en **Mis direcciones**; el perfil no duplica dirección ni referencia.
- El repartidor puede editar solo sus datos personales. Sede, zona principal, zonas de apoyo, disponibilidad, vehículo y capacidad se muestran en modo lectura y continúan administrándose desde Laravel.
- El perfil siempre consulta Laravel y actualiza la caché local solo después de una respuesta exitosa, evitando datos obsoletos o confirmaciones ficticias.
- `users.telefono` incorpora el contacto del repartidor al mismo modelo utilizado por Usuarios, Reparto y la app móvil.

## Administración — catálogo coherente de roles y permisos (implementado el 03/10/2026)

- Los identificadores internos de Spatie (`modulo ventas`, `modulo compras`, etc.) se conservan para no romper middleware, roles existentes ni sesiones.
- `SystemPermissionCatalog` es la única fuente de nombres y descripciones visibles utilizada por Crear, Editar, Listar, Ver y el seeder de permisos.
- Los permisos se organizan como el sidebar actual: General, Comercial, Operaciones, Administración y Acciones sensibles.
- Un permiso que abre varias opciones del menú las enumera expresamente; por ejemplo, `modulo ventas` se presenta como **Ventas y caja · Punto de venta · Cobranzas**.
- Asistencias, Mi fichaje, Reportes, Mantenimiento y el permiso Kardex histórico quedan documentados en código para una etapa futura, pero no aparecen ni pueden asignarse desde Roles.
- Al editar, cualquier asignación histórica oculta se conserva para no alterar cuentas existentes; en una instalación nueva estos permisos incompletos no se crean ni se asignan automáticamente.
- Los formularios solo admiten identificadores incluidos en el catálogo; manipular el HTML ya no permite crear permisos arbitrarios.
- El listado carga permisos de forma anticipada para evitar consultas repetidas por cada rol y muestra nombres operativos en lugar de claves técnicas.
- El sidebar usa correctamente `usuario` como nombre de la cuenta y no presenta un encabezado Administración vacío cuando un rol solo posee permisos reservados.

## Operación multisede — contexto visual de módulos (Paso 8, implementado el 03/10/2026)

- El encabezado autenticado identifica permanentemente la **sede operativa**; SuperAdmin puede cambiarla desde un selector que publica únicamente sedes activas.
- Punto de venta muestra sede, estado de caja, turno, responsable de apertura y operador actual antes de procesar una operación.
- Ventas y caja limita el historial y sus indicadores a las ventas vinculadas a cierres de la sede operativa seleccionada.
- Cobranzas muestra sede, turno, responsable de apertura y cobrador; lista solo la cartera originada en esa sede y rechaza abonos cruzados aunque se manipule el endpoint.
- Reparto conserva una sola entrada principal y un único botón **Configurar sedes y zonas**, que abre la vista territorial dedicada sin recargar la bandeja con accesos administrativos.
- La cobertura de repartidores reutiliza el módulo Usuarios con filtro de rol y sede y queda accesible desde la vista de configuración para usuarios autorizados; no se creó un catálogo redundante ni otro módulo en el sidebar.
- Las sedes inactivas permanecen administrables en la configuración territorial, pero nunca aparecen como opciones del contexto operativo global.
- Este paso no modifica el contrato móvil, el ciclo de pedidos, inventario ni la lógica de asistencia.

## Operación multisede — cierre integral y regresión (Paso 9, completado el 03/10/2026)

- El flujo de caja compartida quedó verificado para apertura por administrador, uso por vendedores y cobradores de la misma sede, y aislamiento estricto frente a usuarios de otra sede.
- Una entrega toma exclusivamente la caja abierta de la sede del pedido. Reintentar una entrega ya finalizada no duplica venta, detalle, movimiento de caja, comprobante ni salida de inventario.
- SuperAdmin conserva el cambio controlado de contexto entre sedes activas; usuarios ordinarios y cuentas sin sede no pueden ampliar su alcance manipulando la sesión o una petición.
- Cambiar rol limpia datos logísticos incompatibles. Cambiar de sede o deshabilitar un repartidor continúa bloqueado durante una ruta abierta.
- Se añadió una protección equivalente para caja: el responsable de una caja abierta no puede trasladarse de sede hasta que dicha caja sea cerrada.
- Las consultas de Usuarios, Ventas, Caja, Cobranzas y Reparto aplican el alcance territorial en backend; los filtros visuales no constituyen la barrera de seguridad.
- Las rutas críticas de Ventas, Cobranzas, Reparto, Usuarios y Roles fueron auditadas y permanecen detrás de autenticación, cuenta activa y el permiso de módulo correspondiente.
- Estado de validación final: **200 pruebas Laravel y 1,361 aserciones**, caché de vistas correcta, compilación Vite correcta, `composer.json` válido y todas las migraciones aplicadas hasta el lote 14.
- No se ejecutó `migrate:fresh`, no se eliminaron datos y no se alteró el contrato de la aplicación Flutter durante este cierre.

## Reparto — mesa operativa de planificación (implementado el 03/10/2026)

- Los estados Pendientes, Asignados, En ruta, Entregados y Reprogramar forman una barra compacta, semántica, adaptable y persistente durante el desplazamiento.
- Reparto abre en Pendientes de forma predeterminada y presenta hasta 200 pedidos operativos desde el ingreso, agrupados por zona incluso antes de escoger repartidor.
- Seleccionar un repartidor disponible prepara inmediatamente la planificación; no exige un segundo botón y comunica visualmente el recálculo.
- El resumen del repartidor, sede, disponibilidad, cobertura, capacidad, vehículo, selección y confirmación se concentra en un único panel persistente.
- Los pedidos compatibles se preseleccionan dentro de la capacidad configurada. Fuera de cobertura, otra sede y sin clasificar permanecen visibles, pero no se asignan accidentalmente.
- La creación del lote continúa requiriendo confirmación expresa y una nueva validación transaccional en Laravel.

## App móvil — registro de clientes en dos etapas (implementado el 05/10/2026)

- El registro público móvil continúa siendo exclusivo para clientes; los repartidores se crean únicamente desde Usuarios en Laravel con su sede, cobertura, disponibilidad y permisos.
- La pantalla se divide visualmente en **Datos personales** y **Dirección**, conservando los mismos campos, validaciones y contrato de registro existentes.
- El primer paso reúne DNI/RUC, nombre o razón social, correo, teléfono y contraseña. El segundo reúne alias, zona, dirección exacta, referencia y aceptación de condiciones.
- Los campos condicionales aparecen inmediatamente después de su origen: alias personalizado debajo de **Otro** y descripción territorial debajo de **No encuentro mi zona**.
- La dirección sin zona configurada mantiene el flujo acordado: se registra para revisión y la planta confirma cobertura antes de asignar el pedido.
- El análisis estático de la vista finaliza sin incidencias y la suite Flutter completa conserva **19 pruebas aprobadas**.

## Punto de venta — disponibilidad neta protegida (Paso 1, implementado el 08/10/2026)

- La disponibilidad comercial se define una sola vez como **stock físico menos reservas activas de reparto**.
- `StockDisponibleService` centraliza el cálculo, bloquea el producto durante escrituras y coordina ventas inmediatas con la creación concurrente de pedidos.
- El recojo en planta ya no puede consumir unidades comprometidas por pedidos pendientes o reprogramados; si la cantidad excede el saldo neto, toda la transacción se revierte.
- `PedidoService` utiliza la misma regla y el mismo bloqueo, evitando que POS y pedidos compitan por las mismas existencias.
- El POS muestra por producto existencias disponibles y reservadas; sus validaciones visuales usan el saldo neto, no el stock físico bruto.
- El catálogo móvil conserva `stock` como disponibilidad comprable y publica adicionalmente `stock_fisico` y `stock_reservado`, sin romper el contrato Flutter existente.
- Las líneas se bloquean en orden de producto para reducir interbloqueos cuando dos operaciones incluyen varios artículos.
- La regresión específica comprueba reserva, presentación del saldo, rechazo sin efectos parciales y venta exacta del remanente.

## Punto de venta — idempotencia persistente (Paso 2, implementado el 08/10/2026)

- Cada envío de la interfaz POS incorpora un UUID por intento; los errores confirmados generan una clave nueva y una pérdida de conexión conserva la misma para reintentar con seguridad.
- `operaciones_idempotentes` registra actor, alcance, huella canónica de la solicitud, estado y respuesta final sin almacenar credenciales ni el token CSRF.
- La misma clave y los mismos datos devuelven la respuesta original con `Idempotency-Replayed`; no vuelven a crear venta, pedido, cliente Express, dirección, reserva, detalle, caja ni Kardex.
- Reutilizar una clave con datos diferentes o desde otro usuario se rechaza con conflicto HTTP 409.
- `ventas.operacion_uuid` y `pedidos.operacion_uuid` permiten reconciliar una operación si el efecto comercial se confirmó pero la respuesta se perdió antes de cerrar el registro idempotente.
- Un intento fallido queda disponible para reintento con los mismos datos; las escrituras parciales continúan protegidas por las transacciones existentes.
- Las claves en procesamiento tienen una ventana de exclusión y solo pueden recuperarse después de quedar obsoletas, evitando ejecuciones simultáneas.
- La compatibilidad se mantiene para consumidores antiguos: si no envían UUID, Laravel genera uno; la interfaz oficial siempre lo envía.

## Punto de venta — protección territorial de ventas y caja (Paso 3, completado el 08/10/2026)

- **Objetivo cumplido:** tickets, cierres individuales y anulaciones no pueden atravesar sedes mediante manipulación directa de identificadores.
- **Autoridad única:** `AccesoComercialService` determina el alcance desde `venta → cierre de caja → sede`; nunca acepta la sede enviada por el navegador como fuente de autoridad.
- **Lectura histórica:** el personal de la sede propietaria y SuperAdmin pueden auditar documentos. La desactivación posterior de una sede no elimina su trazabilidad.
- **Escritura protegida:** anular exige el permiso sensible existente, pertenencia territorial y una sede activa. La comprobación ocurre con la venta bloqueada dentro de la transacción.
- **Comportamiento seguro:** registros antiguos sin sede verificable no se exponen ni modifican y deberán regularizarse administrativamente.
- **Cobertura confirmada:** los listados, el cierre diario y Cobranzas siguen filtrados en backend por contexto operativo; los comprobantes móviles permanecen aislados por cliente autenticado.
- **Pruebas:** acceso en la misma sede, denegación cruzada, auditoría global, anulación autorizada, ausencia de efectos parciales y bloqueo operativo de sedes inactivas.
- **Estado:** terminado con **210 pruebas y 1,442 aserciones** aprobadas antes de iniciar el Paso 4.

## Punto de venta — activación segura del cliente Express (Paso 4, completado el 08/10/2026)

- **Separación de responsabilidades:** crear un cliente para vender o planificar reparto ya no equivale a entregarle credenciales móviles.
- **Alta interna:** POS y Gestión de clientes asignan una contraseña aleatoria irrecuperable para el operador y dejan `acceso_app_estado = PENDIENTE_ACTIVACION`.
- **Alta autónoma:** cuando el cliente se registra desde Flutter define su contraseña y queda `ACTIVO`, manteniendo el flujo móvil existente.
- **Activación:** con correo disponible, Laravel envía un enlace temporal de un solo uso. El token nunca se guarda en texto plano y vence en 30 minutos por defecto.
- **Sin correo:** el cliente sigue disponible para ventas, pedidos, cobranzas y reparto, pero no puede iniciar sesión hasta añadir un correo y reenviar la invitación desde su ficha.
- **Protecciones:** límite de solicitudes, reemplazo de tokens anteriores, política fuerte de contraseña, revocación de sesiones, verificación del correo y auditoría de la activación.
- **Compatibilidad histórica:** solo las cuentas que realmente usaban DNI/RUC como contraseña fueron migradas a pendiente; las demás conservaron su acceso.
- **Operación:** las variables `CLIENT_ACTIVATION_EXPIRE` y `CLIENT_ACTIVATION_THROTTLE` permiten ajustar vencimiento y frecuencia sin modificar código.
- **Estado:** migraciones 16 y 17 aplicadas sobre la base local sin `migrate:fresh`; compilación Vite aprobada y suite completa en verde con **215 pruebas y 1,488 aserciones**. La demostración local y el despliegue real quedaron documentados en `DEPLOYMENT_HOSTING.md`.

## Punto de venta — servicio transaccional de venta inmediata (Paso 5, completado el 08/10/2026)

- **Autoridad única:** `VentaInmediataService` concentra el recojo en planta; el controlador solo valida, protege la idempotencia, selecciona la sede y entrega la respuesta HTTP.
- **Atomicidad:** caja, cliente Express, stock terminado, Kardex, envases, correlativo, cabecera, detalles, deuda y auditoría se confirman en una misma transacción con reintento ante concurrencia.
- **Bloqueos:** la caja, productos, cliente, existencias y correlativo se resuelven con los bloqueos ya definidos para evitar ventas simultáneas inconsistentes.
- **Separación de canales:** el servicio rechaza operaciones de reparto; estas continúan creando un pedido pendiente mediante `PedidoService`, sin convertirlo anticipadamente en venta.
- **Fallo seguro:** cualquier excepción revierte también efectos ejecutados previamente. Una prueba fuerza un error después de descontar stock y confirma que no quedan cliente, Kardex, venta ni detalles parciales.
- **Compatibilidad:** se mantienen respuesta, número de nota, activación Express, crédito, caja territorial e idempotencia del POS.
- **Verificación:** suite completa aprobada con **216 pruebas y 1,496 aserciones**.

## Punto de venta — flujo visual guiado (Paso 6, completado el 08/10/2026)

- **Paso 1, operación:** el operador elige entre venta inmediata y pedido para reparto antes de completar datos. Si la caja está cerrada, solo se bloquea la venta y reparto permanece disponible.
- **Paso 2, cliente y destino:** recojo solicita únicamente al cliente; reparto presenta la dirección reutilizable con alias, zona, sede derivada, referencia y estado de clasificación, o permite registrar una nueva.
- **Paso 3, productos:** catálogo con búsqueda, filtro por categoría, miniatura, precio del canal, stock físico, reservado y disponible. Todas las cantidades comienzan en cero y el incremento se limita a la disponibilidad.
- **Paso 4, confirmación:** panel lateral fijo en escritorio con pago, resumen compacto, total y explicación explícita de los efectos que se producirán al confirmar cada canal.
- **Continuidad:** se conservaron contrato HTTP, campos, validaciones, cliente Express, direcciones, tarifas, reservas e idempotencia; el cambio es de orden e interacción, no de reglas comerciales.
- **Verificación:** Blade compilado, recursos Vite generados y suite completa aprobada con **216 pruebas y 1,507 aserciones**.

## Punto de venta — retroalimentación integrada (Paso 7, completado el 08/10/2026)

- **Avisos corregibles:** datos incompletos de cliente, destino, productos o stock se muestran en una notificación interna no bloqueante que conserva el contexto y desaparece automáticamente.
- **Errores operativos:** respuestas de validación, idempotencia, servidor y conexión utilizan un modal central coherente con AquaVida; el formulario mantiene sus valores para corregir o reintentar.
- **Búsqueda protegida:** un fallo al consultar clientes deja de pasar inadvertido y explica claramente que la búsqueda no está disponible.
- **Accesibilidad:** los avisos usan `role=status` y `aria-live`; el modal declara título y descripción, recibe foco y admite cierre mediante Enter o Escape.
- **Limpieza:** no permanecen llamadas nativas a `alert()`, `confirm()` ni `prompt()` en las vistas o scripts del módulo Ventas.
- **Verificación:** recursos compilados y suite completa aprobada con **216 pruebas y 1,513 aserciones**.

## Punto de venta — concurrencia, reservas y doble envío (Paso 8, completado el 08/10/2026)

- **Operación en curso:** un segundo reclamo con la misma clave y carga recibe `IDEMPOTENCY_IN_PROGRESS`; nunca existe más de un registro propietario de la operación.
- **Reservas competidoras:** dos pedidos distintos no pueden reservar por encima del stock físico. El intento rechazado no deja pedido, dirección ni reserva parcial.
- **Ventas competidoras:** solicitudes con claves diferentes se serializan mediante los bloqueos de producto; solo consume stock la operación que todavía encuentra saldo disponible.
- **Doble envío HTTP:** dos solicitudes idénticas con la misma cabecera `Idempotency-Key` devuelven la misma venta y correlativo; stock, caja y detalles se afectan una sola vez.
- **Cobertura complementaria:** se conservan las pruebas previas de carga distinta, pedido Express, recuperación tras fallo y reconciliación de respuesta perdida.
- **Alcance de prueba:** SQLite valida determinísticamente las invariantes y estados del candado; los `lockForUpdate` y restricciones únicas utilizados por producción quedan ejercitados mediante solicitudes competidoras serializadas.
- **Verificación final:** regresión específica aprobada con **31 pruebas y 389 aserciones**; suite completa aprobada con **220 pruebas y 1,548 aserciones**.

## Punto de venta — catálogo y reglas de comprobantes (Paso 1, completado el 08/10/2026)

- **Catálogo visible:** el POS presenta Nota de venta, Boleta y Factura; únicamente la Nota de venta está habilitada y los documentos electrónicos se identifican como próximas integraciones.
- **Regla central:** `TipoComprobante` concentra códigos, etiquetas, disponibilidad y normalización para evitar reglas diferentes entre web, app y servicios.
- **Protección integral:** POS, API móvil, `VentaInmediataService` y `PedidoService` rechazan Boleta o Factura hasta que exista un emisor electrónico operativo.
- **Sin efectos parciales:** un documento no habilitado no crea venta, pedido ni reserva y tampoco modifica stock.
- **Preparación futura:** la base conserva los códigos BOLETA y FACTURA, pero su activación queda controlada desde un único punto del dominio.
- **Verificación:** vistas Blade compiladas; pruebas específicas aprobadas con **22 pruebas y 191 aserciones**; suite completa aprobada con **226 pruebas y 1,575 aserciones**.

## Punto de venta — tipo documental y formato de salida (Paso 2, completado el 08/10/2026)

- **Conceptos separados:** `tipo_comprobante` identifica Nota de venta, Boleta o Factura; `formato_comprobante` identifica únicamente su representación visual.
- **Formato actual:** Ticket térmico 80 mm queda habilitado para impresión y visualización. PDF A4 se presenta como formato futuro y no puede enviarse mediante manipulación del formulario o la API.
- **Persistencia:** ventas y pedidos conservan el formato elegido mediante una migración incremental con valor seguro `TICKET_80MM` para registros existentes.
- **Continuidad del reparto:** el pedido conserva tipo y formato desde su planificación, y `CompletarPedidoAction` los transfiere a la venta al confirmar la entrega.
- **Respuesta del backend:** el POS recibe la URL del comprobante desde Laravel en lugar de construirla exclusivamente en JavaScript; la reconciliación idempotente reproduce la misma información.
- **Regla compartida:** `FormatoComprobante` centraliza catálogo, disponibilidad y validación para POS, API móvil y servicios transaccionales.
- **Verificación:** migración aplicada sin eliminar datos, estado de migraciones correcto, vistas compiladas, pruebas específicas aprobadas con **25 pruebas y 211 aserciones** y suite completa con **229 pruebas y 1,595 aserciones**.

## Punto de venta — documento interno, arquitectura electrónica y asistente (Pasos 3–5, completados el 08/10/2026)

- **Denominación responsable:** pantallas, listados, seguimiento y ticket identifican el documento actual como **Nota de venta interna** y explican expresamente que no es un comprobante de pago electrónico.
- **Sin falsa emisión:** se eliminaron las leyendas “Comprobante oficial de pago” del documento actual; los pedidos usan “Constancia interna de pedido”.
- **Puerto futuro:** `EmisorComprobanteElectronico` desacopla el dominio de cualquier SDK, API o proveedor concreto; `ResultadoEmisionElectronica` define una respuesta mínima independiente.
- **Integración desactivada:** `EmisorElectronicoNoConfigurado` y `config/comprobantes.php` mantienen la emisión electrónica bloqueada. La Nota interna nunca puede enviarse a ese puerto y Boleta/Factura continúan deshabilitadas.
- **Asistente real:** el POS muestra una sola etapa a la vez: Operación, Cliente y destino, Productos, y Confirmación.
- **Navegación segura:** Continuar valida los requisitos de cada etapa; Atrás conserva la información; las etapas futuras no pueden saltarse y el envío solo puede ejecutarse desde la etapa 4.
- **Resumen persistente:** canal, cliente, pago, documento, formato, destino, productos y total permanecen visibles en el panel lateral durante todo el proceso.
- **Paso 4 independiente:** la selección de comprobante, formato, método de pago y referencia digital se realiza en el área principal del asistente; el panel lateral queda reservado exclusivamente para confirmar los datos capturados.
- **Verificación:** Blade compilado, pruebas específicas del POS aprobadas con **21 pruebas y 209 aserciones** y suite completa aprobada con **233 pruebas y 1,616 aserciones**.

## Reparto — dashboard administrativo de Pendientes (Paso 1 completado el 08/10/2026)

- **Resumen permanente:** Pendientes presenta métricas generales antes de elegir un repartidor: pedidos pendientes, listos territorialmente, por revisar, sin clasificar, repartidores disponibles y unidades por despachar.
- **Cálculo de servidor:** `ResumenPendientesRepartoService` determina la validez usando clasificación, sede activa, zona activa y correspondencia real entre zona y sede; una zona inactiva no se considera lista.
- **Independencia operativa:** las métricas no dependen del repartidor ni de la selección asistida posterior.
- **Alerta preventiva:** los destinos que necesitan revisión se identifican explícitamente como no asignables todavía.
- **Planificador permanente:** se eliminó la tarjeta transitoria “Selecciona primero un repartidor”. El selector, la ficha operativa, las categorías y la confirmación del lote conservan ahora la misma posición y estructura en todo momento.
- **Categorías visibles:** Principal, Apoyo, Fuera de cobertura, Otra sede y Sin clasificar se presentan como tarjetas diferenciadas; antes de seleccionar repartidor muestran un estado neutro y después muestran los conteos calculados.
- **Actualización asistida:** al cambiar de repartidor se recalculan cobertura, vehículo, capacidad, orden de pedidos y preselección segura sin modificar la estructura visual del dashboard.
- **Desplazamiento corregido:** el planificador conserva su posición dentro del flujo normal de la página y ya no cubre la lista de pedidos en pantallas de menor altura.
- **Filtros compactos:** la búsqueda se mantiene por escalabilidad, pero permanece contraída bajo “Buscar o filtrar pedidos” y se abre automáticamente cuando existen filtros activos.
- **Bandejas por lote:** Asignados, En ruta y Entregados presentan el lote como unidad principal; sus pedidos se consultan al desplegarlo, evitando historiales extensos y repetitivos.
- **Resumen del lote:** cada encabezado muestra estado, repartidor, sede, vehículo, fecha operativa, pedidos, unidades y total. Los registros antiguos sin lote permanecen accesibles como pedidos históricos independientes.
- **Verificación:** vistas compiladas, frontend construido, pruebas territoriales aprobadas con **18 pruebas y 116 aserciones** y suite completa con **235 pruebas y 1,640 aserciones**.

## Reparto — ubicación del destino, Pasos 1–4 completados (9 de octubre de 2026)

### Paso 1 — Presentación para el cliente

- Flutter no expone latitud ni longitud como campos técnicos. Registro y **Mis direcciones** muestran la sección **Ubicación del destino — recomendada** con dos acciones: **Estoy en el destino** y **Elegir destino en el mapa**.
- La explicación aclara que el GPS debe utilizarse estando físicamente en el lugar de entrega; si el cliente se encuentra en otro sitio, debe seleccionar manualmente el destino.
- La ubicación continúa siendo opcional. Rechazar el permiso no impide guardar la dirección ni utilizar dirección y referencia escritas.

### Paso 2 — Captura de ubicación actual

- `DestinoLocationService` centraliza permisos, servicios de ubicación, captura de coordenadas, precisión y fecha, con dependencias sustituibles para pruebas.
- La app conserva la fuente `GPS`, presenta la precisión aproximada y permite ver o cambiar el punto antes de guardar.
- Los permisos denegados o bloqueados producen mensajes y alternativas comprensibles; no cierran la app ni dañan el formulario.

### Paso 3 — Selección manual en mapa

- `SelectorUbicacionDestinoView` permite colocar o mover el marcador y confirmar el punto elegido; la fuente queda registrada como `MAPA`.
- La selección se integra con el alta inicial y la administración posterior de direcciones, reutilizando el mismo modelo `UbicacionDestino`.
- El mapa es un selector del destino, no un sustituto de dirección, referencia o clasificación territorial.

### Paso 4 — Contrato Laravel y persistencia

- La migración incremental `2026_10_09_090000_add_location_metadata_to_cliente_direcciones.php`, aplicada en el lote 19, incorporó precisión, fuente, fecha de captura y estado de verificación sin reiniciar datos.
- `GuardarClienteDireccionRequest`, `ClienteAuthController` y `ClasificacionTerritorialService` validan latitud y longitud juntas, sus rangos, precisión no negativa, fuente `GPS`/`MAPA` y una fecha de captura no futura.
- Crear y editar direcciones continúa protegido por el cliente autenticado; las coordenadas inválidas reciben una respuesta de validación y no dejan registros parciales.
- Laravel normaliza la ausencia de coordenadas como `SIN_UBICACION` y deriva el estado territorial; Flutter consume el mismo contrato al registrar, editar y mostrar una dirección.
- La cobertura automatizada verifica captura GPS, mapa, permisos rechazados, payload móvil, propiedad de la dirección y validaciones del backend.

## Reparto — ubicación del destino, Paso 5 completado (9 de octubre de 2026)

### Fotografía territorial del pedido

- Al confirmar un pedido, Laravel conserva una copia propia de alias, dirección, referencia, distrito, sector, identificadores y nombres de sede/zona, latitud, longitud, precisión, fuente, fecha de captura y estado de verificación territorial.
- La dirección del cliente continúa siendo reutilizable y editable, pero deja de ser la fuente de lectura de un pedido ya confirmado. Un cambio posterior no altera la entrega pendiente, asignada ni histórica.
- Los nombres guardados evitan que renombrar una sede o zona cambie la evidencia visible de pedidos anteriores; las relaciones por ID se mantienen para planificación y reglas operativas.
- La reclasificación desde Pendientes es la única corrección controlada de sede/zona sobre el pedido: exige estado pendiente, una zona activa y deriva nuevamente la sede desde dicha zona.
- La API del repartidor entrega el mismo destino inmutable que utiliza el panel Laravel, incluyendo los metadatos necesarios para la futura validación visual del mapa.
- La migración incremental fue aplicada en el lote 20, completó registros existentes y no reinició la base de datos.
- Verificación final: **236 pruebas y 1,696 aserciones** aprobadas; `npm run build` completado.

## Reparto — ubicación del destino, Paso 6 completado (9 de octubre de 2026)

### Dirección sin zona

- El cliente puede registrar una dirección seleccionando **No encuentro mi zona**, con o sin ubicación geográfica, y usarla para enviar un pedido.
- La API expresa dos decisiones independientes: la dirección permite enviar el pedido, pero requiere clasificación territorial antes de la asignación.
- El pedido conserva el estado `pendiente`, la clasificación `SIN_CLASIFICAR`, la reserva de stock y la fotografía completa del destino. Si recibió coordenadas, mantiene el estado territorial `SIN_ZONA`.
- `DeliveryService` continúa siendo la barrera autoritativa: mientras falten sede y zona activas, el pedido no puede incluirse en ningún lote aunque se manipule el frontend.
- Pendientes muestra el pedido desde el inicio como **Pendiente de clasificación** y diferencia **Ubicación registrada** de **Sin ubicación**. Administración puede revisar el mapa y asignar una zona existente.
- Flutter ya no interpreta “sin zona” como prohibición de compra. Checkout informa que la planta confirmará cobertura y Mis direcciones conserva el mismo lenguaje operativo.
- Compatibilidad: `puede_pedir` se mantiene para clientes anteriores; las versiones actuales consumen `puede_enviar_pedido` y `requiere_clasificacion`.
- Verificación final: Laravel **236 pruebas y 1,707 aserciones**; Flutter sin incidencias y **27 pruebas**; Vite y APK de depuración compilados.

## Reparto — comprobación territorial, Paso 7 completado (9 de octubre de 2026)

### Distancia orientativa y decisión administrativa

- `VerificacionTerritorialService` aplica una única fórmula Haversine a direcciones, pedidos y cambios de configuración; ninguna vista ni cliente móvil replica el cálculo.
- El centro y radio configurados en cada zona son una ayuda operativa, no una frontera legal: **Coherente** se ubica dentro del margen interior, **Cerca del límite** recomienda revisión y **Fuera de zona** exige confirmación administrativa.
- El margen del límite es configurable mediante `REPARTO_ZONE_BOUNDARY_MARGIN_PERCENT` y se limita a valores seguros. Sin coordenadas se conserva `SIN_UBICACION`; sin zona, `SIN_ZONA`; una zona sin geometría queda `PENDIENTE_VERIFICACION`.
- Direcciones y pedidos guardan distancia calculada y radio utilizado. El pedido conserva su propia fotografía para que editar luego la dirección no cambie la evidencia de la operación.
- Una dirección fuera del radio puede originar el pedido, pero este permanece `pendiente / SIN_CLASIFICAR`. `DeliveryService` impide incorporarlo a un lote hasta que administración confirme una zona activa.
- La confirmación desde Pendientes conserva `FUERA_ZONA` y la distancia como observación auditada, pero cambia la clasificación operativa a `CLASIFICADA`; así se diferencia una anomalía pendiente de una decisión humana ya realizada.
- Editar el centro o radio de una zona recalcula direcciones activas y pedidos pendientes/reprogramados vinculados. Los destinos que pasan a quedar fuera vuelven a revisión obligatoria.
- El dashboard muestra alertas separadas para revisión obligatoria y cercanía al límite. Las tarjetas de pedido presentan estado, distancia, radio y acceso al mapa cuando existen coordenadas.
- La API móvil comunica distancia, radio y banderas de revisión; Flutter las presenta en **Mis direcciones** y en la confirmación del pedido sin exponer reglas técnicas al cliente.
- La migración incremental `2026_10_09_150000_add_zone_distance_to_delivery_destinations.php` fue aplicada como lote 21, recalculó los registros existentes y no eliminó información.
- Verificación final: Laravel **239 pruebas y 1,740 aserciones**; Flutter sin incidencias y **28 pruebas aprobadas**; recursos Vite de producción y APK de depuración compilados.

## Reparto — acciones operativas del repartidor, Paso 8 completado (9 de octubre de 2026)

### Contacto y navegación externa

- Cada tarjeta del pedido en la app muestra acciones explícitas **Llamar**, **WhatsApp** y **Cómo llegar**. Los botones de contacto se deshabilitan si el cliente no tiene teléfono; la navegación continúa disponible mientras exista dirección o ubicación.
- `PedidoExternalActionsService` concentra la creación y apertura de enlaces externos. La interfaz no construye URLs ni concatena prefijos telefónicos por su cuenta.
- Los teléfonos peruanos de nueve dígitos reciben el prefijo `51`; un número que ya contiene `+51` se conserva sin duplicarlo. WhatsApp incluye un mensaje breve con cliente y código del pedido.
- **Cómo llegar** solicita la ubicación actual del repartidor y abre Google Maps externamente con origen, destino, modo conducción y navegación. No se incorporó un mapa de navegación embebido.
- Las coordenadas guardadas en la fotografía del pedido tienen prioridad. Si no existen o son inválidas, se usa dirección, sector, distrito y país como destino textual.
- Si GPS o permiso no están disponibles, la acción sigue abriendo Google Maps sin origen explícito para que la aplicación externa resuelva la ubicación actual. Este fallo nunca bloquea entrega, incidencia ni seguimiento.
- Laravel conserva el contrato autoritativo de la API con teléfono, dirección, referencia y coordenadas. El panel web presenta las mismas tres acciones y utiliza la misma prioridad coordenadas → dirección.
- No fue necesaria una migración ni un servicio de mapas de pago. Se reutilizan `url_launcher`, geolocalización en uso y enlaces universales de Google Maps.
- Verificación final: Laravel **239 pruebas y 1,746 aserciones**; Flutter sin incidencias y **33 pruebas aprobadas**; Vite y APK de depuración compilados.

## Reparto — sincronización territorial integral, Paso 9 completado (9 de octubre de 2026)

### Una sola fuente de destino

- `DestinoPedido` concentra la proyección de la fotografía territorial del pedido: alias, dirección, referencia, sede, zona, distrito, sector, coordenadas, precisión, fuente, verificación y destino de navegación.
- La proyección nunca consulta la dirección actual del cliente. Editar posteriormente una dirección no cambia un pedido confirmado ni su historial; la reclasificación administrativa continúa siendo el único cambio territorial controlado.
- Historial del cliente, seguimiento Laravel, API de lotes e historial del repartidor, mapa administrativo, bandeja web y Firestore publican el mismo bloque `destino`.
- Los campos planos de la API del repartidor se conservan temporalmente para versiones móviles anteriores, pero se generan desde la misma proyección y ya no usan la referencia mutable del perfil del cliente.
- Flutter incorpora `PedidoDestino` como intérprete único. Las tarjetas activas e históricas del repartidor, **Cómo llegar** y el historial del cliente priorizan `destino`, con respaldo compatible para respuestas anteriores.
- Firestore guarda únicamente la información territorial necesaria dentro del mapa `destino`; no expone importes, stock ni datos financieros. Los documentos se actualizarán con la siguiente transición de cada pedido.
- La geometría de sedes y zonas no se duplicó: continúa bajo la clasificación y verificación territorial de Laravel. Este paso solamente distribuye su resultado coherente a todos los consumidores.
- No fue necesaria una migración, reinicio de datos ni servicio de mapas de pago.
- Verificación final: Laravel **239 pruebas y 1,775 aserciones**; Flutter sin incidencias y **34 pruebas aprobadas**; Vite y APK de depuración compilados.

## Reparto — verificación integral, Paso 10 completado (9 de octubre de 2026)

### Matriz de aceptación territorial y logística

- Se verificó la captura del cliente ubicado en el destino y la selección manual sobre mapa; ambas generan el mismo contrato territorial y conservan su fuente (`GPS` o `MAPA`).
- Rechazar o bloquear el permiso de ubicación no impide registrar la dirección: Flutter explica la alternativa escrita y, cuando corresponde, permite abrir los ajustes del dispositivo.
- Las ubicaciones dentro, cerca y fuera del radio utilizan la misma regla Haversine de Laravel. Fuera del radio el destino queda observado y no puede incorporarse a un lote hasta una confirmación administrativa auditable.
- Se comprobaron direcciones sin zona con ubicación y sin zona ni ubicación. Ambas pueden originar un pedido pendiente, pero ninguna puede asignarse antes de su clasificación.
- La clasificación administrativa deriva nuevamente sede y zona sin alterar la dirección ni las coordenadas comprometidas; una edición posterior de la dirección reutilizable tampoco modifica pedidos anteriores.
- **Cómo llegar** genera una ruta externa de Google Maps con origen del repartidor y coordenadas del cliente; si no existen, utiliza la dirección escrita.
- Se añadió la cancelación administrativa segura para pedidos `pendiente` o `reprogramacion_pendiente`: exige motivo, registra responsable y fecha, notifica al cliente y conserva el pedido para auditoría.
- Cancelar libera atómicamente las reservas `RESERVADA → LIBERADA`, devuelve inmediatamente esa cantidad al stock disponible y no modifica el stock físico. Un pedido asignado o que ya salió a ruta no puede cancelarse desde planificación.
- Los pagos anticipados se señalan para validación financiera; cancelar el despacho no simula automáticamente una devolución de dinero.
- No fue necesaria una migración ni se eliminaron datos.
- Verificación final: matriz dirigida **30 pruebas y 313 aserciones**; suite Laravel **242 pruebas y 1,796 aserciones**; Flutter sin incidencias y **36 pruebas aprobadas**; Vite y APK de depuración compilados.
