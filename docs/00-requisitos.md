# 00 · Requisitos del proyecto (prompt maestro)

> Fuente de verdad de lo que se ha pedido. Si algo de este documento entra en conflicto con otro, **este manda**, salvo que exista un ADR posterior en [`decisions/`](decisions/) que lo modifique expresamente.

## 1. Descripción

**Melenudos** es una plataforma musical privada, alojada en hardware propio, para uso personal y familiar (inicialmente < 10 usuarios). Dominio `melenudos.com`, con posibilidad de migrar a `musica.melenudos.com`.

Reproductor web con biblioteca centralizada, multiusuario, reproducción independiente por usuario/dispositivo, clasificación musical y escucha compartida en tiempo real (**Playflow**).

Experiencia visual = **Spotify** (moderna, portadas, listas, recomendaciones) + **Cog** (técnica: tablas configurables, codec, bitrate, sample rate, bit depth, metadatos).

**Prohibido:** Navidrome, Ampache, Plex, Jellyfin u otro servidor musical de terceros. Se desarrolla desde cero. Modular, escalable, documentado, mantenible.

## 2. Infraestructura

| Elemento | Detalle |
|---|---|
| Servidor principal | Mac mini M1, 16 GB RAM, SSD 1 TB, macOS, Ethernet. Futuro posible: Mac mini M4 |
| Servidor de entrada | Ubuntu 22.04 + Virtualmin, dominio melenudos.com, IP pública dinámica |
| Conectividad | Fibra 1 Gbit simétrica |
| Red | DDNS → Ubuntu como proxy inverso (opcional/indiferente para la app) → Mac mini por red privada |
| HTTPS | Obligatorio en el acceso público |
| Portabilidad | Rutas independientes del SO y del dominio |
| Seguridad de red | MariaDB y directorios de almacenamiento nunca expuestos a Internet |

## 3. Stack obligatorio

- **Backend:** PHP 8.x, PHP-FPM, arquitectura modular propia, PDO, MariaDB, **sin ORM**, separación controladores / servicios / repositorios / modelos.
- **Frontend:** HTML5, CSS3, JavaScript, **jQuery** (AJAX/eventos), HTML5 Audio, Font Awesome Free (CDN), responsive (PC, móvil, TV).
- **Prohibido:** React, Vue, Angular, Next.js, Node.js, frameworks JS de servidor. Sin dependencias innecesarias.
- **Servidor web:** Nginx + PHP-FPM, reverse proxy, compresión, caché estática, entrega de audio con mecanismos eficientes de Nginx (`X-Accel-Redirect`).
- **Multimedia:** FFmpeg como proceso externo bajo demanda (no servicio permanente), getID3/TagLib para metadatos, procesamiento de portadas, transcodificación bajo demanda con caché temporal.
- **Procesos auxiliares:** scripts CLI PHP, `launchd`, SSE para Playflow, AJAX complementario. **Sin Redis** inicialmente.

## 4. Estructura conceptual

```
/app (Core, Controllers, Models, Repositories, Services, Middleware, Helpers)
/config
/database (migrations, seeds)
/public/assets (css, js, fonts, images)
/storage (cache, covers, transcodes, logs)
/scripts (scanner, maintenance, statistics)
/templates (layouts, components, pages)
```

La biblioteca musical original vive **fuera** del directorio público y de la aplicación; los archivos multimedia están separados de los registros de usuarios y de la BD.

## 5. Módulos funcionales

### M1 · Usuarios
Registro (activable/desactivable por admin), login/logout, verificación de email, recuperación y cambio de contraseña, perfil, username único, avatar + Gravatar opcional, preferencias, roles y permisos, gestión admin de cuentas. Auth inicial email+contraseña; arquitectura preparada para OAuth (sin implementarlo). `password_hash`/`password_verify`, Argon2id si disponible, sesiones seguras, cookies HttpOnly+Secure, CSRF, rate limiting de login, validación de entradas.

### M2 · Biblioteca y escáner
Directorios configurables, escaneo recursivo, detección de formatos (MP3, FLAC, WAV, AAC, M4A, OGG, OPUS, WMA si es viable), duplicados, archivos dañados, ID3/otros tags, portadas incrustadas, info técnica, artistas/álbumes/géneros, detección de cambios, actualización sin duplicar. Manual y programado. Progreso %, encontrados, procesados, omitidos, errores, tiempo, registro de actividad. **No modificar/renombrar/eliminar originales.** Ruta física ↔ identificador interno estable. Hashes para duplicados sin recalcular innecesariamente.

### M3 · Metadatos y clasificación
Por pista: título, artista, álbum, artista del álbum, género, año, país, nº pista/disco, duración, formato, codec, bitrate, sample rate, bit depth, canales, tamaño, ruta, portada, fecha de incorporación. Relaciones artista/álbum/género/canción. Filtros: género, artista, álbum, año, país, duración, bitrate, formato, codec, sample rate, bit depth, valoración, reproducciones, popularidad. Orden asc/desc. Columnas mostrables/ocultables.

### M4 · Reproductor
HTML5 Audio propio: play/pausa, anterior/siguiente, progreso, volumen, mute, aleatorio, repetir canción/lista, cola, listas, portada y metadatos, persistencia de posición, recuperación tras recarga. Reproducción **independiente por usuario y por dispositivo**; nunca interfiere entre usuarios.

### M5 · Streaming y transcodificación
Original si el navegador es compatible; si no, FFmpeg bajo demanda. HTTP Range / 206, seek, streaming progresivo, autorización previa, protección de rutas físicas, caché de transcodificados, `X-Accel-Redirect`. **No transcodificar la biblioteca preventivamente.** Formato de salida según capacidades del navegador y necesidades.

### M6 · Valoraciones y popularidad
**Me gusta** (1 por usuario/canción, reversible) y **estrellas 1–5** (1 por usuario/canción, modificable/eliminable). Estadísticas individuales y globales (reproducciones, oyentes únicos, likes, media, nº valoraciones, popularidad, rankings de canciones/artistas/álbumes/géneros). **Sin recalcular en cada consulta:** agregaciones y procesos periódicos.

### M7 · Historial y estadísticas
Por reproducción: usuario, canción, fecha/hora, duración escuchada, % reproducido, dispositivo, origen, sesión. Distinguir *iniciada* de *suficientemente escuchada*. Estadísticas personales y globales.

### M8 · Playflow
- **A. Individual:** cada usuario escucha por su cuenta.
- **B. Público:** visibilidad activable; otros usuarios autorizados ven canción, artista, álbum, portada, país, posición aproximada, estado, nº de dispositivos; acción «Escuchar lo mismo».
- **C. Sincronizado:** anfitrión + seguidores (p. ej. salón, TV, dormitorio), misma canción y cola. Sincroniza cambio de canción, pausa, reanudación, seek, cola compartida, altas/bajas, reconexión, corrección de desfase. **Cada dispositivo reproduce su propio flujo desde el servidor** (no hay flujo mezclado). SSE para eventos + AJAX para control. El servidor guarda estado, canción, posición y referencia temporal; **no escribir la posición en MariaDB cada segundo** (heartbeats). Permisos: solo anfitrión / control compartido. Sesiones privadas o visibles a familiares autorizados. Respetar restricciones de autoplay del navegador.

## 6. Base de datos

MariaDB, InnoDB, utf8mb4, esquema normalizado con FKs e índices adecuados, ampliable. Tablas previstas:

- **Usuarios:** `users`, `user_identities`, `user_preferences`, `user_privacy`
- **Biblioteca:** `tracks`, `artists`, `albums`, `genres`, `track_genres`, `library_roots`, `scan_jobs`, `scan_errors`
- **Reproducción:** `play_history`, `play_sessions`, `device_sessions`, `playback_events`
- **Valoraciones:** `ratings`, `likes`
- **Listas:** `playlists`, `playlist_tracks`
- **Playflow:** `playflow_sessions`, `playflow_members`, `playflow_queue`, `playflow_events`
- **Estadísticas:** `track_stats`, `artist_stats`, `album_stats`, `genre_stats`, `daily_stats`

## 7. Interfaz

Oscura, moderna, responsive. Navegación: Inicio, Biblioteca, Canciones, Álbumes, Artistas, Géneros, Listas, Favoritos, Playflow, Perfil, Administración. Inicio: reciente, más escuchadas, álbumes destacados, géneros favoritos, recomendaciones, actividad de familiares (si autorizada). Biblioteca: vista visual (portadas) y vista técnica (tabla configurable, filtros avanzados: año, país, duración, puntuación, género; calidad de audio; orden por metadatos; valoraciones y reproducciones). Reproductor persistente inferior (portada, título, artista, controles, progreso, volumen, cola, estado Playflow) **sin interrumpirse al navegar**.

## 8. Seguridad y privacidad

Biblioteca no accesible desde Internet; todo archivo requiere autorización; permisos por rol; expiración de sesiones; CSRF; validación de todas las peticiones; PDO con consultas preparadas; límite de intentos de login; rutas internas protegidas; errores técnicos nunca visibles al usuario (log en archivos privados); visibilidad Playflow desactivable; actividad privada solo con autorización. Plataforma privada, sin publicidad ni monetización. El acceso de terceros debe respetar los derechos aplicables a los archivos almacenados.

## 9. Fases

| Fase | Contenido | Entregable |
|---|---|---|
| 0 | Preparación técnica (Homebrew, Nginx, PHP/FPM, MariaDB, FFmpeg, getID3/TagLib, directorios, permisos, launchd, Git) | Entorno funcional y documentado |
| 1 | Núcleo (config, PDO, router, controladores, repos, servicios, errores, migraciones, plantilla, UI base) | Aplicación web operativa |
| 2 | Usuarios (registro, login, logout, recuperación, perfil, preferencias, roles) | Multiusuario funcional |
| 3 | Biblioteca y escáner | Biblioteca indexada y consultable |
| 4 | Reproductor (original, transcodificación, controles, cola, persistencia, Range, autorización, simultaneidad) | Reproductor independiente |
| 5 | Clasificación (likes, valoraciones, historial, estadísticas, rankings, filtros, vista técnica) | Clasificación completa |
| 6 | Playflow | Escucha sincronizada |
| 7 | Consolidación (concurrencia, SQL, seguridad, navegadores, TV, backups, monitorización, docs) | Producto estable |

## 10. Reglas de trabajo del agente

1. No generar toda la app de una vez. 2. Presentar arquitectura y esquema antes de programar. 3. Esperar validación. 4. Trabajar por módulos/fases. 5. Sin dependencias innecesarias. 6. Sin Node.js ni frameworks JS. 7. Sin servidores musicales de terceros. 8. No modificar/eliminar originales. 9. No duplicar funcionalidad/lógica entre módulos. 10. Código documentado y legible. 11. Consultas preparadas y validación estricta. 12. Migraciones SQL versionadas. 13. Pruebas de funcionalidades críticas. 14. Sin optimizaciones prematuras. 15. Priorizar estabilidad, seguridad y mantenimiento.

**Al cerrar cada fase** se entrega: archivos creados/modificados, estructura de directorios, cambios en BD, dependencias añadidas, pruebas realizadas, errores conocidos, instrucciones para continuar. **No se avanza hasta que la fase esté probada y validada.**

> **Prioridad absoluta:** un núcleo sólido antes de funcionalidades visuales o sociales avanzadas.
