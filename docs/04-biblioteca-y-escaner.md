# 04 · Biblioteca musical, escáner y clasificación técnica (Módulos 2 y 3)

Este documento describe la arquitectura e implementación de la **Fase 3** de Melenudos, que cubre el **Módulo 2** (Sistema de archivos y biblioteca musical) y la base completa de datos, filtrado, ordenación y tabla configurable del **Módulo 3** (Metadatos y clasificación musical).

---

## 1. Benchmark real en Apple M1 (`~/Music`)

Antes de implementar el motor de extracción de metadatos se ejecutó una medición de solo lectura sobre una biblioteca musical de prueba en `~/Music` (**8.683 archivos musicales**: 7.682 MP3, 989 FLAC y 12 M4A, incluyendo rutas y etiquetas Unicode/Japonés):

| Motor de análisis | Tiempo (50 pistas) | Media por archivo | Extrapolación (8.683 pistas) |
|---|---|---|---|
| `james-heinrich/getid3` (PHP nativo) | **0,109 s** | **2,2 ms** | ~19,1 s (lectura de cabeceras) |
| `ffprobe` (proceso externo por pista) | 2,790 s | 55,8 ms | ~484,5 s (~8 min) |

**Decisión aplicada (`MetadataService`):**
- **`getID3` es el analizador primario** (25,6× más rápido al ejecutarse en el propio proceso PHP sin `fork/exec`).
- **`ffprobe` actúa como respaldo automático (fallback)** únicamente cuando `getID3` devuelve errores de estructura, duración `<= 0` o no logra identificar el flujo de audio (por ejemplo, contenedores WMA/Opus peculiares).

---

## 2. Esquema de base de datos (Migración `0003`)

Definido en [`database/migrations/0003_create_library_tables.sql`](../database/migrations/0003_create_library_tables.sql):

- **`library_roots`**: directorios físicos configurables (`path`, `label`, `is_active`, `last_scan`). Por defecto registra `LIBRARY_PATH` (`~/Music`).
- **`artists`**: catálogo de artistas (`name` UK, `sort_name` sin artículos iniciales para ordenación natural, `country`, `album_count`, `track_count`).
- **`albums`**: catálogo de álbumes (`title`, `artist_id`, `album_artist`, `year`, `country`, `cover_path`, `track_count`, `disc_count`, `total_duration`). Clave única `(title, album_artist)`.
- **`genres`** y **`track_genres`**: catálogo normalizado de géneros (`name`, `slug` UK, `track_count`) y relación N:M con pistas (soporta múltiples géneros separados por `;`, `/` o `,`).
- **`tracks`**: registro maestro de cada pista con:
  - Identificador interno estable (`id`).
  - `file_path` (`VARCHAR(750)`) y `file_path_hash` (`CHAR(64)` SHA-256 de la ruta con índice `UNIQUE`) para búsquedas en $O(1)$ sin superar el límite de longitud de clave de InnoDB en `utf8mb4`.
  - `file_hash` (`CHAR(64)` SHA-256 parcial de contenido: primeros 64 KB + últimos 16 KB + tamaño en bytes, calculado por `HashHelper::partialFileHash`).
  - Metadatos artísticos: `title`, `artist_id`, `album_id`, `album_artist`, `genre_summary`, `year`, `country`, `track_number`, `disc_number`.
  - Metadatos técnicos (estilo Cog): `duration`, `format` (`MP3`, `FLAC`, `WAV`, `AAC`, `M4A`, `OGG`, `OPUS`, `WMA`), `codec`, `bitrate` (kbps), `sample_rate` (Hz), `bit_depth` (bits), `channels`, `is_lossless`, `file_size`, `cover_path`, `has_embedded_cover`.
  - Control de estado: `file_modified_at` (UTC), `is_missing` (`0` presente, `1` ausente).
- **`track_stats`**: estadísticas agregadas por pista (`play_count`, `skip_count`, `rating_sum`, `rating_count`, `avg_rating`, `popularity_score`, `last_played_at`) listas para ordenación y filtrado.
- **`scan_jobs`** y **`scan_errors`**: telemetría de cada ejecución del escáner (`status`, `scan_type`, `progress_percent`, `files_found`, `files_processed`, `files_skipped`, `files_errored`, `tracks_added`, `tracks_updated`, `tracks_missing`, `execution_ms`) y registro detallado de incidencias (`duplicate`, `corrupted`, `unreadable`, `missing`).

---

## 3. Funcionamiento del escáner (`ScannerService`)

El escáner nunca modifica, renombra ni elimina archivos originales de la biblioteca musical.

1. **Bloqueo exclusivo (`flock`):** utiliza `storage/run/scanner.lock` para impedir que dos procesos de escaneo se solapen.
2. **Tres modos de ejecución:**
   - `incremental` (por defecto): compara `(file_modified_at, file_size)` con el índice en memoria (`TrackRepository::fetchPathIndex`). Si el archivo no ha cambiado, se omite inmediatamente **sin recalcular su hash ni reabrir el fichero**.
   - `full`: reprocesa metadatos y portadas de todos los archivos presentes.
   - `verify`: comprueba que todas las rutas registradas en `tracks` siguen existiendo en disco y actualiza `is_missing`.
3. **Detección de duplicados y archivos movidos/renombrados:**
   - Si aparece una ruta nueva cuyo `file_hash` coincide con una pista existente en la base de datos:
     - Si la ruta antigua **ya no existe en disco**, el escáner deduce que el archivo fue movido o renombrado y ejecuta `TrackRepository::relocateTrack`, actualizando `file_path` y `file_path_hash` pero **conservando el mismo `tracks.id`** (para no romper listas, favoritos ni estadísticas).
     - Si la ruta antigua **sigue existiendo**, el archivo se omite para no duplicar la canción y se registra en `scan_errors` con `error_type = 'duplicate'`.
4. **Extracción y caché de portadas (`CoverService`):**
   - Extrae portadas incrustadas en etiquetas ID3/FLAC/MP4 o busca imágenes en la carpeta del álbum (`cover.jpg`, `folder.jpg`, `front.png`, etc.).
   - Las redimensiona con `gd` a un máximo de `600×600 px` en JPEG (`storage/covers/albums/<hash>.jpg`), deduplicadas por hash SHA-256 de la imagen o carpeta.

---

## 4. Ejecución manual, web y programada (`launchd`)

- **Desde la web (`/admin`):** panel **Escáner musical** con selector de modo (`incremental`, `full`, `verify`), lanzamiento en segundo plano y barra de progreso en tiempo real mediante AJAX (`GET /api/escaner/estado`).
- **Desde CLI:**
  ```bash
  php scripts/scanner/scan.php --type=incremental
  php scripts/scanner/scan.php --type=full
  php scripts/scanner/scan.php --type=verify
  php scripts/scanner/scan-status.php
  php scripts/maintenance/verify-library.php
  ```
- **Programado en macOS (`launchd`):** tarea `com.melenudos.scanner` instalada en `~/Library/LaunchAgents/com.melenudos.scanner.plist` que ejecuta `scripts/scanner/run-scheduled-scan.sh` cada 6 horas (`21600 s`).

---

## 5. Vistas Visual (Spotify) y Técnica (Cog)

- **`/biblioteca`**: incluye conmutador entre **Vista Visual (Spotify)** (píldoras de géneros, cuadrícula de álbumes con portadas, tarjetas circulares de artistas y últimas pistas) y **Vista Técnica (Cog)**. Respeta la preferencia por defecto del usuario (`user_preferences.default_view`).
- **`/canciones`**: interfaz técnica estilo **Cog** con:
  - **21 columnas configurables** (`#`, `Título`, `Artista`, `Álbum`, `Art. álbum`, `Género`, `Año`, `País`, `Disco`, `Duración`, `Formato`, `Codec`, `Bitrate`, `Sample rate`, `Bits`, `Canales`, `Tamaño`, `Valoración`, `Reprod.`, `Popularidad`, `Incorporada`).
  - Selector desplegable **Columnas** que muestra/oculta columnas al instante y guarda la selección en `user_preferences.custom_columns` (`POST /api/preferencias/columnas`) y `localStorage`.
  - **Filtrado multinivel** por texto libre, género, formato, codec, frecuencia de muestreo, profundidad de bits, compresión (`Lossless` / `Lossy`), país, rangos de año, bitrate y duración, valoración mínima y reproducciones mínimas.
  - **Ordenación ascendente y descendente** en todas las columnas.
  - **Inspector modal de metadatos (`GET /api/canciones/{id}`)** que muestra todos los parámetros técnicos, la ruta física en el servidor y la huella SHA-256 parcial.
- **`/albumes`, `/albumes/{id}`, `/artistas`, `/artistas/{id}`, `/generos`, `/generos/{slug}`**: navegación relacional completa entre artistas, discografías, discos multi-CD y géneros.
