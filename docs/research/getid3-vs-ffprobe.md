# Investigación · getID3 vs FFprobe

Fecha: 2026-11-04 · Origen: investigación web de subagente (dos informes).

## getID3

- Versión actual: **1.9.26** (rama 1.9.x, compatible PHP 8.0 → 8.5).
- PHP puro, sin binarios; Composer: `james-heinrich/getid3`.
- Formatos: MP3, FLAC, WAV, AAC, M4A/MP4, OGG Vorbis, OPUS (Ogg), WMA, además de AIFF, APE, MPC, ALAC…
- Tags: ID3v1/v2.2/2.3/2.4, APE, Vorbis comments, átomos iTunes/MP4, Lyrics3.
- Portadas incrustadas: devuelve bytes, MIME y dimensiones (APIC, FLAC pictures, MP4 artwork).
- Info técnica: `audio.bitrate`, `sample_rate`, `bits_per_sample`, `channels`, `codec`, `dataformat`, `lossless`, `playtime_seconds`.
- Corrupción: arrays `error`/`warning`; detección a nivel de cabeceras/estructura.
- Lectura parcial: lee cabeceras y bloques de tags, no el fichero completo.

### Optimizaciones obligatorias en bucles grandes

```php
$getID3->option_md5_data        = false;
$getID3->option_md5_data_source = false;
$getID3->option_tags_html       = false;
```
- Instancia nueva por archivo o `unset($info, $getID3)` tras cada uno.
- `gc_collect_cycles()` cada ~500 archivos.
- Ejecutar **solo por CLI** y `memory_limit` ≥ 512M.

## FFprobe

- Binario C: precisión técnica superior y mejor validación de integridad real del stream.
- Coste de `fork/exec` por archivo.
- Lectura de tags más básica; extraer portada requiere `ffmpeg`.

## ⚠️ Discrepancia entre los informes

Los dos informes **se contradicen en velocidad**: uno estima getID3 ≈ 5× más rápido por evitar el fork; el otro afirma que FFprobe es «mucho más rápido» por ser C. **No hay medición propia.** Las cifras de tiempos del documento 01 (p. ej. «10 000 archivos en 2–3 min») son **estimaciones no verificadas**.

➡️ Decisión: benchmark real en la **Fase 3** con una muestra de biblioteca musical (mp3, flac, m4a, wma) antes de fijar estrategia definitiva.

## Decisión provisional (híbrido)

| Tarea | Herramienta |
|---|---|
| Tags, portadas, info técnica base | getID3 |
| Validación / archivos con errores de getID3 / WMA problemáticos | FFprobe |
| Transcodificación y fallback de portada | FFmpeg |
| Detección profunda de corrupción (solo sospechosos) | `ffmpeg -v error -i f -f null -` |

TagLib queda descartado salvo que el benchmark lo justifique: exige extensión PHP nativa compilada (`pecl`), contra el principio de «sin dependencias innecesarias».
