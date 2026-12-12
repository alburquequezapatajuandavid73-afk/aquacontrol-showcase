# AquaControl · Sistema de gestión para planta de agua embotellada

Sistema integral para una empresa que produce, vende y reparte agua embotellada:
administración, inventario, producción, caja, reparto y seguimiento del pedido
desde el celular del cliente.

> **Vitrina profesional.** Este repositorio muestra la arquitectura y la calidad
> del trabajo. El sistema operativo real es privado. Ver [LICENSE](./LICENSE):
> todos los derechos reservados, sin uso comercial.

---

## El problema

Una empresa de agua con reparto mueve varias cosas a la vez por cada pedido:

- producción y stock de producto terminado,
- insumos y envases retornables (llenos, vacíos, en planta, en clientes),
- caja, crédito y comprobantes,
- asignación de rutas y repartidores,
- y el cliente que quiere saber dónde está su pedido.

Cuando cada parte vive en un cuaderno, una hoja de cálculo o un chat, se pierden
envases, se descuadra el dinero y la información llega tarde.

## La solución

Una sola plataforma con dos caras:

1. **Panel administrativo web** (Laravel + MySQL) como fuente de verdad.
2. **App móvil** (Flutter) que consume la API y muestra el seguimiento en tiempo real.

```
Cliente / Repartidor / Administrador
        │
        ├── App Flutter ──► API Laravel (HTTPS)
        │                        ├── MySQL (verdad del negocio)
        │                        ├── Colas + Scheduler
        │                        └── Firebase (Firestore + FCM)
        │
        └── Navegador ──► Panel administrativo Laravel
```

Firestore es solo una **proyección de lectura** para la app: la autoridad de
inventario, Kardex, pagos y comprobantes sigue en Laravel/MySQL.

## Módulos

| Área | Incluye |
|---|---|
| Comercial | Ventas y caja, punto de venta, cobranzas, clientes, reparto |
| Operaciones | Abastecimiento, proveedores, insumos y suministros, productos terminados, control y Kardex, catálogo, producción, lotes de producto, incidencias y mermas |
| Administración | Tarifas, empresa, sucursales y zonas, apariencia, usuarios, actividades |
| Plataforma | Gestión multiempresa y panel de soporte |

## Stack

- **Backend:** PHP 8.5 · Laravel 13 · API REST con Sanctum
- **Base de datos:** MySQL 8 (transaccional) · Redis opcional (caché/colas)
- **Frontend web:** Blade · Alpine.js · Hotwire Turbo · Tailwind CSS · Vite
- **Móvil:** Flutter · Dart
- **Servicios:** Firebase Firestore (tracking) · Firebase Cloud Messaging (push) ·
  Firebase Auth con token personalizado

## Decisiones técnicas

- **MySQL para el negocio:** transacciones ACID e integridad para dinero,
  inventario y Kardex.
- **Firestore solo para el tracking:** sincronización en tiempo real y modo
  offline en el móvil, sin construir un sistema de WebSockets propio.
- **Laravel escribe, la app solo lee:** la app nunca modifica la proyección.
- **Patrón outbox para el tracking:** cada cambio de pedido se registra en
  `tracking_eventos` y se procesa en cola, con reintentos; si Firebase falla, no
  se pierde el aviso.
- **Permisos con Spatie:** roles y alcance por sucursal.
- **Multiempresa:** cada registro pertenece a una empresa.

## Seguimiento del pedido (resumen)

1. Cambia el estado del pedido en MySQL.
2. Se registra un evento en la bandeja de salida.
3. Un worker en cola pide un token a Firebase.
4. Se actualiza `pedido_tracking/{id}` en Firestore y se envía un push FCM.
5. La app Flutter escucha el documento y se actualiza sin refrescar.
6. Si falla, se reintenta; la API de respaldo permite consultar el estado.

## Calidad

- Más de **420 pruebas automatizadas** y **3.000 aserciones** en verde.
- Análisis de dependencias: `composer audit` y `npm audit` sin avisos.
- Compilación de assets verificada con `npm run build`.
- Código con reglas estrictas de tipos en los servicios críticos.

## App móvil

La app del cliente y del repartidor se construye en Flutter y consume la misma
API. En la presentación se muestran capturas, video y arquitectura; el código
completo de la app se comparte bajo solicitud (ver `docs/APP_MOVIL.md`).

## Capturas

### App móvil

<p align="center">
  <img src="docs/capturas/app/app-01-comprobantes-de-pago.png" alt="Comprobantes de pago" title="Comprobantes de pago" width="30%">
  <img src="docs/capturas/app/app-02-gestiona-sus-direcciones-y-seguridad.png" alt="Gestiona sus direcciones y seguridad" title="Gestiona sus direcciones y seguridad" width="30%">
  <img src="docs/capturas/app/app-03-inicio-de-ruta-y-final-del-proceso.png" alt="Inicio de ruta y final del proceso" title="Inicio de ruta y final del proceso" width="30%">
</p>
<p align="center">
  <img src="docs/capturas/app/app-04-interfaz-de-usuario-cliente.png" alt="Interfaz de usuario cliente" title="Interfaz de usuario cliente" width="30%">
  <img src="docs/capturas/app/app-05-interfaz-de-usuario-de-repartidores.png" alt="Interfaz de usuario de repartidores" title="Interfaz de usuario de repartidores" width="30%">
  <img src="docs/capturas/app/app-06-login-app.png" alt="Login app" title="Login app" width="30%">
</p>
<p align="center">
  <img src="docs/capturas/app/app-07-metodos-de-pago.png" alt="Metodos de pago" title="Metodos de pago" width="30%">
  <img src="docs/capturas/app/app-08-muestra-del-pedido-con-opciones-funcionales.png" alt="Muestra del pedido con opciones funcionales" title="Muestra del pedido con opciones funcionales" width="30%">
  <img src="docs/capturas/app/app-09-tablero-de-informacion-en-tiempo-real-al-cliente-de-su-pedido.png" alt="Tablero de informacion en tiempo real al cliente de su pedido" title="Tablero de informacion en tiempo real al cliente de su pedido" width="30%">
</p>
<p align="center">
  <img src="docs/capturas/app/app-10-ventana-de-comprobantes.png" alt="Ventana de comprobantes" title="Ventana de comprobantes" width="30%">
  <img src="docs/capturas/app/app-11-ventana-de-pedidos.png" alt="Ventana de pedidos" title="Ventana de pedidos" width="30%">
  <img src="docs/capturas/app/app-12-ventana-de-perfil-de-cliente.png" alt="Ventana de perfil de cliente" title="Ventana de perfil de cliente" width="30%">
</p>

### Sistema administrativo

<p align="center">
  <img src="docs/capturas/sistema/sistema-01-confirmacion-del-administrador-final.png" alt="Confirmacion del administrador final" title="Confirmacion del administrador final" width="48%">
  <img src="docs/capturas/sistema/sistema-02-dashboard-administrativo.png" alt="Dashboard administrativo" title="Dashboard administrativo" width="48%">
</p>
<p align="center">
  <img src="docs/capturas/sistema/sistema-03-dashboard-de-ventas-al-dia.png" alt="Dashboard de ventas al dia" title="Dashboard de ventas al dia" width="48%">
  <img src="docs/capturas/sistema/sistema-04-gestionar-clientes-e-informacion-que-se-muestra-en-app.png" alt="Gestionar clientes e informacion que se muestra en app" title="Gestionar clientes e informacion que se muestra en app" width="48%">
</p>
<p align="center">
  <img src="docs/capturas/sistema/sistema-05-kardex-al-dia.png" alt="Kardex al dia" title="Kardex al dia" width="48%">
  <img src="docs/capturas/sistema/sistema-06-modulo-de-reparto.png" alt="Modulo de reparto" title="Modulo de reparto" width="48%">
</p>
<p align="center">
  <img src="docs/capturas/sistema/sistema-07-planificacion-automatica-de-pedidos-a-repartidores-dependiendo-de-su-zona-de-reparto.png" alt="Planificacion automatica de pedidos a repartidores dependiendo de su zona de reparto" title="Planificacion automatica de pedidos a repartidores dependiendo de su zona de reparto" width="48%">
  <img src="docs/capturas/sistema/sistema-08-productos-en-racks.png" alt="Productos en racks" title="Productos en racks" width="48%">
</p>
<p align="center">
  <img src="docs/capturas/sistema/sistema-09-punto-de-venta-al-dia.png" alt="Punto de venta al dia" title="Punto de venta al dia" width="48%">
  <img src="docs/capturas/sistema/sistema-10-trazabilidad-de-repartidores-en-su-ultima-entrega.png" alt="Trazabilidad de repartidores en su ultima entrega" title="Trazabilidad de repartidores en su ultima entrega" width="48%">
</p>

## Estado del proyecto

- Uso real en una planta embotelladora.
- Repositorio operativo privado.
- Esta vitrina pública se mantiene solo con fines de demostración.

## Licencia

Propietaria. Todos los derechos reservados. Sin uso comercial ni derivados.
Ver [LICENSE](./LICENSE).
