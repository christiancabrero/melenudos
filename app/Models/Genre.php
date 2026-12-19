<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Género musical (`genres`).
 */
final readonly class Genre
{
    public function __construct(
        public int $id,
        public string $name,
        public string $slug,
        public int $trackCount,
    ) {
    }

    /** @param array<string,mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            name: (string) $row['name'],
            slug: (string) $row['slug'],
            trackCount: (int) ($row['track_count'] ?? 0),
        );
    }
}
