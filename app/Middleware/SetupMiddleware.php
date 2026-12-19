<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\HttpException;
use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use App\Services\SetupService;

/**
 * Si la base de datos aún no tiene ningún usuario administrador creado,
 * redirige el primer inicio a la pantalla de instalación (`/instalacion`).
 */
final class SetupMiddleware implements Middleware
{
    public function __construct(private readonly SetupService $setup)
    {
    }

    public function handle(Request $request, callable $next): Response
    {
        $path = $request->path();
        if (
            $path === '/instalacion'
            || $path === '/health'
            || str_starts_with($path, '/__')
        ) {
            return $next($request);
        }

        if ($this->setup->needsSetup()) {
            if ($request->wantsJson()) {
                throw new HttpException(503, 'La plataforma requiere completar la instalación inicial.');
            }
            return Response::redirect('/instalacion');
        }

        return $next($request);
    }
}
