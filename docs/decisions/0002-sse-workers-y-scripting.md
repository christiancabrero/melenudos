# ADR 0002 · Estrategia para el «pool finito» de PHP-FPM (SSE) y lenguaje de scripts operativos

- **Fecha:** 2026-11-04
- **Estado:** **Aceptada** (2026-11-05, confirmada: «adelante con PHP CLI»)

## Contexto

Se propuso suplir el pool finito de PHP-FPM apoyándose en **shell** (bash en Unix/macOS/Linux; cmd/PowerShell en Windows), considerando Python como alternativa con el inconveniente de venvs y conflictos de dependencias en macOS.

## Análisis honesto

**Un script bash no puede sustituir a PHP-FPM como servidor de conexiones SSE.** Para servir SSE a un navegador, Nginx necesita un backend que mantenga el socket abierto. Con bash eso exigiría `fcgiwrap`/CGI (un proceso por conexión: el mismo problema que el pool de FPM, y peor) o escribir un servidor HTTP en bash (inviable y inseguro). Por tanto el shell **no elimina** el límite de workers.

Lo que sí resuelve el problema real:

1. **Ventanas SSE cortas (25 s) + reconexión** → los workers se liberan continuamente.
2. **Pool FPM dedicado a SSE** → nunca compite con las páginas normales.
3. **Dimensionado**: con < 10 usuarios, 20 workers SSE ≈ 600 MB; M1 con 16 GB va sobrado. **El «pool finito» no es un problema práctico a esta escala.**
4. **Escape futuro si se queda corto:** un único proceso PHP CLI (`scripts/playflow/broadcaster.php`) como daemon bajo `launchd` que haga fan-out, con Nginx en modo proxy. Se evalúa solo si se superan ~50 conexiones. No se implementa ahora.

## Decisión propuesta

| Ámbito | Herramienta |
|---|---|
| Aplicación, escáner, mantenimiento, estadísticas | **PHP CLI** (sin dependencias adicionales) |
| Instalación, verificación del entorno, arranque/parada de servicios, backups, wrappers de `launchd` | **bash** (macOS/Linux) · equivalentes **PowerShell** (Windows) cuando se requiera |
| Python | **Descartado** (venv/conflictos en macOS, añade un runtime más) |
| Workers SSE | **PHP-FPM, pool dedicado**, ventanas cortas |

Los scripts bash serán idempotentes, sin dependencias fuera de utilidades POSIX + Homebrew y con `set -euo pipefail`. Los equivalentes para Windows no se crean en Fase 0 (no hay objetivo Windows hoy); se añadirán si se plantea ese despliegue, y las rutas de la app ya serán agnósticas del SO.

## Confirmación

Se confirmó el enfoque (PHP CLI para la aplicación y scripts de mantenimiento; bash para instalación/operación; Python descartado). El daemon PHP CLI para Playflow queda como vía de escape solo si se superan ~50 conexiones simultáneas.
