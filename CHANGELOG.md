# 📝 CHANGELOG — Sistema de Gestión en Planta de Agua

> Este archivo registra **todos los cambios significativos** realizados en el proyecto.  
> Formato: cada entrada indica la fecha, el tipo de cambio, los archivos afectados y una descripción.  
> Consultar [PROJECT_PLAN.md](./PROJECT_PLAN.md) para el contexto completo del sistema.

---

---

## [Sin versionar] — 5 de diciembre de 2026

### Inventario — envases en planta, mermas y bajas de lote

- `ENVASES EN PLANTA` — El fondo `CONTROL_ENVASE` representa el total físico real de envases dentro de la planta. La tarjeta usa `EnvaseService::totalPlanta()` como fuente autoritativa compartida con conservación y reportes.
- `SIN VENCIMIENTO` — Los lotes del fondo físico (`FISICO-*`) se crean sin fecha de fabricación ni vencimiento. Compras ya no copia el vencimiento del envase nuevo a la custodia física.
- `BAJA POR VENCIMIENTO` — `LoteInventarioService::darDeBajaVencido` rechaza lotes de `CONTROL_ENVASE`. La baja de un lote `ENVASE_NUEVO` descuenta además la misma cantidad del fondo físico y registra `MovimientoEnvase` tipo `BAJA_FISICA`.
- `EVIDENCIA` — El lote dado de baja se conserva con `saldo_actual = 0` y `estado = 'AGOTADO'`; no se elimina. La merma queda vinculada con `referencia_tipo = 'LOTE_INVENTARIO'` y `referencia_id`.
- `MERMAS` — El formulario de mermas incluye los fondos `CONTROL_ENVASE` para roturas. El consumo físico se registra una sola vez y se crea el movimiento de envase.
- `ALERTAS` — `inventario:marcar-vencidos`, `inventario:alertas` e `InventarioAlertasService` excluyen los lotes de `CONTROL_ENVASE`.
- `MIGRACIÓN` — `2026_12_05_010000_normalizar_lotes_fondo_envases.php` limpia fechas y devuelve a `DISPONIBLE` solo los lotes activos; los lotes con saldo cero se conservan intactos como evidencia.
- `TEST` — 5 pruebas nuevas en `BajaLoteVencidoTest` y refuerzo de `PurchaseSupplyChainTest`. Suite completa: **424 pruebas / 3.100 aserciones**; `npm run build` y `composer audit` correctos.

## [Sin versionar] — 18 de noviembre de 2026

### Plataforma — acceso total del SuperAdmin, roles por perfil y seeders operativos

- `🛰️ ACCESO TOTAL` — `ResolverEmpresaActual` incorpora el **modo plataforma**: un SuperAdmin en `plataforma.*`, `profile.*` o `roles.*` opera sin empresa en contexto; si entra a un módulo de empresa sin elegir una, se resuelve la empresa activa más antigua. La empresa elegida desde el panel (`plataforma.empresas.entrar`) prevalece en la sesión. `EmpresaActual::establecerModoPlataforma()` y el sidebar separan «Plataforma» de «Módulos de empresa» y recuerdan la empresa abierta en soporte. El login de un SuperAdmin aterriza en `plataforma.dashboard`.
- `🛡️ ROLES` — `RoleSeeder` siembra el catálogo completo de `SystemRoles::names()`, incluido **Administrador de empresa**. Al Administrador de sucursal se le suma `registrar cobranzas` y se mantienen fuera inventario, compras, producción y ajuste porque sus tablas no tienen `sede_id`. Se descarta el rol «Soporte»: el equipo desarrollador usa una cuenta de Administrador de empresa.
- `🌱 SEEDERS` — Nuevos `SedeSeeder` (sede principal `PTAP-01`), `SuperAdminSecundarioSeeder` (`superadmin2@aquacontrol.local`), `AdministradorEmpresaSeeder`, `AdministradorSucursalSeeder` y `ZonaRepartoSeeder` (`ZONA-PTAP-01` asignada al repartidor). Nuevo trait `Database\Seeders\Concerns\CreaUsuariosDeEmpresa` para altas idempotentes por correo o usuario que no reinician contraseñas. `OperadoresPlantaSeeder` incorpora Cajero/Vendedor y Repartidor. `DatabaseSeeder` queda ordenado: empresa → sede → roles → permisos → personal → zona → clientes.
- `🚫 SIN INVENTARIO FABRICADO` — `EmpresaOperativaSeeder` llama a `asegurarCatalogoBase(incluirFondoEnvases: false)`: se siembran las categorías de insumo y el envase estándar de 20 L, pero los registros de inventario nacen con la primera operación real.
- `🧴 CATÁLOGO DE ENVASES` — La instalación queda con **solo el bidón retornable de 20 L** como presentación inicial. Se retiró `BIDON_13L` de la migración `2026_09_26_120000_classify_operational_items_and_container_types.php` y de `AprovisionamientoEmpresaService::TIPOS_ENVASE`. La nueva migración `2026_11_18_090000_retirar_presentacion_envase_13l.php` elimina la presentación 13 L en bases existentes **si no tiene inventario, productos, movimientos ni saldos de clientes**; si ya se operó con ella, se conserva intacta. 13 L y cualquier otra medida se agregan desde Almacén → Tipos de envase cuando la operación lo requiera.
- `🔐 SEGURIDAD DE PLATAFORMA` — `CrearSuperAdminRequest` exige `current_password` (re-autenticación) además de usuario, correo y DNI únicos y `Password::defaults()`. `EquipoController` audita alta, desactivación y reactivación con `Actividad::registrarPlataforma()` (`empresa_id` y `sede_id` nulos, sujeto y valores anteriores/nuevos). No se puede desactivar la propia cuenta y siempre debe quedar al menos un SuperAdmin activo. La vista `plataforma/equipo` incorpora el campo «Tu contraseña actual».
- `🖥️ INTERFAZ DE ROLES` — `roles/index` muestra el aviso «El SuperAdmin administra los permisos» y una columna **Permisos** con las etiquetas activas del catálogo (máximo cuatro y resumen «+N más»), sin exponer claves internas.
- `🧪 TEST` — Nuevas suites `PlataformaModoTest` (9), `SuperAdminSecurityTest` (5) y `DatabaseSeederTest` (4): **18 pruebas / 125 aserciones**. Se actualizaron `RoleManagementGuardTest` y `RolePermissionCatalogTest`. Suite completa: **359 pruebas / 2.684 aserciones aprobadas**; `php artisan view:cache` correcto.
- `📄 DOCUMENTACIÓN` — `PROJECT_PLAN.md` actualizado con la jerarquía de acceso, modo plataforma, catálogo de roles, orden de seeders, credenciales de demostración, seguridad de cuentas y puesta en marcha. Se actualizaron también el árbol estructural, los módulos de plataforma y la guía para nuevos módulos.
- `⏭️ PENDIENTE` — Ejecutar `php artisan migrate:fresh --seed` en MySQL y verificar los perfiles en el navegador; la app Flutter aún no envía `X-Empresa`; MFA/doble aprobación y alta de SuperAdmins por CLI quedan para una etapa posterior; `sede_id` en inventario, compras, producción y ajustes para habilitar esos módulos al Administrador de sucursal.

## [Sin versionar] — 13 de noviembre de 2026

### Seguridad — Fase 2E: endurecimiento del módulo de roles

- `🛡️ ROLES DEL SISTEMA` — Nuevo catálogo `app/Support/SystemRoles.php` con `SuperAdmin`, `Administrador de empresa`, `Administrador de sucursal`, `Jefe de Planta`, `Almacenero`, `Cajero/Vendedor` y `Repartidor`. El **SuperAdmin (equipo desarrollador) puede editar los permisos y el nombre visible** de estos roles desde el módulo; la clave interna y el estado siguen bloqueados. El rol `SuperAdmin` es de solo lectura total y se sincroniza siempre con todo el catálogo para evitar dejar la plataforma sin administración.
- `🏷️ NOMBRE VISIBLE` — Nueva migración `2026_11_13_130000_add_nombre_visible_to_roles_table.php`: agrega `roles.nombre_visible`. La empresa puede renombrar comercialmente un rol (`Jefe de Planta` → `Supervisor de Planta`) sin tocar `roles.name`, que es la clave que usan middleware, listas blancas, seeders y consultas. Los formularios de usuarios y el directorio muestran el nombre visible y conservan la clave interna para validar.
- `🔒 INVARIANTES` — El Administrador de sucursal debe conservar `alcance sucursal`; el Administrador de empresa no puede recibirlo; el Repartidor debe conservar `modulo delivery`. Si se intenta romper una regla, la edición se rechaza con validación.
- `📦 SEEDERS` — `RolePermissionSeeder` y `AprovisionamientoEmpresaService` ahora siembran los permisos canónicos solo cuando el rol no tiene ninguno. Los ajustes hechos por el SuperAdmin desde la interfaz no se sobrescriben al volver a sembrar. `SuperAdmin` es la excepción y siempre se sincroniza.
- `🚫 NOMBRES RESERVADOS` — Crear un rol con el nombre de un rol del sistema se rechaza con validación. El permiso `modulo roles` queda deshabilitado en el selector con la etiqueta «Solo SuperAdmin» y se rechaza si se envía manipulando la petición.
- `⏸️ DESHABILITACIÓN SEGURA` — No se puede deshabilitar un rol con usuarios activos: primero deben reasignarse. Esto elimina la ambigüedad de que un rol deshabilitado siguiera concediendo permisos a sesiones existentes.
- `🗂️ AUDITORÍA COMPLETA` — `store`, `update` y `destroy` de `RolController` registran `sujeto_type`/`sujeto_id` y los valores anteriores y nuevos de clave, nombre visible, estado y permisos. Solo se registra cuando hay cambios reales.
- `🖥️ INTERFAZ` — `roles/index`, `create`, `edit` y `show` muestran mensajes de éxito, error y advertencia; el índice distingue «Sistema» de «Personalizado», muestra el nombre visible con la clave interna debajo y deja editar permisos y nombre visible salvo en el rol raíz. El detalle muestra alcance, quién puede asignar el rol y los usuarios activos con su sede y empresa.
- `⚠️ ADVERTENCIAS` — El alta/edición avisa cuando `alcance sucursal` se combina sin módulos operativos, con `modulo empresa`, o cuando el usuario no tiene sede activa.
- `🧪 TEST` — Nueva suite `tests/Feature/RoleManagementGuardTest.php` con 10 pruebas. Suite completa: **344 pruebas / 2.576 aserciones aprobadas**. `php artisan view:cache` correcto.

### Multiempresa — Fases 2B, 2C y 2D: roles de sucursal, auditoría y menús por perfil

- `🎯 ROLES` — Se consolidó el rol **Administrador de sucursal** con `modulo dashboard`, `modulo clientes`, `modulo ventas`, `modulo delivery`, `modulo usuarios` y `alcance sucursal`. El seeder es idempotente y no duplica roles ni permisos. `AprovisionamientoEmpresaService`, `RoleSeeder` y `RolePermissionSeeder` quedaron sincronizados.
- `🛡️ GUARDRAILS` — `UserController::nombresRolesAsignables()` define la lista blanca por actor: el SuperAdmin administra todo salvo el rol de plataforma; el Administrador de empresa crea administradores de sucursal y personal operativo, pero no pares ni roles de plataforma; el Administrador de sucursal solo crea Jefe de Planta, Almacenero, Cajero/Vendedor y Repartidor. Un rol fuera de la lista responde `403` antes de escribir. Un actor sin capacidad de asignación conserva el directorio pero no puede crear ni editar.
- `🏢 CONTEXTO` — El Administrador de sucursal no puede cambiar de sede; el Administrador de empresa solo alterna entre sedes activas de su empresa. Una sede de otra empresa responde `403`. `SedeOperativaService::autorizarAdministracionSede()` permite editar y reactivar una sede sin exigir que ya esté activa, sin abrir la operación normal a sedes inactivas.
- `🗂️ AUDITORÍA` — Nueva migración `2026_11_13_120000_add_sede_and_context_to_actividades_table.php`: `sede_id`, `sujeto_type`, `sujeto_id`, `datos_anteriores`, `datos_nuevos` e índices en `actividades`. `Actividad::registrar()` conserva las llamadas de cuatro argumentos y acepta argumentos nombrados para sede, registro afectado y valores previos/nuevos.
- `📝 EVENTOS` — Se registran cambios de usuarios y contexto, sedes y zonas, ventas y anulaciones, caja, pedidos, verificación de pagos, lotes, rutas, incidencias y avances de reparto. No se auditan lecturas.
- `📊 PANTALLA DE ACTIVIDADES` — Nueva ruta `GET /actividades` (`actividades.index`) con `permission:modulo usuarios`, controlador `ActividadController` y vista `resources/views/actividades/index.blade.php`. Filtra por sede, tipo, fechas y texto; un Administrador de sucursal solo ve su sede y nunca eventos sin sede, incluso manipulando el filtro.
- `🧭 MENÚS 2D` — `User::puedeAdministrarTerritorio()` centraliza el acceso a sucursales y zonas. El Administrador de sucursal ya ve “Sucursales y zonas” en el sidebar; “Empresa” y “Apariencia” siguen ocultos. El Repartidor operativo no ve el enlace en el centro de reparto y recibe `403` en todos los endpoints de `EmpresaTerritorioController`, incluso por URL directa. Las vistas de territorio ocultan “Empresa”, “Medios de cobro” y “+ Nueva sucursal” cuando el perfil no puede usarlos.
- `📈 PANEL` — `DashboardService` y el gráfico mensual filtran ventas, clientes, pedidos, cartera y actividades por la sede del actor. Catálogo, inventario y producción se mantienen como indicadores corporativos.
- `🧪 TEST` — Nuevas suites `AdministradorSucursalTest` (10 pruebas), `AuditoriaSedeTest` (5 pruebas) y `NavegacionPorPerfilTest` (2 pruebas); se amplió `SedeScopeIsolationTest` con los indicadores del panel y se ajustó `OperationalVisualContextTest` al menú por perfil. Suite completa: **334 pruebas / 2.468 aserciones aprobadas**. `php artisan view:cache` correcto.
- `⏭️ PENDIENTE` — Ejecutar `php artisan migrate` en la base real para las columnas de auditoría; verificación visual manual de los cuatro perfiles; la app Flutter aún no envía `X-Empresa`, por lo que **no debe activarse una segunda empresa**.

## [Sin versionar] — 11 de noviembre de 2026

### Multiempresa — Fase 2A: aislamiento operativo por sucursal

- `🎯 PERMISO` — Nuevo permiso **`alcance sucursal`** en `SystemPermissionCatalog` (grupo «Alcance operativo»). Solo los usuarios que lo reciben quedan restringidos a su sede; el SuperAdmin nunca se limita y el rol Administrador de empresa lo excluye para conservar la visión consolidada. El permiso quedó fuera de `rolAdministradorEmpresa()` en `AprovisionamientoEmpresaService`.
- `⚙️ CAPA CENTRAL` — `SedeOperativaService` incorpora `PERMISO_ALCANCE_SUCURSAL`, `SEDE_SIN_ASIGNAR = -1`, `limitadoASuSede()`, `sedeLimite()`, `sedeFiltro()`, `aplicarAlcance()`, `limitarSedes()` y `autorizarSedeDe()`. `sedeFiltro()` devuelve `null` sin restricción, el id propio si hay sede activa y `-1` si el usuario está limitado pero no tiene sede activa.
- `📦 PEDIDOS Y REPARTO` — `PedidoController` filtra index, panel, conteos, resumen, listas de sedes/repartidores e incidencias; autoriza la sede del pedido en cobertura, cancelación, comprobante de pago, confirmación de pago y asignación de lote. `RepartoMapaController` filtra las rutas activas por sede. `ResumenPendientesRepartoService` e `HistorialIncidenciasService` aceptan un `sedeId` opcional y `-1` produce conjunto vacío.
- `🏢 TERRITORIO` — `EmpresaTerritorioController` limita sedes y zonas, bloquea crear sedes y autoriza ver/editar/activar sedes y zonas propias.
- `👥 CLIENTES Y DIRECCIONES` — `ClienteController` aplica alcance en listado, ficha, edición, baja, direcciones, reenvío de activación y búsqueda API. Al crear/editar se fuerza la sede propia y se rechazan zonas ajenas; `storeDireccion`/`updateDireccion` también bloquean zonas de otra sucursal.
- `🛒 VENTAS / POS` — `VentaController::create` carga solo clientes, sedes y zonas de la sucursal. `store` rechaza clientes de otra sede y zonas ajenas; el alta Express se crea con la sede del operador. `VentaInmediataService::resolverCliente()` respeta la sede forzada.
- `🩹 INTEGRIDAD` — `ClasificacionTerritorialService::sincronizarLegacy()` ya no borra la sede del cliente cuando una dirección queda sin zona; `resolverDestinoPedido()` hereda la sede del cliente cuando no hay zona clasificada para que el pedido no quede huérfano.
- `🧪 TEST` — Nueva suite `SedeScopeIsolationTest` con **11 pruebas / 142 aserciones** sobre dos sucursales, operador limitado, administrador consolidado y usuario limitado sin sede activa. Suite Laravel completa: **316 pruebas y 2.367 aserciones aprobadas**; `php -l` y `php artisan view:cache` correctos.
- `⏭️ PENDIENTE` — Fase 2B: crear el rol **Administrador de sucursal**, asignarle `alcance sucursal`, guardrails de roles y pantalla de asignación. La app Flutter aún no envía `X-Empresa`; **no activar una segunda empresa hasta actualizarla**.

## [Sin versionar] — 02 de noviembre de 2026

### Tarifas — nueva versión comercial posterior a una tarifa vencida

- `🎯 FLUJO` — Al configurarse una nueva tarifa cuando la vigente ya venció, el borrador se crea ahora desde la última tarifa **HISTÓRICA** (con sus precios base) en lugar de quedar sin origen, con lo que el modal de matriz de precios arranca con precios editables en lugar de productos sin precio.
- `⚙️ BACKEND` — `PrecioService::crearBorrador()` usa la tarifa vigente si existe y, en su defecto, la última histórica como origen (`ultimaHistorica()`).
- `🧱 DOMAIN` — Nuevas excepciones de dominio `TarifaVencidaException` y `PrecioNoConfiguradoException` reemplazan los `RuntimeException` genéricos de resolución de precios, para que POS y catálogo distingan «sin tarifa vigente» de «producto sin tarifa completa».
- `📦 DESGLOSE` — Nuevo `PrecioService::resolverPrecioConDesglose()` expone precio regular, tramo mayorista, descuento por volumen y precio unitario aplicado; `resolverPrecio()` conserva su contrato de retorno (`float`) delegando en el desglose.
- `🎨 PANEL` — El borrador indica su versión base («Basado en …») y el conteo de productos pendientes antes de publicar; el mensaje distingue «Listo para revisión» de «N producto(s) pendiente(s) antes de publicar».
- `🧪 TEST` — `PricingVersionWorkflowTest` incorpora casos de herencia desde histórica, `TarifaVencidaException`, `PrecioNoConfiguradoException` y desglose con descuento por volumen; suite completa: **263 pruebas aprobadas**.

## [Sin versionar] — 30 de octubre de 2026

### Reparto — lote acumulativo por capacidad y bloqueo al iniciar ruta

- `🎯 REGLA` — La disponibilidad del repartidor depende ahora de dos condiciones operativas: **no haber iniciado ruta** y **tener cupo** en su vehículo. Mientras el lote siga en `asignado`, los pedidos nuevos se agregan **al mismo lote** hasta completar `capacidad_vehiculo_unidades`; al iniciar la ruta desde la app o al llenar el cupo, deja de recibir pedidos.
- `⚙️ BACKEND` — `User::scopeDisponiblesParaReparto()` excluye solo lotes `en_ruta`. Se añadieron `lotePendiente()`, `loteEnRuta()`, `unidadesEnLotePendiente()`, `cupoRestante()`, `estadoReparto()` y `puedeRecibirLote()` recalculado. `capacidad_vehiculo_unidades = null` se interpreta como **sin límite** (solo la ruta bloquea).
- `🧮 CAPACIDAD` — `DeliveryService::asignarLote()` reutiliza el lote `asignado` del repartidor, suma `pedido_detalles.cantidad` de las entregas previas y valida el cupo acumulado antes de insertar. Bloquea con el cupo disponible en el mensaje y registra actividad diferenciada (lote nuevo vs. pedidos agregados).
- `📊 PLANIFICADOR` — `PlanificacionRepartoService::sugerencias()` y `resumen()` descuentan las unidades ya comprometidas. El panel expone `unidades_comprometidas`, `capacidad` y `cupo_restante`, y preselecciona solo lo que cabe en el cupo restante.
- `🎨 PANEL` — Las tarjetas muestran los estados **Libre / Preparando lote (X/Y) / Lote lleno / En ruta / No disponible**. El botón cambia a **Agregar al lote** cuando ya existe un lote preparado y se deshabilita cuando el repartidor inició ruta o llenó su cupo. El KPI `repartidores_disponibles` cuenta solo a quienes pueden recibir.
- `📱 APP MÓVIL` — `GET /api/repartidor/resumen` devuelve `estado_operativo` (`en_ruta`, `con_lote`, `disponible`, `no_disponible`), `estado_reparto`, `unidades_en_lote` y `cupo_restante`; `GET /api/repartidor/lotes` incluye `unidades` y `capacidad`. La tarjeta del lote en Flutter muestra el avance `X/Y unidades`, la etiqueta **LOTE LLENO** y el aviso de cupo restante. El contrato anterior se conserva.
- `🧪 TEST` — Nuevas pruebas en `DeliveryTerritoryTest`: agregar al mismo lote, cupo acumulado, bloqueo al iniciar ruta y sugerencia con cupo restante. Suite backend completa: **259 pruebas aprobadas**. Flutter: `flutter analyze` limpio y **51 pruebas aprobadas**.
- `📐 DIAGRAMA` — Se actualizó el diagrama de flujo de pedidos y distribución conservando los 4 carriles originales. Ahora incluye inicio/fin, simbología y las decisiones completas de pago, stock y clasificación territorial, además de los 5 puntos del reparto: disponibilidad con cupo y sin ruta, capacidad acumulada X/Y, crear/agregar al lote, estado asignado con cupo y cierre del lote al iniciar ruta. Archivos: `docs/diagramas/diagrama-flujo-reparto-aquavida.html`, `.svg` y `.png`.

## [Sin versionar] — 29 de octubre de 2026

### Empresa — medios de cobro con configuración general única

- `🎯 DECISIÓN` — La empresa opera con una sola configuración de Yape, Plin y transferencia para todos los clientes. La configuración por sede queda reservada para una etapa futura y hoy se ignora a propósito.
- `🩹 FIX` — Se corrigió la resolución de medios: `MediosCobroDisponiblesService` usaba `merge()` sobre una colección Eloquent, que fusiona por clave primaria y devolvía el medio general **junto** con el de la sede. Ahora resuelve exclusivamente `alcance_clave = GENERAL` y entrega una sola entrada por medio, sin duplicados.
- `⚙️ BACKEND` — El servicio conserva la firma `resolver(?int $sedeId)` para no romper el contrato móvil: la sede de la dirección se informa como contexto del destino, pero ya no filtra ni reemplaza medios.
- `🎨 PANEL` — `Empresa → Medios de cobro` deja de mostrar el selector de alcance y presenta un aviso de configuración general. Al guardar se escribe siempre `alcance_clave = GENERAL` con `sede_id = null`, aunque llegue un `sede_id` en la petición.
- `🔐 API` — `GET /api/medios-cobro` mantiene el mismo contrato (`data.sede`, `data.medios`, `qr_url`); el QR sigue en almacenamiento privado y solo se sirve para medios resueltos del cliente. Los mensajes de indisponibilidad ahora indican que el medio no está habilitado **por la empresa**, no por el destino.
- `🗄️ DB` — La columna `sede_id` y el alcance `SEDE:{id}` permanecen en `medios_pago_empresa` para la etapa futura; no se borraron datos ni se agregaron migraciones.
- `📱 APP MÓVIL` — El checkout (`lib/views/orders_view.dart`) ya consumía `GET /api/medios-cobro` con `direccion_id` y descargaba el QR autenticado; se ajustaron los textos a la configuración general y se añadió una validación previa al envío para no aceptar un medio que el panel deshabilitó mientras el checkout estaba abierto. `flutter analyze` sin incidencias y **51 pruebas** aprobadas.
- `🧪 TEST` — `EmpresaMediosCobroTest` y `MediosCobroApiTest` aprobaron **6 pruebas y 33 aserciones**, incluidos el guardado forzado en general y la verificación de que una configuración por sede no altera ni duplica la respuesta. Regresión de pagos móviles, flujo operativo, cancelación y marca de empresa: **19 pruebas y 260 aserciones**. Se actualizó `OperationalVisualContextTest` para comprobar el enlace real al centro de configuración de reparto (`route('reparto.configuracion')`) en lugar del rótulo retirado «Configurar sedes y zonas». Suite completa: **255 pruebas y 1913 aserciones, todas aprobadas**. Vite y vistas compilados.

## [Sin versionar] — 27 de octubre de 2026

### Reparto — centro de asignación por repartidor y resumen rediseñado

- `🎯 FLUJO` — Al elegir repartidor, la bandeja de **Pendientes** se reordena para asignar rápido: primero **Pagos por verificar** (porque bloquean el lote), después los pedidos de sus zonas configuradas —principal y apoyo— ya preseleccionados, y al final **Sin clasificar** para aceptar o descartar por fraude. Los pedidos de la misma sede fuera de cobertura y los de otra sede dejan de listarse en esa vista.
- `✅ CONFIRMACIÓN` — Confirmar el comprobante desde el visor privado devuelve el pedido a la bandeja ya como compatible; al recargar, la propuesta automática lo deja seleccionado junto con el resto de sugerencias que caben en la capacidad del vehículo.
- `🔀 ORIGEN` — Seleccionar repartidor fuerza `origen=todos`, porque su zona puede contener pedidos POS que también deben entrar al lote; el filtro App/POS se recalcula sin conservar selecciones que dejan de ser visibles.
- `🧭 NAVEGACIÓN` — El resumen general funciona como navegación por bandejas: cada tarjeta cambia la vista sin salir del centro de reparto y **Descartados** abre la bandeja de cancelados con su auditoría.
- `🎨 RESUMEN` — El resumen pasó de una cuadrícula pegada con divisores a tarjetas `rounded-xl` con separación, borde suave, hover elevado e iconos de 7×7. La bandeja activa dejó de pintarse en negro: usa un tinte suave con anillo del color de cada bandeja (ámbar, violeta, sky, emerald, rose o slate) e icono relleno.
- `🖼️ DETALLE` — **Atención** se presenta como tarjeta degradada ámbar que resume pedidos por revisión territorial y pagos por verificar; **Ver mapa** es una píldora blanca con borde sky que no se superpone al detalle de la tarjeta.
- `🔒 SCOPE` — Cambio exclusivamente de vistas: `pedidos/index.blade.php`, `pedidos/partials/resumen-general-peiddos.blade.php`, `pedidos/partials/planificador-pendientes.blade.php` y `pedidos/partials/tarjeta-asignacion.blade.php`. No se modificaron controladores, rutas, servicios ni reglas de negocio.
- `🧪 TEST` — `DeliveryTerritoryTest` **21/21** (172 aserciones); regresión de delivery, pagos, POS y cancelación **33/33** (281 aserciones); `npm run build` y `php artisan view:cache` correctos. La prueba `OperationalVisualContextTest` conserva un fallo previo por el texto «Configurar sedes y zonas», ajeno a este cambio.

## [Sin versionar] — 21 de octubre de 2026

### Empresa — configuración de medios de cobro digitales (Etapa 1)

- `🗄️ DB` — La migración `2026_10_21_120000_create_medios_pago_empresa_table.php` crea la configuración de Yape, Plin y Transferencia bancaria sin alterar pedidos, ventas, caja ni comprobantes existentes.
- `🏢 SCOPE` — Cada medio puede configurarse para toda la empresa o, cuando sea necesario, sobrescribirse por una sede activa. La clave de alcance impide duplicar el mismo medio dentro de una configuración.
- `🔐 SECURITY` — Los QR se almacenan en el disco privado de Laravel y se muestran únicamente mediante una ruta autenticada con permiso `modulo empresa`.
- `✅ VALIDATION` — Yape y Plin activos exigen titular y número asociado; Transferencia exige titular, banco y cuenta o CCI. Las sedes inactivas no admiten configuraciones nuevas.
- `🎨 UI` — Empresa incorpora el acceso **Medios de cobro** con tarjetas claras, selector de alcance y previsualización protegida del QR. Esta etapa solo administra datos; la app, los vouchers y la revisión de pagos se implementarán después.
- `🧪 TEST` — Se añadieron pruebas de configuración general, QR privado y alcance por sede. La migración fue aplicada en MySQL local; Blade, rutas y sintaxis PHP fueron verificados.

### API móvil — medios de cobro disponibles (Etapa 2)

- `📱 API` — `GET /api/medios-cobro?direccion_id={id}` entrega exclusivamente Yape, Plin y Transferencia activos para el cliente autenticado. La dirección es opcional; si existe, Laravel resuelve primero su sede activa y después la configuración general.
- `♻️ DOMAIN` — `MediosCobroDisponiblesService` centraliza la precedencia **sede activa → empresa**, evitando que checkout, controladores o Flutter repliquen reglas de configuración.
- `🔐 SECURITY` — `GET /api/medios-cobro/{medioPago}/qr` exige token de cliente, comprueba la propiedad de la dirección y confirma que el QR pertenece a un medio efectivamente resuelto. No se entrega ninguna ruta pública de `storage`.
- `🧪 TEST` — Se añadieron casos para prioridad de sede, exclusión de medios inactivos, QR autenticado y aislamiento entre clientes.

### Flutter — consulta y presentación de pago digital (Etapa 3)

- `📱 CHECKOUT` — Al seleccionar o actualizar una dirección, la app consulta `/api/medios-cobro` y muestra únicamente los métodos digitales que Laravel habilitó para esa cobertura.
- `🎨 UX` — Yape, Plin y Transferencia presentan titular, número/cuenta/CCI, indicaciones y botones de copiado. El QR se carga desde el endpoint autenticado como bytes, sin enlazar a archivos públicos.
- `🛡️ FLOW` — Si la sede no posee una configuración digital o la red no permite obtenerla, el checkout conserva Efectivo y no permite enviar una referencia para un medio no autorizado. Aún no captura vouchers ni confirma pagos.
- `🧪 TEST` — Se añadió prueba Flutter de deserialización del contrato y correspondencia de códigos de medios Laravel ↔ aplicación.

### Pagos digitales — evidencia pendiente de revisión (Etapa 4)

- `📱 CHECKOUT` — Yape, Plin y Transferencia requieren ahora número de operación y una captura JPG, PNG o WebP de hasta 5 MB. El cliente puede tomarla con cámara, elegirla desde su galería, previsualizarla o quitarla antes de enviar.
- `🗄️ DB` — La migración `2026_10_21_140000_add_payment_evidence_to_pedidos_table.php` agrega al pedido la ruta privada de la evidencia, estado de verificación, fechas, observación y auditoría del usuario verificador. Fue aplicada como lote 23 sin borrar información existente.
- `🔐 BACKEND` — La evidencia se guarda exclusivamente en `storage/app/private/comprobantes-pago`. Laravel exige el archivo para pagos digitales, lo prohíbe para efectivo, elimina el archivo si falla la transacción y valida que Yape, Plin o Transferencia sigan activos para la sede derivada del destino.
- `💳 FLOW` — Un pago digital móvil se registra como `estado_pago = pendiente` y `estado_verificacion_pago = PENDIENTE_REVISION`; no se marca pagado ni puede interpretarse como comprobado automáticamente. La aprobación administrativa y el bloqueo de lotes se incorporarán en la siguiente etapa.
- `🧪 TEST` — La prueba Laravel dirigida aprobó **3 pruebas y 18 aserciones**. Flutter quedó con análisis estático limpio y **51 pruebas aprobadas**.

### Reparto — revisión administrativa de pagos digitales (Etapa 5)

- `🔎 PENDIENTES` — Cada pedido con voucher muestra la marca **Pago digital por verificar**, el botón **Ver comprobante** y un visor interno; la imagen se sirve desde almacenamiento privado y nunca queda enlazada de forma pública.
- `✅ CONFIRMACIÓN` — El personal con permiso `modulo delivery` contrasta el voucher y confirma la operación. Laravel bloquea el pedido, registra fecha y responsable, cambia su estado a `VERIFICADO / pagado` y conserva una actividad de auditoría.
- `🛡️ BLOQUEO` — `DeliveryService` rechaza el lote aunque se manipule el navegador cuando contiene un pedido con pago `PENDIENTE_REVISION` u `OBSERVADO`. `PlanificacionRepartoService` también lo excluye de recomendaciones y preselección.
- `🎨 PLANIFICACIÓN` — El dashboard suma **Pagos por verificar**, el planificador presenta su contador violeta y el filtro **Pagos por verificar** permite atenderlos antes de formar un lote.
- `🧪 REGRESIÓN` — Flujo integral y regresión de pagos, reparto territorial y operación aprobados: **32 pruebas y 360 aserciones**.

## [Sin versionar] — 9 de octubre de 2026

### Flutter/Laravel — catálogo y carrito sincronizados con disponibilidad real

- `📦 CONTRACT` — `GET /api/catalogo` entrega stock disponible neto, stock físico, reservas y mínimo; la app usa la disponibilidad neta y Laravel permanece como autoridad de inventario y precios.
- `🎨 CATALOG` — Las tarjetas móviles muestran **Disponible**, **Solo quedan N** o **Agotado temporalmente**, sin exponer al cliente detalles internos de racks y reservas.
- `🛒 CART` — Catálogo, carrito y confirmación impiden aumentar cantidades por encima de lo disponible y mantienen el límite aunque el producto ya estuviera agregado.
- `🔄 REFRESH` — El catálogo se refresca al iniciar, reanudar la app, abrir el carrito, entrar al checkout y deslizar para actualizar; las solicitudes concurrentes quedan deduplicadas.
- `🔐 CHECKOUT` — Antes de crear un pedido se consulta nuevamente el servidor. Si cambió la disponibilidad, el envío se detiene para que el cliente revise el carrito actualizado.
- `♻️ RECONCILIATION` — La app reduce cantidades, retira productos agotados o no publicados, recalcula el total y presenta una sola ventana con los cambios concretos por producto.
- `🛡️ CONCURRENCY` — `StockInsuficienteException` y `PedidoController` devuelven `STOCK_INSUFICIENTE` con disponibilidad vigente cuando existe una carrera entre consulta y confirmación; Flutter vuelve a sincronizar sin crear un pedido parcial.
- `🧪 TEST` — Flutter quedó con análisis estático limpio y **49 pruebas aprobadas**. La prueba Laravel dirigida aprobó **17 aserciones** y los archivos PHP modificados superaron validación sintáctica.
- `📚 DOCS` — `PROJECT_PLAN.md` corrige el motor de base de datos vigente, el estado de los pasos multisede, Plin en el contrato móvil y la regla actual que permite recibir pedidos sin clasificar pero bloquea su asignación a lotes.

### Documentación — auditoría integral al avance del 9 de octubre

- `📚 COVERAGE` — Se añadió una matriz consolidada para Laravel web/backend, Flutter cliente, Flutter repartidor, Firebase/Firestore/FCM, MySQL operativo y SQLite de pruebas.
- `🗄️ DATABASE` — `php artisan migrate:status` confirmó todas las migraciones aplicadas, desde la base inicial hasta la comprobación territorial del lote 21.
- `🧭 CLARITY` — Firebase no utiliza SQLite: Firestore proyecta tracking y FCM notificaciones; MySQL conserva la operación y SQLite se limita a pruebas Laravel.
- `📝 RECOVERY` — Se incorporaron los Pasos 1–4 de ubicación del destino, que estaban implementados pero no aparecían como secciones propias en los dos documentos.

### Reparto — captura y persistencia de ubicación del destino (Trabajo 2, Pasos 1–4)

- `🎨 FLUTTER` — Registro y Mis direcciones presentan **Estoy en el destino** y **Elegir destino en el mapa**, sin solicitar al cliente que escriba coordenadas.
- `📍 GPS` — `DestinoLocationService` administra permisos, captura, precisión, fecha y alternativas cuando el permiso es rechazado o bloqueado.
- `🗺️ MAP` — El selector manual permite colocar o mover el marcador, confirmar el destino y guardar la fuente `MAPA` usando el mismo modelo de ubicación.
- `🗄️ DB` — La migración `2026_10_09_090000_add_location_metadata_to_cliente_direcciones.php`, aplicada en el lote 19, añadió metadatos y verificación territorial sin reiniciar la base.
- `🔐 BACKEND` — Laravel exige el par latitud/longitud, valida rangos, precisión, fuente, fecha y propiedad de la dirección; los errores no producen registros parciales.
- `🧪 TEST` — La cobertura incluye GPS, mapa, permisos rechazados, payload móvil, autorización y validaciones territoriales; los resultados acumulados se registran en los Pasos 5–10.

### Reparto — tarjetas pendientes con selección estable

- `🎨 UI` — El selector asistido dejó de ocupar una columna lateral: ahora aparece en una franja superior compacta y diferencia visualmente **Seleccionar** de **Seleccionado**.
- `📐 RESPONSIVE` — Datos del cliente y destino, resumen comercial y acciones usan una cuadrícula estable; la dirección ya no se comprime al seleccionar automáticamente un pedido.
- `🧪 TEST` — Blade compilado, frontend Vite construido y regresión de Reparto aprobada con **21 pruebas y 151 aserciones**.

### Reparto — verificación integral y cancelación segura (Trabajo 2, Paso 10)

- `✅ ACCEPTANCE` — Se validaron captura GPS, punto manual, permiso rechazado, coherencia y distancia territorial, ausencia de zona/ubicación, clasificación administrativa, navegación, inmutabilidad histórica y bloqueo de lotes observados.
- `📲 FLUTTER` — `DestinoLocationService` admite dependencias de plataforma sustituibles para probar permisos rechazados y bloqueados sin alterar el comportamiento real de Geolocator.
- `🛡️ CANCELLATION` — Un pedido pendiente puede descartarse desde un modal interno únicamente con motivo obligatorio; un pedido asignado o despachado se rechaza.
- `📦 STOCK` — La cancelación transaccional cambia reservas activas a `LIBERADA`, registra `liberada_at` y restaura la disponibilidad sin incrementar ni reducir el stock físico.
- `🔎 AUDIT` — Pedido, motivo, fecha, operador, actividad y evento `CANCELADO` permanecen trazables. El cliente recibe la causa mediante tracking y Firestore en la siguiente publicación.
- `💳 SAFETY` — El panel advierte que un pago anticipado requiere validación financiera; la cancelación logística no inventa una devolución automática.
- `🧪 TEST` — Matriz dirigida: **30 pruebas y 313 aserciones**. Suite Laravel: **242 pruebas y 1,796 aserciones**. Flutter: análisis limpio y **36 pruebas aprobadas**. Vite y APK de depuración compilados correctamente.

### Reparto — sincronización territorial integral (Trabajo 2, Paso 9)

- `♻️ ARCH` — `DestinoPedido` se convierte en la única proyección del destino confirmado; ningún consumidor reconstruye por su cuenta dirección, referencia, sede, zona o coordenadas.
- `🔐 INTEGRITY` — La API dejó de completar pedidos históricos con datos mutables del cliente. Una edición posterior de la dirección no altera tarjetas, navegación, seguimiento ni historial.
- `📱 API` — Mis pedidos, tracking y API del repartidor entregan el bloque `destino`; los campos planos anteriores permanecen como compatibilidad y nacen de la misma fuente.
- `🗺️ WEB` — Bandeja de Reparto y mapa administrativo reutilizan la proyección para detalle, revisión territorial y navegación hacia el cliente.
- `🔥 FIRESTORE` — Cada nueva publicación de tracking incluye un mapa seguro `destino` con ubicación y verificación, sin información financiera ni inventario.
- `📲 FLUTTER` — `PedidoDestino` sincroniza historial del cliente, ruta activa, historial del repartidor y **Cómo llegar**, priorizando coordenadas y usando dirección escrita como alternativa.
- `🧪 TEST` — Se verificaron inmutabilidad, historial, tracking, Firestore, lotes del repartidor, mapa y compatibilidad móvil. Laravel: **239 pruebas y 1,775 aserciones**. Flutter: análisis limpio y **34 pruebas aprobadas**. Vite y APK de depuración compilados.

### Reparto — comprobación territorial por distancia (Trabajo 2, Paso 7)

- `🧭 DOMAIN` — `VerificacionTerritorialService` centraliza Haversine, margen configurable y los estados `COHERENTE`, `CERCA_LIMITE`, `FUERA_ZONA`, `SIN_UBICACION`, `SIN_ZONA` y `PENDIENTE_VERIFICACION`.
- `🗄️ DB` — La migración incremental `2026_10_09_150000_add_zone_distance_to_delivery_destinations.php`, aplicada como lote 21, guarda distancia y radio evaluado tanto en direcciones como en la fotografía del pedido; los registros existentes fueron recalculados sin borrarse.
- `🔐 SECURITY` — Un pedido fuera del radio puede recibirse, pero no puede asignarse a un lote hasta la confirmación administrativa. La decisión conserva estado y distancia para auditoría.
- `♻️ SYNC` — Cambiar el centro o radio de una zona recalcula direcciones activas y pedidos abiertos relacionados. Dirección, pedido, planificación y asignación consumen la misma regla.
- `🎨 REPARTO` — Pendientes diferencia revisión obligatoria de revisión recomendada y muestra estado, distancia, radio y vínculo al mapa en cada destino.
- `📲 FLUTTER` — Mis direcciones y checkout interpretan el nuevo contrato territorial y explican coherencia o revisión sin bloquear el envío inicial del pedido.
- `🧪 TEST` — Casos dentro, cerca y fuera del radio, ausencia de zona/ubicación, bloqueo de lote y confirmación administrativa verificados. Laravel: **239 pruebas y 1,740 aserciones**. Flutter: análisis limpio y **28 pruebas aprobadas**. Vite y APK de depuración compilados correctamente.

### Reparto — contacto y navegación del repartidor (Trabajo 2, Paso 8)

- `📲 FLUTTER` — Las tarjetas del repartidor presentan **Llamar**, **WhatsApp** y **Cómo llegar** como acciones visibles, adaptables y separadas de Entregado/Incidencia.
- `🧭 MAPS` — Google Maps se abre externamente con la ubicación actual como origen, coordenadas del pedido como destino y modo conducción. Sin coordenadas se utiliza la dirección territorial escrita.
- `🛡️ FALLBACK` — Si GPS o permisos no responden, Maps puede determinar el origen; si no existe aplicación disponible, la app informa el problema sin alterar el pedido.
- `☎️ CONTACT` — La normalización telefónica evita duplicar `51` y WhatsApp recibe un texto codificado con cliente y número de pedido.
- `🌐 WEB` — La bandeja Laravel expone las mismas acciones y su enlace de navegación prioriza la fotografía territorial del pedido sobre la dirección escrita.
- `♻️ ARCH` — `PedidoExternalActionsService` centraliza URI, validación de coordenadas y apertura externa. No se añadió navegación embebida, API de pago ni migración.
- `🧪 TEST` — Contrato API, botones web, coordenadas, dirección alternativa, origen actual y prefijo telefónico verificados. Laravel: **239 pruebas y 1,746 aserciones**. Flutter: análisis limpio y **33 pruebas aprobadas**. Vite y APK de depuración compilados.

### Reparto — fotografía territorial inmutable del pedido (Trabajo 2, Paso 5)

- `🗄️ DB` — La migración incremental `2026_10_09_120000_add_territorial_snapshot_to_pedidos.php` incorpora nombres históricos de sede y zona, precisión, fuente, fecha de captura y estado de verificación de la ubicación; fue aplicada como lote 20 sin eliminar datos.
- `🔐 INTEGRITY` — `PedidoService` copia al confirmar el pedido el alias, dirección, referencia, sede, zona, coordenadas y metadatos territoriales de la dirección seleccionada. Editar posteriormente la dirección o renombrar catálogos no cambia el destino ya comprometido.
- `♻️ BACKEND` — La reclasificación administrativa de un pedido pendiente actualiza deliberadamente su fotografía de sede/zona y mantiene intactos dirección y coordenadas.
- `📱 API` — El repartidor recibe la sede y zona históricas del pedido junto con precisión, origen, fecha de captura y estado de verificación territorial.
- `🎨 UI` — Las bandejas de Reparto muestran primero los nombres territoriales guardados en el pedido, con compatibilidad de respaldo para registros anteriores.
- `🧪 TEST` — Inmutabilidad, reclasificación y contrato móvil verificados. Suite completa: **236 pruebas y 1,696 aserciones**; frontend de producción compilado correctamente.

### Reparto — dirección sin zona (Trabajo 2, Paso 6)

- `📱 API` — Se separó “puede enviar el pedido” de “requiere clasificación”. Una dirección activa sin zona devuelve `puede_enviar_pedido: true`, `requiere_clasificacion: true` y un mensaje operativo inequívoco.
- `🛡️ COMPAT` — `puede_pedir` permanece en el contrato y ahora permite que versiones móviles anteriores envíen el pedido; la clasificación deja de confundirse con una prohibición de compra.
- `📦 FLOW` — El pedido sin zona se crea y reserva normalmente, permanece `pendiente / SIN_CLASIFICAR`, conserva la ubicación si existe y no puede incorporarse a un lote hasta que administración asigne una zona válida.
- `🎨 REPARTO` — La bandeja identifica permanentemente **Pendiente de clasificación**, **Ubicación registrada** o **Sin ubicación**, incluso antes de seleccionar un repartidor; la ubicación disponible abre la revisión en mapa.
- `📲 FLUTTER` — Checkout y Mis direcciones distinguen cobertura pendiente de disponibilidad para comprar y explican si el destino sin zona posee ubicación registrada.
- `🧪 TEST` — Laravel: **236 pruebas y 1,707 aserciones**. Flutter: análisis sin incidencias y **27 pruebas aprobadas**. Vite y APK de depuración compilados correctamente.

### POS — protección del stock reservado (Paso 1)

- `🔒 INVENTORY` — Las ventas inmediatas calculan disponibilidad como stock físico menos reservas activas y ya no consumen pedidos comprometidos para reparto.
- `♻️ ARCH` — `StockDisponibleService` unifica el cálculo y el bloqueo transaccional usado por `VentaController` y `PedidoService`.
- `📱 API` — El catálogo móvil conserva el campo compatible `stock` y añade el desglose `stock_fisico` / `stock_reservado`.
- `🎨 POS` — Cada producto muestra el saldo realmente vendible y, cuando corresponde, las unidades protegidas para reparto.
- `🧪 TEST` — Se cubrió el escenario de 20 unidades físicas, 18 reservadas, rechazo de una venta por 3 y aceptación segura de una venta por las 2 restantes.

### POS — idempotencia persistente (Paso 2)

- `🗄️ DB` — La migración incremental `2026_10_08_090000_add_pos_operation_idempotency.php` incorpora el libro de operaciones y UUID únicos en ventas y pedidos; fue aplicada sin reiniciar ni borrar datos.
- `🔒 CONCURRENCY` — Una clave solo puede estar en procesamiento para un actor y una carga; reintentos concurrentes o cargas diferentes reciben conflicto 409.
- `♻️ RECOVERY` — Si una venta o pedido quedó confirmado antes de perderse la respuesta, Laravel lo localiza por UUID, reconstruye el resultado y evita repetir efectos.
- `🏪 POS` — La pantalla genera una clave por intento, la conserva ante errores de red y la renueva únicamente cuando el servidor confirma un fallo corregible.
- `🛡️ EXPRESS` — Repetir un pedido de cliente Express devuelve el pedido original sin duplicar cliente, correo, dirección ni reserva.
- `🧪 TEST` — Se cubren repetición de venta, repetición Express, conflicto por payload, reconciliación posterior al commit y reintento limpio después de fallo.

### POS — documentos comerciales protegidos por sede (Paso 3)

- `♻️ ARCH` — `AccesoComercialService` centraliza la autorización territorial de ventas y cierres para que la seguridad no dependa de filtros visuales ni identificadores ocultos.
- `🔐 SECURITY` — El ticket y el PDF de cierre solo pueden consultarlos usuarios de la sede propietaria o SuperAdmin.
- `🛡️ MUTATION` — La anulación valida permiso, sede y estado activo dentro de la transacción, antes de revertir inventario, envases, deuda o venta.
- `🧾 HISTORY` — Los documentos siguen disponibles para auditoría cuando una sede queda inactiva, pero ninguna venta de esa sede puede modificarse mientras permanezca inactiva.
- `🔒 FAIL CLOSED` — Ventas sin cierre o cierres sin sede verificable se rechazan en lugar de inferir una sede desde información secundaria.
- `🧪 TEST` — Se verificaron misma sede, acceso cruzado, SuperAdmin, anulación sin efectos parciales y sede inactiva. Suite completa: **210 pruebas y 1,442 aserciones**.

### POS — activación segura de clientes internos y Express (Paso 4)

- `🔐 SECURITY` — El DNI/RUC dejó de utilizarse como contraseña inicial. Laravel genera una credencial aleatoria desconocida y mantiene el acceso móvil en `PENDIENTE_ACTIVACION`.
- `✉️ ACTIVATION` — Si existe correo, se emite un enlace aleatorio de 64 caracteres, almacenado únicamente mediante SHA-256, con vencimiento, uso único y reemplazo de invitaciones anteriores.
- `🧑‍💼 POS/CRM` — Clientes creados desde POS o Gestión de clientes usan el mismo flujo; sin correo conservan toda su operación comercial, pero no pueden entrar a la app.
- `📱 API` — El registro realizado por el propio cliente continúa activo de inmediato porque él define su contraseña. Login y recuperación bloquean cuentas internas todavía no activadas.
- `🛡️ MIGRATION` — Las cuentas históricas cuya contraseña coincidía con su documento fueron invalidadas de forma selectiva, recibieron una clave aleatoria y perdieron sus tokens móviles; no se tocaron ventas, pedidos ni clientes seguros.
- `🎨 UX` — La ficha del cliente muestra el estado del acceso móvil y permite reenviar la activación con límite de frecuencia. El formulario público permite definir la clave sin intervención del operador.
- `🧹 RETENTION` — El programador elimina diariamente tokens de activación vencidos o utilizados.
- `🧪 TEST` — Se cubrieron alta interna, alta Express, hash del token, enlace único, cambio de correo, login posterior, ausencia de correo y bloqueo del bypass por recuperación. Suite completa: **215 pruebas y 1,488 aserciones**.

### POS — venta inmediata transaccional (Paso 5)

- `♻️ REFACTOR` — Se extrajo el procesamiento de recojo en planta desde `VentaController` hacia `VentaInmediataService`.
- `🔐 INTEGRITY` — Caja, cliente Express, stock, Kardex, envases, correlativo, venta, detalles, crédito y auditoría ahora forman una sola unidad atómica.
- `🧭 BOUNDARY` — El servicio admite exclusivamente recojo en planta; los pedidos de reparto permanecen bajo `PedidoService` y planificación.
- `🧪 TEST` — Se añadió regresión de rollback posterior al egreso de stock, además de conservar cobertura de reservas, idempotencia, caja por sede, crédito y flujo operativo. Suite completa: **216 pruebas y 1,496 aserciones**.

### POS — interfaz comercial en cuatro pasos (Paso 6)

- `🎨 UX` — El formulario quedó ordenado en Tipo de operación, Cliente y destino, Productos, y Pago y confirmación.
- `🏪 CASH` — Una caja cerrada deshabilita únicamente Venta inmediata y deja Pedido para reparto disponible, con el acceso para abrir caja situado junto a la opción bloqueada.
- `📍 DELIVERY` — La dirección seleccionada muestra alias, zona, sede derivada, dirección, referencia y clasificación antes de enviar a planificación.
- `🔎 CATALOG` — Se incorporaron búsqueda, categoría, imagen, precio por canal y desglose de stock físico, reservado y disponible; ningún producto inicia agregado al carrito.
- `🧾 SUMMARY` — El panel de confirmación explica anticipadamente si generará venta/caja/ticket o solamente pedido/reserva.
- `🧪 TEST` — Contrato visual, flujos POS, caja territorial, reservas, idempotencia y operación integral aprobados. Suite completa: **216 pruebas y 1,507 aserciones**.

### POS — mensajes y modales internos (Paso 7)

- `🎨 UX` — Las validaciones corregibles se presentan como avisos internos no bloqueantes con cierre manual y desaparición automática.
- `🛑 ERROR` — Los errores del backend o de conexión se muestran en un modal central que conserva los datos capturados.
- `♿ A11Y` — Se añadieron región viva, roles de diálogo, relaciones ARIA, foco inicial y cierre por teclado.
- `🧹 CLEANUP` — Se eliminaron todas las alertas, confirmaciones y solicitudes nativas del navegador en el módulo Ventas.
- `🧪 TEST` — El contrato visual verifica la presencia de la retroalimentación interna y la ausencia de APIs nativas. Suite completa: **216 pruebas y 1,513 aserciones**.

### POS — concurrencia y doble envío (Paso 8)

- `🧪 CONCURRENCY` — Nueva suite `PosConcurrencySafetyTest` para operaciones en curso, reservas competidoras, ventas sobre el mismo saldo y doble envío por cabecera.
- `🔒 IDEMPOTENCY` — Se confirma que una clave en procesamiento rechaza el segundo reclamo y que una clave completada reproduce exactamente el resultado persistido.
- `📦 STOCK` — Se comprueba que las reservas nunca superen el stock físico y que solicitudes de venta independientes no produzcan sobreventa.
- `🧾 ONCE` — Venta, correlativo y descuento de stock permanecen únicos aunque el usuario o la red reenvíen la solicitud.
- `✅ VERIFY` — Regresión integrada de POS, caja, planificación y flujo operativo: **31 pruebas y 389 aserciones**. Suite completa: **220 pruebas y 1,548 aserciones**.

### POS — selección controlada de comprobante (Paso 1)

- `🎨 UX` — Nota de venta, Boleta y Factura se muestran en el resumen del POS; solo Nota de venta está activa y las otras opciones indican “Próximamente”.
- `♻️ DOMAIN` — Se incorporó `TipoComprobante` como catálogo único para web, API móvil, ventas inmediatas y pedidos.
- `🛡️ GUARD` — Un envío manipulado con BOLETA o FACTURA se rechaza antes de crear ventas, pedidos, reservas o movimientos de stock.
- `🧪 TEST` — Vistas compiladas y suite completa aprobada con **226 pruebas y 1,575 aserciones**.

### POS — separación de documento y formato (Paso 2)

- `♻️ DOMAIN` — `tipo_comprobante` y `formato_comprobante` representan responsabilidades independientes mediante catálogos centralizados.
- `🗃️ DATA` — Ventas y pedidos almacenan `formato_comprobante`; los registros actuales reciben `TICKET_80MM` sin pérdida de información.
- `🚚 DELIVERY` — El formato solicitado se conserva durante la planificación y se copia a la venta al completar la entrega.
- `🎨 UX` — El POS diferencia Nota de venta de Ticket térmico 80 mm y muestra PDF A4 como una salida futura.
- `🛡️ GUARD` — POS, API móvil y servicios rechazan formatos no implementados antes de generar efectos comerciales.
- `🧪 TEST` — Migración aplicada, Blade compilado y suite completa aprobada con **229 pruebas y 1,595 aserciones**.

### POS — Nota interna, preparación electrónica y asistente (Pasos 3–5)

- `🧾 LABEL` — El documento actual se denomina “Nota de venta interna” y declara que no es un comprobante electrónico; se retiró toda mención a “comprobante oficial”.
- `🔌 ARCH` — Se añadieron contrato, DTO, servicio y emisor nulo para una integración futura con SUNAT/PSE sin acoplar el flujo comercial a un proveedor.
- `🔒 SAFE` — La configuración electrónica permanece desactivada y no contiene endpoints, credenciales ni simulaciones de envío.
- `🎨 UX` — El POS ahora es un asistente de cuatro etapas reales con validación progresiva, navegación Atrás/Continuar y resumen lateral persistente.
- `🎨 UX` — Comprobante, formato y pago se trasladaron al área principal del paso 4; el panel lateral ahora solo confirma la información ingresada y muestra la referencia de pagos digitales.
- `🧪 TEST` — Blade compilado; pruebas específicas del POS: **21 pruebas y 209 aserciones**. Suite completa: **233 pruebas y 1,616 aserciones**.

### Reparto — resumen operativo permanente de Pendientes

- `📊 UX` — Se añadió un dashboard compacto que permanece visible antes y después de seleccionar un repartidor.
- `🧭 DOMAIN` — Los indicadores separan pedidos territorialmente listos, por revisar y sin clasificar, incluyendo la detección de sedes o zonas inactivas.
- `🚚 OPS` — Se muestran repartidores realmente disponibles y la suma de unidades pendientes de despacho.
- `🎨 UX` — Se reemplazó la tarjeta condicional de selección por un planificador permanente con selector, cobertura, capacidad, vehículo y confirmación en una estructura estable.
- `🎨 UX` — Principal, Apoyo, Fuera de cobertura, Otra sede y Sin clasificar ahora son tarjetas visibles y diferenciadas, con valores neutros antes de elegir repartidor.
- `🐛 FIX` — Se retiró el posicionamiento fijo del planificador que podía cubrir la lista de pedidos en ventanas de poca altura.
- `🔎 UX` — El buscador y los filtros territoriales se conservaron en un panel compacto y plegable para evitar espacio vacío cuando no se utilizan.
- `📦 UX` — Asignados, En ruta y Entregados ahora se organizan mediante lotes desplegables con resumen operativo y pedidos internos.
- `🕘 COMPAT` — Los pedidos históricos sin lote continúan visibles y se identifican claramente sin alterar sus datos.
- `🧪 TEST` — Vistas compiladas, frontend construido, **18 pruebas territoriales y 116 aserciones**; suite completa: **235 pruebas y 1,640 aserciones**.

## [Sin versionar] — 5 de octubre de 2026

### Registro móvil de clientes en dos etapas

- `🎨 UX` — `register_view.dart` separa el alta en **Datos personales** y **Dirección**, con indicador de progreso, títulos contextuales y navegación Atrás/Continuar.
- `🔐 ROLES` — La interfaz aclara que el alta pública es solo para clientes; los repartidores continúan siendo creados y autorizados internamente desde Laravel.
- `🧭 ADDRESS` — Alias personalizado y zona sugerida aparecen junto al selector que los origina, evitando confusión visual.
- `🛡️ COMPAT` — Se conservaron el servicio, payload, DNI/RUC, consulta documental, política de contraseña y clasificación territorial existentes.
- `🧪 TEST` — Análisis estático sin incidencias y **19 pruebas Flutter aprobadas**. Se actualizaron imports de pruebas que todavía utilizaban el nombre anterior del paquete.

## [Sin versionar] — 3 de octubre de 2026

### Base territorial operativa consolidada — Paso 1

- `♻️ ARCH` — `users.sede_id` queda formalizado como sede operativa base para cualquier usuario interno; SuperAdmin conserva alcance global sin perder una sede habitual.
- `🧭 DOMAIN` — Se incorporaron scopes explícitos para sede principal activa, usuarios por sede, usuarios sin sede y usuarios globales.
- `🐛 FIX` — `Sede::repartidores()` ya no cuenta administradores, vendedores o almaceneros; `Sede::usuarios()` representa ahora a todo el personal asignado.
- `🔐 INTEGRITY` — Una sede con cualquier usuario activo asignado no puede desactivarse, además de las protecciones existentes por zonas, pedidos y rutas.
- `🗄️ DB` — La migración incremental `2026_10_03_090000_consolidate_primary_operational_site.php` normaliza una sede principal activa y asigna a ella todos los usuarios existentes, sin borrar información.
- `✅ DATA` — Los 6 usuarios de la base actual fueron asociados a `Planta AquaVida – San Jacinto`; quedaron 0 usuarios sin sede y 0 asignados a otra sede.
- `🧪 TEST` — Se añadió cobertura para sede principal, separación usuarios/repartidores, alcance global, filtros territoriales y bloqueo de desactivación con personal activo.

### Usuarios internos por sede — Paso 2

- `✨ FEAT` — Crear y Editar usuario incorporan una sección permanente de **Asignación operativa**; todo rol interno requiere una sede activa y la sede principal queda propuesta en las altas.
- `🎨 UX` — La cobertura, disponibilidad, placa y capacidad permanecen dentro del bloque condicional exclusivo de Repartidor. SuperAdmin recibe una aclaración sobre su sede habitual y alcance global.
- `♻️ ARCH` — Cambiar a un rol no repartidor conserva `sede_id`, pero elimina zonas, placa, capacidad y disponibilidad logística para impedir residuos de configuración.
- `🔐 INTEGRITY` — Se rechazan sedes inactivas, zonas ajenas o inactivas y coberturas sin una zona principal válida.
- `🛡️ ROUTES` — Un repartidor con lote asignado o en ruta no puede cambiar de sede, perder el rol ni ser deshabilitado; la restricción se libera al completar la ruta.
- `🔒 CONCURRENCY` — Edición y cambio de estado bloquean transaccionalmente el usuario y verifican rutas abiertas antes de escribir.
- `🧾 AUDIT` — Altas, actualizaciones, habilitaciones y deshabilitaciones dejan actividad sin exponer contraseñas.
- `🧪 TEST` — Cobertura de formularios, vendedores por sede, rechazo de sedes inválidas, limpieza logística y protecciones durante rutas activas. Suite completa: **177 pruebas y 1185 aserciones** aprobadas.

### Contexto central de sede operativa — Paso 3

- `♻️ ARCH` — `SedeOperativaService` centraliza resolución, autorización y cambio temporal de sede; los módulos siguientes disponen de una única fuente territorial.
- `🛡️ SECURITY` — Usuarios ordinarios solo pueden operar en su sede base y cualquier contexto de sesión manipulado se elimina. SuperAdmin puede trabajar en cualquier sede activa.
- `✨ FEAT` — Se añadieron endpoints protegidos para que SuperAdmin seleccione otra sede durante su sesión o restablezca la habitual, sin modificar la ficha del usuario.
- `🧩 MIDDLEWARE` — `ResolveSedeOperativa` carga contexto informativo en todas las peticiones web autenticadas; `EnsureSedeOperativa` queda disponible para bloquear rutas operativas en los próximos pasos.
- `🧾 AUDIT` — Seleccionar o restablecer una sede registra la acción, el usuario y el destino operativo.
- `🛡️ COMPAT` — El contexto no bloquea todavía módulos heredados y distingue correctamente cuentas internas `User` de autenticaciones basadas en `Cliente`.
- `🧪 TEST` — Resolución para vendedor/repartidor, manipulación de sesión, selección global, sedes inactivas, usuarios sin sede y autorización cruzada verificadas. Suite completa: **183 pruebas y 1211 aserciones** aprobadas.

### Caja compartida por sede y turno — Paso 4

- `🗄️ DB` — La migración `2026_10_03_120000_scope_cash_registers_by_operational_site.php` agrega sede y responsable de cierre a `cierre_cajas`, con índice territorial para búsquedas activas.
- `♻️ ARCH` — `user_id` conserva al responsable de apertura; `cerrado_por_user_id` registra al usuario que efectúa el arqueo y cierre.
- `🔒 CONCURRENCY` — La apertura bloquea la sede dentro de una transacción y rechaza una segunda caja abierta en el mismo establecimiento.
- `🏢 MULTISEDE` — Usuarios autorizados de una sede consultan y cierran la misma caja; sedes diferentes mantienen cajas independientes y un usuario no puede cerrar la caja de otra sede.
- `🎨 UX` — Ventas y caja muestra sede, turno, responsable de apertura y una identificación clara de caja compartida. Historial, modal y PDF incorporan la trazabilidad territorial.
- `📄 REPORT` — El consolidado diario web se limita a la sede operativa seleccionada; el servicio conserva consulta global opcional para procesos internos y pruebas gerenciales.
- `🛡️ COMPAT` — Los 5 cierres existentes y la caja abierta se vincularon a San Jacinto sin alterar estados ni importes. Los cierres históricos cerrados conservaron al responsable disponible como actor de cierre.
- `🧪 TEST` — Apertura compartida, consulta desde otro usuario de la sede, duplicidad, cierre por actor diferente, aislamiento entre sedes y ausencia de sede cubiertos. Suite completa: **186 pruebas y 1242 aserciones** aprobadas.

### POS, cobranzas y reparto sobre caja territorial — Paso 5

- `♻️ ARCH` — `CierreCajaService::resolverCajaParaOperacion()` reemplaza la búsqueda por usuario y la heurística global por una resolución explícita, autorizada y bloqueada por sede.
- `🏪 POS` — Las ventas de recojo utilizan la caja compartida de la sede operativa; vendedor y aperturador pueden ser personas distintas sin perder trazabilidad.
- `💳 COBRANZAS` — Los abonos se vinculan a la caja de la sede activa del cobrador y permanecen inequívocos aunque existan cajas abiertas en varias sedes.
- `🚚 REPARTO` — `CompletarPedidoAction` liquida contra la sede clasificada del pedido y rechaza pedidos sin sede, sedes inactivas o responsables de otro establecimiento antes de generar la venta.
- `🔐 SECURITY` — Se eliminó la posibilidad de seleccionar accidentalmente la única caja abierta global. El actor queda como ejecutor y `cierre_caja_id` como destino contable territorial.
- `🛡️ COMPAT` — El método heredado de resolución permanece temporalmente disponible, pero ahora usa exclusivamente la sede base activa del actor y nunca `cierre_cajas.user_id`.
- `🧪 TEST` — Se cubrieron POS compartido, cobranza con dos sedes abiertas, entrega con caja territorial y rollback ante intento cruzado. Suite completa: **190 pruebas y 1257 aserciones** aprobadas.

### Usuarios organizados y protegidos por sede — Paso 6

- `🎨 UX` — Usuarios presenta selector de sede, búsqueda, filtros, indicadores y tabla responsive con identidad, contacto, sede, rol, estado y acciones.
- `🧭 MULTISEDE` — SuperAdmin puede alternar entre una sede y la vista global; los administradores locales solo reciben el personal de su sede.
- `⚡ WORKFLOW` — La sede elegida se propaga al formulario Nuevo usuario como valor inicial, reduciendo selecciones repetitivas.
- `🧹 UI` — No se incorporó la columna **Cobertura / operación**: placa, capacidad, zonas y disponibilidad continúan exclusivamente en la edición condicional del repartidor.
- `🔐 SECURITY` — Listar, crear, editar, actualizar y cambiar estado aplican autorización territorial en backend. Un `sede_id` manipulado no amplía el alcance de una cuenta ordinaria.
- `🛡️ COMPAT` — SuperAdmin conserva control global; roles, asignaciones logísticas y reglas de bloqueo por rutas activas no fueron modificados.
- `🧪 TEST` — Filtro global por sede, vista conjunta, aislamiento de administrador local, bloqueo de edición cruzada y preselección segura verificados. Suite completa: **192 pruebas y 1275 aserciones** aprobadas.

### Organización visual definitiva de Usuarios — Paso 7

- `🎨 UX` — El módulo incorpora accesos rápidos para Todas las sedes activas, Mi sede, cada sede, Sin sede y Globales, con conteos y desplazamiento horizontal cuando crece el catálogo.
- `🏢 SEDES` — Selectores, resúmenes y vista conjunta consultan únicamente `sedes.activo = true`; las sedes inactivas y sus usuarios no se publican como operación disponible.
- `📋 TABLE` — La tabla compacta muestra Usuario, Rol, Sede operativa, Estado, Último acceso y Acciones; la logística detallada continúa fuera del listado.
- `✨ FEAT` — Se incorpora `users.ultimo_acceso_at`, actualizado tras autenticación web exitosa y tras login móvil válido de un repartidor.
- `🛡️ DATA` — Los registros anteriores permanecen nulos y se presentan como **Nunca ingresó**, evitando inferir actividad histórica inexistente.
- `🗄️ DB` — Migración incremental `2026_10_03_150000_add_last_access_to_users_table.php`, aplicada sin reconstruir ni borrar información.
- `🔐 SECURITY` — Las vistas Sin sede y Globales son exclusivas de cuentas globales; un administrador local queda forzado a Mi sede desde el backend.
- `🧪 TEST` — Se verificaron sedes activas/inactivas, vistas especiales, aislamiento territorial y registro de acceso web/móvil. Suite completa: **193 pruebas y 1289 aserciones** aprobadas.

### Contexto visual y aislamiento operativo — Paso 8

- `🎨 UX` — El encabezado global muestra la sede operativa y ofrece a SuperAdmin un selector compacto limitado a sedes activas.
- `🏪 POS` — Punto de venta presenta sede, caja abierta/cerrada, turno, responsable de apertura y operador actual antes del formulario.
- `💵 CAJA` — Ventas y caja identifica al operador actual y su historial se limita a comprobantes vinculados a la caja de la sede seleccionada.
- `💳 COBRANZAS` — La cartera muestra sede, turno, aperturador y cobrador; consulta únicamente ventas de esa sede.
- `🔐 SECURITY` — `CobranzaService` verifica la sede de la venta antes de registrar un abono, bloqueando peticiones cruzadas sin alterar deuda ni caja.
- `🚚 REPARTO` — Se incorporó la navegación compacta **Configuración logística** para Sedes, Zonas y Cobertura de repartidores, reutilizando Usuarios y sin añadir otro módulo principal.
- `🧹 FIX` — El encabezado utiliza el atributo real `usuario` en avatar y menú; la vista de Ventas tolera correctamente respuestas sin bolsa de errores.
- `🛡️ COMPAT` — No se modificaron estados, inventario, pedidos, contratos Flutter ni datos existentes; las sedes inactivas continúan disponibles para administración, pero no para operar.
- `🧪 TEST` — Contexto visual, selector activo, aislamiento de ventas/cobranzas y bloqueo de cobro cruzado verificados. Suite completa: **196 pruebas y 1314 aserciones** aprobadas.

### Cierre integral de operación multisede — Paso 9

- `✅ REGRESSION` — Se verificaron los diez escenarios acordados: caja compartida en la misma sede, aislamiento cruzado, cobranzas territoriales, entrega contra la caja correcta, idempotencia financiera, contexto SuperAdmin, restricción sin sede, limpieza por cambio de rol, bloqueos durante operaciones abiertas y filtrado real en backend.
- `🔐 INTEGRITY` — Un usuario responsable de una caja abierta ya no puede cambiar de sede hasta cerrar esa caja; se evita separar contablemente al aperturador de la operación que todavía administra.
- `🧪 IDEMPOTENCY` — Repetir la confirmación de un pedido entregado es rechazado y no genera una segunda venta, detalle, asociación de caja ni descuento de stock.
- `🏢 MULTISEDE` — Se añadió una prueba explícita que impide a un usuario de otra sede consumir la caja ajena, incluso si conoce el identificador territorial.
- `🛡️ PERMISSIONS` — Se auditaron automáticamente las rutas críticas de Ventas, Cobranzas, Reparto, Usuarios y Roles para conservar autenticación, cuenta activa y el permiso modular correcto.
- `🧪 TEST` — Suite completa: **200 pruebas y 1,361 aserciones** aprobadas.
- `🏗️ BUILD` — Plantillas Blade cacheadas, Vite 8 compilado para producción y `composer.json` validado correctamente.
- `🗄️ DB` — `php artisan migrate:status` confirma todas las migraciones ejecutadas hasta el lote 14. No se usó `migrate:fresh` ni se eliminaron datos.

### Reordenamiento visual del módulo Reparto

- `🎨 UX` — La bandeja vuelve a presentar un único botón **Configurar sedes y zonas** junto al contexto de sede, eliminando la franja administrativa que ocupaba espacio sobre los estados del reparto.
- `🧭 NAV` — El botón abre la vista territorial dedicada; desde cada sede se continúa accediendo a su vista ordenada de zonas mediante **Ver zonas**.
- `🔐 PERMISSIONS` — La cobertura de repartidores permanece disponible desde la configuración únicamente para usuarios con permiso de Usuarios.
- `🛡️ COMPAT` — No se modificaron rutas, validaciones territoriales, asignación de lotes, mapa, estados ni datos existentes.
- `🧪 TEST` — Suite completa: **200 pruebas y 1,364 aserciones** aprobadas; vistas Blade y compilación Vite verificadas.

### Mesa operativa de planificación de reparto

- `🎨 UX` — Los cinco estados se presentan como una barra compacta con iconos, contadores y colores semánticos; permanece accesible al recorrer la bandeja y usa desplazamiento horizontal en pantallas estrechas.
- `📋 WORKFLOW` — Pendientes muestra los pedidos desde el primer ingreso y los agrupa por zona, aun cuando todavía no se haya seleccionado un repartidor.
- `⚡ INTERACTION` — Elegir un repartidor disponible prepara inmediatamente la propuesta y muestra el estado de recálculo, eliminando el paso adicional **Preparar asignación**.
- `🧹 UI` — Se unificaron las antiguas tarjetas de resumen y creación del lote en un único panel compacto con cobertura, capacidad, vehículo, selección y acción final.
- `📌 ACCESS` — La barra de estados y el panel de lote permanecen visibles en escritorio durante el desplazamiento; en móvil recuperan un flujo vertical seguro.
- `🛡️ SAFETY` — La automatización solo preselecciona pedidos compatibles dentro de la capacidad. Crear el lote continúa exigiendo confirmación humana y validación completa en backend.
- `⚙️ BACKEND` — Pendientes y Reprogramar cargan hasta 200 pedidos para ofrecer la misma mesa operativa antes y después de elegir repartidor, coherente con el límite transaccional del lote.

### Roles y permisos alineados con el sidebar

- `🎨 UX` — Crear y Editar rol presentan únicamente funciones terminadas, agrupadas por General, Comercial, Operaciones, Administración y Acciones sensibles.
- `🏷️ COHERENCIA` — Las etiquetas visibles ahora coinciden con Resumen, Ventas y caja, Punto de venta, Cobranzas, Clientes, Reparto, Abastecimiento, Proveedores, Insumos y suministros, Productos terminados, Control y Kardex, Catálogo de productos, Producción, Incidencias y mermas, Tarifas, Empresa, Usuarios y Roles y permisos.
- `♻️ ARCH` — `SystemPermissionCatalog` elimina las listas duplicadas de Crear/Editar y también alimenta Listar, Ver y `PermissionSeeder`.
- `🔐 SECURITY` — El backend valida cada permiso contra el catálogo autorizado y rechaza nombres inventados enviados mediante manipulación del formulario.
- `⚡ PERF` — Roles carga sus permisos de forma anticipada, evitando consultas repetidas en el listado.
- `🧹 FIX` — El sidebar muestra el campo real `usuario` y evita un encabezado Administración vacío para funciones actualmente ocultas.
- `🛡️ COMPAT` — No se renombraron claves de Spatie ni se eliminaron permisos o asignaciones existentes. Las funciones incompletas quedan comentadas/documentadas en código, ocultas en Roles y fuera de los seeders nuevos; las asignaciones históricas se preservan al editar.
- `🧪 TEST` — Se añadieron pruebas de catálogo, etiquetas, renderizado, seeders, preservación histórica, sincronización y rechazo de permisos manipulados. Suite completa: **168 pruebas y 1129 aserciones** aprobadas.

### Mi cuenta segura para clientes y repartidores

- `✨ FEAT` — Se añadieron endpoints comunes autenticados para consultar/editar el perfil y cambiar la contraseña de clientes y repartidores.
- `🎨 UX` — Flutter reemplaza el formulario mixto y el guardado simulado por una cuenta ordenada en Datos personales, Entregas/Pedidos y Seguridad.
- `♻️ ARCH` — Una sola pantalla reutilizable edita nombre, correo y teléfono para ambos roles; otra pantalla reutilizable gestiona la contraseña, sin duplicar flujos.
- `🔐 SECURITY` — Cambiar correo exige contraseña actual; cambiar clave exige política robusta, confirmación, diferencia respecto de la anterior y revoca todas las demás sesiones.
- `🧾 AUDIT` — La actualización del perfil y el cambio de contraseña generan actividad de seguridad sin registrar claves ni otros secretos.
- `🛡️ ROLES` — Documento, rol y configuración logística permanecen protegidos. La app del repartidor muestra sede, coberturas, disponibilidad, placa y capacidad sin permitir alterarlos.
- `🔄 SYNC` — El perfil se obtiene desde Laravel al abrir/actualizar y la caché local solo se reemplaza tras una operación confirmada por la API.
- `♻️ CLEANUP` — Se retiraron los métodos móviles antiguos y sin rutas de `ClienteAuthController`; registro, login y perfil usan ahora un solo contrato público.
- `🗄️ DB` — Migración incremental `2026_10_02_090000_add_telefono_to_users_table.php` para el teléfono del repartidor, aplicada sin borrar datos.
- `🧪 TEST` — Suite completa Laravel: **162 pruebas y 1071 aserciones**; Flutter: **19 pruebas**, análisis estático sin incidencias y APK Android de depuración compilado correctamente.

### Pedidos móviles para direcciones aún sin cobertura clasificada

- `✨ FEAT` — Flutter permite confirmar un pedido con una dirección `SIN_CLASIFICAR`; ya no obliga al cliente a esperar que administración cree o asigne su zona.
- `🎨 UX` — Alias personalizado y descripción de zona desconocida aparecen inmediatamente debajo de su selector correspondiente. Alias y Zona utilizan filas independientes para evitar desbordamientos en celulares estrechos.
- `📣 UX` — La confirmación diferencia un pedido listo para planificación de uno recibido a la espera de validar cobertura, evitando prometer que saldrá inmediatamente a ruta.
- `🔄 TRACKING` — El primer evento del pedido sin clasificar informa que la planta confirmará la cobertura antes de asignarlo.
- `🔐 INTEGRITY` — El pedido queda `pendiente / SIN_CLASIFICAR`, conserva la fotografía del destino y la reserva; `DeliveryService` rechaza cualquier intento de incluirlo en un lote sin sede y zona activas.
- `🧪 TEST` — Creación móvil, respuesta API, evento de tracking y bloqueo de asignación verificados. Flutter sin incidencias; Laravel: **39 pruebas y 225 aserciones** relacionadas aprobadas.

### Cobranza de pedidos a crédito

- `🐛 FIX` — `pedidos.estado_pago` deja de ser un `ENUM` limitado a `pagado`, `pendiente` y `credito`; ahora admite de forma segura el estado final `CANCELADO` generado al completar una cobranza.
- `🗄️ DB` — Migración incremental `2026_10_01_001000_expand_pedidos_estado_pago.php`; conserva pedidos y operaciones existentes y evita modificar migraciones históricas.

### Planificación asistida por cobertura del repartidor

- `✨ FEAT` — Al seleccionar un repartidor, Pendientes muestra todos los pedidos y los ordena por zona principal, zona de apoyo, misma sede fuera de cobertura, otra sede y destino sin clasificar.
- `⚡ AUTO` — Los pedidos de zona principal y apoyo quedan preseleccionados automáticamente hasta completar la capacidad configurada del vehículo. El operador puede revisar, retirar o restaurar la sugerencia antes de confirmar.
- `🎨 UX` — Resumen inmediato con disponibilidad, sede, cobertura, capacidad, pedidos sugeridos, unidades y contadores por categoría. Cada pedido utiliza una etiqueta territorial inequívoca.
- `🎨 UX` — La tarjeta inicial de Pendientes incluye ahora su propio selector de repartidor disponible y el botón **Preparar asignación**; ya no obliga al operador a localizar primero el filtro superior.
- `🎨 UX` — La franja de seis filtros se convirtió en una barra compacta: búsqueda visible y Sede/Zona dentro de **Filtros avanzados**. En estados históricos, el repartidor continúa disponible como filtro de consulta.
- `⚡ UX` — **Crear lote asistido** permite cambiar de repartidor mediante un selector. La navegación automática recalcula cobertura, capacidad, vehículo, clasificación y selección sin exigir volver atrás ni refrescar manualmente.
- `🎨 UX` — Los filtros de coincidencia se presentan como accesos contextuales junto al resumen del repartidor: Todos priorizados, Solo compatibles y Sin clasificar.
- `🔐 INTEGRITY` — Sin repartidor seleccionado no se forma un lote. Los pedidos fuera de cobertura permanecen visibles pero no seleccionables; el navegador bloquea excesos de capacidad y `DeliveryService` vuelve a comprobar disponibilidad, sede, zonas, clasificación, duplicados y unidades dentro de la transacción.
- `🧠 BACKEND` — `PlanificacionRepartoService` centraliza clasificación, prioridad, resumen y propuesta de carga, evitando reproducir reglas territoriales en la vista.
- `🧪 TEST` — Orden principal/apoyo/resto, propuesta según capacidad y restricciones del ciclo de reparto verificados. Suite relacionada: **28 pruebas y 172 aserciones** aprobadas; Vite compiló correctamente.

### Seguimiento Firebase y notificaciones resilientes

- `🪟 WINDOWS` — `composer dev` dejó de iniciar Laravel Pail, incompatible con PHP para Windows por depender de `pcntl`. El comando conserva servidor, cola `tracking`, scheduler y Vite sin que el proceso de logs cierre a los demás.
- `🐛 FIX` — Los eventos se marcan `ENCOLADO` antes de despacharse, impidiendo que el reconciliador programado duplique un mismo trabajo mientras espera al worker.
- `🔐 INTEGRITY` — Una notificación atrasada se omite si ya existe una versión posterior del pedido; después de una interrupción solo se comunica el estado vigente y no una secuencia histórica fuera de orden.
- `🔎 DIAGNÓSTICO` — FCM ya no marca como publicado un aviso sin destinatario. Si el cliente no tiene un token activo en `cliente_dispositivos`, el evento queda `OMITIDO` con una explicación operativa y no como un falso envío exitoso.
- `🛠️ OPS` — `tracking:publicar-pendientes --recuperar-en-cola` permite reconstruir de forma explícita trabajos eliminados o perdidos desde la Outbox autoritativa, sin recrear pedidos ni modificar inventario, venta o caja.
- `✅ RECOVERY` — Se eliminaron 918 trabajos repetidos de la cola técnica y se republicaron los eventos pendientes. Firestore confirmó por lectura HTTP 200 los pedidos 3, 4 y 5 en `ENTREGADO`, versión 4; cola y `failed_jobs` quedaron en cero.
- `🧪 TEST` — Se añadieron regresiones para impedir el reencolado duplicado, omitir avisos obsoletos y diagnosticar clientes sin dispositivo. Suite completa: **155 pruebas y 1008 aserciones** aprobadas.

### Clientes y direcciones sincronizados — Paso 3

- `🎨 UX` — El listado de clientes muestra dirección principal, total de destinos activos y alertas de cobertura pendiente. La ficha distingue claramente dirección principal y destinos reutilizables.
- `✨ FEAT` — Las direcciones desactivadas pueden reactivarse sin perder pedidos históricos. Si su antigua zona ya no está activa, vuelven como `SIN_CLASIFICAR` y no podrán asignarse hasta su corrección.
- `🔐 INTEGRITY` — No se permite desactivar un cliente con pedidos pendientes, asignados, en ruta o pendientes de reprogramación. Al desactivarlo se revocan sus tokens móviles activos.
- `🔐 VALIDATION` — Documento, correo único y teléfono peruano de 9 dígitos siguen reglas coherentes en Laravel, POS y API móvil. El registro móvil anterior conserva `Casa` como alias predeterminado para compatibilidad.
- `🎨 POS` — El modal Express fue reorganizado como una ventana profesional adaptable: cabecera contextual, identificación separada del destino, diseño amplio, área desplazable y resumen específico para recojo o reparto.
- `🧪 TEST` — Reactivación territorial, bloqueo de desactivación, correo duplicado, contrato visual Express y compatibilidad móvil verificados. Suite relacionada: **56 pruebas y 501 aserciones** aprobadas.

### POS contextual para clientes registrados y Express — Paso 2

- `🎨 UX` — Recojo en planta ya no muestra ni exige datos logísticos. Ruta de reparto presenta únicamente el destino que será enviado a planificación.
- `🎨 UX` — Un cliente registrado puede escoger una dirección activa o agregar otra desde la misma operación; no vuelve a escribir sede, distrito o sector.
- `✨ FEAT` — El alta Express distingue Persona/DNI y Empresa/RUC, admite correo opcional y exige teléfono únicamente cuando debe coordinarse un reparto.
- `✨ FEAT` — En reparto, el cliente Express registra alias, zona, dirección y referencia. **No encuentro mi zona** guarda una descripción territorial y deja el pedido pendiente de clasificación.
- `🔐 INTEGRITY` — Cliente, dirección reutilizable, pedido, detalles y reservas se crean dentro de una sola transacción. Si la operación falla no quedan registros parciales.
- `🔐 INTEGRITY` — Una dirección guardada es la fuente autoritativa de la fotografía logística; los valores escritos que pretendan reemplazarla son ignorados.
- `🧹 CLEANUP` — Se retiraron del POS los controles de repartidor, placa, sede manual y la acción “Crear y asignar”. La confirmación comunica que el pedido quedó pendiente.
- `🧪 TEST` — Recojo Express sin dirección, reparto Express, dirección guardada, alta de nueva dirección para cliente registrado y contrato visual del POS verificados. Núcleo relacionado: **44 pruebas y 410 aserciones** aprobadas.

### Planificación obligatoria para pedidos de reparto creados desde POS — Paso 1

- `🧠 BACKEND` — Una operación POS con `tipo_entrega=delivery` crea exclusivamente un `Pedido` en estado `pendiente`; ya no exige repartidor ni crea automáticamente un lote o `Delivery` individual.
- `🔐 INTEGRITY` — El POS dejó de aceptar como autoritativos sede, distrito, sector, placa y repartidor. La sede se deriva de la zona/dirección y la asignación queda reservada al módulo de Reparto.
- `💰 SAFE` — Crear el pedido mantiene la reserva de stock, pero no genera venta, caja, ticket ni salida definitiva. Estos efectos continúan ocurriendo una sola vez al completar la entrega.
- `🔄 WORKFLOW` — La respuesta del POS identifica el pedido como `pendiente`, no contiene lote y dirige a la bandeja de planificación.
- `🧪 TEST` — Verificado el ciclo completo POS pendiente → asignación en Reparto → inicio de ruta → entrega: **39 pruebas y 374 aserciones** del núcleo territorial, direcciones, estados y flujo operativo aprobadas.
- `⏭️ NEXT` — El Paso 2 adaptará visualmente el POS para clientes registrados y Express; la asignación rápida se ofrecerá después únicamente para agregar a un lote compatible todavía no iniciado.

### Direcciones reutilizables sincronizadas en Clientes, POS, Reparto y Flutter

- `🎨 UX` — Alta y edición web de clientes adoptan el mismo flujo móvil: alias, zona, dirección exacta y referencia. Se retiraron sede, distrito y sector editables; esos valores se muestran y almacenan únicamente como información derivada de la zona configurada.
- `🎨 UX` — El alias utiliza un selector híbrido común en Laravel y Flutter: Casa, Negocio, Trabajo u Otro. Elegir Otro habilita un nombre personalizado de hasta 50 caracteres y se guarda directamente el texto especificado.
- `🐛 FIX` — El modal móvil ya interpreta los errores de validación 422 de Laravel, presenta el mensaje dentro del formulario, evita envíos duplicados y avisa claramente cuando no existen zonas activas.
- `🐛 FIX` — Editar una dirección cuya zona fue desactivada ya no rompe el selector Flutter; se transforma de forma segura en una dirección pendiente de reclasificación.
- `🐛 FIX` — El modal de direcciones espera el cierre completo de su animación antes de liberar controladores y muestra la confirmación desde la pantalla principal, evitando la aserción `_dependents.isEmpty` del ciclo de vida de Flutter.
- `✨ FEAT` — Laravel y Flutter incorporan **No encuentro mi zona**. Se solicita una descripción del sector y se guarda la dirección como `SIN_CLASIFICAR`; desde el 1 de octubre el pedido puede recibirse, pero no asignarse a reparto hasta que administración le asigne una zona activa.
- `🔐 INTEGRITY` — Aunque se manipule una petición web, `ClienteController` ignora sede, distrito y sector externos y vuelve a obtenerlos desde la zona activa seleccionada.
- `✨ FEAT` — API autenticada para listar, crear, editar, predeterminar y desactivar direcciones del cliente, con aislamiento por propietario y desactivación lógica para conservar trazabilidad.
- `📱 FLUTTER` — Registro con alias y zona; nueva pantalla **Mis direcciones**; checkout por dirección guardada con resumen de zona, sede y referencia. Ya no se confía en una dirección territorial escrita libremente al enviar el pedido.
- `🎨 WEB` — La ficha del cliente administra sus domicilios mediante tarjetas y modal. POS carga las direcciones del cliente y autocompleta la cobertura; Reparto muestra alias, referencia y enlace de ubicación.
- `🔐 INTEGRITY` — Laravel deriva la sede desde la zona activa, comprueba propiedad y toma una fotografía inmutable en el pedido. Se agregó `pedidos.direccion_alias`; editar o desactivar el domicilio no modifica entregas históricas.
- `🔐 INTEGRITY` — Con cobertura territorial configurada, no se asignan pedidos sin sede/zona válida. Las instalaciones todavía sin sedes ni zonas mantienen el flujo inicial para no bloquear su puesta en marcha.
- `🧪 TEST` — API, registro territorial web/móvil, propiedad, dirección predeterminada, zona no encontrada, reclasificación y fotografía del pedido verificados. Laravel: **142 pruebas y 930 aserciones**. Flutter: análisis sin incidencias y **17 pruebas aprobadas**.

### Fundamento de múltiples direcciones y clasificación territorial

- `🗄️ DB` — Nueva tabla `cliente_direcciones` para alias, domicilio, referencia, distrito, sector, zona, sede derivada, coordenadas, clasificación, dirección predeterminada y estado activo.
- `🗄️ DB` — Los pedidos incorporan `cliente_direccion_id` y `clasificacion_entrega`, conservando además la fotografía territorial ya existente. La migración incremental crea una dirección `Principal` únicamente para clientes que ya poseen información domiciliaria y no enlaza pedidos históricos de manera especulativa.
- `🧠 BACKEND` — `ClasificacionTerritorialService` centraliza creación, actualización, predeterminación, desactivación y resolución del destino de un pedido. La sede se deriva siempre desde una zona y cualquier `sede_id` externo se ignora.
- `🔐 INTEGRITY` — Solo puede utilizarse una dirección activa perteneciente al cliente autenticado. Las operaciones son transaccionales, mantienen una predeterminada cuando existen alternativas y nunca eliminan el historial del pedido.
- `🔄 SYNC` — `PedidoService`, pedidos móviles y POS aceptan `cliente_direccion_id` sin romper el contrato anterior de dirección escrita. Clientes web, registro Flutter actual y clientes express ya generan su dirección reutilizable en segundo plano.
- `🔄 SYNC` — Desactivar/reactivar una zona actualiza la clasificación y sede de las direcciones activas asociadas, pero no reescribe pedidos anteriores.
- `🧪 TEST` — Cobertura de sede derivada, dirección predeterminada, desactivación, propiedad por cliente, fotografía inmutable, sincronización de zonas y compatibilidad del registro móvil. Suite completa: **138 pruebas y 901 aserciones**.
- `⏭️ NEXT` — La siguiente etapa expondrá la gestión visual y API REST de direcciones en Clientes, POS y Flutter; este cambio prepara la lógica sin anticipar todavía esas pantallas.

### Cobertura y disponibilidad operativa de repartidores

- `✨ FEAT` — La ficha de Usuarios incorpora sede base, zona principal, zonas de apoyo, disponibilidad para reparto, placa habitual y capacidad aproximada del vehículo; el bloque permanece oculto y deshabilitado hasta elegir el rol Repartidor.
- `🧠 BACKEND` — Se separa el acceso de la cuenta (`estado`) de la disponibilidad logística (`disponible_reparto`). Ocupación y conectividad son señales derivadas de lotes activos y última ubicación, no controles de asistencia.
- `🔐 INTEGRITY` — Un repartidor nuevo exige sede y cobertura activas. Cambiarlo a otro rol limpia todas sus relaciones y atributos logísticos para impedir información residual.
- `🔐 INTEGRITY` — `DeliveryService` rechaza asignaciones a cuentas inactivas, usuarios no disponibles o repartidores con otro lote asignado/en ruta, incluso si se manipula la petición.
- `🔄 SYNC` — Reparto y POS ofrecen la misma lista de repartidores disponibles y muestran sede, zona principal y capacidad. El mapa y el resumen móvil reciben el perfil operativo actualizado.
- `🎨 UX` — La configuración logística se concentra en la ficha de alta/edición del repartidor; el listado general de usuarios conserva una tabla breve y común para todos los roles.
- `🗄️ DB` — Migración incremental `2026_09_30_170000_add_operational_profile_to_delivery_drivers.php`; conserva usuarios y operaciones existentes.
- `🧪 TEST` — Cobertura de visibilidad condicionada, persistencia del perfil, limpieza al cambiar rol y bloqueo de asignación no disponible. Suite completa: **134 pruebas y 873 aserciones**.

### Sedes y zonas consolidadas para reparto

- `🎨 UX` — Configuración territorial se reorganiza como tabla maestra de sedes y detalle de zonas, con buscador, filtro de estado y métricas de zonas, repartidores, pedidos y rutas activas.
- `🎨 UX` — **Ver zonas** abre una pantalla dedicada por sede, con breadcrumbs, resumen operativo, filtros y administración de cobertura; la tabla principal deja de mezclar ambos niveles.
- `🐛 FIX` — Editar y Activar/Desactivar quedan disponibles por fila y conservan el contexto de la pantalla. Los cambios de estado usan una confirmación SweetAlert2 en lugar de un diálogo nativo.
- `🐛 FIX` — Los disparadores Alpine de **Editar sede** y **Editar zona** ya no rompen su atributo por comillas anidadas; los modales reciben y muestran los datos previamente guardados.
- `🎨 UX` — Alta y edición usan modales consistentes. Un selector Leaflet permite marcar la sede y el centro de la zona sobre el mapa o usar la ubicación autorizada del navegador, sin exponer latitud/longitud al operador.
- `🗄️ DB` — Migración incremental `2026_09_30_150000_consolidate_delivery_territories.php`: sede principal única, prioridad operativa, centro geográfico y radio orientativo de las zonas. No crea datos ficticios ni modifica pedidos existentes.
- `🧠 BACKEND` — Nuevos Form Requests normalizan y validan catálogos; `TerritorioRepartoService` centraliza operaciones transaccionales, bloqueos y auditoría.
- `🔐 INTEGRITY` — No se puede desactivar una sede principal o con zonas, repartidores, pedidos o rutas activas. Tampoco se traslada de sede una zona que ya posee trazabilidad operativa; reactivarla exige una sede activa.
- `🧾 AUDIT` — Creación, edición y cambios de estado de sedes y zonas registran actividad con responsable y contexto previo.
- `🧪 TEST` — Cobertura de tabla territorial, vista dedicada de zonas, contrato HTML de apertura de modales, acciones de edición/estado, sede principal única, auditoría, protecciones de desactivación y bloqueo de traslado. Prueba focalizada: **10 pruebas y 55 aserciones**.

### Tarifas versionadas sincronizadas entre Laravel y Flutter

- `🐛 FIX` — **Revisar cambios** ya no publica los valores antiguos del borrador. La confirmación final envía el mismo formulario visible y guarda nombre, límite, vigencia, motivo y precios antes de publicar o programar.
- `🔐 INTEGRITY` — Solo puede existir un borrador operativo. Los tres borradores duplicados preexistentes se conservaron como `DESCARTADA`; no se eliminaron ni afectaron la tarifa vigente. También se rechazan vigencias programadas que se superponen.
- `🎨 UX` — Se retiraron las cuatro tarjetas métricas. La pantalla muestra únicamente alertas accionables: productos nuevos sin precio, borrador pendiente y próxima tarifa programada.
- `🎨 UX` — La vigencia se expresa como **Aplicar al publicar** o **Programar fecha**; la fecha final pasó a una opción secundaria. El formulario de creación ya no duplica estas fechas.
- `🎨 UX` — El resumen previo indica versión, activación, vencimiento, productos modificados y pendientes. Sus acciones son **Guardar y publicar** o **Guardar y programar** según la selección.
- `✨ FEAT` — Un borrador puede descartarse sin borrarlo físicamente ni alterar POS, Flutter o la tarifa activa. Mientras exista uno, las tarifas históricas no generan otros borradores ocultos.
- `🎨 UX` — La tarifa **En uso ahora** permanece como panel principal y el historial completo se muestra inmediatamente debajo, siempre visible. Se retiró el botón desplegable que obligaba a buscar las versiones al final de la pantalla.
- `🎨 UX` — El borrador dejó de ocupar una sección extensa al final de la página: una tarjeta resume su progreso y abre un editor modal amplio, con cabecera y acciones visibles, tabla desplazable, filtros y ajustes masivos. Al crear, clonar, reutilizar o guardar una versión, el editor se abre automáticamente.
- `🔎 UI` — Cada registro del historial incorpora un visor modal de solo lectura con su matriz completa de precios, manteniendo la trazabilidad sin recargar la tabla principal.
- `✨ FEAT` — El módulo de Tarifas trabaja con versiones `BORRADOR`, `PROGRAMADA`, `ACTIVA` e `HISTORICA`. Crear una versión copia automáticamente todos los precios vigentes y agrega los productos nuevos como pendientes, por lo que ya no se reescribe el catálogo completo.
- `🎨 UI` — Nuevo editor compacto con búsqueda, filtros por estado y categoría, comparación contra el precio actual y aumentos o descuentos porcentuales por filas visibles y por canal (planta, reparto, regular o mayorista).
- `🔐 INTEGRITY` — Una versión incompleta no puede publicarse. La activación se ejecuta en transacción, conserva una sola tarifa vigente, programa fechas futuras sin interrumpir ventas y mantiene las versiones históricas inmutables.
- `🗄️ DB` — Las líneas tarifarias son únicas por versión y producto, admiten valores pendientes en borradores, guardan el nombre histórico del producto y restringen su eliminación para no destruir trazabilidad comercial.
- `🧠 BACKEND` — `PrecioService` centraliza vigencia, publicación y resolución de precios. POS, API móvil y catálogo usan la misma fuente y la misma regla: el precio mayorista empieza en la unidad posterior al límite configurado.
- `📱 FLUTTER` — El catálogo recibe ID/nombre de versión y umbral mayorista; al actualizarse sincroniza los artículos que ya están en el carrito, corrige sus precios y retira únicamente productos que dejaron de estar disponibles.
- `🛡️ SAFE` — Los productos sin cuatro precios publicados permanecen ocultos en POS y Flutter. Activar o reutilizar una tarifa dejó de usar peticiones `GET` y requiere acciones `POST` protegidas.
- `⚙️ OPS` — El planificador revisa cada minuto las tarifas programadas o vencidas; en hosting debe mantenerse activo el scheduler de Laravel.
- `🧪 TEST` — Cobertura específica para clonación, pendientes, guardado-publicación conjunto, programación sin cruces, borrador único, descarte, API, umbral mayorista, interfaz modal y protección del historial. Laravel: **127 pruebas y 831 aserciones**. Flutter: **17 pruebas** y análisis estático sin incidencias.

## [Sin versionar] — 29 de septiembre de 2026

### Jerarquía de acciones en Insumos y suministros

- `🎨 UI` — El encabezado conserva solamente las tareas frecuentes **Registrar compra** y **Nuevo artículo**; Categorías y Tipos de envase pasan a un menú compacto de **Configuración**.
- `🎨 UI` — Las cuatro tarjetas de resumen incorporan iconos vectoriales propios para diferenciar envases en planta, custodia de clientes, artículos visibles y alertas de reposición sin depender de una librería externa.
- `🎨 UX` — Saldo inicial de envases deja de competir con las operaciones cotidianas. Se presenta como una tarjeta orientativa solo mientras haya presentaciones aptas para apertura y permanece accesible discretamente desde Configuración.
- `ℹ️ INFO` — La indicación sobre ingresos valorizados se trasladó junto a Existencias operativas, donde aporta contexto sin recargar el encabezado.
- `🔐 SCOPE` — Cambio exclusivo de interfaz: no modifica compras, stock, lotes, Kardex, permisos ni las protecciones transaccionales del saldo inicial.
- `🧪 TEST` — Se verifica la presencia del menú, la jerarquía de acciones y la aparición/desaparición contextual del aviso. Suite completa: **119 pruebas y 768 aserciones**.

### Cantidad entera de envases en el catálogo

- `🐛 FIX` — Editar productos ya no falla cuando un registro heredado presenta `cantidad_envases` como `1.000` o el navegador lo representa como `1,000`; el controlador normaliza ambos valores a `1` antes de validar.
- `🔐 INTEGRITY` — Las fracciones reales continúan rechazadas sin redondearlas. Los productos `SIN_ENVASE` fuerzan `tipo_envase_id = null` y `cantidad_envases = 0`, incluso ante una petición manipulada.
- `🗄️ DB` — Migración incremental `2026_09_29_090000_convert_product_container_quantity_to_integer.php`: convierte `productos.cantidad_envases` de decimal a entero sin tocar migraciones históricas y se detiene si detecta datos fraccionarios.
- `🎨 UI` — Los formularios de alta y edición aceptan solamente dígitos enteros y la edición muestra `1` en lugar de `1.000`.
- `🧪 TEST` — Cobertura de esquema, compatibilidad con punto/coma decimal heredados, rechazo de fracciones y representación del formulario. Suite completa: **119 pruebas y 757 aserciones**.

### Saldo de apertura de envases por presentación

- `✨ FEAT` — Nueva acción administrativa **Saldo inicial de envases** dentro de Insumos y suministros para registrar existencias físicas anteriores a la puesta en marcha sin inventar compras, proveedores, deudas, caja ni comprobantes.
- `🔐 INTEGRITY` — La apertura se controla individualmente por tipo de envase y queda bloqueada desde la primera evidencia operativa: saldo, lote, Kardex, movimiento físico o custodia de cliente. Las correcciones posteriores continúan exclusivamente en Ajustes y toma física.
- `📦 INVENTORY` — Cada apertura crea un lote identificado, conserva la fecha del conteo, admite costo histórico opcional y emite un asiento inmutable `APERTURA` con responsable y referencia a la presentación.
- `🎨 UI` — Modal responsive con estado **Disponible / Ya operativa**, saldo actual, motivos del bloqueo, confirmación explícita y orientación para empresas que comenzaron registrando compras desde cero.
- `🔐 SECURITY` — Interfaz, ruta y Form Request exigen el permiso `ajustar inventario`; la operación se ejecuta bajo transacción y bloqueos de fila.
- `🗄️ DB` — No requiere migraciones ni modifica operaciones existentes.
- `🧪 TEST` — Cobertura de autorización, apertura única, lote, costo, fecha, Kardex, ausencia de efectos financieros, bloqueo de duplicados y estado visual.

## [Sin versionar] — 28 de septiembre de 2026

### Corrección de seguimiento después de reiniciar datos

- `🐛 FIX` — Laravel y Firestore publican `tracking_identity`, una huella de la creación concreta del pedido. Flutter rechaza documentos residuales aunque una base reiniciada vuelva a utilizar el mismo ID numérico.
- `🔐 INTEGRITY` — El respaldo autenticado de Laravel es obligatorio y autoritativo antes de abrir el listener Firestore; además corrige cualquier estado visual remoto atrasado durante las consultas periódicas.
- `🔐 INTEGRITY` — Confirmar una entrega sin caja abierta continúa revirtiéndose atómicamente: pedido, delivery y lote permanecen `EN_RUTA` y no se crea venta. La API responde ahora `409` con una explicación operativa para el repartidor.
- `🧪 TEST` — Seguimiento y máquina de estados: **13 pruebas y 74 aserciones** en SQLite en memoria. Flutter: **6 pruebas** y análisis estático sin incidencias.

### Reparto territorial asistido — Etapa 1

- `🗄️ DB` — Migración incremental `2026_09_28_120000_add_delivery_territories.php`: sedes, zonas, cobertura principal/de apoyo de repartidores, sede/placa habitual y contexto territorial opcional en clientes y pedidos.
- `✨ FEAT` — Nuevo administrador protegido de sedes y zonas con alta, edición y activación reversible. Se bloquea la desactivación cuando rompería cobertura activa o pedidos abiertos.
- `✨ FEAT` — La ficha del repartidor permite elegir sede base, zona principal, zonas de apoyo y placa habitual; se impide mezclar zonas de sedes diferentes.
- `🎨 UI` — Bandeja de reparto rediseñada con conteos por estado, búsqueda en servidor, filtros por sede/zona/repartidor, prioridad de pedidos compatibles, advertencias de fuera de cobertura y agrupación visual por lote.
- `🔐 INTEGRITY` — La selección masiva inicia vacía; al configurar cobertura se exige una sola sede y zonas asignadas al repartidor. Los pedidos aún sin clasificación permanecen visibles para corregirlos antes de asignar.
- `✨ FEAT` — Los clientes pueden guardar cobertura habitual y los pedidos capturan una fotografía territorial mediante `PedidoService`; el POS reutiliza estos datos en Ruta de reparto.
- `🎨 UI` — En Ruta de reparto del POS, elegir al repartidor completa automáticamente sede, zona principal y placa habitual, muestra sus zonas de apoyo y advierte antes de usar una zona ajena a su cobertura.
- `📱 API` — Nuevo `GET /api/reparto/cobertura`; las entregas del repartidor incluyen sede, zona, distrito y sector manteniendo compatibilidad con versiones móviles anteriores.
- `🧭 SCOPE` — GPS, ubicación en tiempo real y asistencia quedan expresamente fuera de esta etapa. Las coordenadas opcionales preparan el modelo sin iniciar rastreo.
- `🧪 TEST` — Nuevas pruebas de catálogos territoriales, protecciones, cobertura del repartidor, clasificación, priorización asistida, ubicación y contrato móvil. Suite: **108 pruebas y 689 aserciones**.

### Confirmación integrada de cobranzas

- `🎨 UI` — Se reemplazó el `confirm()` nativo de localhost por un modal centrado y responsive acorde al sistema.
- `✨ FEAT` — La confirmación resume cliente, venta, forma de pago, número de operación e importe, y señala cuándo el abono cancelará todo el saldo del crédito.
- `🔐 INTEGRITY` — El botón de confirmación se bloquea durante el envío para evitar registros duplicados; la validación HTML ocurre antes de abrir el modal y el procesamiento financiero existente permanece intacto.
- `🧪 TEST` — Cobertura de presencia del modal y ausencia del aviso nativo. Suite completa: **99 pruebas y 643 aserciones**.

### Catálogo y productos terminados orientados a tareas

- `🎨 UI` — Categorías y Productos quedan en pantallas independientes dentro de un mismo Catálogo, con navegación directa, búsqueda, filtros, estados, conteos y paginación.
- `🎨 UI` — El alta de producto ahora es un flujo guiado de cuatro pasos: información, presentación e imagen, stock/receta y confirmación. Incluye previsualización local, nombre, tamaño y eliminación de la imagen antes de guardar.
- `🎨 UI` — El listado de productos usa una tabla compacta en escritorio y filas adaptadas al móvil; la receta completa se abre bajo demanda para no repetir información extensa.
- `🎨 UI` — Productos terminados reemplaza las tarjetas gigantes por una tabla operativa con fotografía, categoría, stock real, mínimo, máximo, nivel visual, estado y accesos a producción/edición; en móvil conserva tarjetas compactas.
- `✨ FEAT` — Nuevos filtros de catálogo por categoría, estado y modalidad de envase; filtros de racks por categoría y nivel de stock. Los productos críticos se ordenan primero.
- `✨ FEAT` — Las categorías pueden habilitarse o deshabilitarse sin eliminar productos existentes.
- `🧪 TEST` — Se agregó cobertura de separación de categorías, filtrado del catálogo, formulario guiado y priorización de stock crítico. Suite completa: **95 pruebas y 625 aserciones**.
- `🗄️ DB` — No se requirieron migraciones ni cambios de datos; se conserva intacta la lógica de producción, Kardex, recetas e inventario.

### Categorías configurables de insumos

- `🗄️ DB` — Migración incremental `2026_09_28_090000_add_water_treatment_supply_category.php`: incorpora la categoría estructural **Agua y tratamiento**, habilitada para recetas, sin crear artículos ni stock ficticio.
- `✨ FEAT` — Insumos y suministros permite crear y editar categorías personalizadas desde la misma pantalla; los códigos internos se generan una sola vez y permanecen estables.
- `🔐 INTEGRITY` — Las categorías estructurales no pueden deshabilitarse ni cambiar su comportamiento; una categoría personalizada con artículos activos tampoco puede deshabilitarse hasta reclasificarlos.
- `🔐 INTEGRITY` — La naturaleza continúa siendo un catálogo controlado. Limpieza, EPP, mantenimiento y administrativos no pueden incorporarse a recetas aunque se manipule el formulario.
- `🎨 UI` — Nuevo administrador compacto de categorías con descripción, uso en recetas, cantidad de artículos, estado y acciones, integrado al almacén existente.
- `🧪 TEST` — Cobertura para agua y tratamiento, categorías personalizadas y protección de clasificaciones internas. Suite completa: **98 pruebas y 636 aserciones**.
- `🐛 FIX` — Al cambiar la naturaleza de un artículo desde `ENVASE_NUEVO`, la interfaz limpia y deshabilita inmediatamente el tipo de envase; Laravel vuelve a imponer `tipo_envase_id = null` para impedir asociaciones residuales manipulando la petición.
- `✨ FEAT` — Los componentes productivos de naturaleza `MATERIA_PRIMA`, `EMPAQUE` o `ENVASE_NUEVO` pueden marcarse como recuperables cuando su categoría y el propio artículo admiten recetas. En producción, la cantidad recuperada reduce únicamente el consumo de material nuevo; no crea custodia de envases del cliente.
- `🎨 UI` — El formulario explica la reutilización productiva, deshabilita combinaciones incoherentes y conserva la marca al reclasificar, por ejemplo, una etiqueta recuperable dentro de Empaque y sellado.
- `🔐 TEST SAFETY` — PHPUnit usa un archivo de caché de configuración exclusivo y `Tests\TestCase` bloquea la ejecución antes de `RefreshDatabase` si la conexión resuelta no es exactamente SQLite `:memory:`.
- `🗄️ DB` — La migración `2026_09_28_100000_clear_stale_container_type_from_non_container_supplies.php` limpia asociaciones antiguas incoherentes sin alterar stock, lotes, Kardex ni fondos técnicos `CONTROL_ENVASE`.
- `🧪 TEST` — La regresión de reclasificación deja la suite completa en **99 pruebas y 640 aserciones**.
- `🎨 UI` — El modal de Tipos de envase adopta el mismo patrón del administrador de categorías: tabla compacta, capacidad, material, condición retornable, número de vínculos y formulario reutilizable para crear o editar.
- `🔐 INTEGRITY` — No se permite eliminar tipos de envase. Su código interno permanece estable y, una vez usados en artículos, productos, clientes o movimientos, la capacidad y condición retornable quedan protegidas; nombre y material sí pueden corregirse.
- `🧪 TEST` — Cobertura de edición antes y después de crear vínculos operativos. Suite completa: **100 pruebas y 651 aserciones**.
- `🧪 TEST` — Regresión focalizada de categorías y reutilización: **5 pruebas y 26 aserciones** sobre SQLite en memoria; la base MySQL de trabajo permaneció sin cambios.

---

## [Sin versionar] — 26 de septiembre de 2026

### Operaciones escalables y orientadas al trabajador

- `🗄️ DB` — Nueva migración incremental `2026_09_26_120000_classify_operational_items_and_container_types.php`: categorías de insumo, tipos de envase configurables, naturaleza/controles operativos de artículos, modalidad y cantidad de envases por producto, capacidad máxima y saldos de envases de cada cliente por presentación.
- `✨ FEAT` — El catálogo de envases ya no queda limitado a 20 L o 13 L: desde Almacén puede registrarse cualquier nombre, capacidad, material y condición retornable; luego se vincula al artículo de compra y al producto comercial.
- `♻️ REFACTOR` — `EnvaseService` centraliza el fondo físico por presentación y la custodia por cliente. Compras, mostrador, reparto, entrega, incidencias, anulaciones y devoluciones conservan el tipo de envase en sus movimientos.
- `✨ FEAT` — Almacén clasifica materia prima, empaques, envases, limpieza, EPP, mantenimiento y suministros administrativos; cada artículo define si controla stock, lote, vencimiento, receta, reutilización y ubicación.
- `🔐 INTEGRITY` — Productos y recetas aceptan solo artículos activos habilitados para producción. Cada producto declara modalidad (`SIN_ENVASE`, `RECARGA_CAMBIO`, `ENVASE_NUEVO`), presentación y cantidad entera de envases por unidad.
- `✨ FEAT` — Compras muestra artículos por categoría, limita los artículos autorizados por proveedor y exige vencimiento cuando la configuración del artículo lo requiere.
- `✨ FEAT` — Incidencias y mermas permiten descontar tanto insumos fraccionables como productos terminados; la baja de un envase físico actualiza lotes, Kardex y movimientos de envases.
- `🎨 UI` — Navegación y pantallas operativas usan nombres de tarea: Abastecimiento, Insumos y suministros, Productos terminados, Control y Kardex e Incidencias y mermas. Se eliminaron animaciones decorativas y capacidades ficticias.
- `🗄️ DB` — Se eliminó `InventarioSeeder` y su llamada desde `DatabaseSeeder`; `migrate:fresh --seed` deja el catálogo de materia prima vacío para una configuración real desde la interfaz.
- `🧪 TEST` — Nueva cobertura para presentaciones arbitrarias, catálogo vacío y ausencia de efectos secundarios al consultar el almacén. Suite Laravel completa: **92 pruebas y 609 aserciones**.
- `🐛 FIX` — Abrir el almacén vacío ya no crea automáticamente el fondo técnico “Envases en planta · Bidón retornable 20 L”. Los fondos `CONTROL_ENVASE` quedan fuera de alertas globales y del dashboard; una migración elimina únicamente fondos vacíos sin lotes, Kardex, recetas ni proveedores.

### POS integrado con reparto por lotes

- `✨ FEAT` — El POS conserva `Recojo en planta` como venta inmediata y convierte `Ruta de reparto` en un pedido asignado, sin crear venta, caja ni comprobante antes de la entrega.
- `♻️ REFACTOR` — Nuevo `PedidoService` compartido por Flutter y el POS: calcula precios en servidor, crea detalles, reserva stock, genera el correlativo y registra el seguimiento sin duplicar lógica comercial.
- `🗄️ DB` — Migración incremental `2026_09_26_090000_add_pos_origin_to_pedidos_table.php`: agrega origen (`APP_MOVIL`/`POS`), usuario interno creador y referencia propia de la entrega. No altera operaciones históricas.
- `🔐 INTEGRITY` — `DeliveryService` valida al repartidor y asigna el pedido/lote de forma transaccional; el stock se descuenta al iniciar ruta y `CompletarPedidoAction` sigue siendo el único punto que genera venta, caja y comprobante.
- `🔐 SECURITY` — Crédito continúa prohibido para clientes móviles y se admite únicamente en pedidos originados desde el POS interno. Yape, Plin y transferencia mantienen referencia obligatoria validada.
- `🎨 UI` — El formulario POS solicita repartidor, dirección, referencia, nota y placa opcional al elegir reparto; cambia su acción a “Crear y Asignar Pedido” y no abre un ticket prematuro.
- `🐛 FIX` — La confirmación de un pedido de reparto usa un modal interno básico con botón Aceptar; se eliminó el aviso nativo del navegador y la redirección ocurre después de la confirmación.
- `🎨 UI` — La bandeja de pedidos identifica `POS planta` o `App cliente`, usa el código estable del pedido y muestra la referencia de la entrega.
- `📱 FLUTTER` — La tarjeta del repartidor identifica las asignaciones del POS y presenta los créditos internos como “Crédito autorizado — NO COBRAR”.
- `🧪 TEST` — La regresión confirma reserva sin descuento, salida única al iniciar ruta, ausencia de venta anticipada y creación de una sola venta/caja al entregar; 89 pruebas Laravel/602 aserciones, 14 pruebas Flutter y análisis Dart limpio.

---

## Convención de Tipos de Cambio

| Etiqueta | Significado |
|---|---|
| `✨ FEAT` | Nueva funcionalidad o módulo |
| `🐛 FIX` | Corrección de bug |
| `♻️ REFACTOR` | Reestructuración de código sin cambio funcional |
| `🗄️ DB` | Cambio en base de datos (migración, seeder) |
| `🎨 UI` | Cambio visual/de interfaz |
| `📱 API` | Cambio en endpoints de la API REST |
| `🔐 SECURITY` | Cambio relacionado con seguridad, roles o permisos |
| `📄 DOCS` | Documentación |
| `🧪 TEST` | Tests |
| `⚙️ CONFIG` | Configuración del proyecto |

---

## [Sin versionar] — 25 de septiembre de 2026

### Métodos de pago, caja y reportes

- `🗄️ DB` — Migración incremental `2026_09_25_150000_separate_payment_methods_and_gateways.php`: agrega `pasarela_pago` a pedidos, ventas y abonos, y totales separados de Yape/Plin al cierre; no transforma registros anteriores.
- `♻️ REFACTOR` — Los nuevos pagos separan categoría (`EFECTIVO`, `BILLETERA_DIGITAL`, `TRANSFERENCIA`, `CREDITO`), pasarela (`YAPE`/`PLIN`) y referencia.
- `🔐 INTEGRITY` — Laravel valida referencias de 3 a 32 caracteres alfanuméricos o guiones, las normaliza a mayúsculas, las exige para Yape/Plin/transferencia y las prohíbe para efectivo/crédito.
- `📱 API` — La API móvil acepta únicamente efectivo, Yape, Plin y transferencia; rechaza crédito y opciones manipuladas en servidor.
- `🎨 UI` — El POS separa Yape y Plin, limpia la referencia al cambiar a efectivo/crédito y muestra método, pasarela y operación en el índice de ventas.
- `📱 FLUTTER` — Checkout móvil con cuatro opciones explícitas, referencia validada, bloqueo de doble envío, resumen de confirmación y errores Laravel legibles.
- `📄 PDF` — Cierre individual y PDF diario muestran pasarela y referencia por venta/cobranza, con resúmenes separados de Yape y Plin y ajuste seguro para referencias de 32 caracteres.
- `🧪 TEST` — Cobertura de los cinco medios web, cuatro medios móviles, rechazo de crédito móvil, referencias inválidas, totales de caja y contenido PDF; 88 pruebas Laravel/581 aserciones, 14 pruebas Flutter y análisis Dart limpio.

### Fase 1 — Autenticación móvil y reparto por lotes

- `✨ FEAT` — Recuperación web por enlace de un solo uso y recuperación Flutter por código de seis dígitos para clientes y repartidores.
- `🔐 SECURITY` — Respuestas anti-enumeración, códigos hasheados, caducidad de 10 minutos, cinco intentos máximos, rate limiting, revocación de tokens/sesiones y auditoría de restablecimientos.
- `🔐 SECURITY` — Política común de contraseña nueva: mínimo 10 caracteres con mayúscula, minúscula y número; el correo es obligatorio para nuevos registros móviles.
- `🗄️ DB` — Migración `2026_09_25_120000_create_mobile_password_reset_tokens_table.php` con trazabilidad de solicitudes móviles sin almacenar códigos legibles.
- `📱 API` — Endpoints públicos protegidos `POST /api/password/forgot` y `POST /api/password/reset`, aislados por `perfil: cliente|repartidor`.
- `🎨 UI` — Flutter incorpora flujo guiado de dos pasos desde “¿Olvidaste tu contraseña?” y Laravel renueva las pantallas de solicitud y nueva contraseña.
- `⚙️ CONFIG` — Notificaciones de recuperación en cola y plantilla SMTP documentada; se mantiene `MAIL_MAILER=log` únicamente como configuración segura de desarrollo hasta incorporar credenciales reales.
- `⚙️ CONFIG` — Limpieza programada diaria de tokens web y móviles vencidos.
- `🔐 SECURITY` — Cifrado de notificaciones dentro de la cola y generación HTTPS de enlaces en producción.
- `📄 DOCS` — Nueva guía `DEPLOYMENT_HOSTING.md` con configuración de dominio, SMTP, cola, cron, permisos, cachés y build de Flutter.
- `🧪 TEST` — Cobertura de no enumeración, hash, aislamiento por perfil, intentos, vencimiento, uso único, revocación y política de contraseña.
- `♻️ REFACTOR` — La ruta web `/` utiliza como entrada única el login institucional con `layouts/guest.blade.php`; se eliminó la portada `welcome.blade.php` y sus indicadores estáticos duplicados.
- `🎨 UI` — El acceso web muestra el Nombre Comercial configurado en Empresa, con respaldo en Razón Social y `AquaControl`, tanto en escritorio como en móvil.
- `🧪 TEST` — Cobertura del redireccionamiento de `/` para visitantes y usuarios autenticados.
- `🗄️ DB` — Migración incremental `2026_09_25_090000_add_icono_marca_to_empresas_table.php` para separar el icono cuadrado de marca del logotipo institucional usado en documentos.
- `🎨 UI` — Empresa permite previsualizar, reemplazar o eliminar el icono de marca con validación cuadrada; login, menú, título y favicon web lo consumen automáticamente.
- `📱 API` — La identidad pública agrega únicamente `icono_url`, sin exponer información fiscal o rutas internas de almacenamiento.
- `✨ FEAT` — Flutter muestra el icono configurable en splash y login, normaliza URLs de desarrollo, lo conserva localmente para uso sin conexión y utiliza la gota de agua como respaldo seguro.
- `🧪 TEST` — Cobertura de carga válida, rechazo de proporciones incorrectas, contrato API y normalización de la URL móvil del icono.
- `✨ FEAT` — La bienvenida Flutter dejó de usar “Oasis” estático y consume el nombre comercial configurado en el módulo Empresa, con respaldo en razón social y `AquaVida` cuando no existe conexión.
- `🔐 SECURITY` — El endpoint público de identidad empresarial expone solamente el nombre visible de marca, sin RUC, dirección ni configuración fiscal.
- `🐛 FIX` — El login incorpora selector Cliente/Repartidor y el backend consulta únicamente el perfil elegido, evitando que credenciales idénticas ingresen siempre a la vista cliente.
- `📱 API` — La carga del lote incluye nota adicional, estado y operación de pago, precio unitario y subtotal de cada línea del pedido.
- `🎨 UI` — Rediseño compacto de las tarjetas del repartidor con llamada/WhatsApp, destino, referencia, nota, productos detallados y bloque visual Cobrar/No cobrar.
- `🐛 FIX` — Incidencias migradas a una hoja inferior desplazable y compatible con teclado, con selección de producto y límites de cantidad visibles y validados.
- `🐛 FIX` — Corregida la pantalla roja `dependents.isEmpty` al cerrar una incidencia: el modal ahora posee el ciclo de vida de sus controladores y retira el foco del teclado antes de navegar.
- `🐛 FIX` — El formulario mantiene abierto el modal durante el envío, presenta el error Laravel dentro de la hoja y espera su cierre visual antes de refrescar Ruta/Historial, eliminando reconstrucciones durante el desmontaje.
- `🐛 FIX` — Una entrega confirmada o con incidencia desaparece inmediatamente de Ruta actual aunque otras entregas mantengan el lote en curso; permanece disponible en el historial.
- `✨ FEAT` — Barra inferior del repartidor con Ruta, Historial y Mi cuenta; incluye progreso del lote, efectivo pendiente, filtros Hoy/Semana/Todos, paginación, placa y métricas diarias.
- `📱 API` — Nuevos endpoints protegidos `/api/repartidor/historial` y `/api/repartidor/resumen`, siempre restringidos al repartidor autenticado.
- `📱 API` — Login único para cliente y repartidor con contrato `usuario`, `role`, `token` y `token_type`; se conserva el alias de cliente para compatibilidad.
- `🔐 SECURITY` — Tokens Sanctum con capacidades por rol y middleware `api.role`; administradores y demás perfiles internos quedan fuera de la aplicación móvil.
- `🗄️ DB` — Migración incremental `2026_09_23_160000_create_reparto_lotes_and_incidencias.php`: lotes, vínculo con deliveries, incidencias, responsables, cantidades y fechas operativas.
- `🗄️ DB` — Nuevas migraciones incrementales para múltiples intentos por pedido, vínculo de mermas con producto/pedido/incidencia y contexto seguro de incidencia en tracking.
- `🗄️ DB` — Ampliados de forma incremental los estados de pedido y tracking para admitir `REPROGRAMACION_PENDIENTE` sin truncamiento en MySQL.
- `♻️ REFACTOR` — `DeliveryService` impone `pendiente/reprogramacion_pendiente → asignado → en_ruta → entregado`; una incidencia cierra el intento y reprograma el mismo pedido.
- `✨ FEAT` — Asignación web atómica de múltiples pedidos a un repartidor activo y placa opcional; el lote permanece asignado hasta que su propietario inicia la ruta en Flutter.
- `✨ FEAT` — API del repartidor para listar lotes propios, iniciar el lote completo, confirmar entregas y reportar bidón roto, fuga o cliente ausente.
- `🔐 INTEGRITY` — Rotura/fuga no descuenta dos veces el stock despachado y devuelve por Kardex las unidades no afectadas; cliente ausente reintegra el pedido completo y no se clasifica como merma.
- `🔐 INTEGRITY` — Rotura/fuga crea una merma de producto terminado y asiento Kardex de reclasificación sin alterar nuevamente el saldo; las unidades sanas y envases recuperables regresan con trazabilidad.
- `✨ FEAT` — Reintentos numerados por pedido: se conserva `PED-...`, el intento fallido queda `CON_INCIDENCIA` y la reasignación crea un nuevo delivery sin duplicar venta, caja, pago ni comprobante.
- `♻️ DATA` — Comando idempotente de conciliación ejecutado sobre `PED-000020` y `PED-000021`; no quedan pedidos en el estado terminal antiguo ni incidencias de pérdida sin merma asociada.
- `🔐 SECURITY` — El repartidor no puede autoasignarse, iniciar lotes ajenos ni modificar pedidos de otro repartidor.
- `📱 FLUTTER` — Panel exclusivo de rutas con tarjetas de cliente, teléfono, dirección, referencia y bidones derivados; acciones progresivas para iniciar ruta, entregar o registrar incidencia.
- `🎨 UI` — El cliente visualiza asignación por lote, incidencia, reposición pendiente, reintento y entrega; el mensaje indica expresamente que no debe crear otro pedido.
- `🔔 PUSH` — FCM y Firestore publican una notificación breve con tipo, cantidad y producto afectados, sin exponer costos ni datos internos de inventario.
- `🧪 TEST` — Suite Laravel completa: 77 pruebas y 483 aserciones. Flutter: 10 pruebas y análisis estático sin incidencias.
- `📄 DOCS` — Sincronizados arquitectura, endpoints, reglas de inventario y responsabilidades web/móvil en `PROJECT_PLAN.md`.

---

## [Sin versionar] — 18 de septiembre de 2026

### Notificaciones push FCM y seguimiento integrado en Pedidos

- `🗄️ DB` — Nueva migración incremental `2026_09_18_120000_add_push_notifications_for_clients.php`: crea `cliente_dispositivos` y auditoría push independiente en `tracking_eventos`; aplicada correctamente sin modificar datos comerciales.
- `📱 API` — Nuevos endpoints Sanctum `POST /api/dispositivos/token` y `DELETE /api/dispositivos/token` para registrar, renovar y desactivar la instalación autenticada sin confiar en un `cliente_id` móvil.
- `🔐 SECURITY` — Tokens FCM identificados mediante hash único, ocultos en JSON y desactivados automáticamente cuando Google responde `UNREGISTERED`.
- `✨ FEAT` — `FirebasePushService` y `NotificarEstadoPedido` envían mediante FCM HTTP v1 los avisos PENDIENTE, EN_RUTA y ENTREGADO después del commit, con cola, bloqueo por pedido, versionado y cinco reintentos.
- `🔐 SECURITY` — El payload push contiene únicamente identificador del pedido, estado, paso y versión; no transmite importes, método de pago, stock, datos fiscales ni información administrativa.
- `🛠️ OPS` — `tracking:publicar-pendientes` recupera tanto publicaciones Firestore como notificaciones push interrumpidas; el nuevo `tracking:verificar-push` confirmó autorización real sobre FCM HTTP v1.
- `⚙️ CONFIG` — El proveedor OAuth usa conjuntamente los alcances oficiales Datastore y Firebase Messaging. FCM y Firestore fueron verificados en vivo con la misma cuenta de servicio.
- `📱 FLUTTER` — Incorporados `firebase_messaging` y `flutter_local_notifications`, permiso Android 13+, canal `pedidos_channel`, renovación del token y recepción con la app abierta, minimizada o cerrada.
- `🎨 UI` — El seguimiento se muestra como subvista interactiva de la pestaña Pedidos conservando la barra inferior; colorea el avance, abre el pedido tocado desde una notificación y vuelve a **Ver Catálogo** después de mostrar ENTREGADO.
- `🐛 FIX` — Añadido respaldo Laravel cada ocho segundos para evitar una pantalla congelada cuando Firestore esté retrasado o el worker no se encuentre activo.
- `⚙️ ANDROID` — Activado core library desugaring requerido por las notificaciones locales; el APK debug compiló correctamente.
- `🧪 TEST` — Resultado integral final: Laravel **63 pruebas/420 aserciones**, Flutter **7 pruebas**, análisis Dart sin incidencias, Firestore y FCM verificados y APK Android generado.

---

### Auditoría y robustecimiento Flutter–Firebase

- `🐛 FIX` — **Mis Pedidos** usa ahora `estado_entrega`, `codigo_comprobante` y `created_at`, los campos reales enviados por Laravel; se conserva compatibilidad con los alias previos.
- `🐛 FIX` — El seguimiento mantiene una sola suscripción de conectividad y evita reconexiones concurrentes, listeners duplicados y emisiones posteriores al cierre de la pantalla.
- `🔐 INTEGRITY` — Flutter rechaza eventos con versión repetida/anterior y también versiones superiores que intenten retroceder el paso operativo.
- `⚡ UX` — La autenticación Firebase se ejecuta en segundo plano después del login Sanctum; una demora de Firebase ya no bloquea el ingreso normal a la aplicación.
- `🐛 FIX` — Retirada la opción móvil Tarjeta y habilitada Transferencia con su código de operación, alineando el checkout con los métodos autorizados por Laravel.
- `📱 API` — El respaldo de tracking Laravel quedó alineado con Firestore al incluir `cliente_id`, `canal` y `actualizado_en`.
- `⚙️ CONFIG` — Incorporados `firebase.json` y `.firebaserc` para desplegar de forma reproducible las reglas de solo lectura del proyecto `ptap-aquacontrol`.
- `🔐 SECURITY` — Las reglas fueron compiladas y desplegadas correctamente en Cloud Firestore; los datos existentes no fueron modificados.
- `🧪 TEST` — Ampliadas las pruebas Flutter para conversión de campos numéricos y prevención de versiones atrasadas o regresivas.
- `🧪 TEST` — Validación de esta etapa aprobada; la cifra integral vigente se registra en la sección FCM anterior.
- `⚠️ TECH DEBT` — Gradle informa una migración futura de plugins FlutterFire a Built-in Kotlin; no afecta la compilación actual y se evita forzar una actualización incompatible.
- `🛠️ OPS` — Documentada la ejecución requerida del worker `tracking,default` y del scheduler cuando Laravel usa colas de base de datos.
- `📄 DOCS` — Actualizado el plan con el estado real de FlutterFire, navegación, fallback REST y responsabilidades de Laravel, Firebase y Flutter.

---

## [Sin versionar] — 17 de septiembre de 2026

### Caja automatizada y cierre diario consolidado

- `✨ FEAT` — Nuevo endpoint autenticado `ventas.cajaActiva.resumen` que recalcula al abrir el modal todas las operaciones vinculadas a la caja del responsable.
- `🔐 SECURITY` — El cierre ignora fecha y turno enviados por el navegador; ambos se derivan de la caja abierta bajo transacción y bloqueo pesimista.
- `🔐 INTEGRITY` — El servidor detecta resúmenes obsoletos si cambian las operaciones entre la previsualización y el cierre, manteniendo la caja abierta hasta realizar un nuevo arqueo.
- `🎨 UI` — Modal automatizado con desglose por método, efectivo esperado, diferencia en vivo, confirmación SweetAlert2, foco operativo y protección frente a doble envío.
- `✨ FEAT` — Nuevo PDF diario de solo lectura que consolida todos los cierres finalizados de la fecha seleccionada sin fusionar ni alterar los turnos originales.
- `📄 PDF` — Los comprobantes por turno incorporan datos fiscales de `Empresa`; el consolidado incluye cierres, responsables y anexos de ventas, pedidos y cobranzas.
- `🐛 FIX` — El historial de cierres excluye cajas abiertas y la descarga posterior al cierre utiliza la URL generada por Laravel, compatible con instalaciones en subdirectorios.
- `🧪 TEST` — Cobertura del resumen automático, autoridad del servidor frente a fecha/turno manipulados y suma diaria que excluye cajas abiertas.

### Tracking de pedidos con Firebase

- `✨ FEAT` — Añadida Outbox transaccional `tracking_eventos` y versión monotónica por pedido para los mensajes `PENDIENTE`, `EN_RUTA` y `ENTREGADO`.
- `🔐 SECURITY` — La clave de servicio Firebase se conserva en `app/firebase/service-account.json` y queda excluida de Git; no se publican datos financieros, stock ni información administrativa.
- `♻️ REFACTOR` — Los cambios de Delivery generan el evento dentro de su transacción y lo publican después del commit, por lo que una caída de Firebase no revierte ni bloquea la operación Laravel.
- `⚙️ CONFIG` — Integración Firestore REST con `google/auth` y JWT 7, compatible con PHP 8.5 sin requerir la extensión gRPC en Laragon/Windows.
- `🔐 SECURITY` — Actualizadas revisiones compatibles de Laravel, Symfony, CommonMark y Dompdf; `composer audit` finalizó sin avisos conocidos.
- `📄 DOCS` — Sincronizada la versión documentada del framework con Laravel 13.32 para mantener consistencia entre el plan, Composer y la sustentación técnica.
- `📱 API` — Nuevo `POST /api/firebase/custom-token` protegido por Sanctum para que Flutter se autentique en Firebase como el cliente real.
- `📱 API` — El respaldo `GET /api/pedidos/{id}/tracking` comparte con Firestore el mensaje, paso activo y versión para mantener una UI consistente sin conexión en tiempo real.
- `🔐 SECURITY` — Reglas Firestore de solo lectura por `cliente_id`; toda escritura móvil está denegada y Laravel escribe mediante la cuenta de servicio.
- `🛠️ OPS` — Incorporados `tracking:verificar-firebase`, recuperación programada de pendientes y procesamiento de las colas `tracking,default` en el entorno de desarrollo.
- `🧪 TEST` — Cobertura de atomicidad/rollback, versionado, campos seguros publicados, custom token y flujo completo pedido → ruta → entrega.

---

## [Sin versionar] — 16 de septiembre de 2026

### Auditoría del circuito de envases

- `⚠️ AUDIT` — Confirmado que las compras de `Envases Nuevos de Bidones 20L` sí incrementan una sola vez `envases_planta`, con lote, costo, Kardex y movimiento proveedor–planta.
- `⚠️ AUDIT` — Localizado el costo visual en cero: Materias Primas calcula el saldo desde los lotes alojados en Planta, pero presenta el costo del registro auxiliar de compra.
- `⚠️ AUDIT` — El promedio S/ 13.3300 de Planta es matemáticamente correcto con 50 unidades iniciales a costo cero y 100 unidades compradas a S/ 20.0000; queda pendiente definir la valorización de apertura.
- `⚠️ AUDIT` — Detectadas reglas diferentes para custodia en mostrador y delivery, además de ambigüedad entre “vacíos disponibles” y “total físico en planta”. No se alteraron saldos ni comportamiento hasta validar el modelo operativo.
- `📄 DOCS` — Registradas en `PROJECT_PLAN.md` las decisiones necesarias para completar la ecuación Planta–Racks–Tránsito–Clientes sin doble conteo.
- `🐛 FIX` — La tarjeta Envases en Planta presenta un fondo físico único de vacíos y llenos; producción no altera la custodia y solo la venta/despacho de una receta con `Envases Nuevos` la reduce.
- `🐛 FIX` — `Envases Nuevos de Bidones 20L` muestra el costo promedio ponderado de los lotes comprados disponibles, en lugar del costo cero del registro auxiliar.
- `♻️ REFACTOR` — Unificado el cálculo de envases transferibles mediante la presencia explícita de `Envases Nuevos` en la receta; las recargas sin ese insumo no generan movimientos.
- `🔐 SECURITY` — Delivery conserva la cantidad de envases en el movimiento de salida a ruta y la reutiliza al entregar, evitando cambios retroactivos por edición de recetas.
- `🧪 TEST` — Cobertura de total físico Planta, costo de adquisición, límite de asignación y traslado receta–ruta–cliente.
- `🔐 SECURITY` — Producción bloquea órdenes cuyo consumo lógico de envases nuevos exceda el total físico no asignado a productos en racks.

### Integración Flutter — catálogo y comprobantes

- `⚠️ AUDIT` — Detectado que los cuatro productos activos no se publican porque no existe una tarifa activa ni filas en `tarifas_productos`; no se inventaron precios ni se debilitó la autoridad del backend.
- `📱 API` — `/api/catalogo` informa la causa de catálogo vacío y cantidades de productos activos/publicados.
- `📱 API` — `/api/mis-comprobantes` conserva el aislamiento por token y añade una ruta PDF relativa estable.
- `🐛 FIX` — Home muestra el diagnóstico del servidor cuando no existen productos publicables, en lugar de una pantalla vacía genérica.
- `🔐 SECURITY` — Historial de documentos abre los tickets con Bearer token; corregida la descarga anónima que recibía 401 y la resolución incorrecta de URLs `localhost` dentro del teléfono.
- `🐛 FIX` — La pestaña Documentos se recarga al seleccionarla, evitando conservar una lista obsoleta después de entregar un pedido o cancelar una deuda.
- `🧪 TEST` — Cobertura de catálogo sin tarifa, metadatos de publicación y ruta autenticada del comprobante.

### Producción — Envases Nuevos de Bidones 20L

- `🐛 FIX` — Producción deja de omitir el insumo `envases_nuevos`: ahora descuenta la cantidad definida en receta por las unidades producidas.
- `📦 INVENTORY` — Compras conserva un lote asignable a recetas y un lote físico en `envases_planta`; producción y delivery consumen la dimensión que les corresponde sin alterar anticipadamente la ubicación del activo.
- `📋 KARDEX` — Cada consumo productivo genera egreso por lote con referencia `PRODUCCION`, costo real y usuario responsable.
- `🗄️ DB` — No se agregan reparaciones de datos históricos; el flujo queda preparado para operar correctamente desde una reconstrucción limpia de la base.
- `🧪 TEST` — Flujos de compra, anulación, producción, falta de stock, salida a ruta, Kardex y custodia de envases validados conjuntamente.

### Caja diaria — ventas POS y pedidos delivery

- `🐛 FIX` — Los pedidos entregados dejan de depender del `user_id` del cajero para aparecer en el cierre; cada venta queda vinculada a una caja mediante `cierre_caja_id`.
- `🔐 INTEGRITY` — No se permite completar una entrega cobrada sin una caja abierta inequívoca, evitando ingresos huérfanos o duplicados entre turnos.
- `♻️ REFACTOR` — `CierreCajaService` centraliza resolución de caja y clasificación de Efectivo, Yape/Plin, Transferencia y Crédito para web y PDF.
- `📄 PDF` — El cierre muestra fondo inicial, horas, totales por liquidación, efectivo esperado/contado, descuadre y anexo de operaciones con canal y pedido de origen.
- `🧪 TEST` — Cobertura combinada de ventas POS y delivery procesadas por usuarios distintos dentro de la misma caja y los cuatro métodos de liquidación.

## [Sin versionar] — 15 de septiembre de 2026

### Compras — captura por importe total

- `🎨 UI` — La compra recibe cantidad e importe total sin IGV por línea y presenta inmediatamente el costo por unidad con cuatro decimales.
- `♻️ REFACTOR` — `CompraService` conserva el subtotal financiero exacto y deriva el costo unitario que consumen inventario, lotes, producción, mermas y Kardex.
- `🔐 SECURITY` — El cálculo definitivo se ejecuta en Laravel; el valor mostrado por Alpine.js es únicamente informativo.
- `🗄️ DB` — Se mantienen las columnas actuales `subtotal` y `costo_unitario`; no se requiere migración ni cambia el contrato de los módulos receptores.
- `🧪 TEST` — Añadida cobertura del caso `3 unidades / S/ 10.00`, propagación a lote/costo promedio y compatibilidad con solicitudes anteriores.

### Localización de la interfaz web Laravel

- `🎨 UI` — Traducidas y normalizadas las cadenas visibles de las 77 vistas Blade: autenticación, perfil, navegación, panel principal, ventas, caja, clientes, pedidos, tarifas, compras, cobranzas y roles.
- `⚙️ CONFIG` — Laravel utiliza `es` como idioma principal y de respaldo, con `es_PE` para datos regionales; corregida la duplicidad de `APP_LOCALE` que activaba inglés.
- `✨ FEAT` — Incorporados catálogos `lang/es` para autenticación, contraseñas, paginación y validaciones automáticas con atributos operativos legibles.
- `♻️ REFACTOR` — `EtiquetaOperacion` presenta estados, comprobantes, canales y métodos de pago en español sin modificar valores técnicos persistidos ni contratos API.
- `🎨 UI` — Agregadas vistas corporativas en español para errores web 401, 403, 404, 405, 419, 422, 429, 500 y 503.
- `🧪 TEST` — Nueva cobertura de configuración regional, validaciones, recuperación de contraseña, página 404 y traducción de valores operativos.
- `📌 SCOPE` — La aplicación Flutter queda expresamente fuera de esta intervención; no se cambiaron endpoints ni reglas de negocio.

### Integridad lógica, reservas y protección de datos

- `🐛 FIX` — Mermas, ajustes, aperturas y devoluciones de envases mantienen sincronizados stock agregado, lotes, costos y Kardex; eliminado el lote implícito creado durante consumos.
- `🐛 FIX` — El alta de productos genera Kardex para stock inicial y la edición de recetas no puede escribir stock directamente; `incluye_envase` se deriva del tipo retornable.
- `🗄️ DB` — Migración incremental `2026_09_15_080000_harden_mobile_order_reservations.php` crea reservas de stock y contador transaccional de pedidos.
- `🔐 SECURITY` — Pedidos móviles rechazan productos duplicados, reservan disponibilidad bajo bloqueo y no exponen excepciones internas; catálogo descuenta reservas.
- `🔐 SECURITY` — Throttling en registro/login/consulta documental y API autenticada; perfil móvil excluye observaciones internas y datos técnicos.
- `🔐 SECURITY` — El buscador de clientes requiere permiso de Ventas o Clientes.
- `📱 API` — Catálogo limitado a categorías y productos activos con tarifa delivery vigente y positiva.
- `🧪 TEST` — Nueva cobertura de merma por lote, stock inicial por Kardex, catálogo publicable y prevención de sobreventa mediante reservas.
- `🗄️ DB` — Migración `2026_09_15_090000_reconcile_traced_opening_stock_lots.php` crea únicamente lotes faltantes respaldados por un asiento Kardex previo, sin alterar el stock físico ni duplicar movimientos.
- `🐛 FIX` — Eliminada la alerta falsa de stock crítico para `Envases Nuevos de Bidones 20L`; el aviso global utiliza el fondo físico `envases_planta`.
- `🗄️ DB` — Retirado `KardexOperativoSeeder` del proyecto y de `DatabaseSeeder`; los seeders ya no cargan cantidades demostrativas en materias primas.
- `🧪 TEST` — El seeder se verifica como idempotente, con cinco insumos comunes y stock total cero.

### Estabilización funcional integral — planificación previa a base limpia

- `📄 DOCS` — Incorporado en `PROJECT_PLAN.md` el diagnóstico transversal de sincronización y el plan E0–E5 para operar con una base reinicializada, sin depender de datos de demostración.
- `⚠️ AUDIT` — Clasificados como bloqueantes antes de operación real: mermas y ajustes sin distribución por lote, altas iniciales sin lote y custodia de envases basada en indicadores ambiguos de producto.
- `♻️ REFACTOR` — Definida la arquitectura objetivo: comandos validados → servicio transaccional con bloqueos → estado/Kardex/lote o custodia/auditoría → evento exclusivamente `afterCommit` para refrescar interfaces.
- `🧪 TEST` — Planificada cobertura de invariantes, rollback, doble solicitud, concurrencia y observación desde dos sesiones; la suite actual pasa con 42 pruebas y 263 aserciones, pero no sustituye dichas pruebas de consistencia transversal.
- `🔐 SECURITY` — Establecido que el comando de conciliación será de solo lectura y que ninguna divergencia se corregirá automáticamente ni mediante SQL directo.

### Auditoría posterior al reinicio de base

- `🧪 TEST` — Verificados estado de las 40 migraciones, integridad de la cadena Kardex, relaciones huérfanas y paridad stock–lotes. Resultado: cadena válida, cero asientos sin usuario, cero huérfanos y cero diferencias en los inventarios existentes.
- `🧪 TEST` — Suite completa aprobada: 42 pruebas y 263 aserciones; caché de vistas Blade y compilación Vite completadas sin errores.
- `⚠️ AUDIT` — Confirmado que el seeder actual no instala catálogo comercial: la base nueva contiene 0 categorías, 0 productos, 0 proveedores y 0 tarifas activas. La API de catálogo no falla, pero devuelve una colección vacía hasta configurar estos datos.
- `⚠️ AUDIT` — Identificados como bloqueantes de salida a operación: reserva atómica de stock para pedidos móviles, filtro de catálogo publicable, merma/ajuste sincronizados con lotes y servicio unificado de custodia de envases.
- `📄 DOCS` — Añadida matriz de hallazgos, impacto y corrección obligatoria en `PROJECT_PLAN.md`; no se modificaron saldos ni se generaron datos comerciales de prueba.

### Inventario — propuesta básica compatible

- `📄 DOCS` — Revisada la vista de racks y documentadas mejoras seguras de búsqueda, filtros, paginación, métricas y estados visuales, sin modificar reglas de stock.
- `⚠️ AUDIT` — La vista consulta insumos que no utiliza, aplica un filtro inefectivo por ID y muestra capacidad basada en un `stock_maximo` inexistente.
- `⚠️ AUDIT` — Los textos “tiempo real”, “EN LÍNEA” y “Sincronizado” no corresponden al comportamiento actual, que requiere recargar la página.
- `🗄️ DB` — Propuesta opcional y no aplicada: columnas anulables `stock_maximo`, `ubicacion_rack` e índice de lectura por estado/nombre.
- `🐛 FIX` — Materias Primas muestra el saldo de lotes comprados para `Envases Nuevos de Bidones 20L`, evitando el falso stock visual en cero sin duplicar el activo físico almacenado en `envases_planta`.
- `♻️ REFACTOR` — Reemplazada la regla anterior del editor: las recetas seleccionan `envases_nuevos` como marcador de transferencia y no modifican directamente el fondo físico durante producción.
- `🧪 TEST` — Añadida verificación de que una recepción de 50 envases se visualiza como 50 disponibles por compras manteniendo el conteo físico único.

### Auditoría de Inventario — Diagnóstico y hoja de ruta

- `📄 DOCS` — Auditoría integral de backend, frontend, lotes, mermas, ajustes, Kardex, retornables, permisos y rendimiento documentada en `PROJECT_PLAN.md`.
- `⚠️ AUDIT` — Detectado descuadre histórico en `envases_planta`: stock persistido `9,499` frente a último saldo Kardex `10,050`; no se modificó el saldo y se exige regularización mediante toma física autorizada.
- `⚠️ AUDIT` — Mermas y ajustes físicos no sincronizan actualmente `lotes_inventario`, pudiendo romper la igualdad entre stock agregado y saldos FEFO/FIFO.
- `⚠️ AUDIT` — Los cinco productos actuales mantienen `incluye_envase = false`, incluidos bidones retornables; se recomienda un catálogo explícito de tipos de envase y un servicio único de transferencias de custodia.
- `⚠️ AUDIT` — La capacidad visual de racks usa el valor supuesto `100` porque `stock_maximo` no forma parte del esquema; la pantalla aún no actualiza existencias en tiempo real.
- `⚡ PERF` — Recomendado reemplazar colecciones completas para KPIs/reportes, eliminar consultas globales repetidas de view composers y hacer que el feed respete filtros activos.
- `🔐 SECURITY` — Recomendado reforzar la inmutabilidad a nivel de base de datos, ampliar la firma de integridad y separar permisos de Inventario, Kardex, ajustes y retornables.
- `🧪 TEST` — Propuesta de cobertura futura: invariantes stock–lotes–Kardex, conservación de envases, concurrencia, precisión decimal y pruebas de propiedad.

### Kardex unificado, reportes técnicos y seeders operativos

- `🗄️ DB` — Migración incremental `2026_09_14_200000_harden_unified_kardex.php`: clasificación operativa, referencias, responsable preservado, secuencia y cadena SHA-256, índices de consulta y control `kardex_secuencias`.
- `♻️ REFACTOR` — `KardexService` centraliza movimientos con bloqueo, transacción, operador activo obligatorio y validación matemática; `InventarioService` queda como fachada retrocompatible.
- `🔐 SECURITY` — `HistorialInventario` bloquea actualizaciones y eliminaciones Eloquent; los movimientos históricos sin usuario se atribuyen durante la migración a un operador activo y nunca se presentan como “Sistema”.
- `✨ FEAT` — Monitor unificado con filtros por fecha/tipo/clase, KPIs diarios, feed JSON incremental, estado de conexión y actualización automática cada seis segundos.
- `🎨 UI` — Pestaña corporativa de ajustes/toma física dentro del Kardex, justificación obligatoria y confirmación exclusiva con SweetAlert2.
- `✨ FEAT` — PDF técnico por asiento y reporte diario consolidado A4 con membrete PTAP, cronología, mermas/ajustes, stock final y usuario emisor.
- `🗄️ DB` — Seeders modulares e idempotentes para empresa, roles/permisos, Jefe de Planta, Almacenero, catálogo, lotes y saldos de apertura trazables; los reintentos no duplican stock ni Kardex.
- `🐛 FIX` — `AjusteInventario` usa correctamente la tabla existente `ajustes_inventario`, evitando el error SQL del flujo de toma física.
- `⚙️ CONFIG` — SweetAlert2 integrado al bundle de Vite para confirmaciones y feedback sin alertas nativas.
- `🧪 TEST` — `UnifiedKardexTest` cubre operador obligatorio, rollback, cadena, inmutabilidad, ajustes, feed, PDFs y seeders repetibles.

### Proveedores, Compras y Materias Primas — Recepción unificada por lotes

- `🗄️ DB` — Migraciones incrementales `2026_09_14_160000_unify_purchases_raw_material_lots.php` y `2026_09_14_160100_reconcile_legacy_new_container_stock.php`: estados y responsables de compra, proveedor–insumo, lotes, consumos de producción y normalización auditable del doble conteo histórico de envases nuevos.
- `♻️ REFACTOR` — `CompraService` es la única puerta de recepción: crea borradores, valida proveedor/insumos, recibe con bloqueo, calcula costo promedio y anula únicamente lotes no consumidos mediante contra-asientos.
- `🔐 SECURITY` — Solo `RECIBIDA` modifica stock; se rechazan recepciones repetidas, materias primas no vinculadas, lotes vencidos y anulaciones de lotes consumidos.
- `♻️ REFACTOR` — Producción consume materias primas por FEFO y FIFO mediante `LoteInventarioService`, dejando cada asignación en `consumos_lotes` con usuario, costo y orden de producción.
- `🐛 FIX` — Eliminados los dos ingresos valorizados paralelos de Materias Primas/Inventario; sus rutas históricas ahora redirigen a Compras sin modificar stock.
- `🐛 FIX` — Los envases nuevos se contabilizan físicamente una sola vez en `envases_planta`, conservando detalle de compra, lote, Kardex y `MovimientoEnvase`.
- `🎨 UI` — Compras incorpora búsqueda, estados `BORRADOR → RECIBIDA / ANULADA`, líneas dinámicas y metadatos de lote; Materias Primas queda como tablero de catálogo, stock, recetas, proveedores y siguiente lote FEFO/FIFO.
- `🎨 UI` — Proveedores incorpora búsqueda, filtros, datos de contacto, insumos suministrados, compras, total adquirido, crédito, última compra y ficha paginada con historial.
- `🧪 TEST` — `PurchaseSupplyChainTest` cubre recepción única, costo promedio, envases sin duplicidad, reversión segura, FEFO, producción, rutas legadas y restricciones proveedor/lote.

### Delivery — Máquina de estados y avance masivo

- `♻️ REFACTOR` — Nuevo `DeliveryService` como única puerta para transiciones operativas, despacho de stock, creación de deliveries y entrega mediante `CompletarPedidoAction`.
- `🔐 SECURITY` — Máquina unidireccional estricta `PENDIENTE → EN_RUTA → ENTREGADO`; saltos, retrocesos, repeticiones y cambios desde el estado terminal generan `ValidationException`.
- `🔐 SECURITY` — El avance masivo bloquea y valida el lote completo antes de modificar el primer pedido; cualquier inconsistencia revierte toda la transacción.
- `✨ FEAT` — Ruta `pedidos.avanzarMasivo` para avanzar hasta 200 pedidos seleccionados al siguiente estado permitido.
- `🎨 UI` — Botón maestro disponible en Pendientes y En Ruta, selección por pedido, confirmación operativa, contador, bloqueo durante procesamiento y ausencia total de controles regresivos.
- `⚡ PERF` — Listado paginado con carga ansiosa de cliente, detalles/productos, delivery y repartidor para evitar N+1.
- `🧪 TEST` — Cobertura de saltos, retrocesos, estado terminal, rollback de lotes mixtos y avance atómico completo hasta la generación de ventas.

### Integración Clientes, Ventas y Cobranzas

- `🔐 SECURITY` — La API móvil rechaza crédito, tarjeta y medios no autorizados; solo admite efectivo, Yape o transferencia y exige código de operación para pagos digitales.
- `✨ FEAT` — Publicación controlada de comprobantes con `comprobante_disponible_at`: los créditos pendientes quedan fuera de la app y el pago total los libera automáticamente.
- `🗄️ DB` — Migración `2026_09_14_140000_add_payment_traceability_to_sales_and_orders.php` agrega origen/medio final, operación, cobrador y fechas de cancelación/publicación, además de reconciliar datos históricos.
- `♻️ REFACTOR` — La liquidación conserva el origen `CREDITO`, actualiza el medio definitivo y marca venta/pago de pedido como `CANCELADO` sin alterar el estado logístico `entregado`.
- `🎨 UI` — Ticket térmico/PDF diferencia nota de despacho crediticia y comprobante oficial cancelado; muestra saldo, canal descriptivo, vendedor, cobrador y código de operación.
- `🧪 TEST` — Pruebas de rechazo de crédito móvil, operación digital obligatoria, ocultamiento/publicación del comprobante e invariantes de cancelación financiera.
- `♻️ REFACTOR` — `CobranzaService` concentra la operación atómica de caja, abono, deuda, venta, pedido y actividad; `RegistrarAbonoRequest` centraliza autorización y validación.
- `♻️ REFACTOR` — `DashboardService` concentra KPIs gerenciales y elimina cálculos operativos del controlador HTTP.
- `✨ FEAT` — Dashboard con ventas del día por canal planta/delivery, cartera vigente/vencida, stock terminado y alertas de materias primas.
- `🎨 UI` — Componentes Blade reutilizables `x-erp.metric-card`, `x-erp.status-badge` y `x-erp.submit-button`, con semáforos normalizados y estados de carga.
- `✨ FEAT` — Trazabilidad visible en cobranzas: canal, usuario que registró el crédito y responsable del último cobro.
- `🎨 UI` — El ticket comercial identifica explícitamente canal, usuario procesador, método de pago y estado de la venta.
- `✨ FEAT` — Búsqueda dinámica reutilizable de clientes mediante scopes `buscar`, `buscarCliente`, `activos` y `vencidas`.
- `🗄️ DB` — Índices compuestos para consultas de ventas por fecha/canal y cartera por estado/vencimiento.
- `🐛 FIX` — El pago total de una cuenta por cobrar sincroniza atómicamente `deuda_clientes.estado/saldo`, `ventas.estadoVenta` y, cuando corresponde, `pedidos.estado_pago`.
- `🐛 FIX` — El perfil del cliente calcula la mora desde el saldo vivo de `deuda_clientes`, contemplando abonos parciales y pagos completos.
- `🗄️ DB` — Migración incremental `2026_09_14_090000_synchronize_paid_receivables.php` para conciliar ventas históricas pendientes cuya deuda ya estaba pagada.
- `✨ FEAT` — Búsqueda de cobranzas por nombre, DNI o RUC con filtro Eloquent sobre la relación `cliente`, estado preservado en paginación y métricas filtradas.
- `🎨 UI` — Panel de cobranzas renovado con búsqueda automática Alpine, resumen de saldo/cuentas/vencimientos y formulario de cobro optimizado por cliente.
- `🧪 TEST` — Cobertura de integración para pago total, actualización de venta/pedido/perfil, búsqueda por nombre/documento y KPIs por canal/cartera/stock.

## [Sin versionar] — 13 de septiembre de 2026

### v2.0.0 — Robustecimiento integral en 8 fases

- `🎨 UI` — Rediseño transversal AquaControl: nuevo shell responsive, sidebar compacta por dominios operativos, topbar contextual, dashboard ejecutivo y acceso institucional.
- `🎨 UI` — Sistema visual centralizado en `resources/css/app.css` con superficies, botones, campos, tablas, estados, métricas, foco visible y soporte para reducción de movimiento.
- `🐛 FIX` — Eliminado el `<aside>` duplicado que provocaba solapamientos y navegación móvil inconsistente; retirados accesos de navegación sin ruta funcional y el buscador decorativo sin comportamiento.
- `♻️ REFACTOR` — Nuevo componente `x-sidebar-link` y actualización de botones, inputs, labels y dropdowns compartidos para propagar consistencia a todas las vistas Blade.
- `🧪 TEST` — Compilación Vite, caché completo de vistas Blade, suite de 27 pruebas/86 aserciones y revisión visual responsive sin errores de consola.
- `🗄️ DB` — Migración incremental `2026_09_13_120000_expand_operational_modules.php`: compras/proveedores, detalle de producción, calidad, mermas valorizadas, movimientos de envases, ajustes físicos, vigencia de tarifas, deliveries, deudas/abonos, turnos de caja, metadatos forenses, correlativos y anulaciones.
- `🗄️ DB` — Migración idempotente `2026_09_13_130000_finalize_incremental_compatibility.php`: precisión decimal de stock/mermas, email opcional, verificación de email y estados extensibles de pedidos para MySQL/SQLite.
- `✨ FEAT` — Nuevo circuito formal de Compras y Proveedores con múltiples insumos, costo promedio ponderado y alta automática de envases nuevos.
- `♻️ REFACTOR` — Nuevo `InventarioService` como única puerta para ingresos, egresos y ajustes de stock con bloqueo y Kardex automático.
- `✨ FEAT` — Producción registra consumos retrospectivos, costo real por lote, mermas y controles de pH, TDS y turbidez.
- `✨ FEAT` — Toma física de inventario, justificación obligatoria y monitor global de stock crítico.
- `♻️ REFACTOR` — Nuevo `PrecioService`; POS y pedidos móviles calculan precios exclusivamente en servidor.
- `✨ FEAT` — Vigencia y clonación de matrices de precios.
- `✨ FEAT` — Apertura/cierre de caja por usuario, cuentas por cobrar, abonos vinculados al turno y anulación transaccional de ventas.
- `📱 API` — Sanctum en pedidos, perfil, comprobantes y tracking; el cliente se obtiene del token y se evita IDOR en pedidos/PDF.
- `✨ FEAT` — Delivery auditable: salida individual/masiva con Kardex, entrega con generación de venta y reversión al cancelar.
- `🔐 SECURITY` — Roles `SuperAdmin`, `Jefe de Planta`, `Cajero/Vendedor` y `Repartidor`; permisos de compras, anulaciones, ajustes y cobranzas.
- `🔐 SECURITY` — Tokens externos retirados del código fuente; se usa `APIS_NET_PE_TOKEN` y auditoría captura IP/user-agent.
- `⚙️ CONFIG` — Errores de API normalizados a `{ success, message, data }`.
- `🎨 UI` — Pantallas de compras/proveedores, formulario Alpine de líneas dinámicas, arqueo físico, apertura de caja, calidad y mermas de producción.
- `🧪 TEST` — `OperationalFlowTest`: compra (500 tapas/100 envases), producción (80 + merma 2), pedido móvil seguro, ruta/entrega y cuadre de caja.
- `🧪 TEST` — Suite completa: 27 pruebas, 86 aserciones aprobadas.

### 📄 DOCS — Documentación inicial del proyecto
- **Archivos creados:**
  - `PROJECT_PLAN.md` — Plan maestro del proyecto (arquitectura, stack, módulos, BD, guía de desarrollo)
  - `CHANGELOG.md` — Este archivo de registro de cambios
- **Notas:** Documentación generada a partir del análisis exhaustivo de todo el código existente.

---

## Historial de Desarrollo (Reconstruido desde migraciones)

### Mayo 2026 — Fundación del Sistema
- `✨ FEAT` — Scaffolding inicial con Laravel 13.7 + Breeze
- `🗄️ DB` — Tablas base: `users`, `cache`, `jobs`
- `🗄️ DB` — Tabla `trabajadores` (reservada)
- `🗄️ DB` — Tabla `clientes` con campos de CRM
- `🗄️ DB` — Tabla `categorias` para productos
- `🗄️ DB` — Tabla `productos` con tipo, stock, envases
- `🗄️ DB` — Tablas `ventas` + `detalle_ventas`
- `🗄️ DB` — Tabla `producciones` + `detalle_produccions`
- `🗄️ DB` — Tablas reservadas: `deliveries`, `prestamo_envases`, `deuda_clientes`
- `🗄️ DB` — Tabla `asistencias` con fichaje
- `🔐 SECURITY` — Integración de Spatie Laravel Permission (tabla de permisos)

### Junio 2026 — Núcleo Operativo
- `🗄️ DB` — Migración `add_estado_to_roles_table`
- `🗄️ DB` — Tabla `configuracion_precios` (versiones de tarifa)
- `🗄️ DB` — Tabla `inventarios` (insumos/materia prima)
- `🗄️ DB` — Tabla pivot `receta_producto` (producto ↔ insumos)
- `🗄️ DB` — Tablas `pedidos` + `pedido_detalles` (delivery)
- `🗄️ DB` — Tabla `historial_inventarios` (trazabilidad)
- `🗄️ DB` — Migración `add_lote_codigo_to_historial_inventarios`
- `🗄️ DB` — Tabla `tarifas_productos` (4 precios por producto)
- `🗄️ DB` — Migración `add_slug_to_inventarios_table`

### Julio 2026 — Finanzas y Caja
- `🗄️ DB` — Tabla `cierre_cajas` (cierre de caja por turno)
- `🗄️ DB` — Migración `add_total_credito_to_cierre_cajas`

### Agosto 2026 — Producción y API
- `🗄️ DB` — Tabla `actividades` (log de actividades)
- `🗄️ DB` — Tabla `mermas` (pérdidas de insumos)
- `🗄️ DB` — Tabla `personal_access_tokens` (Sanctum para API)

### Septiembre 2026 — Empresa y Pedido-Venta
- `🗄️ DB` — Tabla `empresas` (datos fiscales, series, logo)
- `🗄️ DB` — Migración `add_pedido_id_to_ventas_table` (enlace Pedido → Venta)
- `✨ FEAT` — `CompletarPedidoAction` — Lógica "Puente de Oro" (Pedido → Venta automática)
- `✨ FEAT` — Módulo de empresa con configuración de series
- `📄 DOCS` — Creación de PROJECT_PLAN.md y CHANGELOG.md

---

## Plantilla para Nuevas Entradas

```markdown
## [vX.X.X] — DD de mes de YYYY

### TIPO — Descripción breve del cambio
- **Archivos creados:**
  - `ruta/del/archivo.php` — Descripción
- **Archivos modificados:**
  - `ruta/del/archivo.php` — Qué se cambió y por qué
- **Migraciones:**
  - `YYYY_MM_DD_HHMMSS_nombre_migracion.php` — Descripción de la tabla/columna
- **Notas:** Contexto adicional, decisiones de diseño, dependencias.
```
## 2026-09-28 — Mapa operativo de reparto (Plan 1)

- Se agregó `reparto_ubicaciones` y relaciones de recorrido para lotes, repartidores y pedidos.
- Se creó el endpoint móvil protegido `POST /api/repartidor/lotes/{lote}/ubicaciones` con validación de propiedad, estado, coordenadas y antigüedad.
- Se creó el feed web protegido `GET /pedidos/mapa/rutas-activas`.
- La vista **En ruta** incorpora mapa/lista, leyenda lateral interactiva, destinos georreferenciados, recorrido y semáforo de señal.
- Se corrigió la carga segura del CSS de Leaflet usando la firma SRI oficial y se protegieron los mosaicos frente al redimensionamiento global de Tailwind.
- Flutter solicita ubicación solo en uso, envía hitos operativos y permite una actualización manual sin bloquear el flujo si no hay permiso o señal.
- Se reforzó la asignación de lotes para respetar sede y zonas del repartidor cuando su cobertura está configurada.
- Se añadieron pruebas de aislamiento de ubicación, feed del mapa y cobertura territorial estricta.

## 2026-09-30 — Planificación asistida por repartidor

- La bandeja pendiente ahora se enfoca automáticamente en la cobertura del repartidor seleccionado y agrupa los pedidos por zona.
- Se agregó **Seleccionar sugeridos**, con cálculo visible de unidades y respeto de la capacidad aproximada del vehículo.
- La selección continúa requiriendo confirmación humana; no se asignan pedidos por el solo hecho de elegir al repartidor.
- Pedidos fuera de cobertura o sin clasificación se mantienen visibles para diagnóstico, pero no son seleccionables para un lote incompatible.
- El backend bloquea lotes por encima de la capacidad, repartidores ocupados, zonas incompatibles, sedes distintas y estados no asignables dentro de la misma transacción.
- Se ampliaron las pruebas de territorio para cubrir el filtro compatible predeterminado, la nueva interacción y la sobrecapacidad.

## 2026-09-30 — Seguimiento de rutas con la app en uso

- Flutter inicia el seguimiento automático únicamente cuando existe un lote `en_ruta` y la app está visible; envía un checkpoint cada dos minutos sin depender del botón manual.
- El seguimiento se pausa al minimizar la app, se reactiva al regresar y bloquea envíos GPS simultáneos para evitar cierres y duplicidad accidental.
- Se agregó un fallback controlado a la última ubicación conocida, siempre que no tenga más de diez minutos.
- La tarjeta de ruta informa al repartidor si la ubicación automática fue compartida o está pendiente por GPS/conexión.
- Laravel continúa validando propiedad y estado del lote, fecha de captura, precisión y pertenencia de pedidos antes de aceptar cada ubicación.
- El mapa web limita cada recorrido a los últimos 100 puntos, muestra el área de precisión y actualiza solamente con la pestaña visible.
- Se añadieron pruebas Flutter para activar seguimiento solo con rutas iniciadas y pruebas Laravel para lotes inactivos, aislamiento, respuesta GPS y límite del recorrido.
