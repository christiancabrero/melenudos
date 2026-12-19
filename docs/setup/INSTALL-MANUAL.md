# Instalación manual del entorno (Fase 0) — macOS

Guía para montar **a mano** el entorno de Melenudos sin agente de IA. Es equivalente a ejecutar los scripts de `scripts/install/` (que automatizan estos mismos pasos).

> **Atajo:** si prefieres automatizarlo, desde la raíz del proyecto:
> ```bash
> scripts/install/01-install-deps-macos.sh
> scripts/install/02-configure.sh
> scripts/install/03-services.sh start
> scripts/install/04-database.sh
> scripts/install/check-env.sh
> ```

Probado en: macOS 26 (Apple Silicon M1), Homebrew 7.0.9, PHP 8.5, Nginx 1.31, MariaDB 13.0, FFmpeg 9.0, Composer 2.11. Todo corre como **tu usuario**, sin `sudo`.

---

## 0. Requisitos previos

- Un Mac con macOS y usuario administrador.
- Herramientas de línea de comandos de Xcode: `xcode-select --install`.
- Conexión a Internet (Homebrew, Composer, CDN de jQuery/Font Awesome en el navegador).

## 1. Instalar Homebrew

```bash
/bin/bash -c "$(curl -fsSL https://raw.githubusercontent.com/Homebrew/install/HEAD/install.sh)"
```
Al terminar, sigue las instrucciones «Next steps» que muestra el instalador para añadir `brew` al `PATH` (en Apple Silicon: `eval "$(/opt/homebrew/bin/brew shellenv)"` en `~/.zprofile`). Comprueba:
```bash
brew --version
```

## 2. Instalar paquetes

```bash
brew install php nginx mariadb ffmpeg composer
```

| Paquete | Aporta |
|---|---|
| `php` | Intérprete PHP 8.x **y** `php-fpm` |
| `nginx` | Servidor web / entrega de audio con `X-Accel-Redirect` |
| `mariadb` | Base de datos |
| `ffmpeg` | `ffmpeg` + `ffprobe` (transcodificación y validación) |
| `composer` | Gestor de dependencias PHP (solo para getID3 y autoload) |

Verifica las capacidades necesarias:
```bash
php -v
php -m | grep -E 'pdo_mysql|mbstring|gd|fileinfo|intl|openssl|sodium|curl|exif|zip'
php -r 'var_dump(PASSWORD_ARGON2ID);'          # debe mostrar "argon2id"
ffmpeg -hide_banner -encoders | grep -E 'libopus|libmp3lame| aac '
ffmpeg -hide_banner -decoders | grep -E 'wmav2|flac|vorbis|opus'
```
> Con los paquetes de Homebrew estas extensiones y códecs vienen incluidos. Si alguno falta, ver [TROUBLESHOOTING](TROUBLESHOOTING.md).

## 3. Obtener el proyecto y dependencias PHP

```bash
cd ~/Documents            # o donde quieras alojarlo
git clone <url-del-repo> melenudos     # o copia la carpeta
cd melenudos
composer install
```
Instala `james-heinrich/getid3` en `vendor/`.

## 4. Configuración local (`.env`)

```bash
cp .env.example .env
chmod 600 .env
openssl rand -hex 16        # copia el resultado en DB_PASS dentro de .env
```
Edita `.env` y revisa como mínimo:

| Variable | Qué poner |
|---|---|
| `DB_PASS` | La contraseña aleatoria del paso anterior (**solo letras y números**) |
| `LIBRARY_PATH` | Vacío = carpeta de música del usuario (`~/Music` en macOS/Linux, `%USERPROFILE%\Music` en Windows). O una ruta absoluta / `~/…`. Fuera del proyecto |
| `LISTEN_ADDR` | `127.0.0.1` (pruebas locales) o la IP privada del Mac si el proxy está en otra máquina |
| `TRUSTED_PROXY` | IP del proxy inverso (Ubuntu) en la red privada |
| `APP_URL` | URL pública final |

## 5. Carpetas de ejecución

```bash
mkdir -p storage/{cache,covers,transcodes,logs,sessions,avatars,run,backups}
chmod 700 storage/sessions
# La biblioteca (LIBRARY_PATH, por defecto ~/Music) debe existir; la app NUNCA escribe en ella
```

## 6. Configuración de Nginx, PHP-FPM y MariaDB

Los ficheros finales se generan desde plantillas en `config/templates/` sustituyendo `@@VARIABLE@@`. A mano:

1. Copia cada plantilla a `config/generated/…` y reemplaza los `@@…@@` por tus valores:

   | Plantilla | Destino final |
   |---|---|
   | `config/templates/nginx/nginx.conf.tpl` | `/opt/homebrew/etc/nginx/nginx.conf` |
   | `config/templates/nginx/melenudos.conf.tpl` | `config/generated/nginx/melenudos.conf` (incluido por el anterior) |
   | `config/templates/php-fpm/melenudos-web.conf.tpl` | `/opt/homebrew/etc/php/8.5/php-fpm.d/melenudos-web.conf` |
   | `config/templates/php-fpm/melenudos-sse.conf.tpl` | `/opt/homebrew/etc/php/8.5/php-fpm.d/melenudos-sse.conf` |
   | `config/templates/mariadb/melenudos.cnf.tpl` | `/opt/homebrew/etc/my.cnf.d/melenudos.cnf` |

   Variables: `PROJECT_ROOT` (ruta absoluta del proyecto), `BREW_PREFIX` (`brew --prefix`), `RUN_USER`/`RUN_GROUP` (`id -un`/`id -gn`), `LISTEN_ADDR`, `LISTEN_PORT`, `TRUSTED_PROXY`, `LIBRARY_PATH`, `STORAGE_PATH` (= `PROJECT_ROOT/storage`), `APP_TIMEZONE`.

2. Respalda el `nginx.conf` original antes de sustituirlo: `cp /opt/homebrew/etc/nginx/nginx.conf{,.orig}`.
3. Desactiva el pool PHP-FPM por defecto: `mv /opt/homebrew/etc/php/8.5/php-fpm.d/www.conf{,.disabled}`.
4. Valida:
   ```bash
   nginx -t
   /opt/homebrew/opt/php/sbin/php-fpm -t
   ```
> La versión `8.5` de las rutas cambia con la de PHP (`php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;'`).

## 7. Arrancar servicios (launchd vía Homebrew)

```bash
brew services start mariadb
brew services start php
brew services start nginx
brew services list
```
Crean LaunchAgents en `~/Library/LaunchAgents/` que arrancan al **iniciar sesión** el usuario.

> **Mac mini sin teclado/monitor:** activa el inicio de sesión automático (Ajustes del Sistema → Usuarios y grupos → Inicio de sesión automático) para que los servicios arranquen tras un reinicio. Es incompatible con FileVault: valora el compromiso (disco cifrado vs. recuperación automática tras un corte de luz). Activa también «Arrancar automáticamente tras un fallo de alimentación» en Ajustes → Energía.

## 8. Base de datos y usuario

```bash
mariadb <<'SQL'
CREATE DATABASE melenudos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'melenudos'@'localhost'  IDENTIFIED BY 'TU_DB_PASS';
CREATE USER 'melenudos'@'127.0.0.1'  IDENTIFIED BY 'TU_DB_PASS';
GRANT ALL PRIVILEGES ON melenudos.* TO 'melenudos'@'localhost';
GRANT ALL PRIVILEGES ON melenudos.* TO 'melenudos'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL
```
(En Homebrew, `mariadb` como tu usuario entra como administrador por socket sin contraseña.)

## 9. Tablas de la aplicación (migraciones) y pruebas

```bash
composer install                        # si no lo hiciste ya (incluye PHPUnit)
php scripts/install/migrate.php up      # aplica database/migrations/*.sql
php scripts/install/migrate.php status
composer test                           # requiere la BD melenudos_test (paso 8)
```
Para la BD de pruebas, en el paso 8 crea también `melenudos_test` y dale permisos al usuario (`CREATE DATABASE melenudos_test …; GRANT ALL ON melenudos_test.* TO 'melenudos'@…`). **Las pruebas solo funcionan contra una base cuyo nombre termina en `_test`.**

## 10. Verificación

```bash
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8080/   # → 200
curl -s http://127.0.0.1:8080/health                  # → {"status":"ok",...}
MYSQL_PWD='TU_DB_PASS' mariadb -h127.0.0.1 -umelenudos melenudos -e 'SELECT @@character_set_server, @@default_storage_engine'
lsof -nP -iTCP:3306 -sTCP:LISTEN                       # debe mostrar 127.0.0.1:3306, nunca *:3306
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8080/internal/music/x.mp3   # 404
```
O simplemente: `scripts/install/check-env.sh`.

## 11. Tareas programadas (launchd)

Backup diario de la BD:
```bash
scripts/install/launchd-install.sh install db-backup scripts/maintenance/backup-db.sh 86400
scripts/install/launchd-install.sh list
```
Manual (sin script): crear `~/Library/LaunchAgents/com.melenudos.db-backup.plist` a partir de `config/templates/launchd/job.plist.tpl` y cargarlo con
`launchctl bootstrap gui/$(id -u) ~/Library/LaunchAgents/com.melenudos.db-backup.plist`.

Los trabajos del escáner y de estadísticas se añadirán de la misma forma en las fases 3 y 5.

---

## Instalación en Linux (referencia)

Los scripts `01–04` son solo para macOS. En Debian/Ubuntu equivalen a:
```bash
sudo apt install nginx mariadb-server php-fpm php-mysql php-mbstring php-gd php-intl php-curl php-xml php-zip ffmpeg composer
```
y las plantillas se adaptan (`user`, rutas de sockets `/run/php/…`, `/etc/nginx/conf.d/`). Los servicios se gestionan con `systemctl`. No se ha probado todavía; el código de la aplicación no depende del SO.

## Instalación en Windows (referencia)

Fuera de alcance por ahora (ver [ADR 0002](../decisions/0002-sse-workers-y-scripting.md)). La aplicación evitará rutas dependientes del SO para que sea viable más adelante (Nginx + PHP para Windows + MariaDB; scripts en PowerShell).

## Migrar a otro Mac o a un servidor Linux (Ubuntu/Debian/Raspberry Pi)

Para migrar la plataforma completa a otro equipo (conservando usuarios, listas, valoraciones, favoritos, historial y salas), consulta la guía exhaustiva de la versión 1.0.0:

👉 **[`docs/setup/MIGRACION.md`](MIGRACION.md)**

Esta guía incluye el uso de los scripts automatizados:
- `scripts/maintenance/export-migration.sh` (empaquetado del bundle).
- `scripts/maintenance/import-migration.sh` (restauración y migración).
- `scripts/maintenance/relocate-library.php` (reubicación atómica de rutas de música en BD).
- `scripts/maintenance/reset-admin-password.php` (recuperación de contraseñas de admin).
