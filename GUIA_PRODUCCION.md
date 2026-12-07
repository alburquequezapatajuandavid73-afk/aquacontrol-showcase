# Guía completa de puesta en producción

> Documento complementario de [`DEPLOYMENT_HOSTING.md`](./DEPLOYMENT_HOSTING.md).
> Aquí está **todo lo que falta adquirir, contratar, configurar y verificar** para que
> el sistema administrativo (Laravel + MySQL) y la app del cliente (Flutter + Firebase)
> operen en producción para una empresa embotelladora de agua.
>
> Regla de oro: **nunca** guardar claves reales, contraseñas ni archivos de cuenta de
> servicio dentro del repositorio o de este documento. Usar marcadores y el `.env` del servidor.

---

## 1. Arquitectura objetivo

```
Cliente / Repartidor / Administrador
        │
        ├── App Flutter ──► API Laravel (HTTPS)
        │                        │
        │                        ├── MySQL  (autoridad: pedidos, pagos, inventario, Kardex)
        │                        ├── Redis  (sesiones, caché, colas)
        │                        ├── Cola    (tracking, default) + Scheduler
        │                        └── Firebase Admin SDK (cuenta de servicio)
        │                                 ├── Firestore  (proyección visual del tracking)
        │                                 └── FCM        (notificaciones push)
        │
        └── Navegador web ──► Panel administrativo Laravel (mismo servidor)
```

**Importante:** Firestore es solo una vitrina para Flutter. La verdad de inventario,
Kardex, pagos, crédito y comprobantes vive en Laravel/MySQL.

---

## 2. Qué adquirir o contratar (lista de compras)

### 2.1 Obligatorio desde el día 1

| Recurso | Por qué | Opciones habituales | Nota de tamaño/costo |
|---|---|---|---|
| **Dominio** | Dirección pública del sistema y de la API | Cloudflare Registrar, Namecheap, GoDaddy | 1 dominio; subdominio `sistema.tudominio.com` |
| **Servidor VPS** | Mantiene Laravel, MySQL y las colas encendidos 24/7 | Hetzner, DigitalOcean, AWS Lightsail, Contabo | Inicio: 2–4 GB RAM, 2 vCPU, 40–80 GB SSD |
| **Certificado HTTPS** | Cifra datos y habilita la API móvil | Let’s Encrypt (gratis con Certbot) | Obligatorio |
| **Correo transaccional** | Activación de cuentas, recuperación de contraseña | Resend, Mailgun, Amazon SES, SMTP del hosting | Requiere dominio verificado (SPF/DKIM/DMARC) |
| **Copias de seguridad** | Evitar pérdida total de datos | Backblaze B2, Amazon S3, almacenamiento del proveedor | Diarias + retención 30 días |
| **Firebase** | Firestore y FCM para la app | Proyecto Firebase (plan gratuito/Blaze) | Firestore y FCM tienen cuota gratuita; se paga si crece el uso |
| **Google Play Console** | Publicar la app Android | Pago único de Google | Requerido para distribuir |
| **Monitoreo** | Enterarte si el sistema se cae | UptimeRobot, Sentry (plan gratuito), Better Stack | Empezar gratis |

### 2.2 Recomendado al crecer

| Recurso | Por qué |
|---|---|
| **Redis** | Sesiones, caché y colas más rápidas; menos carga en MySQL |
| **CDN / Cloudflare** | Protección y velocidad de assets estáticos |
| **Apple Developer** | Solo si se publicará app iOS |
| **Almacenamiento S3** | Backups fuera del servidor y archivos/comprobantes |
| **Supervisor/systemd** | Mantener vivos los workers de cola |
| **Servidor de base de datos gestionado** | Si la empresa exige alta disponibilidad (RDS, Aurora, PlanetScale) |
| **Segundo servidor / balanceo** | Solo cuando haya miles de usuarios concurrentes |
| **Staging separado** | Probar cambios antes de producción |

### 2.3 No comprar todavía

- Kubernetes, clústeres, microservicios.
- Servidores redundantes antes de tener demanda real.
- Planes empresariales de Firebase.
- Hardware propio: un VPS pequeño es suficiente al inicio.

---

## 3. Requisitos técnicos del servidor

### 3.1 Hardware mínimo inicial

| Recurso | Mínimo | Recomendado |
|---|---|---|
| CPU | 1 vCPU | 2 vCPU |
| RAM | 2 GB | 4 GB |
| Disco SSD | 40 GB | 80 GB NVMe |
| Ancho de banda | 1 TB/mes | 2 TB/mes |

### 3.2 Sistema operativo

- Ubuntu Server 24.04 LTS (o Debian 12) para producción.
- PHP **8.5** (el proyecto declara `^8.3`; usar la versión estable más reciente soportada por Laravel 13).
- MySQL **8.0+**.
- Nginx (o Apache con `public` como DocumentRoot).
- Composer 2.
- Node.js + npm **solo para compilar assets** (`npm run build`), no para servir.
- Redis (opcional pero recomendado).
- Supervisor o systemd para las colas.
- Cron para el scheduler.

### 3.3 Extensiones PHP requeridas

`bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `gd`, `hash`, `iconv`, `mbstring`,
`openssl`, `pdo`, `pdo_mysql`, `session`, `tokenizer`, `xml`, `zip`, `zlib`.

Para pruebas locales también `pdo_sqlite` + `sqlite3`.

---

## 4. Preparación del servidor (Linux)

### 4.1 Seguridad básica

```bash
sudo adduser deploy
sudo usermod -aG www-data deploy
# Copiar tu llave pública a /home/deploy/.ssh/authorized_keys
sudo sed -i 's/^#\?PermitRootLogin.*/PermitRootLogin no/' /etc/ssh/sshd_config
sudo sed -i 's/^#\?PasswordAuthentication.*/PasswordAuthentication no/' /etc/ssh/sshd_config
sudo systemctl restart ssh
sudo ufw allow OpenSSH
sudo ufw allow 'Nginx Full'
sudo ufw enable
```

- Nunca operar como `root`.
- Deshabilitar login por contraseña; usar llave SSH.

### 4.2 Paquetes base

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y nginx mysql-server redis-server supervisor unzip git cron \
  php8.5-cli php8.5-fpm php8.5-mysql php8.5-xml php8.5-mbstring php8.5-curl \
  php8.5-zip php8.5-gd php8.5-bcmath php8.5-sqlite3
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer
```

> Ajustar `php8.5-*` a la versión realmente instalada.

### 4.3 MySQL

```sql
CREATE DATABASE planta_agua CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'planta'@'localhost' IDENTIFIED BY 'CLAVE_FUERTE';
GRANT ALL PRIVILEGES ON planta_agua.* TO 'planta'@'localhost';
FLUSH PRIVILEGES;
```

- No usar `root` ni contraseña vacía en producción.
- Activar `mysql_secure_installation`.

### 4.4 Redis (recomendado)

```bash
sudo apt install -y redis-server
sudo systemctl enable --now redis-server
sudo sed -i 's/^# requirepass.*/requirepass CLAVE_REDIS/' /etc/redis/redis.conf
sudo systemctl restart redis-server
```

---

## 5. Despliegue de la aplicación

```bash
cd /var/www
sudo git clone <URL_REPOSITORIO> planta_agua
sudo chown -R deploy:www-data planta_agua
cd planta_agua

composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
# Editar .env con datos reales (sección 6)
php artisan migrate --force
php artisan storage:link
npm ci
npm run build
php artisan optimize:clear
php artisan optimize
```

Permisos:

```bash
sudo chown -R deploy:www-data storage bootstrap/cache
sudo chmod -R 775 storage bootstrap/cache
```

**Nunca** `chmod -R 777`.

---

## 6. `.env` de producción (plantilla)

> Valores de ejemplo. Reemplazar y **no** subirlos a Git.

```dotenv
APP_NAME="AquaControl"
APP_ENV=production
APP_KEY=            # generar en el servidor con php artisan key:generate
APP_DEBUG=false
APP_URL=https://sistema.tudominio.com
APP_TIMEZONE=America/Lima
APP_LOCALE=es
APP_FALLBACK_LOCALE=es
APP_FAKER_LOCALE=es_PE
APP_MAINTENANCE_DRIVER=file

LOG_CHANNEL=stack
LOG_STACK=daily
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=planta_agua
DB_USERNAME=planta
DB_PASSWORD=CLAVE_FUERTE

SESSION_DRIVER=redis
SESSION_LIFETIME=120
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
SESSION_DOMAIN=sistema.tudominio.com

CACHE_STORE=redis
QUEUE_CONNECTION=redis
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=CLAVE_REDIS
REDIS_PORT=6379

MAIL_MAILER=smtp
MAIL_SCHEME=smtp
MAIL_HOST=smtp.proveedor.com
MAIL_PORT=587
MAIL_USERNAME=USUARIO_SMTP
MAIL_PASSWORD=CLAVE_SMTP
MAIL_FROM_ADDRESS="no-reply@tudominio.com"
MAIL_FROM_NAME="${APP_NAME}"

FILESYSTEM_DISK=local

FIREBASE_TRACKING_ENABLED=true
FIREBASE_CREDENTIALS=app/firebase/service-account.json
FIREBASE_PROJECT_ID=NOMBRE_DEL_PROYECTO
FIREBASE_TRACKING_QUEUE=tracking
FIREBASE_PUSH_ENABLED=true
FIREBASE_PUSH_QUEUE=tracking

INVENTARIO_MERMA_PRODUCTO_VENCIDO_AUTOMATICA=true
INVENTARIO_MERMA_PRODUCTO_VENCIDO_USER_ID=ID_USUARIO_SISTEMA
INVENTARIO_DIAS_ALERTA_VENCIMIENTO=7

PASSWORD_RESET_EXPIRE=30
PASSWORD_RESET_THROTTLE=60
MOBILE_PASSWORD_RESET_EXPIRE=10
MOBILE_PASSWORD_RESET_THROTTLE=60
MOBILE_PASSWORD_RESET_MAX_ATTEMPTS=5
CLIENT_ACTIVATION_EXPIRE=30
CLIENT_ACTIVATION_THROTTLE=60
```

Después de cualquier cambio de `.env`:

```bash
php artisan optimize:clear
php artisan optimize
```

---

## 7. Servicios que deben quedar encendidos

### 7.1 Workers de cola (Supervisor)

`/etc/supervisor/conf.d/planta-queue.conf`:

```ini
[program:planta-queue]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/planta_agua/artisan queue:work --queue=tracking,default --sleep=1 --tries=5 --timeout=60
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/www/planta_agua/storage/logs/worker.log
stopwaitsecs=3600
```

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start planta-queue:*
```

Tras cada despliegue: `php artisan queue:restart`.

### 7.2 Scheduler (cron)

```cron
* * * * * cd /var/www/planta_agua && php artisan schedule:run >> /dev/null 2>&1
```

Verificar: `php artisan schedule:list`.

Tareas relevantes del sistema:

- `tracking:publicar-pendientes --limite=100`
- `inventario:marcar-vencidos`
- `inventario:alertas`
- limpieza de tokens y demás comandos programados

---

## 8. Nginx (ejemplo)

`/etc/nginx/sites-available/planta_agua`:

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name sistema.tudominio.com;
    root /var/www/planta_agua/public;

    index index.php;
    charset utf-8;
    client_max_body_size 20M;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";
    add_header Referrer-Policy "strict-origin-when-cross-origin";

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/var/run/php/php8.5-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }

    location ~* \.(css|js|woff2?|ttf|svg|png|jpg|jpeg|gif|webp)$ {
        expires 1y;
        add_header Cache-Control "public, immutable";
        access_log off;
    }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/planta_agua /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d sistema.tudominio.com
```

`DocumentRoot` siempre en `public/`, nunca en la raíz del proyecto.

---

## 9. Firebase en producción

1. Crear el proyecto en Firebase Console.
2. Habilitar **Firestore** (modo producción, no prueba abierta).
3. Habilitar **Cloud Messaging** (FCM).
4. Generar una **cuenta de servicio** con permisos mínimos y descargarla como
   `app/firebase/service-account.json` **solo en el servidor**.
5. Configurar `.env` (`FIREBASE_*`).
6. Reglas de seguridad de Firestore: el cliente solo puede leer sus propios documentos;
   nunca escritura pública.
7. Índices necesarios para las consultas de la app.
8. Verificar:

```bash
php artisan tracking:verificar-firebase
php artisan tracking:verificar-push
```

9. La app Flutter recibe un token corto desde `POST /api/firebase/custom-token` y lee
   `pedido_tracking/{id}`.

**Nunca** incluir la llave privada de la cuenta de servicio dentro de Flutter ni en el frontend.

---

## 10. App Flutter (cliente y repartidor)

- Apuntar a `API_BASE_URL=https://sistema.tudominio.com` (sin `/api` final).
- Configurar `google-services.json` / `GoogleService-Info.plist` de Firebase.
- Firmar la app (keystore propio; guardarlo fuera del repositorio).
- Compilar:

```bash
flutter clean
flutter pub get
flutter build appbundle --release --dart-define=API_BASE_URL=https://sistema.tudominio.com
```

- Publicar en Play Store (y App Store si aplica).
- Tener: política de privacidad, capturas, descripción y datos de contacto.
- Repartidores: distribución controlada (lista interna de Play o APK firmado).

---

## 11. Seguridad

- [ ] HTTPS obligatorio y redirección 80 → 443.
- [ ] Firewall (UFW) abierto solo en 22, 80, 443.
- [ ] SSH con llaves, root deshabilitado.
- [ ] `APP_DEBUG=false` y `APP_ENV=production`.
- [ ] Contraseñas fuertes; 2FA en panel de hosting, dominio, Firebase y tiendas.
- [ ] `.env` fuera de Git y con permisos `600`.
- [ ] Cuenta de servicio con permisos mínimos y fuera del webroot.
- [ ] Rotar claves si alguna se expone.
- [ ] `composer audit` y `npm audit` sin vulnerabilidades.
- [ ] Logs sin tokens, contraseñas ni datos de tarjeta.
- [ ] Actualizaciones de seguridad del SO y de dependencias mensuales.

---

## 12. Copias de seguridad y recuperación

```bash
# Base de datos
mysqldump --single-transaction -u planta -p planta_agua | gzip > /backup/planta_$(date +%F).sql.gz

# Archivos subidos
tar -czf /backup/storage_$(date +%F).tar.gz /var/www/planta_agua/storage
```

- Programar diariamente y subir fuera del servidor (S3/Backblaze).
- Retener 30 días.
- **Probar una restauración** al menos una vez al trimestre.
- Guardar también el `.env` en un gestor de secretos (no en el mismo servidor).

---

## 13. Monitoreo y alertas

- Uptime del sitio (`/up` o la página de login).
- Errores de Laravel (Sentry o revisar `storage/logs`).
- Colas fallidas (`php artisan queue:failed`).
- Espacio en disco, RAM y CPU.
- Uso de Firebase (cuotas).
- Alertas por correo/Telegram/Slack ante caída.

---

## 14. Verificación después del despliegue

```bash
php artisan about
php artisan migrate:status
php artisan queue:failed
php artisan schedule:list
php artisan route:list
composer audit
npm audit
php artisan test
```

Pruebas manuales mínimas:

- [ ] Login web, cambio de módulo sin recargar el sidebar, sombra activa.
- [ ] Dashboard: gráfico visible al entrar y al volver desde otro módulo.
- [ ] Alertas de inventario visibles sin refrescar.
- [ ] Venta en punto de venta (caja abierta), comprobante y cierre de caja.
- [ ] Compra de envases: lote físico sin vencimiento, total de envases coherente.
- [ ] Baja de lote vencido: stock, merma y Kardex cuadran; el lote queda como evidencia.
- [ ] Merma de envase roto: descuenta una sola vez.
- [ ] Producción de producto con vida útil: lote con vencimiento correcto.
- [ ] App cliente: login, activación, tracking en Firestore y notificación push.
- [ ] Correo real de recuperación/activación.
- [ ] Backup generado y restauración probada.

---

## 15. Reversión ante un fallo

```bash
php artisan down
git checkout <commit_anterior>
composer install --no-dev --optimize-autoloader
php artisan migrate:rollback --force   # solo si la migración es reversible
php artisan optimize:clear && php artisan optimize
php artisan queue:restart
php artisan up
```

Mantener una rama/tag estable de producción y una copia previa de la base.

---

## 16. Mantenimiento

- Revisar logs y colas: diario.
- Backups: verificar diario, restaurar trimestral.
- Actualizar dependencias de seguridad: mensual.
- Revisar capacidad: mensual.
- Renovar dominio y certificados: automático con Certbot, dominio anual.

---

## 17. Resumen de recursos a adquirir

**Compra mínima para arrancar**

1. Dominio.
2. VPS de 2–4 GB RAM.
3. Correo transaccional.
4. Espacio de backups.
5. Proyecto Firebase.
6. Cuenta de Google Play Console.

**Se agrega después**

7. Redis gestionado (si crece).
8. CDN/Cloudflare Pro.
9. Apple Developer.
10. Staging.
11. Segundo servidor / balanceador.

Con esa base, el sistema administrativo y la app pueden operar en producción sin infraestructura sobredimensionada.
