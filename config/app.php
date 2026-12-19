<?php

declare(strict_types=1);

use App\Core\Env;
use App\Core\Platform;

/** @var string $basePath raíz del proyecto (la inyecta Config) */

$storage = Platform::expandPath(Env::get('STORAGE_PATH') ?: $basePath . '/storage');
$library = Platform::expandPath(Env::get('LIBRARY_PATH') ?: Platform::defaultLibraryPath());

return [
    'name' => 'Melenudos',
    'env' => Env::get('APP_ENV', 'production'),
    // El detalle técnico solo se muestra con APP_ENV=development Y APP_DEBUG=true.
    'debug' => Env::bool('APP_DEBUG', false),
    'url' => rtrim((string) Env::get('APP_URL', ''), '/'),
    // Zona horaria para PRESENTAR fechas. Internamente todo es UTC (ADR 0003).
    'display_timezone' => Env::get('APP_TIMEZONE', 'UTC'),
    'log_level' => Env::get('LOG_LEVEL', 'info'),

    'paths' => [
        'base' => $basePath,
        'public' => $basePath . '/public',
        'storage' => $storage,
        'logs' => $storage . '/logs',
        'covers' => $storage . '/covers',
        'avatars' => $storage . '/avatars',
        'transcodes' => $storage . '/transcodes',
        'library' => $library, // SOLO LECTURA: la aplicación nunca escribe aquí
    ],

    // Binarios externos. Vacío = autodetección (ver BinaryLocator).
    'binaries' => [
        'ffmpeg' => Env::get('FFMPEG_BIN', ''),
        'ffprobe' => Env::get('FFPROBE_BIN', ''),
    ],
];
