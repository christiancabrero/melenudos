<?php

declare(strict_types=1);

/** @var string $basePath */

use App\Core\Env;
use App\Core\Platform;

return [
    'name' => 'melenudos_sid',
    // Directorio de ficheros de sesión (privado, fuera de public/).
    'path' => Platform::expandPath(Env::get('STORAGE_PATH') ?: $basePath . '/storage') . '/sessions',
    // Caduca tras 14 días sin actividad (coincide con session.gc_maxlifetime del pool PHP-FPM)...
    'idle_timeout' => 14 * 86400,
    // ...y en cualquier caso a los 30 días desde que se inició.
    'absolute_timeout' => 30 * 86400,
];
