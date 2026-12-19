<?php

declare(strict_types=1);

namespace App\Services;

use getID3;
use getid3_lib;

/**
 * Lectura híbrida de metadatos y propiedades técnicas de audio:
 *  1. `getID3` en memoria como motor principal (≈ 2,2 ms/archivo en M1).
 *  2. `ffprobe` como fallback automático cuando faltan datos de stream/duración
 *     o el contenedor requiere inspección profunda.
 *
 * Nunca modifica los archivos analizados.
 */
final class MetadataService
{
    private const LOSSLESS_FORMATS = ['FLAC', 'WAV', 'ALAC', 'AIFF', 'APE', 'WV'];

    private ?getID3 $getId3 = null;

    public function __construct(private readonly BinaryLocator $binaries)
    {
    }

    /**
     * Extrae metadatos normalizados y propiedades técnicas de un archivo musical.
     *
     * @return array{
     *   title:string,
     *   artist:string,
     *   album:string,
     *   album_artist:string,
     *   genres:list<string>,
     *   genre_summary:?string,
     *   year:?int,
     *   country:?string,
     *   track_number:?int,
     *   disc_number:int,
     *   duration:float,
     *   format:string,
     *   codec:string,
     *   bitrate:?int,
     *   sample_rate:?int,
     *   bit_depth:?int,
     *   channels:?int,
     *   is_lossless:bool,
     *   embedded_cover:?string
     * }
     * @throws \RuntimeException si el archivo está dañado o no contiene un flujo de audio válido.
     */
    public function extract(string $filePath): array
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new \RuntimeException('El archivo no existe o no tiene permisos de lectura.');
        }

        $size = @filesize($filePath);
        if ($size === false || $size < 128) {
            throw new \RuntimeException('Archivo vacío o truncado (< 128 bytes).');
        }

        $ext = strtoupper(pathinfo($filePath, PATHINFO_EXTENSION));
        $info = $this->analyzeWithGetId3($filePath);

        $duration = (float) ($info['playtime_seconds'] ?? 0.0);
        $audio = is_array($info['audio'] ?? null) ? $info['audio'] : [];
        $hasGetId3Errors = !empty($info['error']);

        // Si getID3 no pudo obtener duración o flujo de audio válido, recurrimos a FFprobe
        $ffprobeData = null;
        if ($duration <= 0.0 || $audio === [] || $hasGetId3Errors) {
            $ffprobeData = $this->probeWithFfprobe($filePath);
            if ($ffprobeData !== null && $ffprobeData['duration'] > 0.0) {
                $duration = $ffprobeData['duration'];
            }
        }

        if ($duration <= 0.0) {
            $errMsg = !empty($info['error']) && is_array($info['error'])
                ? implode('; ', array_map('strval', $info['error']))
                : 'No se detectó un flujo de audio reproducible (duración 0).';
            throw new \RuntimeException($errMsg);
        }

        $comments = is_array($info['comments'] ?? null) ? $info['comments'] : [];
        $probeTags = $ffprobeData['tags'] ?? [];

        [$fallbackArtist, $fallbackAlbum, $fallbackYear, $fallbackTrackNum, $fallbackTitle] = $this->inferFromPath($filePath);

        $title = $this->firstTag($comments, ['title'], $probeTags['title'] ?? null) ?? $fallbackTitle;
        $artist = $this->firstTag($comments, ['artist', 'performer'], $probeTags['artist'] ?? null) ?? $fallbackArtist;
        $album = $this->firstTag($comments, ['album'], $probeTags['album'] ?? null) ?? $fallbackAlbum;
        $albumArtist = $this->firstTag(
            $comments,
            ['album_artist', 'albumartist', 'band', 'ensemble'],
            $probeTags['album_artist'] ?? null
        ) ?? $artist;

        $rawGenres = $this->allTags($comments, ['genre', 'content_type'], $probeTags['genre'] ?? null);
        $genres = $this->normalizeGenres($rawGenres);
        $genreSummary = $genres !== [] ? mb_substr(implode(', ', $genres), 0, 190) : null;

        $rawYear = $this->firstTag($comments, ['year', 'date', 'recording_time', 'creation_date'], $probeTags['date'] ?? null);
        $year = $this->parseYear($rawYear) ?? $fallbackYear;

        $country = $this->firstTag(
            $comments,
            ['country', 'musicbrainz_albumreleasecountry', 'releasecountry'],
            $probeTags['country'] ?? null
        );
        if ($country !== null) {
            $country = mb_substr(trim($country), 0, 80);
        }

        $rawTrack = $this->firstTag($comments, ['track_number', 'track'], $probeTags['track'] ?? null);
        $trackNumber = $this->parsePositiveNumber($rawTrack) ?? $fallbackTrackNum;

        $rawDisc = $this->firstTag($comments, ['disc_number', 'part_of_a_set', 'disc'], $probeTags['disc'] ?? null);
        $discNumber = $this->parsePositiveNumber($rawDisc) ?? 1;

        $format = $this->normalizeFormat($ext, (string) ($info['fileformat'] ?? ''), $audio);
        $codec = $this->normalizeCodec($format, $audio, $ffprobeData);

        $bitrateBps = (float) ($audio['bitrate'] ?? ($ffprobeData['bitrate_bps'] ?? 0));
        $bitrate = $bitrateBps > 0 ? (int) round($bitrateBps / 1000) : null;

        $sampleRate = (int) ($audio['sample_rate'] ?? ($ffprobeData['sample_rate'] ?? 0));
        $sampleRate = $sampleRate > 0 ? $sampleRate : null;

        $bitDepth = (int) ($audio['bits_per_sample'] ?? ($ffprobeData['bit_depth'] ?? 0));
        $bitDepth = $bitDepth > 0 && $bitDepth <= 64 ? $bitDepth : null;

        $channels = (int) ($audio['channels'] ?? ($ffprobeData['channels'] ?? 0));
        $channels = $channels > 0 && $channels <= 16 ? $channels : null;

        $isLossless = (bool) ($audio['lossless'] ?? false)
            || in_array($format, self::LOSSLESS_FORMATS, true)
            || in_array(strtoupper($codec), self::LOSSLESS_FORMATS, true);

        $embeddedCover = $this->extractEmbeddedCover($info);

        return [
            'title' => mb_substr($title, 0, 255),
            'artist' => mb_substr($artist, 0, 190),
            'album' => mb_substr($album, 0, 190),
            'album_artist' => mb_substr($albumArtist, 0, 190),
            'genres' => $genres,
            'genre_summary' => $genreSummary,
            'year' => $year,
            'country' => $country !== '' ? $country : null,
            'track_number' => $trackNumber,
            'disc_number' => max(1, $discNumber),
            'duration' => round($duration, 2),
            'format' => $format,
            'codec' => mb_substr($codec, 0, 60),
            'bitrate' => $bitrate,
            'sample_rate' => $sampleRate,
            'bit_depth' => $bitDepth,
            'channels' => $channels,
            'is_lossless' => $isLossless,
            'embedded_cover' => $embeddedCover,
        ];
    }

    /** @return array<string,mixed> */
    private function analyzeWithGetId3(string $filePath): array
    {
        if ($this->getId3 === null) {
            $this->getId3 = new getID3();
            $this->getId3->option_md5_data = false;
            $this->getId3->option_md5_data_source = false;
            $this->getId3->option_tags_html = false;
            $this->getId3->encoding = 'UTF-8';
        }

        $info = @$this->getId3->analyze($filePath);
        if (is_array($info)) {
            @getid3_lib::CopyTagsToComments($info);
            return $info;
        }
        return [];
    }

    /**
     * Fallback externo con `ffprobe` cuando getID3 no basta.
     *
     * @return array{
     *   duration:float,
     *   codec:?string,
     *   bitrate_bps:?int,
     *   sample_rate:?int,
     *   bit_depth:?int,
     *   channels:?int,
     *   tags:array<string,string>
     * }|null
     */
    private function probeWithFfprobe(string $filePath): ?array
    {
        $bin = $this->binaries->ffprobe();
        if ($bin === null) {
            return null;
        }

        $cmd = escapeshellarg($bin)
            . ' -v quiet -print_format json -show_format -show_streams '
            . escapeshellarg($filePath);

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = @proc_open($cmd, $descriptors, $pipes);
        if (!is_resource($proc)) {
            return null;
        }
        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $exit = proc_close($proc);

        if ($exit !== 0 || $stdout === '') {
            return null;
        }

        $json = json_decode($stdout, true);
        if (!is_array($json)) {
            return null;
        }

        $audioStream = null;
        foreach ((array) ($json['streams'] ?? []) as $stream) {
            if (is_array($stream) && ($stream['codec_type'] ?? '') === 'audio') {
                $audioStream = $stream;
                break;
            }
        }
        if ($audioStream === null) {
            return null;
        }

        $format = is_array($json['format'] ?? null) ? $json['format'] : [];
        $duration = (float) ($format['duration'] ?? ($audioStream['duration'] ?? 0.0));
        $bitrateBps = (int) ($audioStream['bit_rate'] ?? ($format['bit_rate'] ?? 0));
        $sampleRate = (int) ($audioStream['sample_rate'] ?? 0);
        $bitDepth = (int) ($audioStream['bits_per_raw_sample'] ?? ($audioStream['bits_per_sample'] ?? 0));
        $channels = (int) ($audioStream['channels'] ?? 0);

        $tags = [];
        foreach ([($audioStream['tags'] ?? []), ($format['tags'] ?? [])] as $tagSet) {
            if (is_array($tagSet)) {
                foreach ($tagSet as $k => $v) {
                    if (is_string($k) && is_scalar($v)) {
                        $tags[strtolower($k)] = trim((string) $v);
                    }
                }
            }
        }

        return [
            'duration' => $duration,
            'codec' => isset($audioStream['codec_name']) ? strtoupper((string) $audioStream['codec_name']) : null,
            'bitrate_bps' => $bitrateBps > 0 ? $bitrateBps : null,
            'sample_rate' => $sampleRate > 0 ? $sampleRate : null,
            'bit_depth' => $bitDepth > 0 ? $bitDepth : null,
            'channels' => $channels > 0 ? $channels : null,
            'tags' => $tags,
        ];
    }

    /**
     * @param array<string,mixed> $comments
     * @param list<string> $keys
     */
    private function firstTag(array $comments, array $keys, ?string $fallback = null): ?string
    {
        foreach ($keys as $k) {
            if (!empty($comments[$k]) && is_array($comments[$k])) {
                foreach ($comments[$k] as $val) {
                    if (is_scalar($val)) {
                        $str = $this->cleanString((string) $val);
                        if ($str !== '') {
                            return $str;
                        }
                    }
                }
            }
        }
        if ($fallback !== null) {
            $str = $this->cleanString($fallback);
            if ($str !== '') {
                return $str;
            }
        }
        return null;
    }

    /**
     * @param array<string,mixed> $comments
     * @param list<string> $keys
     * @return list<string>
     */
    private function allTags(array $comments, array $keys, ?string $fallback = null): array
    {
        $out = [];
        foreach ($keys as $k) {
            if (!empty($comments[$k]) && is_array($comments[$k])) {
                foreach ($comments[$k] as $val) {
                    if (is_scalar($val)) {
                        $str = $this->cleanString((string) $val);
                        if ($str !== '') {
                            $out[] = $str;
                        }
                    }
                }
            }
        }
        if ($out === [] && $fallback !== null) {
            $str = $this->cleanString($fallback);
            if ($str !== '') {
                $out[] = $str;
            }
        }
        return $out;
    }

    /**
     * @param list<string> $rawGenres
     * @return list<string>
     */
    private function normalizeGenres(array $rawGenres): array
    {
        $result = [];
        $seen = [];
        foreach ($rawGenres as $raw) {
            $parts = preg_split('#[;/|]+#u', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [$raw];
            foreach ($parts as $part) {
                $g = trim($part);
                // Descarta códigos numéricos ID3v1 sin resolver como "(17)"
                $g = trim((string) preg_replace('/^\(\d+\)$/', '', $g));
                if ($g === '' || mb_strlen($g) > 80) {
                    continue;
                }
                $lower = mb_strtolower($g);
                if (!isset($seen[$lower])) {
                    $seen[$lower] = true;
                    $result[] = $g;
                }
            }
        }
        return array_slice($result, 0, 5);
    }

    private function parseYear(?string $raw): ?int
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        if (preg_match('/\b(19\d{2}|20\d{2})\b/', $raw, $m)) {
            return (int) $m[1];
        }
        return null;
    }

    private function parsePositiveNumber(?string $raw): ?int
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        if (preg_match('/^\s*(\d{1,4})/', $raw, $m)) {
            $n = (int) $m[1];
            return $n > 0 ? $n : null;
        }
        return null;
    }

    /**
     * Deduce artista, álbum, año, nº de pista y título desde la estructura de carpetas
     * (`.../Artista/2009 - Álbum/03. Canción.mp3`) cuando faltan etiquetas ID3.
     *
     * @return array{0:string,1:string,2:?int,3:?int,4:string}
     */
    private function inferFromPath(string $filePath): array
    {
        $filename = pathinfo($filePath, PATHINFO_FILENAME);
        $trackNum = null;
        $title = trim($filename);

        if (preg_match('/^\s*(\d{1,3})\s*(?:[.\-_]+|\s+)\s*(.+)$/u', $filename, $m)) {
            $trackNum = (int) $m[1];
            $title = trim($m[2]);
        }
        if ($title === '') {
            $title = $filename !== '' ? $filename : 'Pista sin título';
        }

        $albumDir = basename(dirname($filePath));
        $artistDir = basename(dirname($filePath, 2));

        $year = null;
        $album = $albumDir;
        if (preg_match('/^\s*(19\d{2}|20\d{2})\s*[-–—_]\s*(.+)$/u', $albumDir, $m)) {
            $year = (int) $m[1];
            $album = trim($m[2]);
        } elseif (preg_match('/^(.+?)\s*\((19\d{2}|20\d{2})\)\s*$/u', $albumDir, $m)) {
            $album = trim($m[1]);
            $year = (int) $m[2];
        }

        if ($album === '' || $album === '.' || $album === '/') {
            $album = 'Álbum desconocido';
        }
        $artist = ($artistDir !== '' && $artistDir !== '.' && $artistDir !== '/' && $artistDir !== 'Music')
            ? $artistDir
            : 'Artista desconocido';

        return [$artist, $album, $year, $trackNum, $title];
    }

    /** @param array<string,mixed> $audio */
    private function normalizeFormat(string $ext, string $fileformat, array $audio): string
    {
        if (in_array($ext, ['MP3', 'FLAC', 'WAV', 'AAC', 'M4A', 'OGG', 'OPUS', 'WMA'], true)) {
            return $ext;
        }
        $ff = strtoupper($fileformat);
        return match ($ff) {
            'MP3' => 'MP3',
            'FLAC' => 'FLAC',
            'RIFF', 'WAV' => 'WAV',
            'MP4', 'M4A', 'QUICKTIME' => 'M4A',
            'OGG' => strtoupper((string) ($audio['dataformat'] ?? '')) === 'OPUS' ? 'OPUS' : 'OGG',
            'ASF', 'WMA' => 'WMA',
            default => $ext !== '' ? $ext : 'AUDIO',
        };
    }

    /**
     * @param array<string,mixed> $audio
     * @param array<string,mixed>|null $ffprobeData
     */
    private function normalizeCodec(string $format, array $audio, ?array $ffprobeData): string
    {
        $rawCodec = trim((string) ($audio['codec'] ?? ($audio['dataformat'] ?? ($ffprobeData['codec'] ?? ''))));
        $upper = strtoupper($rawCodec);

        if ($format === 'MP3') {
            $encoder = trim((string) ($audio['encoder'] ?? ''));
            return str_starts_with(strtoupper($encoder), 'LAME') ? 'MP3 (LAME)' : 'MP3';
        }
        if ($format === 'FLAC') {
            return 'FLAC';
        }
        if ($format === 'M4A') {
            if (str_contains($upper, 'ALAC')) {
                return 'ALAC';
            }
            return 'AAC';
        }
        if ($format === 'OGG' && ($upper === 'OGG' || $upper === 'VORBIS' || $upper === '')) {
            return 'Vorbis';
        }
        if ($format === 'OPUS') {
            return 'Opus';
        }
        if ($format === 'WAV' && ($upper === '' || $upper === 'WAV' || str_contains($upper, 'PCM'))) {
            return 'PCM';
        }
        return $rawCodec !== '' ? $rawCodec : $format;
    }

    /** @param array<string,mixed> $info */
    private function extractEmbeddedCover(array $info): ?string
    {
        $candidates = [
            $info['comments']['picture'][0]['data'] ?? null,
            $info['id3v2']['APIC'][0]['data'] ?? null,
            $info['flac']['PICTURE'][0]['data'] ?? null,
        ];
        foreach ($candidates as $bytes) {
            if (is_string($bytes) && strlen($bytes) >= 32) {
                return $bytes;
            }
        }
        return null;
    }

    private function cleanString(string $value): string
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);
        return trim($clean ?? $value);
    }
}
