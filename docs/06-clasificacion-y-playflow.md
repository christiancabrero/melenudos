# Fase 5 y 6 — Clasificación Musical, Playflow y Consolidación v1.0.0

Este documento describe la arquitectura técnica y la implementación funcional de las **Fases 5, 6 y 7** de **Melenudos**, que completan los Módulos 6, 7 y 8 del proyecto hasta alcanzar la **Versión 1.0.0**.

---

## 1. Módulo 6 — Listas de Reproducción, Favoritos y Valoraciones

### 1.1 Listas de reproducción personalizadas (`playlists` y `playlist_tracks`)
La migración `database/migrations/0006_playlists_favorites_and_ratings.sql` introduce el soporte nativo para listas de reproducción:
- **Modelo de datos:**
  - `playlists`: `id`, `user_id`, `name`, `description`, `is_public`, `cover_path`, `track_count`, `total_duration`, marcas de tiempo.
  - `playlist_tracks`: `id`, `playlist_id`, `track_id`, `position`, `added_at`.
- **Creación flexible:**
  - Creación de listas vacías desde `/listas`.
  - Creación directa guardando la cola de reproducción actual mediante el botón **"Guardar como lista"** (disponible en la vista `/cola`, en el cajón desplegable del reproductor y en `/listas`).
- **Edición in-situ sobre el texto:**
  - En la vista individual de lista (`templates/pages/playlist.php`), el propietario puede hacer clic en el botón de lápiz para editar el título y la descripción directamente sobre el texto mostrado, sin modales ni recarga de página.
- **Portadas generadas automáticamente:**
  - Si no hay carátula personalizada, `Playlist::coverUrl()` compone automáticamente una miniatura cuadrante 2x2 a partir de las portadas de los 4 primeros álbumes contenidos en la lista.
- **Reordenación Drag & Drop:**
  - Las canciones de la lista se pueden reordenar arrastrando las filas desde el tirador numérico (`.js-playlist-track-row`), sincronizando el nuevo orden en base de datos vía `POST /listas/{id}/reordenar`.
- **Adición individual y masiva:**
  - Cualquier pista de la biblioteca, álbum, artista o cola dispone de la acción de carpeta con el más (`fa-folder-plus`) para añadirla a listas creadas.

### 1.2 Sistema de Favoritos ("Me gusta")
- Persistencia en la tabla `favorites (user_id, track_id, created_at)`.
- Indicadores interactivos de corazón (`fa-heart`) sincronizados en tiempo real entre:
  - Fichas de álbumes y artistas.
  - Vistas de biblioteca (Visual y Técnica).
  - Reproductor persistente inferior (`#player-like-btn`).
  - Cajón desplegable de cola y vista completa `/cola`.
- Vista dedicada en `/favoritos` con reproducción directa de canciones favoritas y filtrado.

### 1.3 Sistema de valoración con estrellas de 1 a 5 (`track_ratings`)
- Permite puntuar canciones de 1 a 5 estrellas con selector interactivo visual.
- Guarda la puntuación personal por usuario en `track_ratings` y actualiza la media global `avg_rating` en `tracks`.
- **Integración:**
  - Barra de reproducción inferior junto al selector de bitrate.
  - Cajón de cola desplegable (con comportamiento responsive: se oculta automáticamente si el panel mide menos de 500 px de ancho para evitar overflow).
  - Vista completa de la cola actual (`/cola`).
  - Tabla técnica Cog (`/canciones`).
- **Control administrativo:** Activable o desactivable globalmente desde los ajustes de administración (`ratings_enabled`).

---

## 2. Restricciones de Acceso, Invitaciones y Estadísticas de Usuario

La migración `database/migrations/0007_restrictions_invitations_and_stats.sql` implementa las políticas de control de acceso y analíticas:

### 2.1 Modos de restricción de acceso (`access_restriction_mode`)
Configurable desde **Administración (`/admin/usuarios`)**:
1. **`all` (Público libre):** Cualquier visitante anónimo puede navegar por la biblioteca y escuchar música sin restricciones.
2. **`auth_required` (Requiere autenticación):** Visitantes no autenticados ven la interfaz con avisos para iniciar sesión y el reproductor deshabilitado.
3. **`invitation_only` (Solo con invitación):** El registro público está deshabilitado y solo se permite crear cuentas a través de códigos de invitación válidos.
4. **`private` (Privado cerrado):** Acceso completamente restringido a usuarios registrados autorizados.

### 2.2 Enlaces y códigos de invitación (`invitation_links`)
- Los administradores pueden generar enlaces de invitación con:
  - Código único aleatorio seguro.
  - Límite de usos configurable (o uso ilimitado).
  - Fecha de caducidad opcional.
- **Trazabilidad:** El listado de usuarios de administración dispone de un apartado propio en el menú lateral y una columna dedicada que indica qué código de invitación utilizó cada usuario para unirse.

### 2.3 Panel de estadísticas globales y por usuario
- **Panel global (`/admin/estadisticas`):** Métricas de biblioteca, reproducciones totales, horas acumuladas, artistas y álbumes más escuchados.
- **Detalle individual por usuario (`/admin/estadisticas/usuarios/{id}`):**
  - Minutos escuchados diarios y mensuales.
  - Canciones, artistas y álbumes favoritos de ese usuario concreto.
  - Historial detallado con fecha y dispositivo.

### 2.4 Configuración de red y dominio
- Desde la sección de administración, los administradores pueden elegir el **puerto web** de la aplicación (omitiéndose automáticamente cuando se usa el puerto estándar 80 en producción) y designar el **nombre de dominio público** para migraciones o accesos remotos.

---

## 3. Módulo 8 — Playflow: Escucha Compartida en Tiempo Real y Chat

Las migraciones `database/migrations/0008_playflow.sql` y `database/migrations/0009_playflow_chat.sql` implementan la arquitectura de sincronización en vivo:

### 3.1 Arquitectura de sincronización SSE y reloj de baja latencia
- **Canal Server-Sent Events continuo (`GET /playflow/{token}/sse`):**
  - Transmite eventos en tiempo real (`play`, `pause`, `seek`, `track_change`, `queue_change`, `chat_message`, `session_closed`, `member_joined`).
  - Ventana PHP de 25 segundos para liberación regular de workers de PHP-FPM con reconexión transparente (`retry: 1500`) según el ADR 0002.
  - Desactivación de compresión y buffering en Nginx (`X-Accel-Buffering: no`).
- **Calibración de reloj:**
  - El cliente calcula el offset temporal mediante `GET /api/time` midiendo el tiempo de ida y vuelta (RTT).
  - Cada evento SSE transporta la marca de tiempo del servidor en milisegundos (`server_time_ms`).
- **Ajuste suave de deriva (Drift Adjustment):**
  - Si la diferencia entre el audio local y el anfitrión es pequeña (80–500 ms), el reproductor acelera suavemente a 1.03× o desacelera a 0.97× sin cortes audibles. Si supera 500 ms, realiza un seek instantáneo.

### 3.2 Salas de escucha compartida
- **Separación en dos apartados (`/playflow`):**
  1. **Mis salas:** Muestra las salas creadas por el usuario actual, indicando si están en vivo o en pausa, con contador de oyentes y botones para finalizar o eliminar la sala.
  2. **Salas de la comunidad activas:** Lista las salas iniciadas por otros usuarios, indicando el anfitrión DJ y permitiendo unirse o consultarlas.
- **Contador de oyentes activos en tiempo real:**
  - Cada tarjeta de sala muestra la insignia `<span class="playflow-listeners-badge"><i class="fa-solid fa-users"></i> X oyentes</span>` computando las presencias de los últimos 120 segundos.
- **Acciones y botones de sala:**
  - Finalización de sala (`POST /playflow/{token}/cerrar`) y eliminación definitiva (`POST /playflow/{token}/eliminar`) protegidas con token CSRF y confirmación.

### 3.3 Cola de reproducción compartida completa
- En la sala en vivo (`/playflow/{token}`), la cola compartida cuenta con una tabla de datos completa (`#playflow-queue-table`) con carátulas, título, artista, álbum, formato, kHz, bitrate y duración.
- **Reordenación Drag & Drop:** El anfitrión DJ puede arrastrar cualquier pista desde el tirador numérico (`.js-playflow-row-reorder`) para cambiar el orden de la sesión compartida, emitiendo en tiempo real el evento SSE `queue_change` al resto de oyentes.
- **Control DJ:** El anfitrión puede transmitir cualquier canción de la cola o eliminar pistas individualmente.

### 3.4 Chat de usuarios en vivo
- Integrado en la columna derecha de la sala bajo el módulo "¿Cómo funciona?".
- Historial interactivo con burbujas de mensaje diferenciando los mensajes propios, avatar, nombre y hora de envío (`HH:mm`), con autoscroll hacia el último mensaje.
- **Control administrativo:** Función activable o desactivable globalmente desde la administración (`playflow_chat_enabled`).

### 3.5 Modo consulta para visitantes no autenticados
- Los usuarios sin sesión iniciada pueden entrar a cualquier sala en **modo consulta**: pueden ver la canción en emisión, la cola compartida y el chat en tiempo real sin que el audio de su navegador sea secuestrado.
- La creación de salas, emisión DJ y envío de mensajes de chat están reservados a usuarios registrados.

### 3.6 Integración con el reproductor inferior y listas
- Botón directo de Playflow en la barra inferior de reproducción (`#player-playflow`), con iluminación `.is-active` cuando se está en una sala.
- Acción de Playflow en tarjetas de listas de reproducción para transmitir listas completas a la sala.
- Botones en la vista detallada de la cola y en el cajón modal para añadir pistas individuales o la cola entera a Playflow.

---

## 4. Consolidación y Mantenimiento (Versión 1.0.0)

Para la versión final 1.0.0, Melenudos incorpora herramientas CLI especializadas:
- **Exportación de migración (`scripts/maintenance/export-migration.sh`):** Empaqueta la BD completa, `.env`, avatares y carátulas en un solo `.tar.gz`.
- **Importación de migración (`scripts/maintenance/import-migration.sh`):** Restaura todo el entorno en un equipo nuevo con un único comando.
- **Reubicación de biblioteca (`scripts/maintenance/relocate-library.php`):** Actualiza las rutas de más de 10.000 canciones en la base de datos conservando IDs y estadísticas.
- **Recuperación de contraseña (`scripts/maintenance/reset-admin-password.php`):** Permite cambiar o recuperar contraseñas de administradores desde la terminal y desbloquear cuentas.
- **Guía de migración completa:** Documentada paso a paso en [`docs/setup/MIGRACION.md`](setup/MIGRACION.md).
