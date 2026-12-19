<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Csrf;
use App\Core\HttpException;
use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

/**
 * Exige un token CSRF válido en toda petición que modifica estado (POST, PUT, PATCH, DELETE).
 * Las peticiones de solo lectura (GET, HEAD, OPTIONS) no inician la sesión.
 */
final class CsrfMiddleware implements Middleware
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function __construct(
        private readonly Csrf $csrf,
        private readonly Session $session,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        if (in_array($request->method(), self::SAFE_METHODS, true)) {
            return $next($request);
        }
        $this->session->start();
        if (!$this->csrf->validate($request)) {
            throw new HttpException(403, 'La sesión de seguridad ha caducado. Recarga la página e inténtalo de nuevo.');
        }
        return $next($request);
    }
}
