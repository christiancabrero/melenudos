<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\HttpException;
use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use App\Services\AuthService;

/**
 * Exige una sesión de usuario activa para acceder a la ruta.
 */
final class AuthMiddleware implements Middleware
{
    public function __construct(private readonly AuthService $auth)
    {
    }

    public function handle(Request $request, callable $next): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            if ($request->wantsJson()) {
                throw new HttpException(401, 'Debes iniciar sesión para continuar.');
            }
            $target = $request->path();
            $location = $target !== '/' && $target !== ''
                ? '/acceso?redirect=' . rawurlencode($target)
                : '/acceso';
            return Response::redirect($location);
        }

        $request->setAttribute('user', $user);
        return $next($request);
    }
}
