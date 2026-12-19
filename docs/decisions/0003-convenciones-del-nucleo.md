# ADR 0003 · Convenciones del núcleo (Fase 1)

- **Fecha:** 2026-11-05
- **Estado:** Aceptada (pendiente de validación junto con la Fase 1)

Decisiones tomadas al construir el núcleo. Cada una indica el motivo y cómo cambiarla.

## 1. Tiempo: todo en UTC; la zona horaria solo se aplica al mostrar

- PHP se fija en `UTC` al arrancar (`Application`), el pool PHP-FPM usa `date.timezone = UTC` y cada conexión a MariaDB ejecuta `time_zone = '+00:00'`.
- Las columnas `DATETIME`/`TIMESTAMP` guardan UTC. `APP_TIMEZONE` (`Europe/Madrid`) es solo la zona de **presentación** (`config('app.display_timezone')`).
- **Motivo:** evita errores por cambios de hora (DST), permite migrar de servidor/país sin reinterpretar datos, y simplifica las referencias temporales de Playflow (milisegundos Unix).

## 2. jQuery se sirve en local; Font Awesome desde CDN

- `public/assets/js/vendor/jquery-3.7.1.min.js` (descargado de code.jquery.com). Font Awesome Free 6.7.2 desde cdnjs con `integrity` (SRI) calculado sobre el fichero descargado el 2026-11-05 (confianza en el primer uso).
- **Motivo:** el requisito exige CDN solo para Font Awesome; jQuery local evita que la interfaz entera dependa de un tercero y permite una CSP `script-src 'self'` sin excepciones. Si el CDN falla, la interfaz sigue funcionando (los menús tienen texto además de icono).
- Para actualizar: sustituir el fichero, y para FA cambiar versión y recalcular el hash (`curl -s URL | openssl dgst -sha512 -binary | openssl base64 -A`).

## 3. Navegación interna parcial («pjax»)

- Los enlaces internos se piden por AJAX con `X-Melenudos-Partial: 1`; el servidor devuelve solo el contenido de la página (más `X-Page-Title`) y el cliente lo coloca en `#app-content`. El reproductor y la barra lateral están fuera de ese contenedor, así que **el audio no se interrumpe** (requisito de la sección 7).
- Redirecciones en modo parcial → `204` + `X-Melenudos-Location`. Errores → fragmento de error con su código HTTP.
- Las respuestas llevan `Vary: X-Melenudos-Partial` y `Cache-Control: private, no-cache` para que ninguna caché confunda fragmento y página completa.
- Los scripts de página no se ejecutan al insertarse: se inicializan con el evento `melenudos:pageload`.
- Los formularios se envían de forma normal (recarga completa).

## 4. CSP estricta sin código en línea

- `script-src 'self'`, `style-src 'self' cdnjs`, sin `unsafe-inline`: **prohibidos `<script>` y `style=""` en línea** en plantillas. Datos para JS → atributos `data-*` o endpoints JSON.
- Si se añade una fuente externa (p. ej. Gravatar en la fase 2) hay que ampliar `img-src` en `App\Core\SecurityHeaders`.
- Las cabeceras las pone la aplicación, no Nginx, para que sean idénticas en cualquier servidor.

## 5. Sesiones perezosas

- No se crea sesión (cookie ni fichero) en peticiones de solo lectura de visitantes sin cookie. La sesión se inicia al escribir, al validar CSRF o cuando una página pide el token. La meta `csrf-token` solo se emite si ya hay sesión.
- **Motivo:** evitar miles de ficheros de sesión por bots o monitorización. En la fase 2 las páginas con formulario (login) piden el token explícitamente.
- Expiración: 14 días de inactividad y 30 absolutos (`config/session.php`).

## 6. Migraciones solo hacia delante, con checksum

- `database/migrations/NNNN_descripcion.sql` (4 dígitos). Registro en `schema_migrations` con SHA-256. Editar una migración ya aplicada es un error; se crea una nueva.
- Sin migraciones «down»: la vuelta atrás es restaurar una copia de seguridad (se hace backup antes de migrar en producción). Motivo: el DDL de MariaDB no es transaccional; un «down» automático da falsa seguridad.
- Cada fase añade solo las tablas que necesita.

## 7. Rutas y API

- Páginas HTML con rutas en español (`/biblioteca`, `/albumes`); API JSON bajo `/api/…` (siempre responde JSON, también en errores).
- Controlador → solo orquesta. Servicio → lógica. Repositorio → único lugar con SQL. Modelo → objeto de valor inmutable.

## 8. Biblioteca por defecto: `~/Music`

- `LIBRARY_PATH` vacío = carpeta de música del usuario que ejecuta el servicio (macOS/Linux `~/Music`, Windows `%USERPROFILE%\Music`). Se admite `~/` y rutas absolutas.
- Consecuencias a tener presentes:
  - El escáner (fase 3) recorrerá `~/Music` **de forma recursiva** y solo tomará ficheros de audio por extensión; ignorará el resto (p. ej. las bibliotecas de Música.app/GarageBand), pero conviene definir en la fase 3 una lista de carpetas excluidas.
  - Nginx tiene `/internal/music/` apuntando a toda esa carpeta. Es una ruta `internal` (inaccesible desde fuera); **la aplicación solo podrá emitir `X-Accel-Redirect` para rutas que existan en la tabla `tracks`** (regla obligatoria en la fase 4), nunca para rutas recibidas del cliente.
