<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Opciones de privacidad y visibilidad en Playflow (`user_privacy`).
 */
final readonly class UserPrivacy
{
    public function __construct(
        public int $userId,
        public bool $showActivity = true,
        public bool $allowFollow = true,
        public bool $showListening = true,
        public bool $showStats = true,
        public string $updatedAt = '',
    ) {
    }

    /** @param array<string,mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            userId: (int) $row['user_id'],
            showActivity: (bool) (int) ($row['show_activity'] ?? 1),
            allowFollow: (bool) (int) ($row['allow_follow'] ?? 1),
            showListening: (bool) (int) ($row['show_listening'] ?? 1),
            showStats: (bool) (int) ($row['show_stats'] ?? 1),
            updatedAt: (string) ($row['updated_at'] ?? ''),
        );
    }
}
