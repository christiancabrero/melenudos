<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Directorio raíz de biblioteca musical (`library_roots`).
 */
final readonly class LibraryRoot
{
    public function __construct(
        public int $id,
        public string $path,
        public string $label,
        public bool $isActive,
        public ?string $lastScan,
        public string $createdAt,
    ) {
    }

    /** @param array<string,mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            path: (string) $row['path'],
            label: (string) $row['label'],
            isActive: (bool) (int) ($row['is_active'] ?? 1),
            lastScan: isset($row['last_scan']) ? (string) $row['last_scan'] : null,
            createdAt: (string) $row['created_at'],
        );
    }
}
