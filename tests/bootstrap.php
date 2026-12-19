<?php

declare(strict_types=1);

/**
 * Arranque de PHPUnit.
 *
 * Las pruebas de integración usan una base de datos APARTE (`<DB_NAME>_test`, creada por
 * scripts/install/04-database.sh): nunca tocan los datos reales.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Core\Env;

date_default_timezone_set('UTC');

Env::load(dirname(__DIR__) . '/.env');
Env::set('DB_NAME', (Env::get('DB_NAME', 'melenudos') ?? 'melenudos') . '_test');
Env::set('APP_ENV', 'testing');
Env::set('APP_DEBUG', 'false');
