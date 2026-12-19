# Resolución de problemas (Fase 0)

## `brew services` dice `error` o el servicio no arranca
```bash
brew services list
tail -n 50 storage/logs/nginx-error.log
tail -n 50 storage/logs/php-web-error.log
tail -n 50 /opt/homebrew/var/mysql/*.err
```
Valida la configuración antes de reiniciar: `nginx -t` y `/opt/homebrew/opt/php/sbin/php-fpm -t`.

## 502 Bad Gateway
Nginx no alcanza PHP-FPM. Comprueba que existen los sockets:
```bash
ls -l /opt/homebrew/var/run/melenudos-*.sock
```
Si no existen: `brew services restart php` y revisa `php-fpm -t` (un error en cualquier fichero de `php-fpm.d/` impide arrancar).

## 504 en SSE o cortes a los ~60 s
Debe cumplirse: `SSE_MAX_DURATION` (25) < `fastcgi_read_timeout` (60) ≤ `request_terminate_timeout` (60). Si hay proxy delante, su `proxy_read_timeout` también debe ser mayor.

## El pool SSE se agota (todos los workers ocupados)
Síntoma: `WARNING: [pool melenudos-sse] server reached pm.max_children` en el log de PHP-FPM. Ver ADR 0002. Subir `pm.max_children` en `config/templates/php-fpm/melenudos-sse.conf.tpl`, regenerar con `scripts/install/02-configure.sh` y `brew services restart php`.

## «Operation not permitted» al leer la biblioteca
macOS protege Documentos, Escritorio, Descargas y Música (TCC). En las pruebas de la Fase 0 los servicios pudieron leer `~/Documents` y `~/Music` sin ajustes. Si en otro equipo/versión falla: Ajustes del Sistema → Privacidad y seguridad → **Acceso total al disco** → añadir `/opt/homebrew/bin/nginx` y `/opt/homebrew/opt/php/sbin/php-fpm`, o mover la biblioteca a un volumen externo (`/Volumes/…`) o a una ruta fuera de las carpetas protegidas.

## `WARNING: option --ssl-verify-server-cert is disabled…` al usar `mariadb`
Aviso del cliente MariaDB 13 al conectar por TCP a `127.0.0.1` sin TLS. Es inofensivo en una conexión local; los scripts lo toleran.

## Falta una extensión PHP / un códec de FFmpeg
Reinstala desde Homebrew (`brew reinstall php ffmpeg`) y relanza `scripts/install/check-env.sh`. Si es un códec que Homebrew no incluye, **no** instales tap alternativos sin documentarlo.

## `02-configure.sh` ha modificado ficheros de Homebrew
Solo toca (con copia `.melenudos-orig`/`.melenudos-disabled`): `etc/nginx/nginx.conf`, `etc/php/X.Y/php-fpm.d/www.conf` y añade enlaces `melenudos-*.conf`. Para revertir:
```bash
brew services stop nginx php
mv /opt/homebrew/etc/nginx/nginx.conf.melenudos-orig /opt/homebrew/etc/nginx/nginx.conf
mv /opt/homebrew/etc/php/*/php-fpm.d/www.conf.melenudos-disabled /opt/homebrew/etc/php/*/php-fpm.d/www.conf
rm /opt/homebrew/etc/php/*/php-fpm.d/melenudos-*.conf /opt/homebrew/etc/my.cnf.d/melenudos.cnf
```

## Un `brew upgrade php` cambia de versión menor (8.5 → 8.6)
Las rutas de `etc/php/8.5/` cambian. Vuelve a ejecutar `scripts/install/02-configure.sh` (detecta la versión) y `03-services.sh restart`.

## Recuperación de contraseña de administrador perdida o bloqueada
Si has olvidado la contraseña del administrador o la cuenta ha quedado temporalmente bloqueada por exceso de intentos fallidos:
```bash
# Ver lista de usuarios administradores:
php scripts/maintenance/reset-admin-password.php --list

# Restablecer contraseña y desbloquear cuenta:
php scripts/maintenance/reset-admin-password.php --user admin --password "TuNuevaContraseña"
```
Más detalles en [`docs/setup/MIGRACION.md`](MIGRACION.md#7-recuperación-de-la-contraseña-de-administrador).

## Rutas de la biblioteca musical cambiadas tras mover archivos
Si has movido tu biblioteca musical o la has migrado a otro disco/ruta:
```bash
# Previsualizar cambios sin modificar nada:
php scripts/maintenance/relocate-library.php --old "/ruta/antigua" --new "/ruta/nueva" --dry-run

# Aplicar reubicación atómica en BD:
php scripts/maintenance/relocate-library.php --old "/ruta/antigua" --new "/ruta/nueva"
```

## Reiniciar desde cero la base de datos (¡borra todos los datos!)
```bash
mariadb -e 'DROP DATABASE melenudos'
scripts/install/04-database.sh
```
