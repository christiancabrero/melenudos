<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Logger;

/**
 * Extracción, redimensionado y deduplicación por hash de portadas de álbumes
 * (tanto incrustadas en etiquetas como archivos `cover.jpg` / `folder.jpg` en la carpeta).
 *
 * Nunca modifica los archivos originales de la biblioteca.
 */
final class CoverService
{
    /** @var array<string,string|null> caché por carpeta durante un escaneo */
    private array $folderCoverCache = [];

    /** @var array<string,string|null> caché de imágenes de artista por directorio */
    private array $artistFolderCache = [];

    public function __construct(
        private readonly Config $config,
        private readonly Logger $logger,
    ) {
    }

    /**
     * Guarda una portada a partir de sus bytes en bruto (incrustada) o busca una portada
     * en la carpeta del archivo de audio. Devuelve el nombre relativo (`albums/xxx.jpg`) o `null`.
     */
    public function storeCover(?string $embeddedBytes, string $audioFilePath): ?string
    {
        if ($embeddedBytes !== null && $embeddedBytes !== '') {
            $saved = $this->saveBytesAsNormalizedJpeg($embeddedBytes);
            if ($saved !== null) {
                return $saved;
            }
        }

        return $this->resolveFolderCover(dirname($audioFilePath));
    }

    /**
     * Busca `cover.jpg`, `folder.jpg`, `front.jpg`, etc. en el directorio del álbum.
     */
    public function resolveFolderCover(string $directory): ?string
    {
        if (array_key_exists($directory, $this->folderCoverCache)) {
            return $this->folderCoverCache[$directory];
        }

        if (!is_dir($directory) || !is_readable($directory)) {
            return $this->folderCoverCache[$directory] = null;
        }

        $candidates = (array) $this->config->get('library.folder_cover_names', [
            'cover.jpg', 'cover.png', 'folder.jpg', 'folder.png', 'front.jpg', 'album.jpg',
        ]);

        // Búsqueda insensible a mayúsculas/minúsculas dentro del directorio del álbum
        $entries = @scandir($directory);
        if (!is_array($entries)) {
            return $this->folderCoverCache[$directory] = null;
        }

        $lowerMap = [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $lowerMap[strtolower($entry)] = $directory . '/' . $entry;
        }

        foreach ($candidates as $candidate) {
            $key = strtolower((string) $candidate);
            if (isset($lowerMap[$key]) && is_file($lowerMap[$key]) && is_readable($lowerMap[$key])) {
                $size = @filesize($lowerMap[$key]);
                if ($size !== false && $size > 0 && $size <= 15_728_640) {
                    $bytes = @file_get_contents($lowerMap[$key]);
                    if (is_string($bytes) && $bytes !== '') {
                        $saved = $this->saveBytesAsNormalizedJpeg($bytes);
                        if ($saved !== null) {
                            return $this->folderCoverCache[$directory] = $saved;
                        }
                    }
                }
            }
        }

        return $this->folderCoverCache[$directory] = null;
    }

    /**
     * Busca una imagen de artista (`artist.jpg`, `band.jpg`, `photo.jpg`, etc.) en el directorio
     * del álbum o en el directorio padre del artista.
     */
    public function resolveLocalArtistImage(string $audioFilePath): ?string
    {
        $albumDir = dirname($audioFilePath);
        $parentDir = dirname($albumDir);
        $cacheKey = $albumDir . '|' . $parentDir;
        if (array_key_exists($cacheKey, $this->artistFolderCache)) {
            return $this->artistFolderCache[$cacheKey];
        }

        $candidates = [
            'artist.jpg', 'artist.jpeg', 'artist.png', 'artist.webp',
            'band.jpg', 'band.jpeg', 'band.png', 'band.webp',
            'photo.jpg', 'photo.png', 'artist_thumb.jpg',
        ];

        foreach ([$albumDir, $parentDir] as $dir) {
            if (!is_dir($dir) || !is_readable($dir)) {
                continue;
            }
            $entries = @scandir($dir);
            if (!is_array($entries)) {
                continue;
            }
            $lowerMap = [];
            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $lowerMap[strtolower($entry)] = $dir . '/' . $entry;
            }
            foreach ($candidates as $candidate) {
                if (isset($lowerMap[$candidate]) && is_file($lowerMap[$candidate]) && is_readable($lowerMap[$candidate])) {
                    $size = @filesize($lowerMap[$candidate]);
                    if ($size !== false && $size > 0 && $size <= 15_728_640) {
                        $bytes = @file_get_contents($lowerMap[$candidate]);
                        if (is_string($bytes) && $bytes !== '') {
                            $saved = $this->saveBytesAsNormalizedJpeg($bytes, 'artists');
                            if ($saved !== null) {
                                return $this->artistFolderCache[$cacheKey] = $saved;
                            }
                        }
                    }
                }
            }
        }

        return $this->artistFolderCache[$cacheKey] = null;
    }

    /**
     * Descarga y almacena localmente la foto oficial del artista desde metadatos públicos (API de Deezer)
     * cuando está disponible, devolviendo `artists/<hash>.jpg` o `null`.
     */
    public function fetchPublicArtistImage(string $artistName): ?string
    {
        $artistName = trim($artistName);
        if ($artistName === '' || mb_strtolower($artistName) === 'artista desconocido' || mb_strtolower($artistName) === 'various artists') {
            return null;
        }

        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 3.5,
                'header' => "User-Agent: Melenudos/1.0\r\nAccept: application/json\r\n",
            ],
        ]);

        $url = 'https://api.deezer.com/search/artist?limit=5&q=' . rawurlencode($artistName);
        $json = @file_get_contents($url, false, $ctx);
        if (!is_string($json) || $json === '') {
            return null;
        }

        $data = json_decode($json, true);
        if (!is_array($data) || empty($data['data']) || !is_array($data['data'])) {
            return null;
        }

        $normTarget = mb_strtolower($artistName);
        $bestPicUrl = null;
        foreach ($data['data'] as $item) {
            if (!is_array($item)) {
                continue;
            }
            $itemName = mb_strtolower(trim((string) ($item['name'] ?? '')));
            $pic = (string) ($item['picture_xl'] ?? $item['picture_big'] ?? $item['picture_medium'] ?? '');
            if ($pic === '' || str_contains($pic, '/images/artist//')) {
                continue;
            }
            if ($itemName === $normTarget) {
                $bestPicUrl = $pic;
                break;
            }
            if ($bestPicUrl === null) {
                $bestPicUrl = $pic;
            }
        }

        if ($bestPicUrl === null) {
            return null;
        }

        $imgBytes = @file_get_contents($bestPicUrl, false, $ctx);
        if (!is_string($imgBytes) || $imgBytes === '') {
            return null;
        }

        return $this->saveBytesAsNormalizedJpeg($imgBytes, 'artists');
    }

    /**
     * Convierte bytes de imagen (JPEG, PNG, WebP, GIF) en un JPEG normalizado (máx. 600×600)
     * deduplicado por hash SHA-256 en `storage/covers/{albums|artists}/`.
     */
    public function saveBytesAsNormalizedJpeg(string $rawBytes, string $subdir = 'albums'): ?string
    {
        if (strlen($rawBytes) < 32 || strlen($rawBytes) > 15_728_640) {
            return null;
        }

        $subdir = in_array($subdir, ['albums', 'artists'], true) ? $subdir : 'albums';
        $hash = substr(hash('sha256', $rawBytes), 0, 24);
        $relName = $subdir . '/' . $hash . '.jpg';
        $coversBase = rtrim((string) $this->config->get('app.paths.covers'), '/');
        $targetPath = $coversBase . '/' . $relName;

        // Deduplicación inmediata: si esta misma portada ya se procesó, no se recodifica.
        if (is_file($targetPath)) {
            return $relName;
        }

        $src = @imagecreatefromstring($rawBytes);
        if ($src === false) {
            return null;
        }

        $width = imagesx($src);
        $height = imagesy($src);
        if ($width < 8 || $height < 8 || $width > 8192 || $height > 8192) {
            unset($src);
            return null;
        }

        $maxSide = max(120, (int) $this->config->get('library.cover_max_size', 600));
        if ($width > $maxSide || $height > $maxSide) {
            if ($width >= $height) {
                $dstW = $maxSide;
                $dstH = max(1, (int) round($height * ($maxSide / $width)));
            } else {
                $dstH = $maxSide;
                $dstW = max(1, (int) round($width * ($maxSide / $height)));
            }
        } else {
            $dstW = $width;
            $dstH = $height;
        }

        $dst = imagecreatetruecolor($dstW, $dstH);
        if ($dst === false) {
            unset($src);
            return null;
        }

        $bg = imagecolorallocate($dst, 20, 24, 29);
        imagefill($dst, 0, 0, (int) $bg);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $dstW, $dstH, $width, $height);
        unset($src);

        $targetDir = $coversBase . '/' . $subdir;
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0750, true);
        }

        $ok = @imagejpeg($dst, $targetPath, 86);
        unset($dst);

        if (!$ok) {
            $this->logger->warning('No se pudo escribir la portada procesada', ['path' => $targetPath]);
            return null;
        }

        return $relName;
    }

    /** Resuelve la ruta absoluta de una portada almacenada en `storage/covers/{albums,artists}/`. */
    public function resolveCoverFile(string $filename): ?string
    {
        $safe = basename($filename);
        if (!preg_match('/^[a-f0-9]{16,64}\.jpg$/', $safe)) {
            return null;
        }
        $coversBase = rtrim((string) $this->config->get('app.paths.covers'), '/');
        foreach (['albums', 'artists'] as $sub) {
            $full = $coversBase . '/' . $sub . '/' . $safe;
            if (is_file($full)) {
                return $full;
            }
        }
        return null;
    }

    public function clearCache(): void
    {
        $this->folderCoverCache = [];
        $this->artistFolderCache = [];
    }
}
