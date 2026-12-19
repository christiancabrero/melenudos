<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Protección CSRF con token sincronizado en sesión.
 * El token viaja en el campo `_csrf` de los formularios o en la cabecera `X-CSRF-Token` (AJAX).
 */
final class Csrf
{
    public const FIELD = '_csrf';
    public const HEADER = 'X-CSRF-Token';
    private const SESSION_KEY = '_csrf_token';

    public function __construct(private readonly Session $session)
    {
    }

    /** ¿Existe ya una sesión de la que cuelgue un token? (evita crear sesiones para anónimos). */
    public function available(): bool
    {
        return $this->session->isActive();
    }

    /** Token de la sesión actual (se crea la primera vez). */
    public function token(): string
    {
        $token = $this->session->get(self::SESSION_KEY);
        if (!is_string($token) || strlen($token) !== 64) {
            $token = bin2hex(random_bytes(32));
            $this->session->set(self::SESSION_KEY, $token);
        }
        return $token;
    }

    /** Descarta el token (llamar al iniciar/cerrar sesión). */
    public function rotate(): void
    {
        $this->session->forget(self::SESSION_KEY);
    }

    public function validate(Request $request): bool
    {
        $expected = $this->session->get(self::SESSION_KEY);
        if (!is_string($expected) || $expected === '') {
            return false;
        }
        $given = $request->header(self::HEADER) ?? $request->input(self::FIELD);
        return is_string($given) && $given !== '' && hash_equals($expected, $given);
    }
}
