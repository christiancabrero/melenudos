# Fase 4 — Reproductor HTML5, Colas Independientes, Streaming y Transcodificación (Módulos 4 y 5)

Este documento describe la arquitectura e implementación de la **Fase 4** de **Melenudos**, así como las **9 mejoras previas a la Fase 4** solicitadas tras la verificación de la biblioteca.

---

## 1. Mejoras de Personalización, Biblioteca y Explorador en Árbol

### 1.1 Opciones personales de apariencia y paginación (`user_preferences`)
La migración `database/migrations/0004_preferences_artist_covers_and_player.sql` amplía `user_preferences` con:
- **`font_scale` (`small` | `normal` | `large` | `xlarge`):** Ajusta la escala tipográfica global aplicando la clase `html.font-scale-*` (`13px`, `14px`, `16px`, `18px`). Configurable tanto desde **Perfil (`/perfil`)** como desde **Administración (`/admin`)**.
- **`accent_color` (`orange` | `emerald` | `blue` | `violet` | `rose` | `amber` | `cyan`):** Permite cambiar el color destacado naranja por defecto (`#ff8a3d`) por cualquiera de las 7 paletas integradas (`html.accent-*`).
- **`pagination_mode` (`pages` | `infinite`):** Permite elegir entre paginación clásica por botones o **scroll infinito automático** (`IntersectionObserver` en `public/assets/js/library.js`) en todas las vistas paginadas (`/biblioteca`, `/canciones`, `/albumes`, `/artistas`).
- **`default_view` (`visual` | `technical` | `dir_visual` | `dir_technical`):** Vista inicial preferida al abrir `/biblioteca`.

### 1.2 Logotipo personalizado del proyecto (`/admin/logo`)
- El administrador puede subir un logotipo personalizado (`PNG`, `JPG`, `WebP` o `SVG`) desde `/admin`, que se almacena en `storage/avatars/` y se registra en `settings` (`site_logo`).
- Se sirve en `GET /logo-sitio` y se muestra automáticamente en la barra lateral.
- Incluye botón **«Restaurar icono de guitarra»** (`POST /admin/logo/eliminar`) para volver al fallback `<i class="fa-solid fa-guitar"></i>`.

### 1.3 Cadena de fallback de imágenes de artista
El modelo `App\Models\Artist::imageUrl()` y `App\Repositories\ArtistRepository::refreshCounts()` resuelven la imagen de cada artista respetando estrictamente la jerarquía solicitada:
1. **Imagen propia del artista (`artists.image_path`):** Extraída de la carpeta del artista (`artist.jpg`, `band.jpg`, `photo.jpg`) o descargada localmente desde metadatos públicos mediante `php scripts/scanner/fetch-artist-images.php` en `storage/covers/artists/`.
2. **Portada del álbum más popular (`artists.fallback_cover_path`):** Calculada por suma de `popularity_score` y `play_count` en `track_stats`.
3. **Portada del álbum más antiguo:** Si ningún álbum registra reproducciones aún, elige el álbum con `year > 0` más antiguo (`ORDER BY year ASC`).
4. **Portada del primer álbum por orden alfabético:** Si no hay año en los metadatos, elige por `ORDER BY title ASC`.
5. **Iniciales de dos letras (`$artist->initials()`):** Último fallback visual cuando ningún álbum del artista dispone de portada.

### 1.4 Filtrado interactivo multi-álbum en la ficha de artista (`/artistas/{id}`)
- Al hacer clic sobre una o varias tarjetas de álbum en `/artistas/{id}`, no se abandona la página: las tarjetas se marcan como activas (`.is-filter-selected`) y filtran instantáneamente la tabla inferior de canciones para mostrar únicamente las pistas de los álbumes seleccionados.
- Al desmarcar los álbumes o pulsar el botón **«Ver todos»** junto a `Discografía`, se restaura la lista completa de canciones del artista.
- Cada tarjeta conserva además un botón rápido (`↗`) para abrir la ficha dedicada del álbum si se desea.

### 1.5 Cuatro vistas de biblioteca y explorador en modo árbol (`templates/components/directory-explorer.php`)
La biblioteca (`/biblioteca`) ofrece **4 modos de vista** conmutables al instante:
1. **`?view=visual` (Visual Spotify):** Tarjetas de portadas de álbumes, artistas y géneros.
2. **`?view=technical` (Técnica Cog):** Tabla de alta densidad tipo Cog/Winamp sobre toda la colección.
3. **`?view=dir_visual` (Directorio Visual):** Explorador en árbol tipo columnas Miller (Columna 1: Directorio principal a la izquierda; Columna 2: Subcarpetas de 2º y 3er nivel; Columna 3: Previsualización visual de tarjetas y pistas).
4. **`?view=dir_technical` (Directorio Técnico):** Explorador en árbol tipo columnas Miller con tabla técnica detallada (códec, bitrate, kHz/bits, tamaño y acciones) en el panel derecho.

### 1.6 Multiselección en las 4 vistas (`public/assets/js/library.js`)
- **Ordenador:** Arrastrando un recuadro de selección con el ratón (rubber-band SVG sin estilos inline para cumplir CSP), manteniendo pulsado el clic primario (420 ms) o usando `Cmd`/`Ctrl` + clic sobre pistas, álbumes, artistas o carpetas.
- **Móvil y táctil:** Manteniendo un **toque largo (`long-press`, 480 ms)** sobre cualquier fila o tarjeta, tras lo cual los toques simples añaden o quitan elementos de la selección.
- **Barra flotante (`#selection-action-bar`):** Permite ejecutar sobre toda la selección **Reproducir ahora**, **Reproducir a continuación**, **Añadir a la cola** o **Limpiar selección**.

---

## 2. Módulo 4 — Reproductor HTML5 Audio y Colas Independientes

### 2.1 Componentes principales
- **Frontend (`public/assets/js/player.js` + `templates/components/player-bar.php`):**
  - Motor basado en `<audio id="player-audio" preload="metadata">` persistente fuera de `#app-content` para que la reproducción nunca se corte al navegar por PJAX (`router.js`).
  - Controles completos: Reproducir/Pausar (`Espacio`), Anterior, Siguiente, Búsqueda en barra de progreso (`#player-seek`), Volumen y Silencio (`#player-volume`, `#player-mute`), Aleatorio (`shuffle` con preservación del orden original en `originalQueue`) y Repetición (`off` → `all` → `one`).
  - Selector de calidad en vivo (`#player-quality`: `Original`, `320k`, `256k`, `192k`, `128k`) que recarga el stream manteniendo el segundo exacto de reproducción.
  - Cajón lateral desplegable de cola (`#player-queue-drawer`) con salto directo a cualquier pista, eliminación individual y vaciado de cola.
  - Integración con la API nativa **`navigator.mediaSession`** para mostrar carátula, título, artista y controles multimedia en macOS, iOS, Android y teclados multimedia.
- **Acciones en todas las vistas:**
  - `▶ Reproducir ahora` (`.js-play-*`)
  - `⏭ Reproducir a continuación` (`.js-play-next-*`, inserta inmediatamente detrás de la canción en curso)
  - `➕ Añadir a la cola` (`.js-enqueue-*`, añade al final de la cola)

### 2.2 Independencia por usuario y dispositivo (`playback_sessions`)
- Cada navegador genera un identificador persistente `melenudos.deviceId` en `localStorage`.
- `App\Controllers\PlayerController` y `App\Repositories\PlaybackRepository` sincronizan el estado en `playback_sessions` indexado por `(user_id, device_id)`:
  - `GET /api/reproductor/estado?device_id=...`
  - `POST /api/reproductor/estado`
  - `GET|POST /api/reproductor/resolver-cola`
  - `POST /api/reproductor/evento`
- De este modo, el mismo usuario o distintos miembros de la familia pueden reproducir música simultáneamente en ordenador, móvil o televisión sin pisarse la cola ni la posición.

---

## 3. Módulo 5 — Streaming HTTP Range y Transcodificación FFmpeg

### 3.1 Streaming con soporte `206 Partial Content` (`App\Services\StreamingService`)
- Ruta autenticada: `GET /stream/{id}?quality={0|320|256|192|128}`.
- Si el formato es compatible nativamente con el navegador (`MP3`, `FLAC`, `WAV`, `AAC`, `M4A`, `OGG`, `OPUS`) y la calidad solicitada es `0 (Original)` (o el archivo ya tiene un bitrate inferior o igual al solicitado), se entrega sin recodificar (`X-Stream-Mode: direct`).
- **Modo PHP nativo (`Response::fileSlice`):** Analiza la cabecera `Range: bytes=start-end`, responde `206 Partial Content` con `Content-Range`, `Accept-Ranges: bytes` y `ETag`, y transmite solo el fragmento solicitado en bloques de 64 KB sin cargar el archivo completo en RAM. Si el rango es inválido, responde `416 Range Not Satisfiable`.
- **Modo Nginx (`X-Accel-Redirect`):** Cuando `STREAM_ACCEL_REDIRECT=true` está activo detrás de Nginx, delega la lectura del disco a las ubicaciones internas `/_internal_library/` y `/_internal_transcodes/`.

### 3.2 Transcodificación FFmpeg bajo demanda (`App\Services\TranscodeService`)
- Cuando se solicita un bitrate reducido (`128`, `192`, `256`, `320 kbps`) sobre una pista lossless (`FLAC`/`WAV`) o de bitrate superior, `TranscodeService` invoca `ffmpeg` como proceso externo puntual con bloqueo en disco (`flock`) para evitar procesos duplicados concurrentes.
- El archivo convertido se guarda en `storage/transcodes/` y se registra en la tabla `transcode_cache`.
- `TranscodeService::pruneCache()` limpia automáticamente los archivos menos usados (LRU) si la caché supera `TRANSCODE_CACHE_MAX_MB`.
