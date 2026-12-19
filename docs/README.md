# Documentación de Melenudos

## Leer en este orden

1. [`00-requisitos.md`](00-requisitos.md) — qué se pide (fuente de verdad).
2. [`01-analisis-tecnico.md`](01-analisis-tecnico.md) — arquitectura definitiva (validada el 2026-11-04). Incluye una **fe de erratas** al inicio.
   [`02-nucleo.md`](02-nucleo.md) — cómo funciona el núcleo y cómo extenderlo (fase 1).
   [`03-usuarios.md`](03-usuarios.md) — sistema de usuarios, instalación inicial, autenticación y roles (fase 2).
   [`04-biblioteca-y-escaner.md`](04-biblioteca-y-escaner.md) — biblioteca musical, escáner y clasificación técnica Cog (fase 3).
   [`05-reproductor-y-streaming.md`](05-reproductor-y-streaming.md) — mejoras de personalización, explorador de directorios en árbol, reproductor HTML5 Audio, colas independientes y streaming/transcodificación (fase 4).
   [`06-clasificacion-y-playflow.md`](06-clasificacion-y-playflow.md) — listas de reproducción, valoraciones, estadísticas, Playflow SSE en vivo y chat (fases 5, 6 y 7 · v1.0.0).
3. [`decisions/`](decisions/) — decisiones posteriores que prevalecen sobre el análisis.
4. [`PHASES.md`](PHASES.md) — plan por fases e informe de cada fase.
5. [`setup/`](setup/) — instalación, entorno, backups, proxy, resolución de problemas.
6. [`research/`](research/) — investigaciones en bruto que respaldan las decisiones.

## Convenciones

- **Prioridad:** `decisions/` (ADR más recientes) > `00-requisitos.md` > `01-analisis-tecnico.md` > `research/`.
- Cada decisión relevante nueva = un ADR numerado en `decisions/` (`NNNN-titulo.md`) con estado *Propuesta / Aceptada / Sustituida*.
- Cada fase cierra con su informe en `PHASES.md` (archivos, BD, dependencias, pruebas, errores conocidos, siguientes pasos).
- Idioma de la documentación: español.

## Índice

| Ruta | Contenido |
|---|---|
| `DESKTOP-APP.md` | App nativa de escritorio y servidor local (macOS, Linux, Windows), diferencias frente a la edición servidor manual e instalación |
| `setup/INSTALL-MANUAL.md` | Instalación a mano (macOS), referencia Linux/Windows, migración M1→M4 |
| `setup/MIGRACION.md` | Guía exhaustiva de migración a otro equipo (Linux/macOS), restauración y recuperación de contraseñas |
| `setup/ENVIRONMENT.md` | Versiones instaladas y pruebas realizadas |
| `setup/PROXY-UBUNTU.md` | Proxy inverso con SSE y Range (no probado) |
| `setup/BACKUPS.md` | Qué respaldar y cómo restaurar |
| `setup/TROUBLESHOOTING.md` | Problemas conocidos y soluciones |
| `research/getid3-vs-ffprobe.md` | Comparativa de lectura de metadatos |
| `research/sse-playflow.md` | SSE con PHP-FPM, sincronización de reproducción |
| `decisions/0001-restricciones-revisadas.md` | Disco, red y escala actualizados |
| `decisions/0002-sse-workers-y-scripting.md` | Pool SSE y bash vs Python (aceptada) |
| `decisions/0003-convenciones-del-nucleo.md` | UTC, jQuery local, navegación parcial, CSP, sesiones, migraciones |
| `02-nucleo.md` | Ciclo de petición, mapa de clases, recetas para añadir código |
| `03-usuarios.md` | Instalación inicial, autenticación, correo, perfil, avatares y administración |
| `04-biblioteca-y-escaner.md` | Biblioteca musical, escáner, extracción de metadatos y tabla técnica Cog |
| `05-reproductor-y-streaming.md` | Reproductor HTML5, colas independientes, streaming HTTP Range, transcodificación FFmpeg y 4 vistas |
| `06-clasificacion-y-playflow.md` | Listas de reproducción, valoraciones, analíticas, Playflow SSE, chat y utilidades v1.0.0 |
