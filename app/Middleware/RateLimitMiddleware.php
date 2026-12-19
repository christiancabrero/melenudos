<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Config;
use App\Core\HttpException;
use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\ThrottleRepository;

/**
 * Limita la frecuencia de peticiones de escritura por IP en rutas sensibles.
 */
final class RateLimitMiddleware implements Middleware
{
    public function __construct(
        private readonly ThrottleRepository $throttles,
        private readonly Config $config,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        $key = 'route_ip:' . hash('sha256', $request->ip() . '|' . $request->path());
        $now = time();

        if ($this->throttles->isLocked($key, $now)) {
            throw new HttpException(429, 'Has realizado demasiadas peticiones seguidas. Espera unos minutos e inténtalo de nuevo.');
        }

        $max = (int) $this->config->get('auth.ip_max_attempts', 15);
        $window = (int) $this->config->get('auth.ip_window_seconds', 900);
        $this->throttles->hit($key, $max, $window, $now);

        return $next($request);
    }
}
