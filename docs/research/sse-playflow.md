# Investigación · SSE + PHP-FPM + Nginx para Playflow

Fecha: 2026-11-04 · Origen: investigación web de subagente.

## Problema

PHP-FPM asigna **un worker por petición**. Una conexión SSE mantiene el worker ocupado todo el tiempo. Con N conexiones SSE y `pm.max_children = N`, el resto de peticiones recibe `502`.

## Patrón recomendado: ventana corta + reconexión automática

El script SSE vive 25–30 s y termina; `EventSource` reconecta solo con `Last-Event-ID`.

- Libera workers y memoria con regularidad.
- `session_start(['read_and_close' => true])` para no bloquear la sesión.
- `ignore_user_abort(true)` + `connection_aborted()` en el bucle.
- Enviar `retry: 2000` antes de salir; `: heartbeat` periódico.
- `gc_collect_cycles()` antes de salir.
- **Pool PHP-FPM dedicado** (`pm.max_children` ≈ 20–30, `pm.max_requests` 500, `request_terminate_timeout` 60 s).

## Nginx (ruta SSE)

```nginx
location = /sse {
    fastcgi_pass unix:/opt/homebrew/var/run/php-fpm-sse.sock;
    fastcgi_buffering off;
    fastcgi_read_timeout 60s;   # > ventana SSE
    gzip off;
    add_header X-Accel-Buffering no;
    add_header Cache-Control no-cache;
}
```

## Compartir estado sin Redis

| Opción | Pros | Contras |
|---|---|---|
| **MariaDB (elegida)** | Ya en el stack, historial para `Last-Event-ID`, transaccional | Polling (~0,5–2 s) |
| Ficheros + `filemtime` | Muy rápido | Sin histórico; `clearstatcache()` obligatorio |
| APCu | Muy rápido | No se comparte entre pools distintos |

Optimización futura opcional: fichero «bump» como señal de cambio para evitar consultar la BD en cada iteración.

## Sincronización de reproducción

- Servidor guarda `reference_position`, `reference_timestamp`, `is_playing`, `playback_rate`. Posición esperada = `ref_pos + (server_now − ref_ts) × rate`.
- **Clock sync:** el informe propuso dos variantes: (a) ping RTT a `/api/time` con mediana de 5 muestras; (b) incluir `server_time` en cada evento SSE con suavizado EMA. Como SSE es unidireccional, (a) es más fiable; (b) sirve para recalibración continua. **Adoptar ambas.**
- **Drift:** `> 400–500 ms` → seek; `80–500 ms` → `playbackRate` 0,97/1,03 temporal; `< 80 ms` → nada.
- **Play programado:** emitir `play` con `server_time` futuro (+1,5 s) para que todos los clientes arranquen a la vez.
- **Autoplay:** el seguidor debe interactuar (botón «Unirse») antes de poder reproducir.

## Capacidad (< 10 usuarios)

~10 SSE × ≈30 MB ≈ 300 MB. Con 20 workers SSE hay holgura de sobra. Con 25 s de ventana + 2 s de reconexión, cada cliente ocupa ~92 % del tiempo un worker.

## Riesgo detectado: inconsistencia de unidades

Los informes mezclan **segundos** (`microtime(true)`) y **milisegundos** (`Date.now()`). El análisis 01 usa milisegundos (`BIGINT`). **Decisión:** milisegundos enteros en BD, API y cliente; `microtime(true)*1000` en servidor. Documentar en la Fase 6.
