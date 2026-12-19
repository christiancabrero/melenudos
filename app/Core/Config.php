<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Configuración central.
 *
 * Cada fichero `config/<nombre>.php` devuelve un array y queda accesible como
 * `<nombre>.<clave>` con notación de puntos: `config('app.name')`, `config('database.host')`.
 * Los ficheros reciben la variable `$basePath` (raíz del proyecto).
 *
 * `config/routes.php` no es configuración (devuelve una función) y se excluye.
 */
final class Config
{
    /** @var array<string,mixed> */
    private array $items = [];

    public function __construct(string $configDir, private readonly string $basePath)
    {
        foreach (glob(rtrim($configDir, '/\\') . '/*.php') ?: [] as $file) {
            $name = basename($file, '.php');
            if ($name === 'routes') {
                continue;
            }
            $this->items[$name] = self::include($file, $this->basePath);
        }
    }

    /** @return array<string,mixed> */
    private static function include(string $file, string $basePath): array
    {
        $data = require $file;
        if (!is_array($data)) {
            throw new \RuntimeException("El fichero de configuración {$file} debe devolver un array.");
        }
        return $data;
    }

    public function basePath(string $sub = ''): string
    {
        return $sub === '' ? $this->basePath : $this->basePath . DIRECTORY_SEPARATOR . ltrim($sub, '/\\');
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $cur = $this->items;
        foreach (explode('.', $key) as $part) {
            if (!is_array($cur) || !array_key_exists($part, $cur)) {
                return $default;
            }
            $cur = $cur[$part];
        }
        return $cur;
    }

    public function set(string $key, mixed $value): void
    {
        $ref = &$this->items;
        foreach (explode('.', $key) as $part) {
            if (!isset($ref[$part]) || !is_array($ref[$part])) {
                $ref[$part] = [];
            }
            $ref = &$ref[$part];
        }
        $ref = $value;
    }

    /** @return array<string,mixed> */
    public function all(): array
    {
        return $this->items;
    }
}
