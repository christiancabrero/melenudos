<?php

declare(strict_types=1);

namespace App\Models;

use App\Helpers\FormatHelper;

/**
 * Álbum musical (`albums`).
 */
final readonly class Album
{
    public function __construct(
        public int $id,
        public string $title,
        public ?int $artistId,
        public string $artistName,
        public string $albumArtist,
        public ?int $year,
        public ?string $country,
        public ?string $coverPath,
        public int $trackCount,
        public int $discCount,
        public float $totalDuration,
        public string $createdAt,
        public ?string $formatBadge = null,
    ) {
    }

    /** @param array<string,mixed> $row */
    public static function fromRow(array $row): self
    {
        $albumArtist = (string) ($row['album_artist'] ?? '');
        $artistName = (string) ($row['artist_name'] ?? ($albumArtist !== '' ? $albumArtist : 'Artista desconocido'));
        $formatBadge = !empty($row['format_badge']) ? strtoupper((string) $row['format_badge']) : null;
        return new self(
            id: (int) $row['id'],
            title: (string) $row['title'],
            artistId: isset($row['artist_id']) ? (int) $row['artist_id'] : null,
            artistName: $artistName,
            albumArtist: $albumArtist !== '' ? $albumArtist : $artistName,
            year: isset($row['year']) && (int) $row['year'] > 0 ? (int) $row['year'] : null,
            country: isset($row['country']) && $row['country'] !== '' ? (string) $row['country'] : null,
            coverPath: isset($row['cover_path']) && $row['cover_path'] !== '' ? (string) $row['cover_path'] : null,
            trackCount: (int) ($row['track_count'] ?? 0),
            discCount: max(1, (int) ($row['disc_count'] ?? 1)),
            totalDuration: (float) ($row['total_duration'] ?? 0.0),
            createdAt: (string) $row['created_at'],
            formatBadge: $formatBadge,
        );
    }

    public function coverUrl(): string
    {
        if ($this->coverPath !== null && $this->coverPath !== '') {
            return '/portadas/' . rawurlencode(basename($this->coverPath));
        }
        return '';
    }

    public function formattedTotalDuration(): string
    {
        return FormatHelper::humanDuration($this->totalDuration);
    }
}
