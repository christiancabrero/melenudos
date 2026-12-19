<?php

declare(strict_types=1);

use App\Core\Env;

/**
 * Configuración de streaming de audio y transcodificación bajo demanda (Fase 4 · Módulo 5).
 */
return [
    // Formatos que los navegadores HTML5 modernos reproducen directamente sin recodificar.
    'direct_formats' => ['mp3', 'flac', 'wav', 'aac', 'm4a', 'ogg', 'opus'],

    // Formatos de salida permitidos para transcodificación con FFmpeg.
    'transcode_formats' => [
        'mp3' => [
            'codec' => 'libmp3lame',
            'mime' => 'audio/mpeg',
            'ext' => 'mp3',
        ],
        'opus' => [
            'codec' => 'libopus',
            'mime' => 'audio/ogg; codecs=opus',
            'ext' => 'opus',
        ],
        'aac' => [
            'codec' => 'aac',
            'mime' => 'audio/mp4',
            'ext' => 'm4a',
        ],
    ],

    // Bitrates permitidos (kbps) al transcodificar. 0 = servir original directo si es compatible.
    'allowed_bitrates' => [128, 192, 256, 320],
    'default_transcode_format' => 'mp3',
    'default_transcode_bitrate' => 192,

    // Tamaño máximo de la caché temporal en storage/transcodes/ (en MB) antes de purgar los menos usados.
    'max_cache_mb' => Env::int('TRANSCODE_MAX_CACHE_MB', 2048),

    // Usar X-Accel-Redirect de Nginx cuando se ejecuta bajo php-fpm y el archivo pertenece al alias interno.
    'use_x_accel' => Env::bool('STREAM_USE_X_ACCEL', true),
    'internal_music_prefix' => '/internal/music/',
    'internal_transcodes_prefix' => '/internal/transcodes/',
];
