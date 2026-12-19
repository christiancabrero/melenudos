<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Utilidades independientes del sistema operativo (macOS, Linux, Windows).
 * Toda la aplicación debe pasar por aquí en lugar de asumir rutas o separadores.
 */
final class Platform
{
    public static function isWindows(): bool
    {
        return PHP_OS_FAMILY === 'Windows';
    }

    /**
     * Directorio personal del usuario que ejecuta PHP.
     * PHP-FPM con `clear_env = yes` no define HOME, por eso se consulta también la base de usuarios.
     */
    public static function homeDir(): string
    {
        foreach (['HOME', 'USERPROFILE'] as $var) {
            $v = getenv($var);
            if (is_string($v) && $v !== '') {
                return rtrim($v, '/\\');
            }
        }
        if (function_exists('posix_getpwuid') && function_exists('posix_geteuid')) {
            $pw = posix_getpwuid(posix_geteuid());
            if (is_array($pw) && !empty($pw['dir'])) {
                return rtrim((string) $pw['dir'], '/');
            }
        }
        throw new \RuntimeException('No se puede determinar el directorio personal del usuario.');
    }

    /** Carpeta de música por defecto: `~/Music` (macOS/Linux) o `%USERPROFILE%\Music` (Windows). */
    public static function defaultLibraryPath(): string
    {
        return self::homeDir() . DIRECTORY_SEPARATOR . 'Music';
    }

    /** Expande un prefijo `~` o `~/` al directorio personal y elimina barras finales. */
    public static function expandPath(string $path): string
    {
        $path = trim($path);
        if ($path === '~' || str_starts_with($path, '~/') || str_starts_with($path, '~\\')) {
            $path = self::homeDir() . substr($path, 1);
        }
        // Conservar raíz Unix `/` y raíz de unidad Windows `C:\` o `C:/`
        if ($path === '/' || preg_match('#^[A-Za-z]:[/\\\\]$#', $path)) {
            return $path;
        }
        return rtrim($path, '/\\');
    }

    /** Normaliza separadores a `/` conservando letras de unidad Windows (ej: `C:/Users/Music`). */
    public static function normalizePath(string $path): string
    {
        $p = str_replace('\\', '/', trim($path));
        if ($p === '/' || preg_match('#^[A-Za-z]:/$#', $p)) {
            return $p;
        }
        return rtrim($p, '/');
    }

    /** Convierte separadores al separador nativo del SO actual. */
    public static function toNativePath(string $path): string
    {
        return str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
    }

    /** Determina si una ruta es absoluta (Unix `/...`, Windows `C:\...` o UNC `\\server\share`). */
    public static function isAbsolutePath(string $path): bool
    {
        $path = trim($path);
        if ($path === '') {
            return false;
        }
        return str_starts_with($path, '/')
            || str_starts_with($path, '\\\\')
            || (bool) preg_match('#^[A-Za-z]:[/\\\\]#', $path);
    }

    /**
     * Comprueba si `$filePath` está dentro del directorio `$dirPath`
     * (normaliza separadores y compara sin distinguir mayúsculas en Windows).
     */
    public static function pathStartsWith(string $filePath, string $dirPath, ?bool $caseInsensitive = null): bool
    {
        $normFile = self::normalizePath($filePath);
        $normDir = self::normalizePath($dirPath);
        if ($normDir === '') {
            return false;
        }
        $prefix = str_ends_with($normDir, '/') ? $normDir : $normDir . '/';
        $ci = $caseInsensitive ?? (self::isWindows() || (bool) preg_match('#^[A-Za-z]:/#', $normDir));
        if ($ci) {
            return str_starts_with(strtolower($normFile), strtolower($prefix));
        }
        return str_starts_with($normFile, $prefix);
    }
}
