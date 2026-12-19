<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Artista musical (`artists`).
 */
final readonly class Artist
{
    public function __construct(
        public int $id,
        public string $name,
        public string $sortName,
        public ?string $imagePath,
        public ?string $country,
        public ?string $bio,
        public int $albumCount,
        public int $trackCount,
        public string $createdAt,
        public ?string $fallbackCoverPath = null,
        public bool $isOnlyFlac = false,
    ) {
    }

    /** @param array<string,mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            name: (string) $row['name'],
            sortName: (string) $row['sort_name'],
            imagePath: isset($row['image_path']) && $row['image_path'] !== '' ? (string) $row['image_path'] : null,
            country: isset($row['country']) && $row['country'] !== '' ? (string) $row['country'] : null,
            bio: isset($row['bio']) && $row['bio'] !== '' ? (string) $row['bio'] : null,
            albumCount: (int) ($row['album_count'] ?? 0),
            trackCount: (int) ($row['track_count'] ?? 0),
            createdAt: (string) $row['created_at'],
            fallbackCoverPath: isset($row['fallback_cover_path']) && $row['fallback_cover_path'] !== ''
                ? (string) $row['fallback_cover_path']
                : null,
            isOnlyFlac: !empty($row['is_only_flac']),
        );
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/u', trim($this->name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($parts) >= 2) {
            return mb_strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1));
        }
        return mb_strtoupper(mb_substr($this->name, 0, 2));
    }

    /**
     * Cadena de prioridad de imagen de artista:
     * 1. Imagen propia del artista (descargada de API/metadatos públicos o local en disco `image_path`).
     * 2. Portada del álbum más popular > álbum más antiguo > primer álbum por orden alfabético (`fallback_cover_path`).
     * 3. Cadena vacía (la vista muestra las 2 letras iniciales `initials()`).
     */
    public function imageUrl(): string
    {
        if ($this->imagePath !== null && $this->imagePath !== '') {
            return '/portadas/' . rawurlencode(basename($this->imagePath));
        }
        if ($this->fallbackCoverPath !== null && $this->fallbackCoverPath !== '') {
            return '/portadas/' . rawurlencode(basename($this->fallbackCoverPath));
        }
        return '';
    }
}
