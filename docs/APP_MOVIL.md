# App móvil (Flutter) en la vitrina

La app del cliente y del repartidor es una pieza separada del panel web. Para la
presentación se recomienda mostrarla sin regalar la implementación completa.

## Qué mostrar

- **Capturas** de las pantallas principales: login, pedido, seguimiento, reparto.
- **Video corto** del flujo: pedido → asignación → en ruta → entregado.
- **Arquitectura** en una diapositiva: Flutter → API Laravel → MySQL/Firebase.
- **Endpoints usados** a alto nivel (login, pedidos, tracking, token de Firebase).

## Qué NO publicar

- Keystore o `key.properties` de firma.
- `google-services.json` / `GoogleService-Info.plist`.
- Credenciales de Firebase ni cuentas de servicio.
- URLs internas con credenciales o tokens.

## Opciones, de más segura a más abierta

1. **Solo capturas + video + APK demo** en este README (recomendado).
2. **Repositorio público separado** con licencia propietaria y sin archivos de
   firma ni credenciales.
3. **Código completo en privado**, compartido bajo solicitud.

La app consume `API_BASE_URL` en tiempo de compilación y se conecta al backend
por HTTPS. En una red local de pruebas se usa la IP del equipo servidor, nunca
`127.0.0.1` desde el teléfono.
