<?php

declare(strict_types=1);

namespace App\Models;

use App\Helpers\FormatHelper;

/**
 * Pista musical con sus metadatos artísticos, técnicos y estadísticas (`tracks`).
 */
final readonly class Track
{
    public function __construct(
        public int $id,
        public ?int $libraryRootId,
        public string $title,
        public ?int $artistId,
        public string $artistName,
        public ?int $albumId,
        public string $albumTitle,
        public ?string $albumArtist,
        public ?string $genreSummary,
        public ?int $year,
        public ?string $country,
        public ?int $trackNumber,
        public int $discNumber,
        public float $duration,
        public string $format,
        public string $codec,
        public ?int $bitrate,
        public ?int $sampleRate,
        public ?int $bitDepth,
        public ?int $channels,
        public bool $isLossless,
        public int $fileSize,
        public string $filePath,
        public string $fileHash,
        public ?string $coverPath,
        public bool $hasEmbeddedCover,
        public string $fileModifiedAt,
        public bool $isMissing,
        public string $createdAt,
        public string $updatedAt,
        public int $playCount = 0,
        public float $avgRating = 0.0,
        public float $popularityScore = 0.0,
    ) {
    }

    /** @param array<string,mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            libraryRootId: isset($row['library_root_id']) ? (int) $row['library_root_id'] : null,
            title: (string) $row['title'],
            artistId: isset($row['artist_id']) ? (int) $row['artist_id'] : null,
            artistName: (string) ($row['artist_name'] ?? 'Artista desconocido'),
            albumId: isset($row['album_id']) ? (int) $row['album_id'] : null,
            albumTitle: (string) ($row['album_title'] ?? 'Álbum desconocido'),
            albumArtist: isset($row['album_artist']) && $row['album_artist'] !== '' ? (string) $row['album_artist'] : null,
            genreSummary: isset($row['genre_summary']) && $row['genre_summary'] !== '' ? (string) $row['genre_summary'] : null,
            year: isset($row['year']) && (int) $row['year'] > 0 ? (int) $row['year'] : null,
            country: isset($row['country']) && $row['country'] !== '' ? (string) $row['country'] : null,
            trackNumber: isset($row['track_number']) && (int) $row['track_number'] > 0 ? (int) $row['track_number'] : null,
            discNumber: max(1, (int) ($row['disc_number'] ?? 1)),
            duration: (float) ($row['duration'] ?? 0.0),
            format: (string) $row['format'],
            codec: (string) $row['codec'],
            bitrate: isset($row['bitrate']) ? (int) $row['bitrate'] : null,
            sampleRate: isset($row['sample_rate']) ? (int) $row['sample_rate'] : null,
            bitDepth: isset($row['bit_depth']) ? (int) $row['bit_depth'] : null,
            channels: isset($row['channels']) ? (int) $row['channels'] : null,
            isLossless: (bool) (int) ($row['is_lossless'] ?? 0),
            fileSize: (int) ($row['file_size'] ?? 0),
            filePath: (string) $row['file_path'],
            fileHash: (string) $row['file_hash'],
            coverPath: isset($row['cover_path']) && $row['cover_path'] !== '' ? (string) $row['cover_path'] : null,
            hasEmbeddedCover: (bool) (int) ($row['has_embedded_cover'] ?? 0),
            fileModifiedAt: (string) $row['file_modified_at'],
            isMissing: (bool) (int) ($row['is_missing'] ?? 0),
            createdAt: (string) $row['created_at'],
            updatedAt: (string) $row['updated_at'],
            playCount: (int) ($row['play_count'] ?? 0),
            avgRating: (float) ($row['avg_rating'] ?? 0.0),
            popularityScore: (float) ($row['popularity_score'] ?? 0.0),
        );
    }

    public function coverUrl(): string
    {
        if ($this->coverPath !== null && $this->coverPath !== '') {
            return '/portadas/' . rawurlencode(basename($this->coverPath));
        }
        return '';
    }

    public function formattedDuration(): string
    {
        return FormatHelper::duration($this->duration);
    }

    public function formattedBitrate(): string
    {
        return FormatHelper::bitrate($this->bitrate);
    }

    public function formattedSampleRate(): string
    {
        return FormatHelper::sampleRate($this->sampleRate);
    }

    public function formattedBitDepth(): string
    {
        return FormatHelper::bitDepth($this->bitDepth);
    }

    public function formattedFileSize(): string
    {
        return FormatHelper::fileSize($this->fileSize);
    }

    /** Resumen técnico compacto (estilo Cog), p. ej. "FLAC · 16-bit/44.1 kHz · 905 kbps". */
    public function technicalBadge(): string
    {
        $parts = [$this->format];
        if ($this->bitDepth !== null && $this->sampleRate !== null) {
            $parts[] = $this->bitDepth . '-bit/' . FormatHelper::sampleRate($this->sampleRate);
        } elseif ($this->sampleRate !== null) {
            $parts[] = FormatHelper::sampleRate($this->sampleRate);
        }
        if ($this->bitrate !== null) {
            $parts[] = $this->bitrate . ' kbps';
        }
        return implode(' · ', $parts);
    }

    /** @return array<string,mixed> representación para el inspector JSON de metadatos */
    public function toDetailArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'artist_id' => $this->artistId,
            'artist_name' => $this->artistName,
            'album_id' => $this->albumId,
            'album_title' => $this->albumTitle,
            'album_artist' => $this->albumArtist ?? $this->artistName,
            'genre' => $this->genreSummary ?? '—',
            'year' => $this->year,
            'country' => $this->country ?? '—',
            'track_number' => $this->trackNumber,
            'disc_number' => $this->discNumber,
            'duration' => $this->duration,
            'duration_formatted' => $this->formattedDuration(),
            'format' => $this->format,
            'codec' => $this->codec,
            'bitrate' => $this->bitrate,
            'bitrate_formatted' => $this->formattedBitrate(),
            'sample_rate' => $this->sampleRate,
            'sample_rate_formatted' => $this->formattedSampleRate(),
            'bit_depth' => $this->bitDepth,
            'bit_depth_formatted' => $this->formattedBitDepth(),
            'channels' => $this->channels,
            'channels_formatted' => FormatHelper::channels($this->channels),
            'is_lossless' => $this->isLossless,
            'file_size' => $this->fileSize,
            'file_size_formatted' => $this->formattedFileSize(),
            'file_path' => $this->filePath,
            'file_hash' => $this->fileHash,
            'cover_url' => $this->coverUrl(),
            'has_embedded_cover' => $this->hasEmbeddedCover,
            'created_at' => $this->createdAt,
            'play_count' => $this->playCount,
            'avg_rating' => $this->avgRating,
            'popularity_score' => $this->popularityScore,
        ];
    }
}
