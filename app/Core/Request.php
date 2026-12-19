<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Petición HTTP entrante. Se construye con arrays para poder probarse sin servidor.
 * En producción se crea con `Request::capture()`.
 */
final class Request
{
    /** Tamaño máximo de cuerpo JSON aceptado (bytes). */
    private const MAX_JSON_BYTES = 1_048_576;

    /** @var array<string,mixed>|null */
    private ?array $json = null;

    /** @var array<string,mixed> datos que los middleware/controladores adjuntan a la petición */
    private array $attributes = [];

    /** @var array<string,string> */
    private array $headers = [];

    /**
     * @param array<string,mixed> $query   $_GET
     * @param array<string,mixed> $post    $_POST
     * @param array<string,mixed> $server  $_SERVER
     * @param array<string,string> $cookies $_COOKIE
     * @param array<string,array<string,mixed>> $files $_FILES
     */
    public function __construct(
        private readonly string $method,
        private readonly string $uri,
        private readonly array $query = [],
        private readonly array $post = [],
        private readonly array $server = [],
        private readonly array $cookies = [],
        private readonly string $body = '',
        private readonly array $files = [],
    ) {
        foreach ($server as $k => $v) {
            if (is_string($k) && is_string($v) && str_starts_with($k, 'HTTP_')) {
                $this->headers[strtolower(str_replace('_', '-', substr($k, 5)))] = $v;
            }
        }
        foreach (['CONTENT_TYPE' => 'content-type', 'CONTENT_LENGTH' => 'content-length'] as $k => $h) {
            if (isset($server[$k]) && is_string($server[$k])) {
                $this->headers[$h] = $server[$k];
            }
        }
    }

    public static function capture(): self
    {
        $body = '';
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            $body = (string) file_get_contents('php://input', false, null, 0, self::MAX_JSON_BYTES + 1);
        }
        return new self(
            $method,
            (string) ($_SERVER['REQUEST_URI'] ?? '/'),
            $_GET,
            $_POST,
            $_SERVER,
            array_map('strval', $_COOKIE),
            $body,
            $_FILES
        );
    }

    public function method(): string
    {
        return strtoupper($this->method);
    }

    /** Ruta sin query string, decodificada y sin barra final (salvo la raíz). */
    public function path(): string
    {
        // No se usa parse_url: interpretaría «//a//b» como host «a».
        $path = rawurldecode(preg_split('/[?#]/', $this->uri, 2)[0]);
        if ($path === '' || $path[0] !== '/') {
            $path = '/' . $path;
        }
        // Colapsa // repetidas
        $path = preg_replace('#/{2,}#', '/', $path) ?? $path;
        return $path === '/' ? '/' : rtrim($path, '/');
    }

    public function uri(): string
    {
        return $this->uri;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    /** Valor de formulario o de cuerpo JSON. */
    public function input(string $key, mixed $default = null): mixed
    {
        return $this->post[$key] ?? $this->json()[$key] ?? $default;
    }

    /** Alias de input() para compatibilidad de nomenclatura. */
    public function post(string $key, mixed $default = null): mixed
    {
        return $this->input($key, $default);
    }

    /** @return array<string,mixed> */
    public function all(): array
    {
        return array_merge($this->query, $this->json(), $this->post);
    }

    /** @return array<string,mixed> */
    public function json(): array
    {
        if ($this->json !== null) {
            return $this->json;
        }
        $this->json = [];
        if ($this->isJson() && $this->body !== '') {
            if (strlen($this->body) > self::MAX_JSON_BYTES) {
                throw new HttpException(413);
            }
            $data = json_decode($this->body, true);
            if (!is_array($data)) {
                throw new HttpException(400, 'El cuerpo JSON no es válido.');
            }
            $this->json = $data;
        }
        return $this->json;
    }

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function cookie(string $name, ?string $default = null): ?string
    {
        return $this->cookies[$name] ?? $default;
    }

    /** @return array<string,array<string,mixed>> */
    public function files(): array
    {
        return $this->files;
    }

    /** @return array{name?:string,type?:string,tmp_name?:string,error?:int,size?:int}|null */
    public function file(string $key): ?array
    {
        $f = $this->files[$key] ?? null;
        return is_array($f) ? $f : null;
    }

    public function server(string $key, mixed $default = null): mixed
    {
        return $this->server[$key] ?? $default;
    }

    public function isJson(): bool
    {
        return str_contains(strtolower($this->header('content-type', '')), 'application/json');
    }

    /** Petición AJAX (jQuery) o que solicita JSON. */
    public function wantsJson(): bool
    {
        return strtolower($this->header('x-requested-with', '')) === 'xmlhttprequest' && !$this->isPartial()
            || str_contains(strtolower($this->header('accept', '')), 'application/json')
            || str_starts_with($this->path(), '/api/');
    }

    /** Navegación interna: el cliente solo quiere el fragmento de contenido, sin el layout. */
    public function isPartial(): bool
    {
        return $this->header('x-melenudos-partial') === '1';
    }

    /** ¿La conexión del cliente es HTTPS (directa o terminada en el proxy)? */
    public function isSecure(): bool
    {
        $https = strtolower((string) $this->server('HTTPS', ''));
        return ($https !== '' && $https !== 'off')
            || strtolower($this->header('x-forwarded-proto', '')) === 'https'
            || strtolower($this->header('x-forwarded-ssl', '')) === 'on'
            || (int) $this->server('SERVER_PORT', 0) === 443;
    }

    /** IP del cliente. Nginx ya sustituye REMOTE_ADDR por la real si viene de un proxy de confianza. */
    public function ip(): string
    {
        return (string) $this->server('REMOTE_ADDR', '0.0.0.0');
    }

    public function userAgent(): string
    {
        return substr((string) $this->header('user-agent', ''), 0, 255);
    }

    /** Host de la petición (sin puerto ni esquema), sanitizado contra inyección de cabeceras. */
    public function host(): string
    {
        $raw = (string) ($this->header('host') ?? $this->server('SERVER_NAME', 'localhost'));
        if (!preg_match('/^[A-Za-z0-9.\-]+(:\d{1,5})?$|^\[[0-9a-fA-F:]+\](:\d{1,5})?$/', $raw)) {
            return 'localhost';
        }
        $parts = explode(':', $raw, 2);
        return strtolower($parts[0]);
    }

    /** Esquema + host de la petición (para generar URLs absolutas sin depender del dominio). */
    public function origin(): string
    {
        $host = (string) ($this->header('host') ?? $this->server('SERVER_NAME', 'localhost'));
        // Un Host manipulado no debe poder inyectar caracteres peligrosos.
        if (!preg_match('/^[A-Za-z0-9.\-]+(:\d{1,5})?$|^\[[0-9a-fA-F:]+\](:\d{1,5})?$/', $host)) {
            $host = 'localhost';
        }
        return ($this->isSecure() ? 'https' : 'http') . '://' . $host;
    }

    public function setAttribute(string $key, mixed $value): void
    {
        $this->attributes[$key] = $value;
    }

    public function attribute(string $key, mixed $default = null): mixed
    {
        return $this->attributes[$key] ?? $default;
    }

    /** Parámetro de ruta (`/albums/{id}`). */
    public function param(string $name, ?string $default = null): ?string
    {
        $params = $this->attributes['route_params'] ?? [];
        return isset($params[$name]) ? (string) $params[$name] : $default;
    }
}
