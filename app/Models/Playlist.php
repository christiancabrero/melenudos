<?php

declare(strict_types=1);

namespace App\Models;

use App\Helpers\FormatHelper;

/**
 * Lista de reproducción (`playlists`).
 */
final readonly class Playlist
{
    public function __construct(
        public int $id,
        public int $userId,
        public string $ownerName,
        public string $name,
        public ?string $description,
        public ?string $coverPath,
        public bool $isPublic,
        public int $trackCount,
        public float $totalDuration,
        public string $createdAt,
        public string $updatedAt,
    ) {
    }

    /** @param array<string,mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            userId: (int) $row['user_id'],
            ownerName: (string) ($row['owner_name'] ?? 'Usuario'),
            name: (string) $row['name'],
            description: isset($row['description']) && $row['description'] !== '' ? (string) $row['description'] : null,
            coverPath: isset($row['cover_path']) && $row['cover_path'] !== '' ? (string) $row['cover_path'] : null,
            isPublic: (bool) (int) ($row['is_public'] ?? 0),
            trackCount: (int) ($row['track_count'] ?? 0),
            totalDuration: (float) ($row['total_duration'] ?? 0.0),
            createdAt: (string) ($row['created_at'] ?? ''),
            updatedAt: (string) ($row['updated_at'] ?? ''),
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

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->userId,
            'owner_name' => $this->ownerName,
            'name' => $this->name,
            'description' => $this->description,
            'cover_url' => $this->coverUrl(),
            'is_public' => $this->isPublic,
            'track_count' => $this->trackCount,
            'total_duration' => $this->totalDuration,
            'total_duration_formatted' => $this->formattedTotalDuration(),
        ];
    }
}
