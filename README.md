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

> Nombres genéricos: renombra cada archivo según la pantalla que muestra.

### App móvil

<p align="center">
  <img src="docs/capturas/app/app-01.png" alt="App 01" width="30%">
  <img src="docs/capturas/app/app-02.png" alt="App 02" width="30%">
  <img src="docs/capturas/app/app-03.png" alt="App 03" width="30%">
</p>
<p align="center">
  <img src="docs/capturas/app/app-04.png" alt="App 04" width="30%">
  <img src="docs/capturas/app/app-05.png" alt="App 05" width="30%">
  <img src="docs/capturas/app/app-06.png" alt="App 06" width="30%">
</p>
<p align="center">
  <img src="docs/capturas/app/app-07.png" alt="App 07" width="30%">
  <img src="docs/capturas/app/app-08.png" alt="App 08" width="30%">
  <img src="docs/capturas/app/app-09.png" alt="App 09" width="30%">
</p>

### Sistema administrativo

<p align="center">
  <img src="docs/capturas/sistema/sistema-01.png" alt="Sistema 01" width="48%">
  <img src="docs/capturas/sistema/sistema-02.png" alt="Sistema 02" width="48%">
</p>
<p align="center">
  <img src="docs/capturas/sistema/sistema-03.png" alt="Sistema 03" width="48%">
  <img src="docs/capturas/sistema/sistema-04.png" alt="Sistema 04" width="48%">
</p>
<p align="center">
  <img src="docs/capturas/sistema/sistema-05.png" alt="Sistema 05" width="48%">
  <img src="docs/capturas/sistema/sistema-06.png" alt="Sistema 06" width="48%">
</p>
<p align="center">
  <img src="docs/capturas/sistema/sistema-07.png" alt="Sistema 07" width="48%">
  <img src="docs/capturas/sistema/sistema-08.png" alt="Sistema 08" width="48%">
</p>
<p align="center">
  <img src="docs/capturas/sistema/sistema-09.png" alt="Sistema 09" width="48%">
  <img src="docs/capturas/sistema/sistema-10.png" alt="Sistema 10" width="48%">
</p>

## Estado del proyecto

- Uso real en una planta embotelladora.
- Repositorio operativo privado.
- Esta vitrina pública se mantiene solo con fines de demostración.

## Licencia

Propietaria. Todos los derechos reservados. Sin uso comercial ni derivados.
Ver [LICENSE](./LICENSE).
