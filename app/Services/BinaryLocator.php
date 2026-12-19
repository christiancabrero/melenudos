<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;

/**
 * Localiza ejecutables externos (ffmpeg, ffprobe).
 *
 * Orden: ruta configurada (`FFMPEG_BIN`/`FFPROBE_BIN`) → PATH → directorios habituales.
 * PHP-FPM arranca con `clear_env = yes` (sin PATH útil), por eso se buscan también
 * los directorios de Homebrew y del sistema.
 */
final class BinaryLocator
{
    /** @var list<string> */
    private const COMMON_UNIX_DIRS = ['/opt/homebrew/bin', '/usr/local/bin', '/usr/bin', '/bin'];

    /** @var array<string,string|null> */
    private array $cache = [];

    /** @param list<string>|null $searchDirs sustituye a PATH + directorios habituales (pruebas) */
    public function __construct(
        private readonly Config $config,
        private readonly ?array $searchDirs = null,
    ) {
    }

    /** Ruta absoluta del binario o null si no se encuentra. */
    public function find(string $name): ?string
    {
        if (array_key_exists($name, $this->cache)) {
            return $this->cache[$name];
        }
        return $this->cache[$name] = $this->search($name);
    }

    private function search(string $name): ?string
    {
        if (!preg_match('/^[a-z0-9_-]+$/i', $name)) {
            throw new \InvalidArgumentException('Nombre de binario no válido.');
        }
        $configured = (string) $this->config->get("app.binaries.{$name}", '');
        if ($configured !== '') {
            return $this->isRunnableFile($configured) ? $configured : null;
        }

        $dirs = $this->searchDirs;
        if ($dirs === null) {
            $bundled = [];
            $envBin = getenv('MELENUDOS_BIN_DIR');
            if (is_string($envBin) && $envBin !== '') {
                $bundled[] = $envBin;
            }
            $base = (string) $this->config->get('app.paths.base', '');
            if ($base !== '') {
                $bundled[] = $base . DIRECTORY_SEPARATOR . 'bin';
            }
            $path = getenv('PATH');
            $pathDirs = is_string($path) && $path !== '' ? explode(PATH_SEPARATOR, $path) : [];
            $osDirs = PHP_OS_FAMILY === 'Windows' ? $this->commonWindowsDirs() : self::COMMON_UNIX_DIRS;
            $dirs = array_merge($bundled, $pathDirs, $osDirs);
        }
        $exts = PHP_OS_FAMILY === 'Windows' ? ['.exe', '.cmd', '.bat', ''] : [''];
        foreach ($dirs as $dir) {
            if ($dir === '') {
                continue;
            }
            foreach ($exts as $ext) {
                $candidate = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $name . $ext;
                if ($this->isRunnableFile($candidate)) {
                    return $candidate;
                }
            }
        }
        return null;
    }

    private function isRunnableFile(string $path): bool
    {
        if (!is_file($path)) {
            return false;
        }
        if (PHP_OS_FAMILY === 'Windows') {
            $lower = strtolower($path);
            return str_ends_with($lower, '.exe') || str_ends_with($lower, '.cmd') || str_ends_with($lower, '.bat') || is_executable($path);
        }
        return is_executable($path);
    }

    /** @return list<string> */
    private function commonWindowsDirs(): array
    {
        $dirs = [
            'C:\\ffmpeg\\bin',
            'C:\\Program Files\\ffmpeg\\bin',
            'C:\\php',
            'C:\\Program Files\\PHP',
            'C:\\ProgramData\\chocolatey\\bin',
        ];
        $localAppData = getenv('LOCALAPPDATA');
        if (is_string($localAppData) && $localAppData !== '') {
            $dirs[] = rtrim($localAppData, '/\\') . '\\Microsoft\\WinGet\\Links';
        }
        $userProfile = getenv('USERPROFILE');
        if (is_string($userProfile) && $userProfile !== '') {
            $dirs[] = rtrim($userProfile, '/\\') . '\\scoop\\shims';
        }
        return $dirs;
    }
}
