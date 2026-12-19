<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Cálculo de hashes parciales y de ruta para identificar pistas y duplicados
 * sin leer ficheros completos innecesariamente en cada escaneo.
 */
final class HashHelper
{
    private const HEAD_BYTES = 65_536; // 64 KB iniciales
    private const TAIL_BYTES = 16_384; // 16 KB finales (distingue pistas con misma cabecera/portada)

    /**
     * Hash SHA-256 parcial rápido: combina el tamaño exacto con los primeros 64 KB
     * y los últimos 16 KB del archivo.
     */
    public static function partialFileHash(string $filePath): string
    {
        $size = @filesize($filePath);
        if ($size === false) {
            throw new \RuntimeException("No se pudo obtener el tamaño de: {$filePath}");
        }

        $fp = @fopen($filePath, 'rb');
        if ($fp === false) {
            throw new \RuntimeException("No se pudo abrir para lectura: {$filePath}");
        }

        try {
            $ctx = hash_init('sha256');
            hash_update($ctx, 'size:' . $size . '|');

            $head = $size > 0 ? (string) fread($fp, min(self::HEAD_BYTES, $size)) : '';
            hash_update($ctx, $head);

            if ($size > self::HEAD_BYTES + self::TAIL_BYTES) {
                fseek($fp, -$size + ($size - self::TAIL_BYTES), SEEK_END);
                $tail = (string) fread($fp, self::TAIL_BYTES);
                hash_update($ctx, '|' . $tail);
            }

            return hash_final($ctx);
        } finally {
            fclose($fp);
        }
    }

    /** Hash SHA-256 determinista de la ruta física normalizada para el índice único. */
    public static function pathHash(string $filePath): string
    {
        return hash('sha256', $filePath);
    }
}
