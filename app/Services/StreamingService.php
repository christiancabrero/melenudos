<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Track;

/**
 * Entrega eficiente de audio con soporte de rangos HTTP (206 Partial Content),
 * integración con `X-Accel-Redirect` de Nginx y transcodificación bajo demanda (Fase 4 · Módulo 5).
 */
final class StreamingService
{
    private const MIME_MAP = [
        'mp3' => 'audio/mpeg',
        'flac' => 'audio/flac',
        'wav' => 'audio/wav',
        'aac' => 'audio/aac',
        'm4a' => 'audio/mp4',
        'ogg' => 'audio/ogg',
        'opus' => 'audio/ogg; codecs=opus',
        'wma' => 'audio/x-ms-wma',
    ];

    public function __construct(
        private readonly TranscodeService $transcoder,
        private readonly Config $config,
    ) {
    }

    /**
     * Resuelve si la pista debe servirse de forma directa o transcodificada y construye
     * la respuesta HTTP (con `X-Accel-Redirect` bajo Nginx o `206 Partial Content` nativo).
     */
    public function streamTrack(
        Track $track,
        Request $request,
        int $requestedQuality = 0,
        string $requestedFormat = '',
    ): Response {
        if ($track->isMissing || !is_file($track->filePath) || !is_readable($track->filePath)) {
            throw new HttpException(404, 'El archivo de audio no se encuentra disponible.');
        }

        $ext = strtolower($track->format);
        $directFormats = array_map(
            'strtolower',
            (array) $this->config->get('streaming.direct_formats', ['mp3', 'flac', 'wav', 'aac', 'm4a', 'ogg', 'opus'])
        );

        $needsTranscode = false;
        $targetFormat = strtolower(trim($requestedFormat));
        $targetBitrate = $requestedQuality;

        if (!in_array($ext, $directFormats, true)) {
            $needsTranscode = true;
        } elseif ($targetFormat !== '' && $targetFormat !== $ext) {
            $needsTranscode = true;
        } elseif ($targetBitrate > 0) {
            // Si el usuario pide un bitrate específico y el original es lossless o supera ese bitrate:
            if ($track->isLossless || ($track->bitrate !== null && $track->bitrate > $targetBitrate + 16)) {
                $needsTranscode = true;
            }
        }

        if ($needsTranscode) {
            if ($targetFormat === '') {
                $targetFormat = (string) $this->config->get('streaming.default_transcode_format', 'mp3');
            }
            if ($targetBitrate <= 0) {
                $targetBitrate = (int) $this->config->get('streaming.default_transcode_bitrate', 192);
            }
            $transcoded = $this->transcoder->getOrCreateTranscode($track, $targetFormat, $targetBitrate);
            $filePath = $transcoded['path'];
            $mime = $transcoded['mime'];
            $streamMode = 'transcoded';
        } else {
            $filePath = $track->filePath;
            $mime = self::MIME_MAP[$ext] ?? 'application/octet-stream';
            $streamMode = 'direct';
        }

        if ($this->shouldUseXAccel($request)) {
            $accelUri = $this->resolveInternalNginxUri($filePath, $needsTranscode);
            if ($accelUri !== null) {
                return new Response('', 200, [
                    'Content-Type' => $mime,
                    'Accept-Ranges' => 'bytes',
                    'X-Accel-Redirect' => $accelUri,
                    'X-Accel-Buffering' => 'no',
                    'X-Stream-Mode' => $streamMode . '-accel',
                    'Cache-Control' => 'private, max-age=3600',
                ]);
            }
        }

        return $this->serveFileWithRange($filePath, $mime, $request, $streamMode);
    }

    /**
     * Entrega un archivo de audio gestionando cabeceras `Range: bytes=start-end` (`206 Partial Content`).
     */
    public function serveFileWithRange(
        string $filePath,
        string $mimeType,
        Request $request,
        string $streamMode = 'direct',
    ): Response {
        $totalSize = @filesize($filePath);
        if ($totalSize === false || $totalSize < 0) {
            throw new HttpException(404, 'No se pudo determinar el tamaño del archivo de audio.');
        }

        $mtime = (int) (@filemtime($filePath) ?: time());
        $etag = '"' . dechex($mtime) . '-' . dechex($totalSize) . '"';

        $baseHeaders = [
            'Content-Type' => $mimeType,
            'Accept-Ranges' => 'bytes',
            'ETag' => $etag,
            'X-Stream-Mode' => $streamMode,
            'Cache-Control' => 'private, max-age=3600',
        ];

        $rangeHeader = $request->header('Range');
        if ($rangeHeader === null || trim($rangeHeader) === '' || $totalSize === 0) {
            $baseHeaders['Content-Length'] = (string) $totalSize;
            return Response::fileSlice($filePath, 0, $totalSize, 200, $baseHeaders);
        }

        if (!preg_match('/^bytes=(\d*)-(\d*)$/i', trim($rangeHeader), $m)) {
            return new Response('', 416, array_merge($baseHeaders, [
                'Content-Range' => "bytes */{$totalSize}",
            ]));
        }

        $startStr = $m[1];
        $endStr = $m[2];

        if ($startStr === '' && $endStr === '') {
            return new Response('', 416, array_merge($baseHeaders, [
                'Content-Range' => "bytes */{$totalSize}",
            ]));
        }

        if ($startStr === '') {
            // Sufijo: últimos N bytes (bytes=-500)
            $suffixLen = (int) $endStr;
            if ($suffixLen <= 0) {
                return new Response('', 416, array_merge($baseHeaders, [
                    'Content-Range' => "bytes */{$totalSize}",
                ]));
            }
            $start = max(0, $totalSize - $suffixLen);
            $end = $totalSize - 1;
        } else {
            $start = (int) $startStr;
            $end = $endStr !== '' ? min($totalSize - 1, (int) $endStr) : ($totalSize - 1);
        }

        if ($start < 0 || $start >= $totalSize || $end < $start) {
            return new Response('', 416, array_merge($baseHeaders, [
                'Content-Range' => "bytes */{$totalSize}",
            ]));
        }

        $length = ($end - $start) + 1;
        $rangeHeaders = array_merge($baseHeaders, [
            'Content-Length' => (string) $length,
            'Content-Range' => sprintf('bytes %d-%d/%d', $start, $end, $totalSize),
        ]);

        return Response::fileSlice($filePath, $start, $length, 206, $rangeHeaders);
    }

    private function shouldUseXAccel(Request $request): bool
    {
        if (PHP_SAPI !== 'fpm-fcgi' && $request->header('X-Melenudos-Accel') !== '1') {
            return false;
        }
        if ($request->header('X-Disable-Accel') === '1') {
            return false;
        }
        return (bool) $this->config->get('streaming.use_x_accel', true);
    }

    private function resolveInternalNginxUri(string $filePath, bool $isTranscode): ?string
    {
        $normalizedFile = \App\Core\Platform::normalizePath($filePath);

        if ($isTranscode) {
            $transcodesDir = \App\Core\Platform::normalizePath((string) $this->config->get('app.paths.transcodes'));
            if ($transcodesDir !== '' && \App\Core\Platform::pathStartsWith($normalizedFile, $transcodesDir)) {
                $rel = ltrim(substr($normalizedFile, strlen($transcodesDir)), '/');
                $prefix = rtrim((string) $this->config->get('streaming.internal_transcodes_prefix', '/internal/transcodes/'), '/');
                return $prefix . '/' . $this->encodePathSegments($rel);
            }
            return null;
        }

        $libDir = \App\Core\Platform::normalizePath((string) $this->config->get('app.paths.library'));
        if ($libDir !== '' && \App\Core\Platform::pathStartsWith($normalizedFile, $libDir)) {
            $rel = ltrim(substr($normalizedFile, strlen($libDir)), '/');
            $prefix = rtrim((string) $this->config->get('streaming.internal_music_prefix', '/internal/music/'), '/');
            return $prefix . '/' . $this->encodePathSegments($rel);
        }

        return null;
    }

    private function encodePathSegments(string $relPath): string
    {
        $segments = explode('/', ltrim($relPath, '/'));
        return implode('/', array_map('rawurlencode', $segments));
    }
}
