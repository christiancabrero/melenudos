<?php

declare(strict_types=1);

namespace App\Core;

/** Respuesta HTTP. Se construye en controladores/middleware y se envía una sola vez. */
final class Response
{
    /** @var array<string,string> nombre en minúsculas → "Nombre\0valor" (último nombre usado) */
    private array $headers = [];

    /** @var array{path:string,offset:int,length:int}|null */
    private ?array $fileSlice = null;

    /** @param array<string,string> $headers */
    public function __construct(
        private string $body = '',
        private int $status = 200,
        array $headers = [],
    ) {
        foreach ($headers as $k => $v) {
            $this->header($k, $v);
        }
    }

    /**
     * Crea una respuesta que transmite un segmento de archivo en bloques de 64 KB al enviar (`send()`),
     * o devuelve los bytes si se inspecciona `body()` en pruebas automatizadas.
     *
     * @param array<string,string> $headers
     */
    public static function fileSlice(
        string $filePath,
        int $offset,
        int $length,
        int $status = 200,
        array $headers = [],
    ): self {
        $resp = new self('', $status, $headers);
        $resp->fileSlice = [
            'path' => $filePath,
            'offset' => max(0, $offset),
            'length' => max(0, $length),
        ];
        return $resp;
    }

    public static function html(string $html, int $status = 200): self
    {
        return new self($html, $status, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    public static function text(string $text, int $status = 200): self
    {
        return new self($text, $status, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /** @param array<mixed>|object $data */
    public static function json(array|object $data, int $status = 200): self
    {
        return new self(
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            $status,
            ['Content-Type' => 'application/json; charset=utf-8']
        );
    }

    /** Redirección interna. Solo se admiten rutas locales (evita redirecciones abiertas). */
    public static function redirect(string $location, int $status = 302): self
    {
        if (!preg_match('#^/(?![/\\\\])#', $location) || preg_match('/[\r\n]/', $location)) {
            throw new \InvalidArgumentException('Solo se permiten redirecciones a rutas locales (empiezan por una sola «/»).');
        }
        return new self('', $status, ['Location' => $location]);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function withStatus(int $status): self
    {
        $this->status = $status;
        return $this;
    }

    public function body(): string
    {
        if ($this->body === '' && $this->fileSlice !== null) {
            if ($this->fileSlice['length'] === 0) {
                return '';
            }
            $data = @file_get_contents(
                $this->fileSlice['path'],
                false,
                null,
                $this->fileSlice['offset'],
                $this->fileSlice['length']
            );
            return is_string($data) ? $data : '';
        }
        return $this->body;
    }

    public function withBody(string $body): self
    {
        $this->body = $body;
        return $this;
    }

    public function header(string $name, string $value): self
    {
        if (preg_match('/[\r\n]/', $name . $value)) {
            throw new \InvalidArgumentException('Cabecera HTTP no válida.');
        }
        $this->headers[strtolower($name)] = $name . "\0" . $value;
        return $this;
    }

    public function hasHeader(string $name): bool
    {
        return isset($this->headers[strtolower($name)]);
    }

    public function getHeader(string $name): ?string
    {
        $h = $this->headers[strtolower($name)] ?? null;
        return $h === null ? null : explode("\0", $h, 2)[1];
    }

    /** @return array<string,string> nombre => valor */
    public function headers(): array
    {
        $out = [];
        foreach ($this->headers as $h) {
            [$n, $v] = explode("\0", $h, 2);
            $out[$n] = $v;
        }
        return $out;
    }

    public function isRedirect(): bool
    {
        return $this->status >= 300 && $this->status < 400 && $this->hasHeader('Location');
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers() as $name => $value) {
                header($name . ': ' . $value, true);
            }
        }
        if ($this->status !== 204 && $this->status !== 304) {
            if ($this->fileSlice !== null && $this->body === '') {
                $remaining = $this->fileSlice['length'];
                if ($remaining > 0 && is_file($this->fileSlice['path'])) {
                    $fp = @fopen($this->fileSlice['path'], 'rb');
                    if ($fp !== false) {
                        if ($this->fileSlice['offset'] > 0) {
                            fseek($fp, $this->fileSlice['offset']);
                        }
                        while ($remaining > 0 && !feof($fp)) {
                            $chunkSize = min(65536, $remaining);
                            $buf = fread($fp, $chunkSize);
                            if ($buf === false || $buf === '') {
                                break;
                            }
                            echo $buf;
                            $remaining -= strlen($buf);
                            if (function_exists('fastcgi_finish_request') === false) {
                                @flush();
                            }
                        }
                        fclose($fp);
                    }
                }
                return;
            }
            echo $this->body;
        }
    }
}
