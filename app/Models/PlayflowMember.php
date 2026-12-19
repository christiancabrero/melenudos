<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Participante conectado o dispositivo en una sesión de Playflow.
 */
final class PlayflowMember
{
    public function __construct(
        public readonly int $id,
        public readonly int $sessionId,
        public readonly ?int $userId,
        public readonly string $deviceToken,
        public readonly string $displayName,
        public readonly ?string $avatarUrl,
        public readonly bool $isHost,
        public readonly bool $isSynced,
        public readonly int $lastSeenMs,
        public readonly string $createdAt,
    ) {
    }

    /** @param array<string,mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            sessionId: (int) $row['session_id'],
            userId: isset($row['user_id']) && $row['user_id'] !== null ? (int) $row['user_id'] : null,
            deviceToken: (string) $row['device_token'],
            displayName: (string) $row['display_name'],
            avatarUrl: isset($row['avatar_url']) && $row['avatar_url'] !== '' ? (string) $row['avatar_url'] : null,
            isHost: (bool) ($row['is_host'] ?? false),
            isSynced: (bool) ($row['is_synced'] ?? true),
            lastSeenMs: (int) ($row['last_seen_ms'] ?? 0),
            createdAt: (string) ($row['created_at'] ?? ''),
        );
    }
}
