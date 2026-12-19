<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\HttpException;
use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use App\Services\AuthService;
use App\Services\SettingsService;

/**
 * Si la opción global `restrict_site_access` está activa, restringe toda la plataforma
 * únicamente a las pantallas de inicio de sesión, registro y recuperación de cuenta
 * para los usuarios no autenticados.
 */
final class AccessRestrictionMiddleware implements Middleware
{
    private const ALLOWED_PUBLIC_PATHS = [
        '/acceso',
        '/registro',
        '/verificar-email',
        '/olvide-contrasena',
        '/restablecer-contrasena',
        '/instalacion',
        '/logo-sitio',
        '/favicon-sitio',
        '/health',
    ];

    public function __construct(
        private readonly AuthService $auth,
        private readonly SettingsService $settings,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        $path = $request->path();
        if (in_array($path, self::ALLOWED_PUBLIC_PATHS, true) || str_starts_with($path, '/__')) {
            return $next($request);
        }

        $restrictSite = false;
        try {
            $restrictSite = $this->settings->getBool('restrict_site_access');
        } catch (\Throwable) {
            $restrictSite = false;
        }

        if (!$restrictSite) {
            return $next($request);
        }

        $user = null;
        try {
            $user = $this->auth->currentUser();
        } catch (\Throwable) {
            $user = null;
        }

        if ($user === null) {
            if ($request->wantsJson() || str_starts_with($path, '/api/') || str_starts_with($path, '/stream/')) {
                throw new HttpException(401, 'Debes iniciar sesión para acceder a la plataforma.');
            }
            return Response::redirect('/acceso?redirect=' . rawurlencode($path));
        }

        return $next($request);
    }
}
