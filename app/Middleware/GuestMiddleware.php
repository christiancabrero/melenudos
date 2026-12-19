<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use App\Services\AuthService;

/**
 * Redirige a la portada si el usuario ya ha iniciado sesión (rutas de acceso/registro).
 */
final class GuestMiddleware implements Middleware
{
    public function __construct(private readonly AuthService $auth)
    {
    }

    public function handle(Request $request, callable $next): Response
    {
        if ($this->auth->check()) {
            return Response::redirect('/');
        }
        return $next($request);
    }
}
