<?php

declare(strict_types=1);

/**
 * Router para el servidor embebido de PHP (usado por el pool multi-worker de la app nativa
 * Melenudos Desktop en macOS, Linux y Windows).
 *
 * - Bloquea acceso directo a rutas internas o sensibles (igual que la configuración Nginx).
 * - Sirve archivos estáticos reales dentro de `public/` directamente.
 * - Enruta el resto de peticiones a `public/index.php`.
 */

$uriPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$decoded = rawurldecode($uriPath);

// Bloqueo estricto de ficheros ocultos o rutas internas
if (preg_match('#(^|/)\.#', $decoded)
    || preg_match('#^/(internal|app|config|storage|database|scripts|vendor|tests)(/|$)#i', $decoded)
    || preg_match('#^/(composer\.(json|lock)|phpunit\.xml(\.dist)?|index\.php/.+)$#i', $decoded)
) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo '404 Not Found';
    return true;
}

$publicDir = realpath(__DIR__);
if ($publicDir !== false && $decoded !== '/' && $decoded !== '') {
    $candidate = realpath($publicDir . DIRECTORY_SEPARATOR . ltrim($decoded, '/\\'));
    if ($candidate !== false
        && is_file($candidate)
        && str_starts_with($candidate, $publicDir . DIRECTORY_SEPARATOR)
        && !str_ends_with(strtolower($candidate), '.php')
    ) {
        return false; // Que el servidor embebido entregue el recurso estático
    }
}

require __DIR__ . DIRECTORY_SEPARATOR . 'index.php';
return true;
