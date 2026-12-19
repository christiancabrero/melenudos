# Guía Completa de Migración, Despliegue y Recuperación de Melenudos

Esta guía documenta paso a paso el procedimiento exacto para migrar la plataforma Melenudos desde tu equipo actual a cualquier otro equipo (un servidor dedicado o VPS con Linux Ubuntu/Debian/Raspberry Pi, o bien otro Mac), conservando íntegramente todos los usuarios, contraseñas, bibliotecas indexadas, listas de reproducción personalizadas, valoraciones con estrellas, favoritos, historial y salas de Playflow.

Incluye además los procedimientos para la recuperación inmediata de contraseñas de administrador y las recomendaciones para el acceso seguro desde fuera de la red local.

---

## Índice
1. [Estructura y filosofía de datos](#1-estructura-y-filosofía-de-datos)
2. [Fase 1: Exportación en el equipo origen (Mac actual)](#2-fase-1-exportación-en-el-equipo-origen-mac-actual)
   - [Método automatizado (Recomendado)](#método-automatizado-recomendado)
   - [Método manual paso a paso](#método-manual-paso-a-paso)
3. [Fase 2: Preparación del equipo destino](#3-fase-2-preparación-del-equipo-destino)
   - [Opción A: Servidor Linux (Ubuntu 22.04 / 24.04, Debian 12 o Raspberry Pi)](#opción-a-servidor-linux-ubuntu-2204--2404-debian-12-o-raspberry-pi)
   - [Opción B: Nuevo equipo macOS](#opción-b-nuevo-equipo-macos)
4. [Fase 3: Importación y despliegue](#4-fase-3-importación-y-despliegue)
   - [Método automático con `import-migration.sh`](#método-automático-con-import-migrationsh)
   - [Método manual paso a paso](#método-manual-paso-a-paso-1)
5. [Fase 4: Reubicación de rutas de música (`relocate-library`)](#5-fase-4-reubicación-de-rutas-de-música-relocate-library)
6. [Fase 5: Configuración de Nginx y PHP-FPM](#6-fase-5-configuración-de-nginx-y-php-fpm)
7. [Recuperación de la contraseña de administrador](#7-recuperación-de-la-contraseña-de-administrador)
   - [Restablecimiento directo por CLI (Recomendado)](#restablecimiento-directo-por-cli-recomendado)
   - [Modo interactivo](#modo-interactivo)
   - [Listado de administradores](#listado-de-administradores)
   - [One-liner directo de emergencia](#one-liner-directo-de-emergencia)
8. [Recomendaciones para acceso seguro fuera de la red local](#8-recomendaciones-para-acceso-seguro-fuera-de-la-red-local)
   - [Opción 1: Cloudflare Tunnel (Sin abrir puertos, SSL gratis, Recomendada)](#opción-1-cloudflare-tunnel-sin-abrir-puertos-ssl-gratis-recomendada)
   - [Opción 2: Tailscale / WireGuard (VPN privada para familiares)](#opción-2-tailscale--wireguard-vpn-privada-para-familiares)
   - [Opción 3: Nginx + Certbot (Apertura de puertos y DDNS)](#opción-3-nginx--certbot-apertura-de-puertos-y-ddns)
9. [Diagnóstico y resolución de problemas](#9-diagnóstico-y-resolución-de-problemas)

---

## 1. Estructura y filosofía de datos

Melenudos opera de forma desacoplada y sin cajas negras:
- **La biblioteca musical** (tus archivos `.mp3`, `.flac`, etc.) vive de forma independiente en tu disco. La aplicación tiene permisos estrictos de solo lectura sobre ella y nunca modifica ni elimina tus canciones.
- **La base de datos MariaDB** contiene todo el valor añadido: perfiles de usuario, contraseñas seguras (Argon2id), metadatos enriquecidos de las canciones, listas de reproducción, portadas asociadas, valoraciones de 1 a 5 estrellas, favoritos, historial y salas de Playflow.
- **El almacenamiento persistente (`storage/`)**:
  - `storage/avatars/`: Fotos de perfil de usuarios.
  - `storage/covers/artists/`: Fotos oficiales descargadas de artistas.
  - Las carpetas temporales (`cache/`, `transcodes/`, `sessions/`, `logs/`) son efímeras y no necesitan migrarse; se regeneran automáticamente limpias.

---

## 2. Fase 1: Exportación en el equipo origen (Mac actual)

### Método automatizado (Recomendado)

En la terminal de tu Mac actual, dentro de la carpeta de Melenudos:

```bash
cd ~/Documents/melenudos
scripts/maintenance/export-migration.sh
```

**¿Qué hace este script?**
1. Realiza un volcado transaccional íntegro de la base de datos MariaDB (`melenudos_db.sql`).
2. Copia tu archivo de entorno y secretos (`.env`).
3. Empaqueta los avatares de usuario (`storage/avatars/`) y las fotos de artistas (`storage/covers/artists/`).
4. Comprime todo en un único archivo: `storage/backups/melenudos-migracion-YYYYMMDD-HHMMSS.tar.gz`.

### Método manual paso a paso

Si prefieres realizar el volcado a mano:

```bash
cd ~/Documents/melenudos

# 1. Crear directorio temporal
mkdir -p /tmp/melenudos_export

# 2. Volcar la base de datos MariaDB
mariadb-dump -u melenudos -p melenudos \
  --single-transaction --routines --events --default-character-set=utf8mb4 > /tmp/melenudos_export/melenudos_db.sql

# 3. Copiar archivo .env y almacenamiento
cp .env /tmp/melenudos_export/.env
mkdir -p /tmp/melenudos_export/avatars /tmp/melenudos_export/artist_covers
cp -r storage/avatars/* /tmp/melenudos_export/avatars/ 2>/dev/null || true
cp -r storage/covers/artists/* /tmp/melenudos_export/artist_covers/ 2>/dev/null || true

# 4. Comprimir el paquete
tar -czf ~/melenudos-migracion.tar.gz -C /tmp/melenudos_export .
rm -rf /tmp/melenudos_export
```

### Copiar el archivo al nuevo equipo

Transfiere el archivo generado y tu carpeta de música al nuevo equipo:

```bash
# Ejemplo mediante scp a través de la red local:
scp storage/backups/melenudos-migracion-*.tar.gz usuario@192.168.1.100:~/

# Ejemplo para sincronizar la música con rsync:
rsync -avP ~/Music/ usuario@192.168.1.100:/media/musica/
```

---

## 3. Fase 2: Preparación del equipo destino

### Opción A: Servidor Linux (Ubuntu 22.04 / 24.04, Debian 12 o Raspberry Pi)

1. **Instalar paquetes del sistema operativo:**
   ```bash
   sudo apt update
   sudo apt install -y php-fpm php-cli php-mysql php-mbstring php-gd \
       php-intl php-curl php-zip php-xml mariadb-server nginx ffmpeg composer git
   ```

2. **Configurar la base de datos MariaDB:**
   ```bash
   sudo mysql -u root
   ```
   Dentro de la consola interactiva de MariaDB, ejecuta:
   ```sql
   CREATE DATABASE melenudos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'melenudos'@'localhost' IDENTIFIED BY 'TuContraseñaSegura123';
   GRANT ALL PRIVILEGES ON melenudos.* TO 'melenudos'@'localhost';
   FLUSH PRIVILEGES;
   EXIT;
   ```

### Opción B: Nuevo equipo macOS

1. **Instalar Homebrew y dependencias:**
   ```bash
   brew install php nginx mariadb ffmpeg composer
   brew services start mariadb
   ```

2. **Crear base de datos y usuario:**
   ```bash
   scripts/install/04-database.sh
   ```

---

## 4. Fase 3: Importación y despliegue

1. **Descargar el código de la aplicación en el nuevo servidor:**
   ```bash
   cd /var/www  # o en tu directorio de usuario ~/
   git clone <URL_DE_TU_REPOSITORIO> melenudos
   cd melenudos
   ```

### Método automático con `import-migration.sh`

Ejecuta el script importador pasándole la ruta del archivo `.tar.gz`:

```bash
scripts/maintenance/import-migration.sh ~/melenudos-migracion-*.tar.gz
```

El script se encargará automáticamente de:
- Descomprimir y colocar `.env`.
- Crear la base de datos si no existe e importar todo el volcado SQL.
- Restaurar las fotos de artistas y los avatares en sus rutas correspondientes.
- Crear las carpetas de caché y logs con los permisos exactos.
- Instalar dependencias de Composer y verificar migraciones (`php scripts/install/migrate.php up`).

### Método manual paso a paso

Si prefieres realizar la importación paso a paso:

```bash
# 1. Instalar dependencias de producción de Composer
composer install --no-dev --optimize-autoloader

# 2. Descomprimir el paquete migrado
mkdir -p /tmp/mel_restore
tar -xzf ~/melenudos-migracion-*.tar.gz -C /tmp/mel_restore

# 3. Restaurar .env
cp /tmp/mel_restore/.env .env
chmod 600 .env

# 4. Importar base de datos
mariadb -u melenudos -p melenudos < /tmp/mel_restore/melenudos_db.sql

# 5. Restaurar medios persistentes
mkdir -p storage/{cache,covers/albums,covers/artists,transcodes,logs,sessions,avatars,run,backups}
cp -r /tmp/mel_restore/avatars/* storage/avatars/ 2>/dev/null || true
cp -r /tmp/mel_restore/artist_covers/* storage/covers/artists/ 2>/dev/null || true
rm -rf /tmp/mel_restore

# 6. Ajustar permisos en Linux
sudo chown -R www-data:www-data storage/
sudo chmod -R 775 storage/
chmod 700 storage/sessions

# 7. Comprobar migraciones
php scripts/install/migrate.php up
```

---

## 5. Fase 4: Reubicación de rutas de música (`relocate-library`)

Si en el nuevo equipo la música se encuentra en una ruta diferente a la del equipo anterior (por ejemplo, en macOS estaba en `/Users/usuario/Music` y en el nuevo servidor Linux está en `/media/musica` o `/home/usuario/Music`):

1. **Ajusta `LIBRARY_PATH` en el archivo `.env`:**
   ```dotenv
   LIBRARY_PATH=/media/musica
   ```

2. **Ejecuta la herramienta de reubicación instantánea:**
   Melenudos incluye [`scripts/maintenance/relocate-library.php`](../../scripts/maintenance/relocate-library.php), que reescribe las rutas y recalcula los hashes SHA-256 de ruta para las más de 10.000 pistas en un segundo, **conservando intactos todos los IDs, favoritos, listas de reproducción, valoraciones y reproducciones**:

   ```bash
   # Paso 1: Simulación previa (Dry Run) para verificar sin modificar nada:
   php scripts/maintenance/relocate-library.php --dry-run /Users/usuario/Music /media/musica

   # Paso 2: Ejecución definitiva:
   php scripts/maintenance/relocate-library.php /Users/usuario/Music /media/musica
   ```

3. **Ejecuta un escaneo incremental rápido para verificar:**
   ```bash
   php scripts/scanner/scan.php --incremental
   ```

---

## 6. Fase 5: Configuración de Nginx y PHP-FPM

Crea el archivo de configuración del virtual host en Nginx:

### En Ubuntu / Debian: `/etc/nginx/sites-available/melenudos`
```nginx
server {
    listen 80;
    server_name melenudos.local 192.168.1.100;
    root /var/www/melenudos/public;
    index index.php;

    client_max_body_size 64M;

    # Compresión gzip
    gzip on;
    gzip_types text/plain text/css application/json application/javascript text/xml application/xml;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    # Entrega acelerada de audio (Streaming 206 Partial Content protegido)
    location /internal/music/ {
        internal;
        alias /media/musica/; # Debe coincidir exactamente con LIBRARY_PATH
    }

    # Canal SSE para Playflow en vivo (Streaming de eventos sin buffering)
    location /playflow/ {
        try_files $uri /index.php?$query_string;
        proxy_buffering off;
        proxy_cache off;
        chunked_transfer_encoding off;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock; # Ajustar a tu versión de PHP
        fastcgi_read_timeout 300;
    }

    # Bloquear acceso a archivos ocultos (.env, .git)
    location ~ /\. {
        deny all;
    }
}
```

Habilita el sitio y reinicia los servicios:
```bash
sudo ln -s /etc/nginx/sites-available/melenudos /etc/nginx/sites-enabled/
sudo nginx -t
sudo systemctl restart php8.2-fpm nginx
```

---

## 7. Recuperación de la contraseña de administrador

Si olvidas la contraseña del usuario administrador o la cuenta queda bloqueada por intentos fallidos, Melenudos incorpora el script de rescate [`scripts/maintenance/reset-admin-password.php`](../../scripts/maintenance/reset-admin-password.php).

### Restablecimiento directo por CLI (Recomendado)
Desde la terminal del equipo servidor:

```bash
# Sintaxis: php scripts/maintenance/reset-admin-password.php <usuario_o_email> <nueva_contraseña>
php scripts/maintenance/reset-admin-password.php admin MiNuevaContrasenaSegura123!
```

O utilizando el correo:
```bash
php scripts/maintenance/reset-admin-password.php admin@example.com MiNuevaContrasenaSegura123!
```

**Acciones que ejecuta automáticamente:**
- Genera el hash criptográfico seguro (Argon2id).
- Actualiza la contraseña en MariaDB.
- Desbloquea la cuenta si quedó bloqueada (`locked_until = NULL`).
- Reinicia el contador de intentos fallidos a `0`.
- Asegura que la cuenta esté activa (`is_active = 1`) y verificada (`email_verified = 1`).

### Modo interactivo
Si no recuerdas el nombre de usuario exacto:
```bash
php scripts/maintenance/reset-admin-password.php
```
El script mostrará la lista de administradores disponibles y te solicitará interactivamente la nueva contraseña.

### Listado de administradores
Para consultar qué cuentas administradoras existen:
```bash
php scripts/maintenance/reset-admin-password.php --list
```

### One-liner directo de emergencia
Si por algún motivo no tienes acceso a los scripts, puedes ejecutar esta instrucción PHP de una sola línea:
```bash
php -r '
require "vendor/autoload.php";
$app = App\Core\Application::create(__DIR__);
$users = $app->container()->get(App\Repositories\UserRepository::class);
$auth = $app->container()->get(App\Services\AuthService::class);
$admin = $users->findByIdentifier("admin");
if ($admin) {
    $users->updatePassword($admin->id, $auth->hashPassword("MiNuevaClave123!"));
    $users->unlock($admin->id);
    echo "Contraseña restablecida con éxito.\n";
}
'
```

---

## 8. Recomendaciones para acceso seguro fuera de la red local

Para escuchar tu música en el móvil o portátil fuera de casa:

### Opción 1: Cloudflare Tunnel (Sin abrir puertos, SSL gratis, Recomendada)
Es la solución más moderna y segura. No requiere abrir ningún puerto en tu router, protege contra ataques DDoS y asigna automáticamente un certificado SSL HTTPS gratuito.

1. **Instalar el demonio `cloudflared`:**
   ```bash
   # En Debian / Ubuntu:
   curl -fsSL https://pkg.cloudflare.com/cloudflare-main.gpg | sudo tee /usr/share/keyrings/cloudflare-main.gpg >/dev/null
   echo 'deb [signed-by=/usr/share/keyrings/cloudflare-main.gpg] https://pkg.cloudflare.com/cloudflared jammy main' | sudo tee /etc/apt/sources.list.d/cloudflared.list
   sudo apt update && sudo apt install -y cloudflared
   ```
2. **Crear y vincular el túnel:**
   ```bash
   cloudflared tunnel login
   cloudflared tunnel create melenudos
   ```
3. **Configurar el enrutamiento local (`~/.cloudflared/config.yml`):**
   ```yaml
   tunnel: <TU_TUNNEL_ID>
   credentials-file: /etc/cloudflared/<TU_TUNNEL_ID>.json

   ingress:
     - hostname: musica.tu-dominio.com
       service: http://127.0.0.1:80
     - service: http_status:404
   ```
4. **Instalar e iniciar como servicio del sistema:**
   ```bash
   sudo cloudflared service install
   sudo systemctl start cloudflared
   ```
5. **Configurar `.env` en Melenudos:**
   ```dotenv
   APP_URL=https://musica.tu-dominio.com
   TRUSTED_PROXY=127.0.0.1
   ```

### Opción 2: Tailscale / WireGuard (VPN privada para familiares)
Ideal si solo tú y tus familiares de confianza vais a acceder y no deseas exponer nada a internet público:
1. Instala **Tailscale** en el servidor (`curl -fsSL https://tailscale.com/install.sh | sh`).
2. Instala la app de Tailscale en tu móvil y portátil.
3. Conéctate a Melenudos a través de la IP privada que te asigna Tailscale (ejemplo: `http://100.80.90.100`) desde cualquier lugar del mundo.

### Opción 3: Nginx + Certbot (Apertura de puertos y DDNS)
Si utilizas un servicio de DNS dinámico (DuckDNS, No-IP) o un dominio propio apuntando a tu router:
1. Abre los puertos **80** y **443** (TCP) en tu router dirigidos a la IP local del nuevo servidor.
2. Instala Certbot:
   ```bash
   sudo apt install -y certbot python3-certbot-nginx
   sudo certbot --nginx -d musica.tu-dominio.com
   ```
3. Certbot renovará automáticamente los certificados SSL cada 90 días.

---

## 9. Diagnóstico y resolución de problemas

### Verificación del entorno
Ejecuta el script de diagnóstico oficial en el nuevo equipo:
```bash
scripts/install/check-env.sh
```
Debe indicar **0 fallos y 0 avisos**.

### Comprobar suite de pruebas
```bash
vendor/bin/phpunit
```

### Problemas frecuentes y soluciones

| Síntoma | Causa común | Solución |
|---|---|---|
| **Error 502 Bad Gateway** | El socket de PHP-FPM no coincide en la configuración de Nginx | Comprueba con `ls /run/php/` el nombre exacto del socket (ej: `php8.2-fpm.sock`) y corrígelo en Nginx. |
| **Error 404 en las canciones al reproducir** | La ruta de la música en `LIBRARY_PATH` no coincide con la base de datos | Ejecuta `php scripts/maintenance/relocate-library.php /ruta_vieja /ruta_nueva`. |
| **Error de permisos al subir avatares o escanear** | El usuario del servidor web (`www-data`) no es propietario de `storage/` | Ejecuta `sudo chown -R www-data:www-data storage/ && sudo chmod -R 775 storage/`. |
| **Cuenta de administrador bloqueada** | Exceso de intentos de contraseña fallidos | Ejecuta `php scripts/maintenance/reset-admin-password.php admin NuevaClave123!`. |
| **Error de conexión a MariaDB** | Credenciales o puerto incorrectos en `.env` | Revisa `DB_USER`, `DB_PASS`, `DB_PORT` y `DB_NAME` en `.env`. |
