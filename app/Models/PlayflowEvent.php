<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Evento emitido en una sesión de Playflow (play, pause, seek, track_change, queue_update, member_join, etc.).
 */
final class PlayflowEvent
{
    public function __construct(
        public readonly int $id,
        public readonly int $sessionId,
        public readonly string $eventType,
        public readonly array $payload,
        public readonly int $serverTimeMs,
        public readonly string $createdAt,
    ) {
    }

    /** @param array<string,mixed> $row */
    public static function fromRow(array $row): self
    {
        $payload = [];
        if (!empty($row['payload_json'])) {
            $decoded = json_decode((string) $row['payload_json'], true);
            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }

        return new self(
            id: (int) $row['id'],
            sessionId: (int) $row['session_id'],
            eventType: (string) $row['event_type'],
            payload: $payload,
            serverTimeMs: (int) ($row['server_time_ms'] ?? 0),
            createdAt: (string) ($row['created_at'] ?? ''),
        );
    }
}
