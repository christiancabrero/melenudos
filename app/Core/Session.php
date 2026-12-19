<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Sesión segura.
 *
 * - Inicio PEREZOSO: no se crea cookie ni fichero de sesión hasta que algo la usa.
 * - Cookie `HttpOnly`, `SameSite=Lax` y `Secure` cuando la conexión es HTTPS.
 * - Modo estricto (no acepta IDs de sesión inventados por el cliente).
 * - Expiración por inactividad y absoluta; al vencer, la sesión se descarta.
 * - `native=false` usa un array en memoria (pruebas en CLI).
 */
final class Session
{
    private bool $started = false;

    /** @var array<string,mixed> */
    private array $memory = [];

    /**
     * @param array{name?:string,idle_timeout?:int,absolute_timeout?:int,path?:string|null} $config
     */
    public function __construct(
        private readonly array $config,
        private readonly RequestContext $context,
        private readonly bool $native = true,
        private readonly ?\Closure $clock = null,
    ) {
    }

    private function now(): int
    {
        return $this->clock !== null ? (int) ($this->clock)() : time();
    }

    /**
     * ¿Hay ya una sesión en marcha o el navegador envía su cookie?
     * Permite no crear sesiones (ni ficheros) para visitantes anónimos que solo leen.
     */
    public function isActive(): bool
    {
        return $this->started
            || $this->context->get()->cookie($this->config['name'] ?? 'melenudos_sid') !== null;
    }

    public function start(): void
    {
        if ($this->started) {
            return;
        }
        $this->started = true;

        if ($this->native) {
            if (session_status() === PHP_SESSION_ACTIVE) {
                return;
            }
            if (!empty($this->config['path'])) {
                session_save_path((string) $this->config['path']);
            }
            session_name($this->config['name'] ?? 'melenudos_sid');
            session_cache_limiter(''); // la política de caché la fija SecurityHeaders
            session_set_cookie_params([
                'lifetime' => 0, // cookie de sesión; la caducidad real la controlamos en servidor
                'path' => '/',
                'secure' => $this->context->get()->isSecure(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
            ini_set('session.gc_maxlifetime', (string) ($this->config['idle_timeout'] ?? 1209600));
            if (!session_start()) {
                throw new \RuntimeException('No se pudo iniciar la sesión.');
            }
        }

        $this->checkExpiry();
    }

    /**
     * Descarta la sesión si superó el límite de inactividad o el absoluto, y anota la actividad.
     * Se ejecuta sola al iniciar la sesión; es pública para poder probarla con un reloj simulado.
     */
    public function checkExpiry(): void
    {
        $now = $this->now();
        $created = (int) $this->read('_created', 0);
        $last = (int) $this->read('_last', 0);
        $idle = (int) ($this->config['idle_timeout'] ?? 1209600);
        $abs = (int) ($this->config['absolute_timeout'] ?? 2592000);

        if ($created > 0 && ($now - $last > $idle || $now - $created > $abs)) {
            $this->destroy();
            $this->started = true; // sesión nueva y vacía en esta misma petición
            if ($this->native) {
                session_start();
            }
            $created = 0;
        }
        if ($created === 0) {
            $this->write('_created', $now);
        }
        $this->write('_last', $now);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $this->start();
        return $this->read($key, $default);
    }

    public function set(string $key, mixed $value): void
    {
        $this->start();
        $this->write($key, $value);
    }

    public function has(string $key): bool
    {
        $this->start();
        return $this->read($key, null) !== null;
    }

    public function forget(string $key): void
    {
        $this->start();
        if ($this->native) {
            unset($_SESSION[$key]);
        } else {
            unset($this->memory[$key]);
        }
    }

    /** Lee y elimina (mensajes «flash» de un solo uso). */
    public function pull(string $key, mixed $default = null): mixed
    {
        $v = $this->get($key, $default);
        $this->forget($key);
        return $v;
    }

    /** Cambia el ID de sesión (obligatorio al iniciar sesión o cambiar de privilegios). */
    public function regenerate(): void
    {
        $this->start();
        if ($this->native) {
            session_regenerate_id(true);
        }
    }

    /** Vacía y destruye la sesión (logout). */
    public function destroy(): void
    {
        if ($this->native) {
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION = [];
                session_destroy();
            }
            if (!headers_sent()) {
                setcookie(session_name(), '', [
                    'expires' => time() - 3600,
                    'path' => '/',
                    'secure' => $this->context->get()->isSecure(),
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
        } else {
            $this->memory = [];
        }
    }

    private function read(string $key, mixed $default): mixed
    {
        return $this->native ? ($_SESSION[$key] ?? $default) : ($this->memory[$key] ?? $default);
    }

    private function write(string $key, mixed $value): void
    {
        if ($this->native) {
            $_SESSION[$key] = $value;
        } else {
            $this->memory[$key] = $value;
        }
    }
}
