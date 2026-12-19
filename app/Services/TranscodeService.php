<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Logger;
use App\Models\Track;
use App\Repositories\PlaybackRepository;

/**
 * Servicio de transcodificación de audio bajo demanda mediante FFmpeg (Fase 4 · Módulo 5).
 *
 * - Ejecuta `ffmpeg` como proceso externo solo cuando se solicita una conversión.
 * - Almacena y reutiliza conversiones en `storage/transcodes/` registradas en `transcode_cache`.
 * - Evita conversiones duplicadas concurrentes mediante cerrojo por fichero (`flock`).
 * - NUNCA modifica el archivo musical original.
 */
final class TranscodeService
{
    public function __construct(
        private readonly PlaybackRepository $playback,
        private readonly BinaryLocator $binaries,
        private readonly Config $config,
        private readonly Logger $logger,
    ) {
    }

    /**
     * Obtiene la ruta absoluta y el MIME de una versión transcodificada (desde caché o ejecutando FFmpeg).
     *
     * @return array{path:string,cache_file:string,mime:string,size:int}
     */
    public function getOrCreateTranscode(Track $track, string $format = 'mp3', int $bitrate = 192): array
    {
        $formatsCfg = (array) $this->config->get('streaming.transcode_formats', []);
        $format = strtolower(trim($format));
        if (!isset($formatsCfg[$format])) {
            $format = (string) $this->config->get('streaming.default_transcode_format', 'mp3');
        }
        $fmtMeta = (array) $formatsCfg[$format];
        $codec = (string) ($fmtMeta['codec'] ?? 'libmp3lame');
        $mime = (string) ($fmtMeta['mime'] ?? 'audio/mpeg');
        $ext = (string) ($fmtMeta['ext'] ?? 'mp3');

        $allowedBitrates = array_map('intval', (array) $this->config->get('streaming.allowed_bitrates', [128, 192, 256, 320]));
        if (!in_array($bitrate, $allowedBitrates, true)) {
            $bitrate = (int) $this->config->get('streaming.default_transcode_bitrate', 192);
        }

        $transcodesDir = rtrim((string) $this->config->get('app.paths.transcodes'), '/');
        if (!is_dir($transcodesDir)) {
            mkdir($transcodesDir, 0750, true);
        }

        // 1. Comprobación rápida en caché antes de bloquear
        $existing = $this->playback->findTranscode($track->id, $format, $bitrate);
        if ($existing !== null) {
            $cachedPath = $transcodesDir . '/' . basename((string) $existing['cache_file']);
            if (is_file($cachedPath) && (int) @filesize($cachedPath) > 0) {
                $this->playback->touchTranscode((int) $existing['id']);
                return [
                    'path' => $cachedPath,
                    'cache_file' => basename($cachedPath),
                    'mime' => $mime,
                    'size' => (int) filesize($cachedPath),
                ];
            }
        }

        // 2. Bloqueo por pista/perfil para evitar lanzar dos procesos FFmpeg idénticos a la vez
        $lockDir = rtrim((string) $this->config->get('app.paths.storage'), '/') . '/run';
        if (!is_dir($lockDir)) {
            mkdir($lockDir, 0750, true);
        }
        $lockPath = sprintf('%s/transcode_%d_%s_%d.lock', $lockDir, $track->id, $format, $bitrate);
        $lockFp = @fopen($lockPath, 'c+');
        if ($lockFp !== false) {
            flock($lockFp, LOCK_EX);
        }

        try {
            // Re-comprobar tras obtener el bloqueo
            $existing = $this->playback->findTranscode($track->id, $format, $bitrate);
            if ($existing !== null) {
                $cachedPath = $transcodesDir . '/' . basename((string) $existing['cache_file']);
                if (is_file($cachedPath) && (int) @filesize($cachedPath) > 0) {
                    $this->playback->touchTranscode((int) $existing['id']);
                    return [
                        'path' => $cachedPath,
                        'cache_file' => basename($cachedPath),
                        'mime' => $mime,
                        'size' => (int) filesize($cachedPath),
                    ];
                }
            }

            if (!is_file($track->filePath) || !is_readable($track->filePath)) {
                throw new \RuntimeException('El archivo original de la pista no está disponible en disco.');
            }

            $cacheFilename = sprintf(
                'track_%d_%s_%dk_%s.%s',
                $track->id,
                substr($track->fileHash, 0, 10),
                $bitrate,
                $format,
                $ext
            );
            $targetPath = $transcodesDir . '/' . $cacheFilename;
            $tmpPath = $targetPath . '.tmp.' . getmypid() . '.' . $ext;

            $ffmpegBin = $this->binaries->find('ffmpeg') ?? (string) $this->config->get('app.binaries.ffmpeg', '');
            if ($ffmpegBin === '' || !is_executable($ffmpegBin)) {
                $ffmpegBin = 'ffmpeg';
            }

            $cmd = sprintf(
                '%s -nostdin -y -v error -i %s -vn -map_metadata -1 -c:a %s -b:a %dk %s 2>&1',
                escapeshellarg($ffmpegBin),
                escapeshellarg($track->filePath),
                escapeshellarg($codec),
                $bitrate,
                escapeshellarg($tmpPath)
            );

            $t0 = hrtime(true);
            $output = [];
            $exitCode = 0;
            @exec($cmd, $output, $exitCode);
            $elapsedMs = (int) round((hrtime(true) - $t0) / 1_000_000);

            if ($exitCode !== 0 || !is_file($tmpPath) || (int) @filesize($tmpPath) === 0) {
                if (is_file($tmpPath)) {
                    @unlink($tmpPath);
                }
                $errDetail = trim(implode("\n", $output));
                $this->logger->error('Fallo al transcodificar con FFmpeg', [
                    'track_id' => $track->id,
                    'format' => $format,
                    'bitrate' => $bitrate,
                    'exit_code' => $exitCode,
                    'error' => $errDetail,
                ]);
                throw new \RuntimeException('No se pudo transcodificar el archivo de audio.');
            }

            rename($tmpPath, $targetPath);
            $fileSize = (int) filesize($targetPath);

            $this->playback->saveTranscode($track->id, $format, $bitrate, $cacheFilename, $fileSize);
            $this->pruneCacheIfNeeded();

            $this->logger->info('Audio transcodificado bajo demanda', [
                'track_id' => $track->id,
                'format' => $format,
                'bitrate' => $bitrate,
                'size_bytes' => $fileSize,
                'ms' => $elapsedMs,
            ]);

            return [
                'path' => $targetPath,
                'cache_file' => $cacheFilename,
                'mime' => $mime,
                'size' => $fileSize,
            ];
        } finally {
            if ($lockFp !== false) {
                flock($lockFp, LOCK_UN);
                fclose($lockFp);
                @unlink($lockPath);
            }
        }
    }

    /**
     * Purga los archivos de transcodificación menos usados recientemente si se supera `max_cache_mb`.
     */
    public function pruneCacheIfNeeded(): int
    {
        $maxMb = max(64, (int) $this->config->get('streaming.max_cache_mb', 2048));
        $maxBytes = $maxMb * 1024 * 1024;
        $currentBytes = $this->playback->totalCacheBytes();
        if ($currentBytes <= $maxBytes) {
            return 0;
        }

        $transcodesDir = rtrim((string) $this->config->get('app.paths.transcodes'), '/');
        $removed = 0;

        foreach ($this->playback->listLeastRecentlyUsedTranscodes(100) as $row) {
            if ($currentBytes <= (int) ($maxBytes * 0.8)) {
                break;
            }
            $file = $transcodesDir . '/' . basename((string) $row['cache_file']);
            if (is_file($file)) {
                @unlink($file);
            }
            $this->playback->deleteTranscode((int) $row['id']);
            $currentBytes -= (int) ($row['file_size'] ?? 0);
            $removed++;
        }

        return $removed;
    }
}
