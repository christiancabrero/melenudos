<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Lector de variables de entorno desde el fichero `.env`.
 *
 * - Formato: `CLAVE=valor`. Líneas vacías y que empiecen por `#` se ignoran.
 * - Valores entre comillas simples o dobles se leen literalmente.
 * - Valores sin comillas: se recorta un comentario final ` # texto`.
 * - Precedencia: `set()` > valores del `.env` > variables reales del proceso (`getenv`).
 *   (PHP-FPM usa `clear_env = yes`, así que en producción manda el `.env`.)
 *
 * No modifica `$_ENV` ni `putenv()`: el estado vive solo en esta clase.
 */
final class Env
{
    /** @var array<string,string> */
    private static array $vars = [];

    /** Carga un fichero `.env`. Si no existe no hace nada (se usarán los valores por defecto). */
    public static function load(string $file): void
    {
        if (!is_file($file) || !is_readable($file)) {
            return;
        }
        // Lo ya definido en memoria (p. ej. con set() en las pruebas) tiene prioridad sobre el fichero.
        self::$vars = self::$vars + self::parse((string) file_get_contents($file));
    }

    /**
     * Interpreta el contenido de un `.env`.
     *
     * @return array<string,string>
     */
    public static function parse(string $content): array
    {
        $out = [];
        foreach (preg_split('/\R/', $content) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            if (!preg_match('/^([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)$/', $line, $m)) {
                continue;
            }
            $out[$m[1]] = self::parseValue($m[2]);
        }
        return $out;
    }

    private static function parseValue(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        $q = $raw[0];
        if (($q === '"' || $q === "'") && ($end = strpos($raw, $q, 1)) !== false) {
            $val = substr($raw, 1, $end - 1);
            return $q === '"' ? stripcslashes($val) : $val;
        }
        // Sin comillas: quitar comentario final " # ..."
        $val = preg_replace('/\s+#.*$/', '', $raw) ?? $raw;
        return trim($val);
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        if (array_key_exists($key, self::$vars)) {
            return self::$vars[$key];
        }
        $real = getenv($key);
        return $real === false ? $default : $real;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $v = self::get($key);
        if ($v === null || $v === '') {
            return $default;
        }
        return in_array(strtolower($v), ['1', 'true', 'yes', 'on'], true);
    }

    public static function int(string $key, int $default = 0): int
    {
        $v = self::get($key);
        return ($v !== null && preg_match('/^-?\d+$/', $v)) ? (int) $v : $default;
    }

    /** Fija una variable en memoria (útil en pruebas). */
    public static function set(string $key, string $value): void
    {
        self::$vars[$key] = $value;
    }

    /**
     * Copia del estado en memoria (pruebas: permite restaurarlo tras modificarlo).
     *
     * @return array<string,string>
     */
    public static function dump(): array
    {
        return self::$vars;
    }

    /** @param array<string,string> $vars estado devuelto antes por dump() */
    public static function restore(array $vars): void
    {
        self::$vars = $vars;
    }

    /** Vacía el estado en memoria (útil en pruebas). */
    public static function reset(): void
    {
        self::$vars = [];
    }
}
