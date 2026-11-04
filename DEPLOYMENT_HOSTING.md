# Despliegue seguro en hosting

Esta guía deja operativo Laravel, la API móvil y la recuperación de contraseña cuando exista un dominio público. No copies el `.env` local al servidor ni guardes claves reales en Git.

## 1. Requisitos del hosting

- PHP compatible con la versión definida en `composer.json` y extensiones requeridas por Laravel.
- Base de datos MySQL o PostgreSQL.
- Certificado HTTPS válido.
- Acceso SSH recomendado.
- Tareas cron y, preferiblemente, procesos persistentes para la cola.
- Un proveedor SMTP con remitente verificado.
- El `DocumentRoot` debe apuntar a la carpeta `public` de Laravel.

## 2. Variables del servidor

Crear el `.env` directamente en el hosting. Sustituir los valores de ejemplo y no publicar este archivo.

```dotenv
APP_NAME="AquaVida"
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://sistema.tudominio.com

APP_LOCALE=es
APP_FALLBACK_LOCALE=es

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=nombre_base
DB_USERNAME=usuario_base
DB_PASSWORD=clave_segura_base

SESSION_DRIVER=database
SESSION_DOMAIN=sistema.tudominio.com
SESSION_SECURE_COOKIE=true

QUEUE_CONNECTION=database
CACHE_STORE=database

MAIL_MAILER=smtp
MAIL_SCHEME=smtp
MAIL_HOST=smtp.proveedor.com
MAIL_PORT=587
MAIL_USERNAME=usuario_smtp
MAIL_PASSWORD=clave_smtp
MAIL_FROM_ADDRESS=no-reply@tudominio.com
MAIL_FROM_NAME="${APP_NAME}"

PASSWORD_RESET_EXPIRE=30
PASSWORD_RESET_THROTTLE=60
MOBILE_PASSWORD_RESET_EXPIRE=10
MOBILE_PASSWORD_RESET_THROTTLE=60
MOBILE_PASSWORD_RESET_MAX_ATTEMPTS=5
CLIENT_ACTIVATION_EXPIRE=30
CLIENT_ACTIVATION_THROTTLE=60
```

Generar `APP_KEY` únicamente en el servidor:

```bash
php artisan key:generate
```

No volver a ejecutar ese comando después de tener información cifrada o sesiones activas.

## 3. Preparación de Laravel

Ejecutar desde la raíz del proyecto:

```bash
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan storage:link
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Dar permiso de escritura al usuario del servidor web solamente sobre `storage` y `bootstrap/cache`. No usar permisos globales `777`.

## 4. Cola de correos

La recuperación y la activación de clientes utilizan notificaciones cifradas en cola. En un VPS se debe mantener este proceso mediante Supervisor, systemd o el administrador del hosting:

```bash
php artisan queue:work --queue=tracking,default --sleep=3 --tries=5 --timeout=90
```

Después de cada despliegue:

```bash
php artisan queue:restart
```

En hosting compartido sin procesos persistentes, configurar un cron cada minuto:

```cron
* * * * * cd /ruta/absoluta/proyecto && php artisan queue:work --queue=tracking,default --stop-when-empty --tries=5 --timeout=90 >> /dev/null 2>&1
```

## 5. Programador de Laravel

Crear un único cron cada minuto. Este ejecuta la limpieza de tokens vencidos y los trabajos programados existentes:

```cron
* * * * * cd /ruta/absoluta/proyecto && php artisan schedule:run >> /dev/null 2>&1
```

## 6. Correo y dominio

- Verificar el dominio remitente en el proveedor SMTP.
- Usar `MAIL_SCHEME=smtp` para STARTTLS/puerto 587 o `smtps` cuando el proveedor indique TLS implícito/puerto 465.
- Configurar SPF y DKIM; se recomienda DMARC.
- Confirmar que `MAIL_FROM_ADDRESS` pertenezca al dominio verificado.
- Probar envío y revisar `failed_jobs` si un mensaje no llega.
- `MAIL_MAILER=log` nunca entrega correos: solo debe utilizarse durante desarrollo.

Los enlaces web de recuperación y activación se generan desde `APP_URL`. Debe ser la URL HTTPS real de Laravel, sin rutas adicionales ni una API key.

## 7. Demostración local de activación

Para una demostración sin entregar correos reales, usar temporalmente en el `.env` local:

```dotenv
APP_URL=http://127.0.0.1:8000
MAIL_MAILER=log
QUEUE_CONNECTION=sync
```

Después ejecutar:

```powershell
php artisan optimize:clear
php artisan serve --host=127.0.0.1 --port=8000
```

Crear un cliente Express con un correo de prueba. El mensaje completo quedará en `storage/logs/laravel.log`. Buscar `activar-cuenta`, copiar la URL completa al navegador, definir la contraseña y luego iniciar sesión en Flutter con el DNI/RUC y esa contraseña.

Si se conserva `QUEUE_CONNECTION=database`, mantener en otra terminal:

```powershell
php artisan queue:work --queue=default,tracking --tries=5 --timeout=90
```

No usar `MAIL_MAILER=log` en producción porque no entrega mensajes al cliente.

## 8. Compilación Flutter para producción

La dirección de Laravel se incorpora durante la compilación, sin `/api` al final:

```bash
flutter clean
flutter pub get
flutter build appbundle --release --dart-define=API_BASE_URL=https://sistema.tudominio.com
```

Para un APK de prueba:

```bash
flutter build apk --release --dart-define=API_BASE_URL=https://sistema.tudominio.com
```

No almacenar contraseñas SMTP, claves de base de datos ni claves privadas dentro de Flutter.

## 9. Comprobación posterior al despliegue

```bash
php artisan about
php artisan migrate:status
php artisan route:list --path=password
php artisan route:list --path=activar-cuenta
php artisan queue:failed
```

Probar con cuentas controladas:

1. Solicitar enlace desde el login web y confirmar que usa HTTPS y el dominio correcto.
2. Solicitar código desde Flutter como cliente y como repartidor.
3. Verificar que el código vence, no se reutiliza y que la contraseña anterior deja de funcionar.
4. Confirmar que las sesiones y tokens anteriores fueron revocados.
5. Revisar logs sin exponer tokens, contraseñas ni credenciales.
6. Crear un cliente Express de prueba, recibir el enlace en una bandeja real, activarlo y confirmar que no puede reutilizarse.

La recuperación de contraseña no utiliza servicios ni claves de OpenAI.
