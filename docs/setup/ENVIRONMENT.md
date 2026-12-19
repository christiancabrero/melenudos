# Entorno detectado y verificado (Fase 0)

Fecha de verificación: 2026-11-04 · Comando: `scripts/install/check-env.sh`

## Hardware y sistema

| Elemento | Valor |
|---|---|
| Equipo | Mac mini M1 (arm64), 16 GB RAM |
| SO | macOS 26.5.1 |
| Disco | 926 GiB totales, **~190–205 GB libres** (antes ~33 GB; liberados por el usuario) |
| Red | Ethernet, fibra 1 Gbit |
| Usuario de ejecución | `<usuario-local>` (todos los servicios corren sin root como usuario estándar) |

## Software instalado (Homebrew 7.0.9, prefijo `/opt/homebrew`)

| Componente | Versión | Notas |
|---|---|---|
| PHP | 8.5.12 (NTS) | OPcache, Argon2id, sodium, pdo_mysql, gd, intl, mbstring, exif, zip |
| Nginx | 1.31.8 | |
| MariaDB | 13.0.2 | utf8mb4 / `utf8mb4_unicode_ci` / InnoDB |
| FFmpeg / FFprobe | 9.0.2 | encoders: libopus, libmp3lame, aac · decoders: flac, mp3, aac, vorbis, opus, **wmav2/wmapro/wmalossless** |
| Composer | 2.11.1 | |
| getID3 | 1.9.28 | vía Composer |

**Notas**
- No hay encoder `libvorbis` en este FFmpeg: no es necesario (la salida transcodificada será Opus, MP3 o AAC).
- WMA se puede **decodificar** (y por tanto transcodificar) con FFmpeg.
- TagLib no se instala (ver `research/getid3-vs-ffprobe.md`).
- APCu no está instalado (no se necesita: el estado de Playflow va en MariaDB).

## Servicios (LaunchAgents de usuario, `brew services`)

| Servicio | Escucha |
|---|---|
| MariaDB | `127.0.0.1:3306` (solo local, `bind-address`) |
| PHP-FPM pool `melenudos-web` | socket `/opt/homebrew/var/run/melenudos-web.sock` (max 12 workers) |
| PHP-FPM pool `melenudos-sse` | socket `/opt/homebrew/var/run/melenudos-sse.sock` (max 20 workers) |
| Nginx | `127.0.0.1:8080` (HTTP; el TLS lo termina el proxy Ubuntu) |

## Pruebas funcionales realizadas

| Prueba | Resultado |
|---|---|
| `nginx -t`, `php-fpm -t` | ✔ |
| Nginx → PHP-FPM (pool web) | ✔ |
| `X-Accel-Redirect` a fichero de la biblioteca (`~/Music/…`) | ✔ `200`, tamaño completo |
| Petición `Range: bytes=1000-1999` vía `X-Accel-Redirect` | ✔ `206 Partial Content`, `Content-Range: bytes 1000-1999/481114` |
| Acceso directo a `/internal/music/…` | ✔ `404` |
| SSE por el pool dedicado, sin buffering | ✔ primer byte a 1,5 ms; eventos escalonados 1 s |
| Acceso a `.env`, `composer.json`, `/app/`, `/config/`, `/storage/` desde HTTP | ✔ no se sirven ficheros |
| MariaDB solo en `127.0.0.1` | ✔ |
| Usuario de la app conecta con utf8mb4/InnoDB | ✔ |
| Backup de BD (`backup-db.sh`) | ✔ |
| Tarea launchd programada ejecutándose (`com.melenudos.db-backup`) | ✔ `last exit code = 0` |
| macOS (TCC) permite a servicios launchd leer `~/Documents` y `~/Music` | ✔ sin conceder Acceso total al disco |

Las pruebas de `X-Accel-Redirect` y SSE usaron un script temporal y un MP3 sintético (seno 440 Hz) creado por FFmpeg, ambos **eliminados** después. No se tocó ningún archivo musical real.

## No verificado todavía (pendiente de fases posteriores)

- Funcionamiento detrás del proxy Ubuntu (HTTPS, cabeceras `X-Forwarded-*`, buffering de SSE y Range). Ver [PROXY-UBUNTU.md](PROXY-UBUNTU.md).
- Agotamiento del pool SSE bajo carga (Fase 7).
- Rendimiento real de getID3 sobre la biblioteca (benchmark en Fase 3).
- Arranque automático tras reinicio sin sesión iniciada (requiere inicio de sesión automático; ver INSTALL-MANUAL §7).

## Actualización (fase 1)

- Biblioteca por defecto: `~/Music` (`LIBRARY_PATH` vacío).
- Zona horaria interna de PHP y MariaDB: UTC (ADR 0003).

## Actualización (Versión 1.0.0)

- **Biblioteca indexada:** 10.801 pistas reales en `~/Music` (8.678 originales + 2.123 añadidas).
- **Esquema de datos:** 9 migraciones de base de datos aplicadas exitosamente (`0001` a `0009`).
- **Pruebas automatizadas:** 133 pruebas y 763 aserciones en PHPUnit ejecutadas con 100% de éxito (`composer test`).
- **Mantenimiento y migración:** Scripts CLI en `scripts/maintenance/` para exportación, importación, reubicación de rutas y recuperación de credenciales administrativas. Guía completa en [`docs/setup/MIGRACION.md`](MIGRACION.md).
- Base de datos de pruebas `melenudos_test`; PHPUnit 13.4 como dependencia de desarrollo.
- Pools PHP-FPM: `date.timezone = UTC`.
