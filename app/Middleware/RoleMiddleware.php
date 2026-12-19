<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\HttpException;
use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use App\Services\AuthService;

/**
 * Exige rol de administrador (`admin`) sobre el usuario autenticado.
 */
final class RoleMiddleware implements Middleware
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
            return Response::redirect('/acceso?redirect=' . rawurlencode($request->path()));
        }

        if (!$user->isAdmin()) {
            throw new HttpException(403, 'No tienes permisos para acceder a esta sección.');
        }

        $request->setAttribute('user', $user);
        return $next($request);
    }
}
