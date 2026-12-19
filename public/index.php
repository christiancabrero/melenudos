<?php

declare(strict_types=1);

/**
 * Front controller: único punto de entrada web (document root de Nginx = este directorio).
 */

$autoload = dirname(__DIR__) . '/vendor/autoload.php';
if (!is_file($autoload)) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Error 500. Faltan las dependencias: ejecuta «composer install».\n";
    exit(1);
}
require $autoload;

App\Core\Application::create(dirname(__DIR__))->run();
