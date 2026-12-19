<?php

declare(strict_types=1);

/**
 * Migraciones de base de datos (CLI).
 *
 *   php scripts/install/migrate.php status   # estado de cada migración
 *   php scripts/install/migrate.php up       # aplica las pendientes (por defecto)
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$base = dirname(__DIR__, 2);
require $base . '/vendor/autoload.php';

use App\Core\Application;
use App\Core\Database;
use App\Core\MigrationException;
use App\Core\MigrationRunner;

$app = Application::create($base);
$runner = new MigrationRunner($app->container()->get(Database::class), $base . '/database/migrations');
$command = $argv[1] ?? 'up';

try {
    switch ($command) {
        case 'status':
            foreach ($runner->status() as $s) {
                printf("  %s  %-10s  %s\n", $s['version'], $s['state'], $s['name']);
            }
            break;
        case 'up':
            $done = $runner->migrate();
            echo $done === [] ? "Nada que migrar: la base de datos está al día.\n"
                              : 'Migraciones aplicadas: ' . implode(', ', $done) . "\n";
            break;
        default:
            fwrite(STDERR, "Uso: php scripts/install/migrate.php [status|up]\n");
            exit(2);
    }
} catch (MigrationException $e) {
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n");
    exit(1);
}
