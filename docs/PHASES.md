# Plan por fases e informes

No se avanza a la siguiente fase hasta que la anterior esté **probada y validada** por el responsable del proyecto.

| Fase | Estado |
|---|---|
| 0 · Preparación técnica | ✅ Completada y validada (2026-11-05) |
| 1 · Núcleo de aplicación | ✅ Completada y validada (2026-11-05) |
| 2 · Usuarios | ✅ Completada y validada (2026-11-05) |
| 3 · Biblioteca y escáner | ✅ Completada y validada (2026-11-05) |
| 4 · Reproductor y streaming | ✅ Completada y validada (2026-11-05) |
| 5 · Clasificación musical | ✅ Completada y validada (2026-11-06) |
| 6 · Playflow | ✅ Completada y validada (2026-11-06) |
| 7 · Consolidación y Migración | ✅ Completada · Versión 1.0.0 (2026-11-06) |

Dependencias: 0 → 1 → 2 → 3 → 4 → (5 ∥ 6) → 7. Detalle en [`01-analisis-tecnico.md`](01-analisis-tecnico.md) §10.

---

# Fase 7 · Informe (Consolidación, Mantenimiento, Migración y v1.0.0)

Entregable: **Consolidación completa del sistema en la Versión 1.0.0, conjunto de herramientas CLI de mantenimiento y migración instantánea, restablecimiento y recuperación de credenciales administrativas, y documentación técnica exhaustiva**. Detalle técnico en [`setup/MIGRACION.md`](setup/MIGRACION.md) y [`06-clasificacion-y-playflow.md`](06-clasificacion-y-playflow.md).

## Archivos creados

- **Scripts CLI de mantenimiento y migración (`scripts/maintenance/`):**
  - `export-migration.sh`: Empaquetado completo automatizado de MariaDB (`melenudos_db.sql`), configuración de entorno (`.env`), avatares (`storage/avatars/`) y portadas oficiales de artistas (`storage/covers/artists/`) en un único archivo comprimido `tar.gz`.
  - `import-migration.sh`: Extracción, verificación de dependencias de sistema, importación transaccional en MariaDB, restauración de medios y ejecución de migraciones en el equipo destino.
  - `relocate-library.php`: Reubicación atómica de rutas de biblioteca con recálculo masivo de hashes de ruta SHA-256 (probado con 10.801 pistas en 1 s), modo `--dry-run` de previsualización y preservación total de IDs de pistas, listas de reproducción, favoritos, historial y valoraciones.
  - `reset-admin-password.php`: Restablecimiento directo de contraseñas de administrador con Argon2id, listado de cuentas administradoras (`--list`), modo interactivo, reseteo de intentos fallidos y desbloqueo de cuentas.
- **Documentación:**
  - `docs/setup/MIGRACION.md`: Guía paso a paso exhaustiva para migración a Linux (Ubuntu/Debian/Raspberry Pi) o macOS, reubicación de rutas, recuperación de administrador y túneles seguros (Cloudflare Tunnel, Tailscale, Nginx + Certbot).
  - `docs/06-clasificacion-y-playflow.md`: Documentación técnica consolidada de las fases 5, 6 y 7.

## Archivos modificados y optimizados

- `templates/pages/playflow-room.php`: Corrección de propiedades de carátulas y nombres de artistas/álbumes en la vista de sala.
- `database/migrations/0009_playflow_chat.sql`: Ajuste de esquema para coexistencia limpia con `SettingsService::DEFAULTS`.
- `README.md`, `docs/README.md`, `docs/PHASES.md`: Actualización integral a v1.0.0.

## Pruebas realizadas

| Prueba | Resultado |
|---|---|
| `scripts/maintenance/export-migration.sh` | ✅ Paquete de respaldo generado con éxito (9,9 MB conteniendo volcado MariaDB, `.env` y medios) |
| `scripts/maintenance/relocate-library.php` | ✅ Verificado con `--dry-run` sobre 10.801 pistas reales en 1,02 s sin inconsistencias |
| `scripts/maintenance/reset-admin-password.php` | ✅ Listado de administradores (`--list`) y verificación de hashing Argon2id |
| `composer lint` | ✅ Sin errores de sintaxis en todo el código PHP del proyecto |
| `composer test` | ✅ **133 pruebas, 763 aserciones** (0 fallos, 0 avisos, suite al 100%) |

---

# Fase 6 · Informe (Playflow: Escucha compartida en tiempo real y chat)

Entregable: **Sincronización multiusuario en tiempo real mediante Server-Sent Events (SSE), anfitrión DJ, calibración de reloj RTT, ajuste suave de deriva (drift correction), cola de reproducción compartida reordenable mediante Drag & Drop, chat de usuarios en vivo en la sala, modo consulta para invitados e integración en la barra de reproducción inferior y listas**. Detalle técnico en [`06-clasificacion-y-playflow.md`](06-clasificacion-y-playflow.md).

## Archivos creados

- **Base de datos:** `database/migrations/0008_playflow.sql`, `database/migrations/0009_playflow_chat.sql`.
- **Modelos (`app/Models/`):** `PlayflowRoom.php`, `PlayflowMember.php`, `PlayflowQueueItem.php`, `PlayflowMessage.php`.
- **Repositorios (`app/Repositories/`):** `PlayflowRepository.php`.
- **Servicios:** `app/Services/PlayflowService.php`.
- **Controladores:** `app/Controllers/PlayflowController.php`.
- **Plantillas (`templates/`):** `pages/playflow.php`, `pages/playflow-room.php`.
- **Activos frontend (`public/assets/`):** `js/playflow.js`, `css/playflow.css`.
- **Pruebas (`tests/`):** `Integration/PlayflowTest.php`.

## Archivos modificados

- `config/routes.php`: Rutas de creación, visualización, estado SSE, chat, cierre, eliminación y comandos DJ de Playflow.
- `app/Controllers/PlayerController.php`: Sincronización de cola de reproducción y acciones Playflow.
- `templates/components/player-bar.php`: Botón directo Playflow con indicador de sala activa.
- `templates/components/sidebar.php`: Enlace de navegación directo a Playflow.
- `templates/pages/playlists.php` y `templates/pages/playlist.php`: Acciones directas de envío a sala Playflow.
- `public/assets/js/player.js`: Conexión de audio en modo seguidor con corrección suave de derivas de reloj.

## Cambios en la base de datos (migraciones `0008` y `0009`)

| Tabla | Propósito |
|---|---|
| `playflow_rooms` | Salas de reproducción compartida (`token` UK, `host_user_id`, `name`, `status`, `current_track_id`, `is_playing`, `position_ms`, `server_time_ms`, fechas UTC) |
| `playflow_members` | Miembros activos u oyentes en la sala (`room_id`, `user_id`, `joined_at`, `last_seen_at`) |
| `playflow_queue` | Cola de reproducción compartida (`room_id`, `track_id`, `position`, `added_by`, `added_at`) |
| `playflow_messages` | Mensajes de chat en vivo dentro de la sala (`room_id`, `user_id`, `message`, `created_at`) |

## Pruebas realizadas

| Prueba | Resultado |
|---|---|
| Handshake SSE y reloj RTT | ✅ Calibración precisa con milisegundos de servidor y reconexión transparente a los 25 s |
| Sincronización DJ | ✅ Emisión y recepción de eventos `play`, `pause`, `seek`, `track_change` y `queue_change` |
| Reordenación Drag & Drop | ✅ Reorganización fluida de la cola compartida transmitida a todos los oyentes |
| Chat multiusuario en sala | ✅ Envío en vivo, persistencia en BD, formato con burbujas y scroll automático |
| Modo consulta | ✅ Visitantes no autenticados pueden consultar salas y chat sin secuestro de su audio local |
| `composer test` | ✅ Pruebas de integración de Playflow (`PlayflowTest`) superadas al 100% |

---

# Fase 5 · Informe (Clasificación musical: Listas, valoraciones, favoritos y restricciones)

Entregable: **Listas de reproducción personalizadas con carátulas automáticas 2x2 y reordenación Drag & Drop, sistema de favoritos ("Me gusta"), valoraciones de 1 a 5 estrellas integradas en reproductor y tablas, control de acceso multinivel (público, autenticado, invitaciones, privado), enlaces de invitación y estadísticas detalladas de escucha**. Detalle técnico en [`06-clasificacion-y-playflow.md`](06-clasificacion-y-playflow.md).

## Archivos creados

- **Base de datos:** `database/migrations/0006_playlists_favorites_and_ratings.sql`, `database/migrations/0007_restrictions_invitations_and_stats.sql`.
- **Modelos (`app/Models/`):** `Playlist.php`, `PlaylistItem.php`, `InvitationLink.php`.
- **Repositorios (`app/Repositories/`):** `PlaylistRepository.php`, `FavoriteRepository.php`, `RatingRepository.php`, `InvitationRepository.php`, `StatsRepository.php`.
- **Servicios:** `app/Services/PlaylistService.php`, `app/Services/FavoriteService.php`, `app/Services/RatingService.php`, `app/Services/InvitationService.php`, `app/Services/StatsService.php`.
- **Controladores:** `app/Controllers/PlaylistController.php`, `app/Controllers/FavoriteController.php`, `app/Controllers/RatingController.php`, `app/Controllers/InvitationController.php`, `app/Controllers/StatsController.php`.
- **Plantillas (`templates/`):** `pages/playlists.php`, `pages/playlist.php`, `pages/favorites.php`, `pages/queue.php`, `pages/admin/stats.php`, `pages/admin/user-stats.php`, `pages/admin/invitations.php`.
- **Activos frontend (`public/assets/`):** `js/playlists.js`, `js/ratings.js`, `js/favorites.js`, `css/playlists.css`.
- **Pruebas (`tests/`):** `Integration/PlaylistAndClassificationTest.php`, `Integration/StatsAndInvitationTest.php`.

## Archivos modificados

- `templates/components/player-bar.php`: Selector interactivo de valoración por estrellas (1 a 5) y botón Me Gusta persistente.
- `templates/components/sidebar.php`: Enlaces separados para Biblioteca, Listas de reproducción y Cola actual.
- `templates/pages/queue.php`: Vista detallada de la cola con portadas, formatos, valoración, play/pausa sincronizado y reordenación.
- `templates/pages/library.php` y `templates/pages/artist.php`: Integración de filtros por género y formato combinables, y botón de ver todos contextualizado.

## Cambios en la base de datos (migraciones `0006` y `0007`)

| Tabla | Propósito |
|---|---|
| `playlists` | Listas de reproducción (`user_id`, `name`, `description`, `is_public`, `cover_path`, `track_count`, `total_duration`) |
| `playlist_tracks` | Pistas asociadas a la lista con posición ordinal (`playlist_id`, `track_id`, `position`, `added_at`) |
| `favorites` | Canciones favoritas marcadas por usuario (`user_id`, `track_id`, `created_at`) |
| `track_ratings` | Puntuaciones individuales de 1 a 5 estrellas (`user_id`, `track_id`, `rating`, `created_at`, `updated_at`) |
| `invitation_links` | Códigos de invitación (`code` UK, `created_by`, `max_uses`, `used_count`, `expires_at`, `is_active`) |

## Pruebas realizadas

| Prueba | Resultado |
|---|---|
| Listas y reordenación | ✅ Creación, edición in-situ del título/descripción, Drag & Drop de pistas y carátulas 2x2 automáticas |
| Guardar cola como lista | ✅ Creación de listas a partir de colas activas en un clic |
| Valoraciones 1 a 5 estrellas | ✅ Puntuación interactiva reflejada al instante en reproductor, cola y BD, con cálculo de `avg_rating` |
| Restricciones de acceso | ✅ Modos `all`, `auth_required`, `invitation_only` y `private` verificados |
| Estadísticas de escucha | ✅ Agregaciones diarias y mensuales por usuario, horas acumuladas y rankings |
| `composer test` | ✅ Pruebas de integración de clasificación e invitaciones pasando al 100% |

---

# Fase 4 · Informe (incluye mejoras previas solicitadas)

Entregable: **reproductor musical HTML5 Audio operativo, colas independientes por usuario y dispositivo, streaming `206 Partial Content`, transcodificación FFmpeg bajo demanda y 9 mejoras de biblioteca/personalización**. Detalle técnico en [`05-reproductor-y-streaming.md`](05-reproductor-y-streaming.md).

## Archivos creados

- **Base de datos:** `database/migrations/0004_preferences_artist_covers_and_player.sql`.
- **Configuración:** `config/streaming.php`.
- **Repositorios y servicios:** `app/Repositories/PlaybackRepository.php`, `app/Services/{StreamingService,TranscodeService}.php`.
- **Controladores (`app/Controllers/`):** `PlayerController.php`, `StreamController.php`.
- **Plantillas (`templates/`):** `components/directory-explorer.php`.
- **Scripts CLI:** `scripts/scanner/fetch-artist-images.php` (descargó 127 fotos oficiales de artistas en `storage/covers/artists/`).
- **Activos frontend (`public/assets/`):** `js/player.js`.
- **Pruebas (`tests/`):** `Integration/PlayerAndStreamingTest.php`.
- **Documentación:** `docs/05-reproductor-y-streaming.md`.

## Archivos modificados

- `app/Core/{PageRenderer,Response}.php`
- `app/Controllers/{AdminController,ArtistController,LibraryController}.php`
- `app/Models/{Artist,UserPreferences}.php`
- `app/Repositories/{ArtistRepository,TrackRepository,UserRepository}.php`
- `app/Services/{CoverService,ScannerService,SettingsService,UserService}.php`
- `config/routes.php`
- `templates/layouts/main.php`, `templates/components/{album-card,artist-card,pagination,player-bar,sidebar,technical-table}.php`, `templates/pages/{album,artist,library,profile}.php`, `templates/pages/admin/users.php`
- `public/assets/css/{app,library,player}.css`, `public/assets/js/{library,router,utils}.js`
- `docs/{README,PHASES}.md`

## Cambios en la base de datos (migración `0004`)

| Tabla | Propósito |
|---|---|
| `user_preferences` | Añadidas columnas `font_scale` (`small`, `normal`, `large`, `xlarge`), `accent_color` (`orange`, `emerald`, `blue`, `violet`, `rose`, `amber`, `cyan`), `pagination_mode` (`pages`, `infinite`) y vistas `dir_visual` / `dir_technical` en `default_view` |
| `artists` | Añadida columna `fallback_cover_path` (portada del álbum más popular > más antiguo > orden alfabético) |
| `playback_sessions` | Sesiones de reproducción y cola persistentes por `(user_id, device_id)` |
| `playback_history` | Historial de reproducciones por usuario, pista y dispositivo |
| `transcode_cache` | Registro de transcodificaciones bajo demanda (`track_id`, `format`, `bitrate`, `cache_path`, `file_size`, `last_accessed_at`) |

## Pruebas realizadas

| Prueba | Resultado |
|---|---|
| `composer lint` | ✅ Sin errores de sintaxis en todo el código PHP |
| `composer test` | ✅ **113 pruebas, 589 aserciones** (0 fallos, 0 avisos, 0 deprecaciones) |
| Imágenes de artistas (`~/Music`) | ✅ **127 fotos oficiales** descargadas en `storage/covers/artists/` + **176/193 artistas** con `fallback_cover_path` (álbum más popular > más antiguo > alfabético) |
| Streaming y transcodificación | ✅ `200 OK`, `206 Partial Content` (`Range: bytes=0-511`), `416` en rango fuera de límites y transcodificación FFmpeg FLAC → MP3 128 kbps con caché |

---

# Fase 3 · Informe

Entregable: **biblioteca musical centralizada y escáner en producción** → se han indexado **8.678 pistas reales** de `~/Music` en **59,91 s** (y **0,57 s** en escaneo incremental posterior), con detección de duplicados y archivos dañados, extracción de portadas a caché, conmutador entre **Vista Visual (Spotify)** y **Vista Técnica (Cog)** con 21 columnas configurables, filtrado multinivel, ordenación ASC/DESC e inspector modal de metadatos. Detalle técnico en [`04-biblioteca-y-escaner.md`](04-biblioteca-y-escaner.md).

## Archivos creados

- **Base de datos:** `database/migrations/0003_create_library_tables.sql`.
- **Configuración:** `config/library.php`.
- **Modelos (`app/Models/`):** `Track.php`, `Artist.php`, `Album.php`, `Genre.php`, `LibraryRoot.php`, `ScanJob.php`.
- **Repositorios (`app/Repositories/`):** `ArtistRepository.php`, `AlbumRepository.php`, `GenreRepository.php`, `TrackRepository.php`, `ScanRepository.php`.
- **Servicios y utilidades:** `app/Services/{CoverService,MetadataService,ScannerService}.php`, `app/Helpers/{HashHelper,FormatHelper}.php`.
- **Controladores (`app/Controllers/`):** `LibraryController.php`, `AlbumController.php`, `ArtistController.php`, `GenreController.php`.
- **Scripts CLI y programación (`scripts/`):** `scanner/{scan.php,scan-status.php,run-scheduled-scan.sh}`, `maintenance/verify-library.php`.
- **Plantillas (`templates/`):** `components/{album-card,artist-card,pagination,technical-table,track-info-modal}.php`, `pages/{library,tracks,albums,album,artists,artist,genres}.php`.
- **Activos frontend (`public/assets/`):** `css/library.css`, `js/library.js`.
- **Pruebas (`tests/`):** `Unit/FormatAndHashHelperTest.php`, `Integration/ScannerAndLibraryTest.php`.
- **Documentación:** `docs/04-biblioteca-y-escaner.md`.

## Archivos modificados

- `app/Controllers/{HomeController,AdminController}.php`, `app/Repositories/Repository.php`
- `config/routes.php`
- `templates/layouts/main.php`, `templates/components/topbar.php`, `templates/pages/home.php`, `templates/pages/admin/users.php`
- `docs/{README,PHASES}.md`

## Cambios en la base de datos (migración `0003`)

| Tabla | Propósito |
|---|---|
| `library_roots` | Directorios físicos de música configurables (`path` UK, `label`, `is_active`, `last_scan`) |
| `artists` | Catálogo de artistas (`name` UK, `sort_name`, `country`, `album_count`, `track_count`) |
| `albums` | Catálogo de álbumes (`title`, `artist_id`, `album_artist`, `year`, `country`, `cover_path`, `track_count`, `disc_count`, `total_duration`) |
| `genres` / `track_genres` | Catálogo normalizado de géneros (`name` UK, `slug` UK, `track_count`) y relación N:M con pistas |
| `tracks` | Pistas musicales con metadatos artísticos y técnicos (`format`, `codec`, `bitrate`, `sample_rate`, `bit_depth`, `channels`, `is_lossless`, `file_size`, `file_path`, `file_path_hash` UK, `file_hash`, `cover_path`, `file_modified_at`, `is_missing`) |
| `track_stats` | Contadores por pista (`play_count`, `skip_count`, `avg_rating`, `popularity_score`) |
| `scan_jobs` / `scan_errors` | Progreso, métricas de ejecución e incidencias (`duplicate`, `corrupted`, `unreadable`, `missing`) |

## Dependencias añadidas

Ninguna (0 paquetes nuevos; se utilizan `james-heinrich/getid3`, `ffprobe` y `gd` instalados en la Fase 0).

## Pruebas realizadas

| Prueba | Resultado |
|---|---|
| Benchmark en M1 (`~/Music`) | ✅ `getID3` 2,2 ms/archivo vs `ffprobe` 55,8 ms/archivo (**25,6× más rápido**) |
| Escaneo completo real (`~/Music`) | ✅ **8.683 archivos encontrados**, **8.678 pistas indexadas**, 2 duplicados omitidos, 3 archivos dañados aislados en **59,91 s** |
| Escaneo incremental real (`~/Music`) | ✅ **8.680 archivos omitidos sin recalcular hashes en 0,57 s** |
| `composer lint` | ✅ Sin errores de sintaxis en todo el código PHP |
| `composer test` | ✅ **110 pruebas, 523 aserciones** (0 fallos, 0 avisos, 0 deprecaciones) |
| `scripts/install/check-env.sh` | ✅ **0 fallos, 0 avisos** |
| Tarea programada `launchd` | ✅ `com.melenudos.scanner` instalada (cada 6 h / `21600 s`) |

## Errores conocidos / limitaciones

1. En los archivos MP3 cuyos metadatos ID3 no declaran país (`country`), el campo aparece como `—` hasta que se edite o complete en futuras fases.
2. En el escaneo real de `~/Music` se detectaron 3 archivos corruptos/vacíos y 2 duplicados exactos: el escáner los aisló y registró en `scan_errors` (visibles en el desplegable de incidencias de `/admin`) sin interrumpir el proceso ni duplicar canciones.
3. Los botones de reproducción sobre las pistas se activarán en la **Fase 4 (Reproductor HTML5 Audio y streaming/transcodificación)**.

## Instrucciones para continuar

1. Abre <http://127.0.0.1:8080/biblioteca> y prueba el conmutador entre **Visual (Spotify)** y **Técnica (Cog)**.
2. Entra en `/canciones`, prueba los filtros técnicos (`FLAC`, `Lossless`, frecuencia, género), la ordenación por columnas, el botón **Columnas** (mostrar/ocultar) y el botón `i` de cualquier pista para abrir el inspector modal de metadatos.
3. Revisa `/albumes`, `/artistas`, `/generos` y el bloque **Escáner musical** en `/admin`.
4. Cuando valides la Fase 3, comenzaremos la **Fase 4: Reproductor musical HTML5 Audio, colas independientes y streaming/transcodificación bajo demanda (Módulos 4 y 5)**.

---

# Fase 2 · Informe

Entregable: **sistema multiusuario funcional** → al abrir <http://127.0.0.1:8080/> por primera vez redirige a `/instalacion` para crear el administrador inicial y su contraseña; incluye inicio/cierre de sesión, registro público activable/desactivable, verificación de correo, recuperación y cambio de contraseña, perfil con avatar personalizado + Gravatar opcional, preferencias individuales, privacidad Playflow y panel de administración de cuentas. Detalle técnico en [`03-usuarios.md`](03-usuarios.md).

## Archivos creados

- **Base de datos:** `database/migrations/0002_create_users_tables.sql`.
- **Configuración:** `config/auth.php`, `config/mail.php`.
- **Modelos (`app/Models/`):** `User.php`, `UserPreferences.php`, `UserPrivacy.php`, `UserIdentity.php`.
- **Repositorios (`app/Repositories/`):** `UserRepository.php`, `ThrottleRepository.php`.
- **Servicios y utilidades:** `app/Services/{AuthService,SetupService,UserService,MailService,AuthException}.php`, `app/Services/Auth/OAuthProviderInterface.php`, `app/Helpers/ValidationHelper.php`.
- **Middleware (`app/Middleware/`):** `SetupMiddleware.php`, `AuthMiddleware.php`, `GuestMiddleware.php`, `RoleMiddleware.php`, `RateLimitMiddleware.php`.
- **Controladores (`app/Controllers/`):** `SetupController.php`, `AuthController.php`, `UserController.php`, `AdminController.php`.
- **Plantillas (`templates/`):** `components/flash.php`, `pages/{install,login,register,verify-email,forgot-password,reset-password,profile}.php`, `pages/admin/users.php`.
- **Pruebas (`tests/`):** `Unit/{ValidationHelperTest,MailServiceTest}.php`, `Integration/{SetupAndAuthTest,ProfileAndAdminTest}.php`.
- **Documentación:** `docs/03-usuarios.md`.

## Archivos modificados

- `app/Core/{Application,Container,PageRenderer,Request,SecurityHeaders,View}.php`
- `config/{app,routes}.php`
- `templates/layouts/main.php`, `templates/components/{sidebar,topbar}.php`
- `public/assets/css/{app,responsive}.css`, `public/assets/js/router.js`
- `scripts/install/check-env.sh`, `tests/Integration/ApplicationTest.php`, `docs/{README,PHASES}.md`

## Cambios en la base de datos (migración `0002`)

| Tabla | Propósito |
|---|---|
| `users` | Cuentas de usuario (`username` UK, `email` UK, `password_hash` Argon2id, `display_name`, `avatar_path`, `use_gravatar`, `role`, `email_verified`, `email_token` SHA-256, `reset_token` SHA-256, `login_attempts`, `locked_until`, `is_active`, fechas UTC) |
| `user_identities` | Identidades externas vinculadas a `users.id` (preparada para OAuth en futuras etapas) |
| `user_preferences` | Preferencias por usuario (`default_view`, `default_quality`, `show_technical_info`, `volume`, `shuffle`, `repeat_mode`, `custom_columns`) |
| `user_privacy` | Visibilidad y permisos Playflow (`show_activity`, `allow_follow`, `show_listening`, `show_stats`) |
| `login_throttles` | Limitación de intentos por IP y ruta (`throttle_key`, `attempts`, `locked_until`, `updated_at`) |

## Dependencias añadidas

Ninguna (0 paquetes nuevos de Composer ni de sistema). Procesamiento de avatares con la extensión nativa `gd` y envío de correo con `sendmail` local / sockets SMTP nativos.

## Pruebas realizadas

| Prueba | Resultado |
|---|---|
| `composer lint` | ✅ Sin errores de sintaxis en todo `app/`, `config/`, `public/`, `scripts/`, `templates/` |
| `composer test` | ✅ **105 pruebas, 432 aserciones** (0 fallos, 0 avisos, 0 deprecaciones) |
| `scripts/install/check-env.sh` | ✅ **0 fallos, 0 avisos** (migraciones `0001` y `0002` aplicadas, redirección inicial a `/instalacion`, `storage/avatars` escribible) |
| Sintaxis JS (`osascript -l JavaScript`) | ✅ `router.js` válido |
| Nginx + PHP-FPM en vivo (`/instalacion`) | ✅ HTTP 200, cookie `HttpOnly; SameSite=Lax`, token CSRF y CSP con soporte para Gravatar |

## Errores conocidos / limitaciones

1. En un Mac doméstico sin agente de correo saliente (Postfix/relay configurado), `sendmail` local acepta el mensaje en la cola local pero los dominios externos pueden rechazar correos de IPs residenciales dinámicas. Si en producción quieres entrega garantizada a dominios externos, bastará con rellenar `SMTP_HOST`, `SMTP_USER` y `SMTP_PASS` en `.env` (mientras estén vacíos o falle el servidor SMTP, `MailService` usa automáticamente `sendmail` local).
2. La arquitectura OAuth (`user_identities` + `OAuthProviderInterface`) está lista en base de datos y código pero sin proveedores activos, tal como pide el Módulo 1 para esta primera etapa.

## Instrucciones para continuar

1. Abre <http://127.0.0.1:8080/> en tu navegador: te redirigirá automáticamente a `/instalacion` para que crees tu cuenta de administrador y tu contraseña.
2. Prueba el flujo de usuario (`/perfil`, subida de avatar, preferencias, `/admin`, cerrar y volver a iniciar sesión en `/acceso`).
3. Cuando valides la Fase 2, comenzaremos la **Fase 3: Biblioteca musical y escáner** (Módulos 2 y 3).

---

# Fase 1 · Informe

Entregable: **aplicación web operativa** → <http://127.0.0.1:8080/> (inicio, 11 secciones de navegación, `/health`, páginas de error, reproductor persistente como estructura). Detalle técnico en [`02-nucleo.md`](02-nucleo.md) y [ADR 0003](decisions/0003-convenciones-del-nucleo.md).

## Archivos creados

- **Núcleo (`app/Core/`, 24 clases):** `Application`, `Env`, `Config`, `Platform`, `Container`, `Router`, `Route`, `Middleware`, `Request`, `RequestContext`, `Response`, `HttpException`, `View`, `PageRenderer`, `Session`, `Csrf`, `SecurityHeaders`, `Database`, `DatabaseException`, `MigrationRunner`, `MigrationException`, `SqlStatementSplitter`, `Logger`, `ErrorHandler`.
- **Capas:** `app/Middleware/CsrfMiddleware.php` · `app/Controllers/{Home,Health,Section}Controller.php` · `app/Services/{SettingsService,HealthService,BinaryLocator}.php` · `app/Repositories/{Repository,SettingsRepository}.php` · `app/Models/Setting.php` · `app/Helpers/functions.php` (`asset()`).
- **Configuración:** `config/{app,database,session,navigation,routes}.php`.
- **BD:** `database/migrations/0001_create_settings_table.sql` · `scripts/install/migrate.php`.
- **Vistas:** `templates/layouts/main.php` · `templates/components/{sidebar,topbar,player-bar}.php` · `templates/pages/{home,section,error}.php`.
- **Front-end:** `public/assets/css/{app,player,responsive}.css` · `public/assets/js/{utils,router,app}.js` · `public/assets/js/vendor/jquery-3.7.1.min.js` · `public/index.php` (front controller, sustituye al placeholder).
- **Pruebas:** `phpunit.xml.dist`, `tests/bootstrap.php`, `tests/TestCase.php`, 12 ficheros en `tests/Unit` y `tests/Integration`.
- **Docs:** `02-nucleo.md`, `decisions/0003-…`, actualización de ADR 0002 (aceptada), README, INSTALL-MANUAL, este informe.

## Modificados respecto a la fase 0

`.env.example` / `.env` (`LIBRARY_PATH` vacío = `~/Music`), `scripts/install/{lib,02-configure,04-database,check-env}.sh`, plantillas de Nginx (se quitan cabeceras duplicadas: las pone la app) y de PHP-FPM (`date.timezone = UTC`), `composer.json`.
Se eliminó el directorio vacío `~/Music/melenudos-library` creado en la fase 0.

## Estructura de directorios

Igual que la fase 0; se rellenan `app/{Core,Controllers,Models,Repositories,Services,Middleware,Helpers}`, `config/`, `templates/*`, `public/assets/{css,js}`, `tests/{Unit,Integration}`.

## Cambios en la base de datos

| Objeto | Detalle |
|---|---|
| `schema_migrations` | Registro de migraciones (la crea el ejecutor): versión, nombre, checksum SHA-256, ms, fecha |
| `settings` | `setting_key` (PK), `setting_value`, `updated_at` — ajustes globales (migración 0001) |
| `melenudos_test` | Base de datos vacía para PHPUnit (se vacía tras cada prueba) |

## Dependencias añadidas

| Origen | Paquete | Uso |
|---|---|---|
| Composer (dev) | `phpunit/phpunit` 13.4 | Pruebas |
| Vendored | jQuery 3.7.1 (local) | AJAX / eventos |
| CDN (navegador) | Font Awesome Free 6.7.2 con SRI | Iconos |

Sin nuevos paquetes de sistema. Sin Node.js.

## Pruebas realizadas

| Prueba | Resultado |
|---|---|
| `composer test` | ✅ **90 pruebas, 295 aserciones** (61 unitarias + 29 de integración con MariaDB real) |
| Cobertura funcional | Env, Config, Platform, Container (ciclos), Router (params, 404/405, grupos), Request/Response (inyección de cabeceras, redirecciones abiertas, Host malicioso), View (traversal, buffers), Session (caducidad inactividad/absoluta), CSRF, divisor SQL, Logger, BinaryLocator, Database (UTC, modo estricto, **inyección SQL**, transacciones, no filtra la contraseña), migraciones (orden, idempotencia, checksum alterado, fichero ausente, fallo a mitad), ajustes, ciclo completo de petición (cabeceras de seguridad también en errores, errores 500 sin fuga + log, JSON/HTML, CSRF, redirecciones parciales) |
| Sesión nativa real (servidor PHP + `curl`) | ✅ cookie `Secure` solo bajo HTTPS, `HttpOnly`, `SameSite=Lax`; ID de sesión inventado rechazado; POST sin/ con/ con token falso → 403/200/403 |
| HTTP real vía Nginx + PHP-FPM | ✅ `/` 200 con layout y reproductor; fragmento con `X-Page-Title`; `/health` JSON con solo booleanos; 404 HTML y JSON; 405 con `Allow`; visitante anónimo no crea sesión |
| `scripts/install/check-env.sh` | ✅ 0 fallos, 0 avisos (migraciones al día, `/health` ok, rutas internas bloqueadas) |
| Sintaxis JS (`osascript -l JavaScript`, sin Node) | ✅ `utils.js`, `router.js`, `app.js` |

## Errores conocidos / limitaciones

1. **El JavaScript no se ha probado en un navegador.** Solo hay comprobación de sintaxis; el entorno de pruebas no tiene navegador. Hay que verificar a mano: (a) la navegación entre secciones no recarga la página; (b) botón atrás/adelante; (c) menú lateral en móvil (ventana estrecha); (d) iconos de Font Awesome (necesita Internet). Si algo falla, es la primera cosa a corregir.
2. **Font Awesome** depende del CDN: sin Internet los iconos no se ven (los textos sí).
3. La barra de búsqueda, el botón de usuario y el reproductor están **desactivados a propósito** (fases 2, 3 y 4).
4. `Administración` y `Perfil` son visibles para cualquiera hasta que haya autenticación (fase 2); `/health` y el estado de la portada también son públicos por ahora.
5. Sin rotación de logs (un fichero por día). La limpieza se añadirá en la fase 7.
6. Migraciones solo hacia delante: el rollback es restaurar el backup (ver ADR 0003 §6). Haz `scripts/maintenance/backup-db.sh` antes de migrar en producción.
7. `libvorbis`/TagLib/APCu siguen sin instalarse (no hacen falta).
8. Con `LIBRARY_PATH=~/Music`, `/internal/music/` de Nginx apunta a toda la carpeta Música; la seguridad depende de que la fase 4 solo emita rutas presentes en `tracks` (ADR 0003 §8).
9. Durante las pruebas hubo un incidente: una prueba pudo vaciar la base **real** `melenudos` (solo contenía `settings` vacía y `schema_migrations`) por un fallo de aislamiento del entorno de pruebas. Se corrigió (el entorno se restaura tras cada prueba y una guarda aborta si la base no termina en `_test`), se volvieron a aplicar las migraciones y no se perdieron datos.

## Decisiones pendientes de validación

- Confirmar las convenciones del [ADR 0003](decisions/0003-convenciones-del-nucleo.md) (UTC interno, jQuery local, navegación parcial, CSP sin inline).
- Para la fase 2, el flujo de correo (verificación y recuperación de contraseña): ¿hay SMTP disponible (el Ubuntu con Virtualmin, un proveedor externo) o se usa `sendmail` local? Sin correo no puede verificarse el email.
- ¿Primer usuario administrador creado por script CLI (propuesto) o por una pantalla de «instalación» en el primer arranque?

## Instrucciones para continuar

1. Abre <http://127.0.0.1:8080/> en el navegador y recorre el menú (punto 1 de errores conocidos).
2. `composer test` y `scripts/install/check-env.sh` deben pasar en tu máquina.
3. Responde a las decisiones pendientes y valida la fase para comenzar la **Fase 2: Usuarios**.

---

# Fase 0 · Informe

## Archivos creados

**Raíz:** `README.md`, `.gitignore`, `.env.example`, `composer.json`, `composer.lock`
**Docs:** `docs/README.md`, `00-requisitos.md`, `01-analisis-tecnico.md`, `PHASES.md`, `research/*` (2), `decisions/*` (2), `setup/*` (5)
**Plantillas de configuración (`config/templates/`):**
`nginx/nginx.conf.tpl`, `nginx/melenudos.conf.tpl`, `php-fpm/melenudos-web.conf.tpl`, `php-fpm/melenudos-sse.conf.tpl`, `mariadb/melenudos.cnf.tpl`, `launchd/job.plist.tpl`
**Scripts bash:** `scripts/install/{lib,01-install-deps-macos,02-configure,03-services,04-database,check-env,launchd-install}.sh`, `scripts/maintenance/backup-db.sh`
**Placeholder:** `public/index.php` (se sustituye en Fase 1)
**Esqueleto de directorios** con `.gitkeep` (ver README).

## Ficheros del sistema modificados (fuera del proyecto)

Con copia de respaldo (ver `setup/TROUBLESHOOTING.md` para revertir):

- `/opt/homebrew/etc/nginx/nginx.conf` → enlace a `config/generated/nginx/nginx.conf` (original: `nginx.conf.melenudos-orig`)
- `/opt/homebrew/etc/php/8.5/php-fpm.d/www.conf` → desactivado (`www.conf.melenudos-disabled`)
- Añadidos (enlaces): `php-fpm.d/melenudos-web.conf`, `php-fpm.d/melenudos-sse.conf`, `etc/my.cnf.d/melenudos.cnf`
- LaunchAgents: `sh.brew.{mariadb,php,nginx}.plist`, `com.melenudos.db-backup.plist`
- Creado directorio vacío `~/Music/melenudos-library` (**provisional**, ver abajo)

## Cambios en la base de datos

- Base de datos `melenudos` (utf8mb4 / `utf8mb4_unicode_ci` / InnoDB) y usuario `melenudos` (localhost y 127.0.0.1). **Sin tablas todavía** (las migraciones empiezan en la Fase 1).

## Dependencias añadidas

| Origen | Paquetes |
|---|---|
| Homebrew | `php` (8.5.12 + php-fpm), `nginx`, `mariadb`, `ffmpeg`, `composer` (y sus dependencias; Homebrew además actualizó `ca-certificates`, `openldap`, `php` de 8.5.11 a 8.5.12) |
| Composer | `james-heinrich/getid3` v1.9.28 |
| CDN (navegador, aún no usados) | jQuery 3.7, Font Awesome Free 6 |

Sin Node.js, sin Redis, sin servidores musicales.

## Pruebas realizadas

Ver tabla completa en [`setup/ENVIRONMENT.md`](setup/ENVIRONMENT.md). Resumen: `check-env.sh` → **0 fallos, 0 avisos**; verificados Range/206 por `X-Accel-Redirect`, SSE sin buffering por pool dedicado, ficheros sensibles no servidos, MariaDB solo en localhost, backup y tarea launchd.

## Errores conocidos / limitaciones

1. **Git:** repositorio inicializado localmente; no hay remoto.
2. **Proxy Ubuntu:** El administrador lo gestionará por su cuenta (DNS o `hosts`); la guía `setup/PROXY-UBUNTU.md` queda como referencia.
3. **Arranque tras reinicio** sin sesión iniciada: los servicios son LaunchAgents de usuario; requiere inicio de sesión automático (compromiso con FileVault; ver INSTALL-MANUAL §7). Alternativa LaunchDaemon descartada por ahora: Nginx como root cambiaría los permisos de lectura de la biblioteca.
4. ~~Ruta de la biblioteca provisional~~ → **resuelto en la fase 1:** por defecto `~/Music` (`LIBRARY_PATH` vacío); se puede cambiar en `.env`.
5. **Tiempos de escaneo** del documento 01 son estimaciones sin medir; los dos informes de investigación se contradicen (ver `research/getid3-vs-ffprobe.md`). Benchmark en Fase 3.
6. Aviso inofensivo del cliente MariaDB (`--ssl-verify-server-cert is disabled`) en las conexiones TCP locales.
7. Scripts solo para macOS. Linux/Windows documentados como referencia, no probados.
8. Homebrew actualizó PHP a 8.5.12 durante la instalación (el sistema tenía 8.5.11): confirma que no tienes otros proyectos PHP dependientes de la versión anterior.

## Decisiones pendientes de validación

- **ADR 0002** (estrategia para el pool finito de PHP y uso de bash): ver `decisions/0002-sse-workers-y-scripting.md`.
- Ubicación definitiva de la biblioteca musical (`LIBRARY_PATH`).
- Licencia del repositorio si se publica en GitHub.
- ¿Remoto GitHub público o privado? (dado que es una plataforma privada, se recomienda **privado**).

## Instrucciones para continuar

1. Revisar `docs/` y ejecutar `scripts/install/check-env.sh` en tu terminal.
2. Confirmar/ajustar ADR 0002 y `LIBRARY_PATH`.
3. Tras validar, comienza la **Fase 1**: núcleo (config, PDO, router, controladores, repos, servicios, errores, migraciones, plantilla base).
