> [!IMPORTANT]
> **Fe de erratas (2026-11-04, tras validar el documento).** Este análisis fue **aprobado**; los siguientes puntos están desactualizados o son estimaciones. Prevalecen los [ADR](decisions/) y [`PHASES.md`](PHASES.md).
>
> - **Disco:** ya hay ~190 GB libres (no 33 GB). El «riesgo crítico» pasa a medio. Ver [ADR 0001](decisions/0001-restricciones-revisadas.md).
> - **Red / escala:** fibra 1 Gbit y < 10 usuarios; migración futura a Mac mini M4.
> - **Tiempos de escaneo (§6) y comparativa de velocidad getID3/FFprobe:** estimaciones **no medidas**; los informes de investigación se contradicen. Se medirá en Fase 3 ([research](research/getid3-vs-ffprobe.md)).
> - **Pool SSE:** dimensionado a 20 workers; el pool «finito» se aborda en el [ADR 0002](decisions/0002-sse-workers-y-scripting.md) (pendiente de confirmar).
> - **Sincronización de reloj (§8):** se adoptan ambas técnicas (ping RTT a `/api/time` + `server_time` en cada evento SSE) y **milisegundos enteros** en todo el sistema ([research](research/sse-playflow.md)).
> - **`composer.json`:** exige PHP ≥ 8.2 (no 8.1). PHPUnit se añadirá en la Fase 1.
> - **Entorno real instalado:** PHP 8.5.12, Nginx 1.31.8, MariaDB 13.0.2, FFmpeg 9.0.2 — ver [ENVIRONMENT](setup/ENVIRONMENT.md).
> - **Estructura de `storage/`:** los transcodificados van en `storage/transcodes/` (no `storage/cache/transcodes/`); `storage/cache/` queda para caché genérica. Se añade `storage/run/` (pid) y `storage/backups/`.
> - Los tamaños `fastcgi_read_timeout 3600` del borrador de la investigación se sustituyen por la ventana corta de 25 s (60 s de timeout).

# Melenudos — Análisis Técnico Completo

## Estado del entorno detectado

| Componente | Estado | Detalle |
|---|---|---|
| macOS | ✅ | 26.5.1 (Apple M1, arm64) |
| RAM | ✅ | 16 GB |
| PHP | ✅ | 8.5.11 (Homebrew, NTS, OPcache, Argon2id, pdo_mysql, gd, mbstring, curl, fileinfo, intl) |
| Homebrew | ✅ | 7.0.9 |
| Nginx | ❌ | No instalado |
| MariaDB | ❌ | No instalada |
| FFmpeg | ❌ | No instalado |
| getID3 | ❌ | No instalada |
| Disco | ⚠️ | 926 GB total, **33 GB libres** — riesgo si la biblioteca musical es grande |

> [!WARNING]
> El disco solo tiene 33 GB libres. Si la biblioteca musical supera unos pocos GB, o si se generan transcodificaciones cacheadas, el espacio se agotará. Es necesario evaluar si hay datos que liberar o si se necesita almacenamiento externo (disco USB, NAS) para la biblioteca musical.

---

## 1. Arquitectura definitiva del sistema

### Visión general

Melenudos es una aplicación PHP monolítica modular con frontend renderizado en servidor (SSR) y comunicación asíncrona vía AJAX/SSE. No emplea SPA ni frameworks JavaScript pesados.

```mermaid
flowchart TD
    subgraph Internet
        Browser["Navegadores<br/>(PC, Móvil, TV)"]
        Ubuntu["Ubuntu 22.04<br/>Reverse Proxy / DDNS<br/>melenudos.com"]
    end

    subgraph MacMini["Mac mini M1 — Red privada"]
        Nginx["Nginx<br/>Servidor web + Reverse Proxy"]
        PHPFPM_Main["PHP-FPM Pool Principal<br/>Peticiones HTTP"]
        PHPFPM_SSE["PHP-FPM Pool SSE<br/>Conexiones Playflow"]
        MariaDB["MariaDB<br/>InnoDB / utf8mb4"]
        FFmpeg["FFmpeg<br/>Transcodificación bajo demanda"]
        Storage["Almacenamiento<br/>/storage (caché, covers, logs)"]
        MusicLib["Biblioteca Musical<br/>/music (fuera del proyecto)"]
        CLI["Scripts CLI PHP<br/>Escáner, mantenimiento"]
        Launchd["launchd<br/>Tareas programadas"]
    end

    Browser -->|HTTPS| Ubuntu
    Ubuntu -->|Proxy inverso<br/>Red privada| Nginx
    Nginx -->|FastCGI| PHPFPM_Main
    Nginx -->|FastCGI<br/>SSE Pool| PHPFPM_SSE
    Nginx -->|X-Accel-Redirect| Storage
    Nginx -->|X-Accel-Redirect| MusicLib
    PHPFPM_Main --> MariaDB
    PHPFPM_Main -->|exec()| FFmpeg
    PHPFPM_SSE --> MariaDB
    CLI --> MariaDB
    CLI -->|exec()| FFmpeg
    CLI --> MusicLib
    Launchd -->|Ejecuta| CLI
    FFmpeg --> Storage
```

### Flujo de comunicación de red

```mermaid
sequenceDiagram
    participant B as Navegador
    participant U as Ubuntu (Proxy)
    participant N as Nginx (Mac mini)
    participant P as PHP-FPM
    participant DB as MariaDB
    participant FS as Sistema de archivos

    B->>U: HTTPS request
    U->>N: Proxy inverso (red privada)
    N->>P: FastCGI
    P->>DB: Consulta PDO
    DB-->>P: Resultados
    P-->>N: Respuesta (o X-Accel-Redirect)
    N->>FS: Sirve archivo directamente
    FS-->>N: Audio/Imagen
    N-->>U: Respuesta HTTP
    U-->>B: Respuesta HTTPS
```

### Decisiones de arquitectura

| Decisión | Justificación |
|---|---|
| **Monolito modular** en lugar de microservicios | La escala (5-20 usuarios) no justifica microservicios. Un monolito bien estructurado es más simple de desplegar, depurar y mantener en un único servidor. |
| **Dos pools PHP-FPM** (principal + SSE) | Evita que las conexiones SSE de larga duración agoten los workers del pool principal, garantizando que las peticiones HTTP normales siempre tengan workers disponibles. |
| **SSR con AJAX** en lugar de SPA | Evita dependencias JavaScript pesadas. La reproducción se mantiene mediante un reproductor persistente en el layout común y navegación que actualiza el contenido sin recargar la página completa (AJAX con pushState). |
| **X-Accel-Redirect** para audio e imágenes | PHP autoriza el acceso y delega la entrega del archivo a Nginx, liberando el worker PHP inmediatamente. Nginx maneja Range requests, caché y compresión de forma nativa. |
| **Sin Redis** inicialmente | MariaDB es suficiente para 5-20 usuarios con polling cada 2-3 segundos. Se puede añadir Redis posteriormente como optimización si crece la escala. |
| **getID3 + FFprobe** (híbrido) para metadatos | getID3 es ~5x más rápido para escaneo masivo (sin overhead de fork), con excelente soporte de tags. FFprobe complementa para validación y detección profunda de corrupción. |

---

## 2. Diagrama de componentes y comunicaciones

```mermaid
flowchart LR
    subgraph Core["Core Framework"]
        Router["Router"]
        Config["Config"]
        Database["Database (PDO)"]
        Auth["Auth & Session"]
        Middleware["Middleware Pipeline"]
        ErrorHandler["Error Handler"]
        Migration["Migration Runner"]
    end

    subgraph Modules["Módulos funcionales"]
        Users["Módulo Usuarios"]
        Library["Módulo Biblioteca"]
        Scanner["Módulo Escáner"]
        Player["Módulo Reproductor"]
        Streaming["Módulo Streaming"]
        Transcode["Módulo Transcodificación"]
        Ratings["Módulo Valoraciones"]
        History["Módulo Historial"]
        Stats["Módulo Estadísticas"]
        Playflow["Módulo Playflow"]
        Admin["Módulo Administración"]
    end

    subgraph Services["Servicios transversales"]
        MetadataReader["MetadataReader<br/>(getID3 + FFprobe)"]
        CoverProcessor["CoverProcessor<br/>(GD)"]
        Transcoder["Transcoder<br/>(FFmpeg)"]
        SSEBroadcaster["SSE Broadcaster"]
        FileHasher["FileHasher"]
    end

    Router --> Middleware
    Middleware --> Auth
    Middleware --> Users & Library & Scanner & Player & Streaming & Ratings & History & Stats & Playflow & Admin

    Scanner --> MetadataReader
    Scanner --> CoverProcessor
    Scanner --> FileHasher
    Streaming --> Transcoder
    Player --> Streaming
    Playflow --> SSEBroadcaster
    
    Users & Library & Scanner & Player & Ratings & History & Stats & Playflow --> Database
```

### Comunicación entre módulos

| Origen | Destino | Mecanismo | Descripción |
|---|---|---|---|
| Navegador → Servidor | Router | HTTP/AJAX | Peticiones de usuario |
| Servidor → Navegador | SSE | Server-Sent Events | Eventos Playflow en tiempo real |
| PHP → Nginx | X-Accel-Redirect | Header interno | Entrega de audio/imágenes |
| PHP → FFmpeg | exec() | Proceso externo | Transcodificación bajo demanda |
| PHP → getID3 | In-process | Librería PHP | Lectura de metadatos |
| PHP → FFprobe | exec() | Proceso externo | Validación técnica |
| launchd → PHP CLI | Cron-like | Script ejecutado | Escaneos programados, estadísticas |
| PHP-FPM SSE → MariaDB | PDO | Polling cada 2-3s | Estado Playflow |

---

## 3. Estructura definitiva de directorios

```
/path/to/melenudos/          ← Raíz del proyecto
│
├── app/
│   ├── Core/
│   │   ├── Application.php                    ← Bootstrap, contenedor de servicios
│   │   ├── Router.php                         ← Enrutador de peticiones
│   │   ├── Request.php                        ← Abstracción de la petición HTTP
│   │   ├── Response.php                       ← Abstracción de la respuesta HTTP
│   │   ├── Database.php                       ← Conexión PDO singleton
│   │   ├── Config.php                         ← Cargador de configuración
│   │   ├── Session.php                        ← Gestión de sesiones seguras
│   │   ├── View.php                           ← Motor de plantillas (PHP nativo)
│   │   ├── Csrf.php                           ← Protección CSRF
│   │   ├── ErrorHandler.php                   ← Gestión centralizada de errores
│   │   └── MigrationRunner.php                ← Ejecutor de migraciones SQL
│   │
│   ├── Controllers/
│   │   ├── HomeController.php
│   │   ├── AuthController.php
│   │   ├── UserController.php
│   │   ├── LibraryController.php
│   │   ├── TrackController.php
│   │   ├── AlbumController.php
│   │   ├── ArtistController.php
│   │   ├── GenreController.php
│   │   ├── PlayerController.php
│   │   ├── StreamController.php
│   │   ├── PlaylistController.php
│   │   ├── RatingController.php
│   │   ├── HistoryController.php
│   │   ├── StatsController.php
│   │   ├── PlayflowController.php
│   │   ├── PlayflowSSEController.php
│   │   ├── AdminController.php
│   │   └── ApiController.php                  ← Endpoints JSON (AJAX)
│   │
│   ├── Models/
│   │   ├── User.php
│   │   ├── Track.php
│   │   ├── Artist.php
│   │   ├── Album.php
│   │   ├── Genre.php
│   │   ├── Playlist.php
│   │   ├── Rating.php
│   │   ├── PlayHistory.php
│   │   ├── PlayflowSession.php
│   │   └── DeviceSession.php
│   │
│   ├── Repositories/
│   │   ├── UserRepository.php
│   │   ├── TrackRepository.php
│   │   ├── ArtistRepository.php
│   │   ├── AlbumRepository.php
│   │   ├── GenreRepository.php
│   │   ├── PlaylistRepository.php
│   │   ├── RatingRepository.php
│   │   ├── PlayHistoryRepository.php
│   │   ├── PlayflowRepository.php
│   │   ├── StatsRepository.php
│   │   └── ScanRepository.php
│   │
│   ├── Services/
│   │   ├── AuthService.php                    ← Login, registro, tokens
│   │   ├── UserService.php                    ← CRUD de usuarios
│   │   ├── MetadataService.php                ← getID3 + FFprobe
│   │   ├── ScannerService.php                 ← Escaneo de biblioteca
│   │   ├── CoverService.php                   ← Extracción/redimensión de portadas
│   │   ├── StreamService.php                  ← Autorización y resolución de streaming
│   │   ├── TranscodeService.php               ← FFmpeg wrapper
│   │   ├── PlayerService.php                  ← Estado del reproductor
│   │   ├── PlaylistService.php
│   │   ├── RatingService.php
│   │   ├── HistoryService.php
│   │   ├── StatsService.php                   ← Cálculo y agregación de estadísticas
│   │   ├── PlayflowService.php                ← Lógica de sesiones compartidas
│   │   └── SSEService.php                     ← Broadcaster de eventos SSE
│   │
│   ├── Middleware/
│   │   ├── AuthMiddleware.php                 ← Verificación de sesión
│   │   ├── CsrfMiddleware.php                 ← Validación CSRF
│   │   ├── RateLimitMiddleware.php            ← Limitación de intentos
│   │   ├── RoleMiddleware.php                 ← Verificación de permisos
│   │   └── JsonMiddleware.php                 ← Parseo de peticiones JSON
│   │
│   └── Helpers/
│       ├── FileHelper.php                     ← Utilidades de archivos
│       ├── HashHelper.php                     ← Hashing de archivos
│       ├── FormatHelper.php                   ← Formateo de datos
│       ├── ValidationHelper.php               ← Validación de entradas
│       └── AudioFormatHelper.php              ← Capacidades de formatos de audio
│
├── config/
│   ├── app.php                                ← Configuración general
│   ├── database.php                           ← Credenciales MariaDB
│   ├── auth.php                               ← Parámetros de autenticación
│   ├── library.php                            ← Rutas de biblioteca, formatos
│   ├── streaming.php                          ← Transcodificación, calidad
│   ├── playflow.php                           ← Parámetros SSE, timeouts
│   └── nginx.php                              ← Rutas internas X-Accel
│
├── database/
│   ├── migrations/
│   │   ├── 001_create_users_table.sql
│   │   ├── 002_create_artists_table.sql
│   │   ├── ...
│   │   └── (versionadas numéricamente)
│   └── seeds/
│       ├── admin_user.sql
│       └── default_settings.sql
│
├── public/                                    ← Document root de Nginx
│   ├── index.php                              ← Front controller único
│   ├── .htaccess                              ← (fallback, no se usa con Nginx)
│   └── assets/
│       ├── css/
│       │   ├── app.css                        ← Estilos principales
│       │   ├── player.css                     ← Estilos del reproductor
│       │   ├── library.css                    ← Estilos de biblioteca
│       │   └── responsive.css                 ← Media queries
│       ├── js/
│       │   ├── app.js                         ← Inicialización global
│       │   ├── router.js                      ← Navegación AJAX + pushState
│       │   ├── player.js                      ← Reproductor HTML5 Audio
│       │   ├── queue.js                       ← Cola de reproducción
│       │   ├── library.js                     ← Tabla, filtros, vistas
│       │   ├── playflow.js                    ← Cliente SSE + sincronización
│       │   ├── ratings.js                     ← Me gusta, estrellas
│       │   └── utils.js                       ← Utilidades comunes
│       ├── fonts/                             ← (si se descargan localmente)
│       └── images/
│           ├── logo.svg
│           ├── default-cover.svg
│           └── default-avatar.svg
│
├── storage/                                   ← Fuera del document root
│   ├── cache/
│   │   └── transcodes/                        ← Archivos transcodificados
│   ├── covers/
│   │   ├── albums/                            ← Portadas extraídas (original + thumbs)
│   │   └── artists/                           ← Imágenes de artistas
│   ├── avatars/                               ← Avatares de usuarios
│   ├── logs/
│   │   ├── app.log
│   │   ├── scanner.log
│   │   ├── error.log
│   │   └── access.log
│   └── sessions/                              ← Sesiones PHP (si no se usa /tmp)
│
├── scripts/
│   ├── scanner/
│   │   ├── scan.php                           ← CLI: escaneo completo o incremental
│   │   └── scan-status.php                    ← CLI: estado del escaneo en curso
│   ├── maintenance/
│   │   ├── cleanup-transcodes.php             ← Limpieza de caché de transcodificación
│   │   ├── cleanup-sessions.php               ← Limpieza de sesiones expiradas
│   │   ├── update-stats.php                   ← Recálculo de estadísticas
│   │   └── verify-library.php                 ← Verificación de integridad
│   └── install/
│       ├── setup.php                          ← Instalación inicial
│       └── migrate.php                        ← Ejecutor de migraciones
│
├── templates/
│   ├── layouts/
│   │   ├── main.php                           ← Layout principal con reproductor
│   │   ├── auth.php                           ← Layout de autenticación
│   │   └── admin.php                          ← Layout de administración
│   ├── components/
│   │   ├── player-bar.php                     ← Barra inferior del reproductor
│   │   ├── sidebar.php                        ← Navegación lateral
│   │   ├── header.php
│   │   ├── track-row.php                      ← Fila de canción (reutilizable)
│   │   ├── album-card.php                     ← Tarjeta de álbum
│   │   ├── artist-card.php
│   │   ├── pagination.php
│   │   ├── filters.php
│   │   └── playflow-widget.php
│   └── pages/
│       ├── home.php
│       ├── login.php
│       ├── register.php
│       ├── library.php
│       ├── tracks.php
│       ├── album.php
│       ├── artist.php
│       ├── genres.php
│       ├── playlists.php
│       ├── playlist.php
│       ├── favorites.php
│       ├── playflow.php
│       ├── profile.php
│       ├── settings.php
│       └── admin/
│           ├── dashboard.php
│           ├── users.php
│           ├── library.php
│           ├── scanner.php
│           └── settings.php
│
├── vendor/                                    ← Composer (solo getID3)
│   └── james-heinrich/getid3/
│
├── tests/
│   ├── Unit/
│   │   ├── MetadataServiceTest.php
│   │   ├── AuthServiceTest.php
│   │   └── ...
│   └── Integration/
│       ├── ScannerTest.php
│       ├── StreamingTest.php
│       └── ...
│
├── docs/
│   ├── INSTALL.md
│   ├── ARCHITECTURE.md
│   ├── DATABASE.md
│   ├── API.md
│   └── PLAYFLOW.md
│
├── composer.json
├── composer.lock
├── .gitignore
├── .env.example                               ← Variables de entorno (template)
├── .env                                       ← Variables de entorno (no versionado)
└── README.md
```

### Directorios externos al proyecto

```
/Volumes/Music/                                ← Biblioteca musical (ejemplo)
    ├── Rock/
    │   ├── Pink Floyd/
    │   │   ├── The Dark Side of the Moon/
    │   │   │   ├── 01 - Speak to Me.flac
    │   │   │   └── ...
    │   │   └── Wish You Were Here/
    │   └── ...
    ├── Jazz/
    └── ...
```

> [!IMPORTANT]
> La biblioteca musical DEBE estar fuera del directorio del proyecto y fuera del document root de Nginx. Se accede a ella únicamente a través de PHP (autorización) + X-Accel-Redirect (entrega).

---

## 4. Modelo Entidad-Relación de MariaDB

### Diagrama ER

```mermaid
erDiagram
    users ||--o{ user_preferences : has
    users ||--o{ user_privacy : has
    users ||--o{ play_history : generates
    users ||--o{ device_sessions : owns
    users ||--o{ ratings : gives
    users ||--o{ likes : gives
    users ||--o{ playlists : creates
    users ||--o{ playflow_members : joins

    tracks ||--o{ play_history : played_in
    tracks ||--o{ ratings : receives
    tracks ||--o{ likes : receives
    tracks ||--o{ playlist_tracks : included_in
    tracks ||--o{ track_genres : categorized
    tracks ||--o{ playflow_queue : queued_in
    tracks }o--|| albums : belongs_to
    tracks }o--|| artists : performed_by

    artists ||--o{ albums : creates
    artists ||--o{ artist_stats : has

    albums ||--o{ album_stats : has

    genres ||--o{ track_genres : categorizes
    genres ||--o{ genre_stats : has

    playlists ||--o{ playlist_tracks : contains

    playflow_sessions ||--o{ playflow_members : has
    playflow_sessions ||--o{ playflow_queue : has
    playflow_sessions ||--o{ playflow_events : logs

    scan_jobs ||--o{ scan_errors : produces
    library_roots ||--o{ scan_jobs : scanned_by

    tracks ||--o{ track_stats : has

    users {
        int id PK
        varchar username UK
        varchar email UK
        varchar password_hash
        varchar display_name
        varchar avatar_path
        enum role
        boolean email_verified
        varchar email_token
        varchar reset_token
        datetime reset_expires
        datetime last_login
        int login_attempts
        datetime locked_until
        boolean is_active
        datetime created_at
        datetime updated_at
    }

    user_preferences {
        int id PK
        int user_id FK
        varchar theme
        varchar default_view
        int default_quality
        boolean show_technical_info
        varchar language
        int volume
        boolean shuffle
        varchar repeat_mode
        json custom_columns
    }

    user_privacy {
        int id PK
        int user_id FK
        boolean show_activity
        boolean allow_follow
        boolean show_listening
        boolean show_stats
    }

    tracks {
        bigint id PK
        varchar title
        int artist_id FK
        int album_id FK
        varchar album_artist
        int year
        varchar country
        int track_number
        int disc_number
        decimal duration
        varchar format
        varchar codec
        int bitrate
        int sample_rate
        int bit_depth
        int channels
        bigint file_size
        varchar file_path
        varchar file_hash
        varchar cover_path
        boolean has_embedded_cover
        datetime file_modified_at
        datetime created_at
        datetime updated_at
    }

    artists {
        int id PK
        varchar name UK
        varchar sort_name
        varchar image_path
        varchar country
        text bio
        datetime created_at
    }

    albums {
        int id PK
        varchar title
        int artist_id FK
        varchar album_artist
        int year
        varchar country
        varchar cover_path
        int track_count
        int disc_count
        decimal total_duration
        datetime created_at
    }

    genres {
        int id PK
        varchar name UK
        varchar slug UK
    }

    track_genres {
        bigint track_id FK
        int genre_id FK
    }

    library_roots {
        int id PK
        varchar path
        varchar label
        boolean is_active
        datetime last_scan
        datetime created_at
    }

    scan_jobs {
        int id PK
        int library_root_id FK
        enum status
        enum scan_type
        int files_found
        int files_processed
        int files_skipped
        int files_errored
        int tracks_added
        int tracks_updated
        datetime started_at
        datetime finished_at
        text log_path
    }

    scan_errors {
        bigint id PK
        int scan_job_id FK
        varchar file_path
        varchar error_type
        text error_message
        datetime created_at
    }

    play_history {
        bigint id PK
        int user_id FK
        bigint track_id FK
        int device_session_id FK
        int playflow_session_id FK
        decimal duration_listened
        decimal percentage_played
        boolean counted_as_play
        varchar source
        datetime played_at
    }

    device_sessions {
        int id PK
        int user_id FK
        varchar device_id
        varchar device_name
        varchar user_agent
        varchar ip_address
        bigint current_track_id FK
        decimal current_position
        boolean is_playing
        datetime last_heartbeat
        datetime created_at
    }

    ratings {
        bigint id PK
        int user_id FK
        bigint track_id FK
        tinyint score
        datetime created_at
        datetime updated_at
    }

    likes {
        int user_id FK
        bigint track_id FK
        datetime created_at
    }

    playlists {
        int id PK
        int user_id FK
        varchar name
        text description
        varchar cover_path
        boolean is_public
        int track_count
        decimal total_duration
        datetime created_at
        datetime updated_at
    }

    playlist_tracks {
        bigint id PK
        int playlist_id FK
        bigint track_id FK
        int position
        datetime added_at
    }

    playflow_sessions {
        int id PK
        int host_user_id FK
        varchar name
        enum status
        enum control_mode
        boolean is_private
        bigint current_track_id FK
        decimal reference_position
        bigint reference_timestamp
        boolean is_playing
        float playback_rate
        datetime created_at
        datetime updated_at
    }

    playflow_members {
        int id PK
        int session_id FK
        int user_id FK
        int device_session_id FK
        enum role
        boolean is_connected
        datetime joined_at
        datetime last_seen
    }

    playflow_queue {
        bigint id PK
        int session_id FK
        bigint track_id FK
        int position
        int added_by_user_id FK
        datetime added_at
    }

    playflow_events {
        bigint id PK
        int session_id FK
        int user_id FK
        varchar event_type
        json event_data
        datetime created_at
    }

    track_stats {
        bigint track_id PK
        int play_count
        int unique_listeners
        int like_count
        decimal avg_rating
        int rating_count
        decimal popularity_score
        datetime last_played_at
        datetime updated_at
    }

    artist_stats {
        int artist_id PK
        int play_count
        int unique_listeners
        int track_count
        decimal popularity_score
        datetime updated_at
    }

    album_stats {
        int album_id PK
        int play_count
        int unique_listeners
        decimal avg_rating
        decimal popularity_score
        datetime updated_at
    }

    genre_stats {
        int genre_id PK
        int track_count
        int play_count
        decimal popularity_score
        datetime updated_at
    }

    daily_stats {
        int id PK
        date stat_date
        int total_plays
        int unique_users
        int unique_tracks
        bigint most_played_track_id FK
        int most_played_artist_id FK
    }
```

### Notas sobre el esquema

| Aspecto | Decisión | Justificación |
|---|---|---|
| `tracks.id` como BIGINT | Soportar bibliotecas > 100k pistas sin problemas | Futuro-proof |
| `tracks.file_hash` | SHA-256 parcial (primeros 64KB + tamaño) | Suficiente para detectar duplicados sin leer archivos completos |
| `track_genres` tabla pivot | Relación N:M entre tracks y géneros | Una pista puede pertenecer a múltiples géneros |
| `playflow_sessions.reference_timestamp` | BIGINT en milisegundos Unix | Precisión necesaria para sincronización de audio |
| `track_stats` tabla separada | Desnormalización controlada | Evita JOINs pesados en consultas frecuentes; se actualiza periódicamente |
| `play_history.counted_as_play` | Distingue inicio de reproducción real | Solo se cuenta como reproducción si se escuchó > 30 segundos o > 50% |
| `device_sessions` | Una por navegador/dispositivo | Permite reproducción independiente entre dispositivos del mismo usuario |
| `ratings` + `likes` separados | Sistemas de valoración independientes | Diferente semántica: binario vs escala 1-5 |

### Índices clave

```sql
-- Búsquedas frecuentes
CREATE INDEX idx_tracks_artist ON tracks(artist_id);
CREATE INDEX idx_tracks_album ON tracks(album_id);
CREATE INDEX idx_tracks_title ON tracks(title);
CREATE INDEX idx_tracks_year ON tracks(year);
CREATE INDEX idx_tracks_format ON tracks(format);
CREATE INDEX idx_tracks_file_hash ON tracks(file_hash);
CREATE INDEX idx_tracks_file_path ON tracks(file_path);

-- Historial y estadísticas
CREATE INDEX idx_play_history_user_date ON play_history(user_id, played_at);
CREATE INDEX idx_play_history_track ON play_history(track_id, played_at);
CREATE INDEX idx_ratings_user_track ON ratings(user_id, track_id);
CREATE UNIQUE INDEX idx_likes_unique ON likes(user_id, track_id);

-- Playflow
CREATE INDEX idx_playflow_members_session ON playflow_members(session_id, is_connected);
CREATE INDEX idx_playflow_queue_session ON playflow_queue(session_id, position);
CREATE INDEX idx_playflow_events_session ON playflow_events(session_id, created_at);

-- Device sessions
CREATE INDEX idx_device_sessions_user ON device_sessions(user_id, last_heartbeat);
```

---

## 5. Dependencias y paquetes necesarios para macOS M1

### Paquetes a instalar via Homebrew

| Paquete | Comando | Propósito |
|---|---|---|
| Nginx | `brew install nginx` | Servidor web, reverse proxy, X-Accel-Redirect |
| MariaDB | `brew install mariadb` | Base de datos principal |
| FFmpeg | `brew install ffmpeg` | Transcodificación y análisis de audio |
| Composer | `brew install composer` | Gestor de dependencias PHP |

### Extensiones PHP necesarias (ya instaladas)

| Extensión | Estado | Uso |
|---|---|---|
| pdo_mysql | ✅ | Acceso a MariaDB |
| mysqli | ✅ | Alternativa PDO (no se usará directamente) |
| gd | ✅ | Procesamiento de portadas |
| mbstring | ✅ | Strings multibyte (títulos, artistas) |
| curl | ✅ | Gravatar, futuras integraciones |
| fileinfo | ✅ | Detección MIME de archivos |
| intl | ✅ | Internacionalización, ordenación |
| openssl | ✅ | Tokens seguros, hashing |
| session | ✅ | Sesiones de usuario |
| json | ✅ | API AJAX |
| OPcache | ✅ | Rendimiento PHP |
| Argon2id | ✅ | Hashing de contraseñas |

### Dependencias Composer

```json
{
    "require": {
        "php": ">=8.1",
        "james-heinrich/getid3": "^1.9"
    },
    "require-dev": {
        "phpunit/phpunit": "^10.0"
    }
}
```

> [!NOTE]
> **getID3** es la única dependencia externa del proyecto. Todo lo demás se desarrolla internamente o se utiliza como herramientas del sistema (Nginx, MariaDB, FFmpeg). Esta decisión minimiza la superficie de mantenimiento y reduce la complejidad de actualizaciones.

### Recursos externos (CDN, no instalados)

| Recurso | Versión | CDN |
|---|---|---|
| jQuery | 3.7.x | cdnjs.cloudflare.com |
| Font Awesome Free | 6.x | cdnjs.cloudflare.com |

> [!TIP]
> Opcionalmente, se pueden descargar jQuery y Font Awesome localmente para eliminar dependencia de CDN externo, útil si la conexión a Internet del servidor falla.

---

## 6. Estrategia de escaneo de biblioteca

### Arquitectura del escáner

```mermaid
flowchart TD
    Start["Inicio del escaneo"] --> LoadRoots["Cargar library_roots activos"]
    LoadRoots --> ScanDirs["Recorrer directorios recursivamente<br/>RecursiveDirectoryIterator"]
    ScanDirs --> FilterFiles["Filtrar por extensión<br/>.mp3 .flac .wav .aac .m4a .ogg .opus .wma"]
    
    FilterFiles --> CheckDB{"¿Existe en BD<br/>por ruta?"}
    
    CheckDB -->|No existe| NewFile["Archivo nuevo"]
    CheckDB -->|Sí existe| CheckMod{"¿file_modified_at<br/>cambió?"}
    
    CheckMod -->|No cambió| Skip["Omitir"]
    CheckMod -->|Cambió| UpdateFile["Archivo modificado"]
    
    NewFile --> CalcHash["Calcular hash parcial<br/>SHA-256 (64KB + size)"]
    UpdateFile --> CalcHash
    
    CalcHash --> CheckDup{"¿Hash duplicado?"}
    CheckDup -->|Sí| MarkDup["Marcar como duplicado<br/>Registrar en scan_errors"]
    CheckDup -->|No| ReadMeta["Leer metadatos<br/>getID3"]
    
    ReadMeta --> ValidMeta{"¿Metadatos válidos?"}
    ValidMeta -->|No| FFprobe["Intentar con FFprobe"]
    ValidMeta -->|Sí| ExtractCover["Extraer portada"]
    FFprobe --> ValidMeta2{"¿Válidos?"}
    ValidMeta2 -->|No| MarkError["Registrar error"]
    ValidMeta2 -->|Sí| ExtractCover
    
    ExtractCover --> ResolveArtist["Resolver/crear Artist"]
    ResolveArtist --> ResolveAlbum["Resolver/crear Album"]
    ResolveAlbum --> ResolveGenres["Resolver/crear Genres"]
    ResolveGenres --> SaveTrack["INSERT/UPDATE Track"]
    
    SaveTrack --> UpdateProgress["Actualizar progreso"]
    Skip --> UpdateProgress
    MarkDup --> UpdateProgress
    MarkError --> UpdateProgress
    
    UpdateProgress --> NextFile{"¿Más archivos?"}
    NextFile -->|Sí| CheckDB
    NextFile -->|No| Orphans["Detectar huérfanos<br/>(tracks en BD sin archivo)"]
    Orphans --> Finish["Finalizar scan_job<br/>Registrar estadísticas"]
```

### Tipos de escaneo

| Tipo | Descripción | Cuándo |
|---|---|---|
| **Completo** | Recorre todos los archivos, recalcula hashes | Primera vez, o manualmente |
| **Incremental** | Solo archivos nuevos o modificados (por mtime) | Escaneos programados |
| **Verificación** | Comprueba que los archivos registrados siguen existiendo | Mantenimiento periódico |

### Estrategia de hashing

El hash parcial SHA-256 lee solo los primeros 64 KB del archivo concatenados con su tamaño total. Esto es suficiente para detectar duplicados con alta fiabilidad sin necesidad de leer archivos completos de cientos de MB (caso FLAC).

```php
function partialHash(string $path): string {
    $size = filesize($path);
    $handle = fopen($path, 'rb');
    $chunk = fread($handle, 65536); // 64 KB
    fclose($handle);
    return hash('sha256', $chunk . $size);
}
```

### Rendimiento esperado

| Biblioteca | getID3 (estimado) | FFprobe (estimado) |
|---|---|---|
| 1,000 archivos | ~10-20 seg | ~50-100 seg |
| 10,000 archivos | ~2-3 min | ~8-15 min |
| 50,000 archivos | ~10-15 min | ~40-75 min |

> [!TIP]
> El escaneo incremental tras el primero completo será mucho más rápido: solo procesará archivos cuyo `mtime` haya cambiado, ignorando los demás.

### Ejecución

- **Manual:** `php scripts/scanner/scan.php --type=full --root=/path/to/music`
- **Programado:** launchd plist ejecutando el escaneo incremental cada 6 horas
- **Web:** Botón en panel de administración que lanza el escaneo en background (vía `exec()` con `nohup`)
- **Progreso:** El script actualiza `scan_jobs` en BD; la interfaz consulta por AJAX

---

## 7. Estrategia de reproducción y transcodificación

### Flujo de reproducción

```mermaid
sequenceDiagram
    participant B as Navegador
    participant JS as Player.js
    participant N as Nginx
    participant P as PHP (StreamController)
    participant FS as Sistema de archivos
    participant FF as FFmpeg

    JS->>N: GET /stream/{trackId}?format=auto
    N->>P: FastCGI
    P->>P: Verificar autenticación
    P->>P: Verificar permisos
    P->>P: Consultar track en BD
    
    alt Formato compatible con navegador
        P->>N: X-Accel-Redirect: /internal/music/path/to/file.flac
        N->>FS: Leer archivo
        FS-->>N: Audio (con soporte Range)
        N-->>B: 200/206 + audio stream
    else Necesita transcodificación
        P->>P: ¿Existe en caché transcodificada?
        alt En caché
            P->>N: X-Accel-Redirect: /internal/transcodes/hash.opus
            N->>FS: Leer transcodificación cacheada
            FS-->>N: Audio
            N-->>B: 200/206 + audio stream
        else No en caché
            P->>FF: ffmpeg -i input -c:a libopus -b:a 128k output
            FF-->>FS: Archivo transcodificado
            P->>N: X-Accel-Redirect: /internal/transcodes/hash.opus
            N->>FS: Leer
            FS-->>N: Audio
            N-->>B: 200/206 + audio stream
        end
    end
    
    JS->>JS: HTML5 Audio reproduce el stream
```

### Matriz de compatibilidad de formatos

| Formato origen | Chrome | Firefox | Safari | ¿Transcodificar? |
|---|---|---|---|---|
| MP3 | ✅ | ✅ | ✅ | No |
| AAC/M4A | ✅ | ✅ | ✅ | No |
| OGG Vorbis | ✅ | ✅ | ❌ | Safari → M4A |
| OPUS | ✅ | ✅ | ✅* | Raro, normalmente no |
| FLAC | ✅ | ✅ | ✅ | No (modern browsers) |
| WAV | ✅ | ✅ | ✅ | Opcional por tamaño |
| WMA | ❌ | ❌ | ❌ | Sí → MP3/OPUS |

\* Safari soporta Opus desde Safari 15 en contenedor CAF/WebM, pero no en Ogg.

### Estrategia de decisión de formato

```
1. El navegador envía su User-Agent y opcionalmente Accept headers.
2. PHP determina el formato origen del archivo.
3. Si el formato es compatible con el navegador → X-Accel-Redirect directo.
4. Si no es compatible:
   a. Buscar en caché de transcodes (por hash del archivo + formato destino).
   b. Si existe caché → X-Accel-Redirect al transcode cacheado.
   c. Si no existe → Transcodificar a OPUS 128k (o MP3 como fallback).
   d. Guardar en caché para futuras peticiones.
   e. X-Accel-Redirect al resultado.
```

### Configuración de transcodificación

| Parámetro | Valor por defecto | Configurable |
|---|---|---|
| Formato destino preferido | OPUS | Sí |
| Formato fallback | MP3 | Sí |
| Bitrate OPUS | 128 kbps | Sí |
| Bitrate MP3 | 192 kbps | Sí |
| Directorio de caché | `/storage/cache/transcodes/` | Sí |
| TTL de caché | 30 días | Sí |
| Tamaño máximo de caché | Configurable | Sí |

### Configuración Nginx para X-Accel-Redirect

```nginx
# Rutas internas — no accesibles directamente
location /internal/music/ {
    internal;
    alias /Volumes/Music/;  # Ruta a la biblioteca
    # Nginx maneja Range requests automáticamente
}

location /internal/transcodes/ {
    internal;
    alias /path/to/melenudos/storage/cache/transcodes/;
}

location /internal/covers/ {
    internal;
    alias /path/to/melenudos/storage/covers/;
    expires 30d;
    add_header Cache-Control "public, immutable";
}
```

### HTTP Range y seeking

Nginx soporta Range requests de forma nativa en archivos estáticos. Con `X-Accel-Redirect`, el navegador puede hacer seek dentro de la canción sin que PHP intervenga:

- El navegador envía: `Range: bytes=1048576-`
- Nginx responde: `206 Partial Content` con `Content-Range`
- El reproductor HTML5 Audio gestiona el buffering automáticamente

---

## 8. Diseño técnico del sistema Playflow

### Arquitectura de Playflow

```mermaid
stateDiagram-v2
    [*] --> Individual: Usuario reproduce solo

    Individual --> PublicActivity: Activa "compartir actividad"
    PublicActivity --> Individual: Desactiva compartir

    Individual --> Session: Crea sesión Playflow
    PublicActivity --> Session: Crea sesión Playflow
    Session --> Individual: Cierra sesión

    state Session {
        [*] --> Playing
        Playing --> Paused: Pause
        Paused --> Playing: Play
        Playing --> Seeking: Seek
        Seeking --> Playing: Seek complete
        Playing --> TrackChange: Siguiente/anterior
        TrackChange --> Playing: Nueva pista cargada
    }

    state PublicActivity {
        ShowNowPlaying: Otros ven qué escucha
        ShowNowPlaying --> JoinPlayback: "Escuchar lo mismo"
    }
```

### Tres modalidades detalladas

#### A. Reproducción individual

- Comportamiento por defecto. Sin comunicación SSE.
- Estado del reproductor guardado en `device_sessions` (heartbeat cada 30 segundos vía AJAX).
- Historial registrado en `play_history`.

#### B. Playflow público (actividad visible)

- El usuario activa `show_listening = true` en `user_privacy`.
- Un endpoint AJAX `/api/playflow/activity` devuelve la actividad de usuarios autorizados.
- Los datos se obtienen de `device_sessions` (última actualización de cada usuario).
- **"Escuchar lo mismo"**: carga la misma canción en el reproductor del observador, sin sincronización continua.
- No requiere SSE. Se actualiza por polling AJAX cada 10-15 segundos.

#### C. Sesiones sincronizadas

Este es el componente más complejo. Arquitectura detallada:

```mermaid
sequenceDiagram
    participant Host as Anfitrión
    participant Server as Servidor PHP
    participant DB as MariaDB
    participant SSE as SSE Broadcaster
    participant F1 as Seguidor 1
    participant F2 as Seguidor 2

    Host->>Server: POST /api/playflow/create
    Server->>DB: INSERT playflow_session
    Server-->>Host: session_id

    F1->>Server: POST /api/playflow/join/{session_id}
    Server->>DB: INSERT playflow_member
    Server-->>F1: Estado actual de la sesión

    F1->>SSE: GET /api/sse/playflow/{session_id}
    F2->>SSE: GET /api/sse/playflow/{session_id}

    Note over Host,F2: Sesión activa

    Host->>Server: POST /api/playflow/play
    Server->>DB: UPDATE playflow_session (is_playing, reference_position, reference_timestamp)
    Server->>DB: INSERT playflow_event
    
    loop SSE polling cada 2s
        SSE->>DB: SELECT changed? FROM playflow_sessions
        DB-->>SSE: Estado actualizado
        SSE-->>F1: event: sync\ndata: {track, position, timestamp, playing}
        SSE-->>F2: event: sync\ndata: {track, position, timestamp, playing}
    end

    F1->>F1: Calcular posición esperada
    F1->>F1: Corregir drift si > 500ms
    F2->>F2: Calcular posición esperada
    F2->>F2: Corregir drift si > 500ms

    Host->>Server: POST /api/playflow/seek {position: 45.2}
    Server->>DB: UPDATE reference_position=45.2, reference_timestamp=NOW_MS
```

### Sincronización de reloj

```javascript
// Cliente: estimar desfase con el servidor
class ClockSync {
    constructor() {
        this.offset = 0;
        this.samples = [];
    }
    
    async calibrate(iterations = 5) {
        this.samples = [];
        for (let i = 0; i < iterations; i++) {
            const t1 = Date.now();
            const response = await fetch('/api/time');
            const t2 = Date.now();
            const serverTime = (await response.json()).timestamp;
            const rtt = t2 - t1;
            const offset = serverTime - (t1 + rtt / 2);
            this.samples.push(offset);
            await new Promise(r => setTimeout(r, 200));
        }
        // Mediana para ignorar outliers
        this.samples.sort((a, b) => a - b);
        this.offset = this.samples[Math.floor(this.samples.length / 2)];
    }
    
    serverNow() {
        return Date.now() + this.offset;
    }
}
```

### Corrección de drift del reproductor

```javascript
class PlayflowSync {
    constructor(audioElement, clockSync) {
        this.audio = audioElement;
        this.clock = clockSync;
        this.checkInterval = null;
    }
    
    onSyncEvent(state) {
        if (!state.is_playing) {
            this.audio.pause();
            this.audio.currentTime = state.reference_position / 1000;
            return;
        }
        
        const expectedPosition = this.calculatePosition(state);
        const actualPosition = this.audio.currentTime * 1000; // a ms
        const drift = Math.abs(expectedPosition - actualPosition);
        
        if (drift > 500) {
            // Drift grande: seek directo
            this.audio.currentTime = expectedPosition / 1000;
        } else if (drift > 100) {
            // Drift pequeño: ajuste suave de velocidad
            this.audio.playbackRate = expectedPosition > actualPosition ? 1.03 : 0.97;
            setTimeout(() => this.audio.playbackRate = 1.0, 2000);
        }
        
        if (this.audio.paused) {
            this.audio.play().catch(e => {
                // Autoplay bloqueado por el navegador
                this.showPlayButton();
            });
        }
    }
    
    calculatePosition(state) {
        const serverNow = this.clock.serverNow();
        const elapsed = serverNow - state.reference_timestamp;
        return state.reference_position + (elapsed * state.playback_rate);
    }
}
```

### Modelo de datos de Playflow en MariaDB

La tabla `playflow_sessions` almacena el estado canónico:

| Campo | Tipo | Descripción |
|---|---|---|
| `reference_position` | DECIMAL(10,3) | Posición en milisegundos en el momento de la referencia |
| `reference_timestamp` | BIGINT | Unix timestamp en milisegundos del servidor |
| `is_playing` | BOOLEAN | ¿Está reproduciéndose? |
| `playback_rate` | FLOAT | Velocidad (normalmente 1.0) |

Los clientes **nunca escriben la posición actual de su reproductor** en la base de datos. En su lugar, calculan la posición esperada localmente usando la fórmula:

```
posición_actual = reference_position + (servidor_ahora - reference_timestamp) × playback_rate
```

Esto elimina la necesidad de escrituras constantes en MariaDB.

### Eventos SSE del Playflow

| Evento | Datos | Cuándo |
|---|---|---|
| `sync` | track_id, position, timestamp, is_playing, rate | Cambio de estado |
| `track_change` | track_id, queue_position | Nueva canción |
| `queue_update` | queue completa | Cambio en la cola |
| `member_join` | user_id, device | Nuevo miembro |
| `member_leave` | user_id, device | Miembro se desconecta |
| `session_end` | - | Sesión cerrada |

### Pool PHP-FPM dedicado para SSE

```ini
; /usr/local/etc/php-fpm.d/sse.conf (o equivalente Homebrew)
[sse]
user = <tu-usuario>
group = staff
listen = /tmp/php-fpm-sse.sock
listen.owner = <tu-usuario>
listen.group = staff

pm = dynamic
pm.max_children = 20
pm.start_servers = 5
pm.min_spare_servers = 3
pm.max_spare_servers = 10

; Sin límite de tiempo para SSE
request_terminate_timeout = 3600

; Menor memoria que el pool principal
php_admin_value[memory_limit] = 32M
php_admin_value[max_execution_time] = 3600
```

### Permisos de control

| Modo | Quién controla | Descripción |
|---|---|---|
| `host_only` | Solo el anfitrión | Los seguidores solo escuchan |
| `shared` | Anfitrión + miembros autorizados | Cualquier miembro puede play/pause/skip/seek |

---

## 9. Riesgos técnicos y posibles cuellos de botella

### Riesgo CRÍTICO

| # | Riesgo | Impacto | Mitigación |
|---|---|---|---|
| 1 | **Espacio en disco: 33 GB libres** | La biblioteca musical + transcodes + portadas pueden agotar el disco | Evaluar almacenamiento externo. Política agresiva de limpieza de transcodes. Monitorización de disco. |

### Riesgos ALTOS

| # | Riesgo | Impacto | Mitigación |
|---|---|---|---|
| 2 | **Workers PHP-FPM agotados por SSE** | Si muchos dispositivos se conectan, las peticiones HTTP normales se bloquean | Pool SSE dedicado con límite propio. Timeout de reconexión forzada (30 min). Monitor de workers. |
| 3 | **Transcodificación bloqueante** | FFmpeg puede tardar varios segundos en transcodificar un archivo largo, bloqueando el worker | Transcodificar en background (exec + nohup), polling del cliente. Caché agresiva. |
| 4 | **IP dinámica + DDNS** | Cortes de acceso cuando cambia la IP pública | Configurar DDNS con intervalo de actualización corto (1-5 min). Scripts de verificación. |

### Riesgos MEDIOS

| # | Riesgo | Impacto | Mitigación |
|---|---|---|---|
| 5 | **Autoplay bloqueado por navegadores** | La sincronización Playflow no puede iniciar reproducción sin interacción del usuario | UI explícita con botón "Unirse" que cuenta como interacción. Detectar y solicitar acción. |
| 6 | **Precisión de sincronización Playflow** | Drift entre dispositivos puede ser perceptible | Calibración de reloj. Corrección suave de velocidad. Threshold configurable. |
| 7 | **Primer escaneo lento en bibliotecas grandes** | Un escaneo de 50k archivos puede tardar 15+ minutos | Progreso visible. Ejecutar en background. No bloquear la UI. |
| 8 | **Metadatos inconsistentes o ausentes** | Tags ID3 mal escritos, sin portada, artistas duplicados con variantes de nombre | Normalización de strings. Tratamiento de "Unknown". Edición manual futura. |
| 9 | **Comunicación Ubuntu ↔ Mac mini** | Latencia añadida, posible inestabilidad de red local | Keep-alive en proxy. Timeouts generosos. Health checks. |

### Riesgos BAJOS

| # | Riesgo | Impacto | Mitigación |
|---|---|---|---|
| 10 | **Safari quirks con formatos de audio** | Safari puede no soportar OGG, Opus en Ogg | Transcodificación automática. Detección de User-Agent. |
| 11 | **MariaDB sin tuning** | Rendimiento subóptimo en consultas complejas de estadísticas | Configuración básica inicial. Optimizar tras medir. Índices adecuados. |
| 12 | **Actualizaciones de macOS** | Pueden romper configuraciones de Homebrew, PHP-FPM, launchd | Documentar versiones. Probar antes de actualizar. Backups. |

### Cuellos de botella potenciales

```mermaid
flowchart LR
    subgraph Bottlenecks["Posibles cuellos de botella"]
        Disk["💾 Disco<br/>33 GB libres"]
        Workers["⚙️ Workers PHP-FPM<br/>Pool finito"]
        FFmpeg_BN["🔧 FFmpeg<br/>CPU M1 compartida"]
        DB_BN["🗃️ MariaDB<br/>Polling SSE"]
        Net["🌐 Ancho de banda<br/>Subida doméstica"]
    end

    style Disk fill:#ff6b6b,color:#fff
    style Workers fill:#ffa502,color:#fff
    style FFmpeg_BN fill:#ffa502,color:#fff
    style DB_BN fill:#2ed573,color:#fff
    style Net fill:#ffa502,color:#fff
```

| Cuello de botella | Severidad | Escala afectada | Acción |
|---|---|---|---|
| Espacio en disco | 🔴 Crítico | Ahora mismo | **Evaluar antes de empezar** |
| Workers PHP-FPM | 🟡 Medio | > 15 dispositivos simultáneos | Pool dedicado SSE |
| CPU (transcodificación) | 🟡 Medio | > 3 transcodes simultáneos | Cola de transcodificación, caché |
| Ancho de banda de subida | 🟡 Medio | > 5 streams simultáneos remotos | Calidad adaptable, límite de bitrate |
| MariaDB polling | 🟢 Bajo | > 50 conexiones SSE | Aceptable a esta escala |

---

## 10. Orden de implementación con dependencias

```mermaid
flowchart TD
    F0["Fase 0: Preparación técnica<br/>Instalar Nginx, MariaDB, FFmpeg, getID3<br/>Configurar PHP-FPM pools<br/>Estructura de directorios<br/>Git init"]
    
    F1["Fase 1: Núcleo de aplicación<br/>Config, Router, PDO, Controladores<br/>Middleware, Errores, Migraciones<br/>View engine, Layout principal<br/>Assets base (CSS/JS)"]
    
    F2["Fase 2: Sistema de usuarios<br/>Registro, Login, Logout<br/>Recuperación contraseña<br/>Perfil, Preferencias<br/>Roles, Permisos, Admin"]
    
    F3["Fase 3: Biblioteca y escáner<br/>Configuración de directorios<br/>Escaneo recursivo con getID3<br/>Metadatos, portadas, duplicados<br/>Panel de progreso<br/>launchd para escaneos"]
    
    F4["Fase 4: Reproductor y streaming<br/>HTML5 Audio player<br/>Streaming con X-Accel-Redirect<br/>Transcodificación FFmpeg<br/>HTTP Range, seeking<br/>Cola, persistencia<br/>Reproducción independiente por usuario"]
    
    F5["Fase 5: Clasificación musical<br/>Me gusta, Valoraciones<br/>Historial de reproducciones<br/>Estadísticas y rankings<br/>Filtros, vista técnica<br/>Columnas configurables"]
    
    F6["Fase 6: Playflow<br/>Actividad pública<br/>Sesiones sincronizadas<br/>SSE + pool dedicado<br/>Sincronización de reloj<br/>Corrección de drift<br/>Control host/compartido"]
    
    F7["Fase 7: Consolidación<br/>Pruebas de concurrencia<br/>Optimización SQL<br/>Pruebas cross-browser<br/>Pruebas en TV<br/>Backups, monitorización<br/>Documentación final"]

    F0 --> F1
    F1 --> F2
    F2 --> F3
    F3 --> F4
    F4 --> F5
    F4 --> F6
    F5 --> F7
    F6 --> F7
```

### Dependencias entre módulos

| Fase | Depende de | Componentes bloqueantes |
|---|---|---|
| **Fase 0** | Nada | Homebrew, hardware |
| **Fase 1** | Fase 0 | Nginx, MariaDB, PHP-FPM funcionando |
| **Fase 2** | Fase 1 | Router, Database, Migrations, View engine |
| **Fase 3** | Fase 2 | Auth (para admin del escáner), getID3, FFprobe |
| **Fase 4** | Fase 3 | Tracks en BD, Nginx X-Accel-Redirect, FFmpeg |
| **Fase 5** | Fase 4 | Reproductor funcional (para registrar plays), Tracks |
| **Fase 6** | Fase 4 | Reproductor funcional, SSE pool, Device sessions |
| **Fase 7** | Fases 5 + 6 | Todo el sistema completo |

> [!IMPORTANT]
> Las Fases 5 y 6 pueden desarrollarse en paralelo tras la Fase 4, ya que no dependen una de la otra. La Fase 6 (Playflow) es la más compleja técnicamente y se beneficia de tener el reproductor estabilizado primero.

### Estimación de esfuerzo por fase

| Fase | Complejidad | Archivos estimados | Tablas BD |
|---|---|---|---|
| Fase 0 | Baja | ~5 configs | 0 |
| Fase 1 | Media | ~20 | 1 (migrations) |
| Fase 2 | Media-Alta | ~25 | 4 (users, preferences, privacy, identities) |
| Fase 3 | Alta | ~20 | 8 (tracks, artists, albums, genres, track_genres, library_roots, scan_jobs, scan_errors) |
| Fase 4 | Alta | ~15 | 3 (device_sessions, play_sessions, playback_events) |
| Fase 5 | Media | ~15 | 7 (ratings, likes, play_history, track_stats, artist_stats, album_stats, genre_stats, daily_stats) |
| Fase 6 | Muy Alta | ~15 | 4 (playflow_sessions, playflow_members, playflow_queue, playflow_events) |
| Fase 7 | Media | ~10 (tests, docs) | 0 |

---

## Resumen de decisiones técnicas clave

| Área | Decisión | Alternativa descartada | Razón |
|---|---|---|---|
| Metadatos | getID3 principal + FFprobe validación | Solo FFprobe | getID3 es ~5x más rápido para lotes (sin fork), mejor soporte de tags ID3 |
| Streaming | X-Accel-Redirect vía Nginx | PHP readfile() / fpassthru() | Libera workers PHP, Nginx gestiona Range requests nativamente |
| Transcodificación | Bajo demanda + caché | Preventiva completa | Ahorra disco (33 GB limitados), solo transcodifica lo que realmente se reproduce |
| Playflow tiempo real | SSE con pool PHP-FPM dedicado | WebSockets, Long polling | SSE tiene reconnect nativo, no requiere Node.js, funciona bien con PHP-FPM |
| Sincronización | Reference timestamp + cálculo local | Enviar posición por SSE cada segundo | Elimina escrituras constantes en BD, precisión suficiente |
| Navegación SPA-like | AJAX + pushState sobre layout persistente | SPA completa (React/Vue) | Mantiene el reproductor sin recargar, no requiere frameworks JS pesados |
| Sesiones PHP | Ficheros (default) | Redis, Memcached | Suficiente para 5-20 usuarios, sin dependencias adicionales |
| Hashing de archivos | SHA-256 parcial (64 KB + size) | SHA-256 completo, MD5 | Balance entre fiabilidad y velocidad de escaneo |
| Portadas | Extracción a disco + thumbnails | Servir desde tag ID3 en cada petición | Evita leer archivos de audio para servir portadas |

---

## Próximo paso

> [!IMPORTANT]
> **Acción requerida antes de continuar:** Necesito que evalúes el problema de espacio en disco (33 GB libres). ¿Cuánto ocupa tu biblioteca musical? ¿Hay datos que puedas liberar? ¿Tienes un disco externo disponible?
>
> Una vez validado este documento, procederemos con la **Fase 0: Preparación técnica** — instalación de Nginx, MariaDB, FFmpeg, configuración de PHP-FPM y creación de la estructura de directorios.
