<?php

declare(strict_types=1);

/**
 * CLI: Verifica que los archivos registrados en la base de datos siguen existiendo en disco.
 *
 * Uso:
 *   php scripts/maintenance/verify-library.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

$_SERVER['argv'] = ['scan.php', '--type=verify'];
require dirname(__DIR__) . '/scanner/scan.php';
