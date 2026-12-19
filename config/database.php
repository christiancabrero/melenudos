<?php

declare(strict_types=1);

use App\Core\Env;
use App\Core\Platform;

/** @var string $basePath raíz del proyecto (la inyecta Config) */

$driver = strtolower((string) Env::get('DB_DRIVER', 'mysql'));
if (!in_array($driver, ['mysql', 'sqlite'], true)) {
    $driver = 'mysql';
}

$storagePath = Platform::expandPath(Env::get('STORAGE_PATH') ?: $basePath . DIRECTORY_SEPARATOR . 'storage');
$sqlitePath = Env::get('DB_SQLITE_PATH', '');
if ($sqlitePath === '') {
    $sqlitePath = $storagePath . DIRECTORY_SEPARATOR . 'melenudos.sqlite';
} elseif ($sqlitePath !== ':memory:') {
    $sqlitePath = Platform::expandPath($sqlitePath);
}

return [
    'driver' => $driver,
    'sqlite_path' => $sqlitePath,
    'host' => Env::get('DB_HOST', '127.0.0.1'),
    'port' => Env::int('DB_PORT', 3306),
    'name' => Env::get('DB_NAME', 'melenudos'),
    'user' => Env::get('DB_USER', 'melenudos'),
    'pass' => Env::get('DB_PASS', ''),
    'charset' => Env::get('DB_CHARSET', 'utf8mb4'),
    // 'socket' => '/tmp/mysql.sock', // alternativa al TCP (solo MariaDB/MySQL)
];
