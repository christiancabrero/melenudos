<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Cabeceras de seguridad y caché comunes a TODAS las respuestas dinámicas
 * (incluidas las páginas de error).
 *
 * CSP: solo recursos propios; Font Awesome (CSS y fuentes) desde cdnjs.
 * No se permiten scripts ni estilos en línea.
 */
final class SecurityHeaders
{
    private const CSP = "default-src 'self'; "
        . "script-src 'self'; "
        . "style-src 'self' https://cdnjs.cloudflare.com; "
        . "font-src 'self' https://cdnjs.cloudflare.com; "
        . "img-src 'self' data: blob: https://www.gravatar.com; "
        . "media-src 'self' blob:; "
        . "connect-src 'self'; "
        . "frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'";

    public function apply(Request $request, Response $response): Response
    {
        $defaults = [
            'Content-Security-Policy' => self::CSP,
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'same-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
        ];
        if ($request->isSecure()) {
            $defaults['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }
        foreach ($defaults as $name => $value) {
            if (!$response->hasHeader($name)) {
                $response->header($name, $value);
            }
        }
        // Una misma URL devuelve página completa o fragmento según la cabecera:
        // las cachés deben distinguirlas, y el contenido dinámico no se comparte.
        if (!$response->hasHeader('Cache-Control')) {
            $response->header('Cache-Control', 'private, no-cache');
        }
        $response->header('Vary', 'X-Melenudos-Partial, Accept-Encoding');
        return $response;
    }
}
