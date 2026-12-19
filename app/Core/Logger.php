<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * Registro de actividad y errores en ficheros privados (`storage/logs/app-AAAA-MM-DD.log`).
 *
 * Formato (una línea por entrada):
 *   [2026-11-05T00:00:00+00:00] ERROR [a1b2c3d4] Mensaje {"clave":"valor"}
 *
 * Nunca debe registrarse en `$context` contraseñas, tokens ni cookies.
 */
final class Logger
{
    private const LEVELS = ['debug' => 100, 'info' => 200, 'warning' => 300, 'error' => 400, 'critical' => 500];

    private string $requestId = '-';

    public function __construct(
        private readonly string $dir,
        private readonly string $minLevel = 'info',
        private readonly string $filePrefix = 'app',
    ) {
    }

    public function setRequestId(string $id): void
    {
        $this->requestId = $id;
    }

    public function requestId(): string
    {
        return $this->requestId;
    }

    /** @param array<string,mixed> $context */
    public function log(string $level, string $message, array $context = []): void
    {
        $level = strtolower($level);
        if (!isset(self::LEVELS[$level]) || self::LEVELS[$level] < (self::LEVELS[$this->minLevel] ?? 200)) {
            return;
        }
        $ctx = $context === [] ? '' : ' ' . json_encode(
            $this->normalize($context),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR
        );
        $line = sprintf(
            "[%s] %s [%s] %s%s\n",
            gmdate('c'),
            strtoupper($level),
            $this->requestId,
            str_replace(["\r", "\n"], ' ', $message),
            $ctx
        );

        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0775, true);
        }
        $file = $this->dir . DIRECTORY_SEPARATOR . $this->filePrefix . '-' . gmdate('Y-m-d') . '.log';
        if (@file_put_contents($file, $line, FILE_APPEND | LOCK_EX) === false) {
            // Último recurso: log del sistema (nunca se muestra al usuario).
            error_log(rtrim($line));
        }
    }

    /** @param array<string,mixed> $context */
    public function debug(string $m, array $context = []): void { $this->log('debug', $m, $context); }
    /** @param array<string,mixed> $context */
    public function info(string $m, array $context = []): void { $this->log('info', $m, $context); }
    /** @param array<string,mixed> $context */
    public function warning(string $m, array $context = []): void { $this->log('warning', $m, $context); }
    /** @param array<string,mixed> $context */
    public function error(string $m, array $context = []): void { $this->log('error', $m, $context); }
    /** @param array<string,mixed> $context */
    public function critical(string $m, array $context = []): void { $this->log('critical', $m, $context); }

    /**
     * @param array<string,mixed> $context
     * @return array<string,mixed>
     */
    private function normalize(array $context): array
    {
        foreach ($context as $k => $v) {
            if ($v instanceof Throwable) {
                $context[$k] = [
                    'class' => $v::class,
                    'message' => $v->getMessage(),
                    'at' => $v->getFile() . ':' . $v->getLine(),
                    'trace' => array_slice(explode("\n", $v->getTraceAsString()), 0, 8),
                ];
            } elseif (is_object($v)) {
                $context[$k] = $v::class;
            }
        }
        return $context;
    }
}
