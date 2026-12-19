<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use App\Services\SettingsService;

/**
 * Redirige el tráfico no seguro a HTTPS cuando la opción `force_https` está activada
 * en la configuración administrativa (especialmente para dominios públicos configurados).
 */
final class HttpsEnforceMiddleware implements Middleware
{
    public function __construct(
        private readonly SettingsService $settings,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        $forceHttps = false;
        try {
            $forceHttps = $this->settings->getBool('force_https');
        } catch (\Throwable) {
            $forceHttps = false;
        }

        if ($forceHttps && !$request->isSecure()) {
            $host = $request->host();
            $isLocal = in_array($host, ['127.0.0.1', 'localhost', '::1'], true) || str_ends_with($host, '.test');
            $appDomain = '';
            try {
                $appDomain = trim($this->settings->getString('app_domain'));
            } catch (\Throwable) {
                $appDomain = '';
            }

            // Se fuerza HTTPS si no es local, o si el host coincide exactamente con el dominio configurado
            if (!$isLocal || ($appDomain !== '' && strtolower($host) === strtolower($appDomain))) {
                $targetHost = $appDomain !== '' ? $appDomain : $host;
                $targetUrl = 'https://' . $targetHost . $request->uri();
                return new Response('', 301, ['Location' => $targetUrl]);
            }
        }

        return $next($request);
    }
}
