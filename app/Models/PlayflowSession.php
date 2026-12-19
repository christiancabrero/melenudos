<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Representa una sala o sesión de escucha compartida y sincronizada en tiempo real (Playflow).
 */
final class PlayflowSession
{
    public function __construct(
        public readonly int $id,
        public readonly string $token,
        public readonly string $name,
        public readonly int $hostUserId,
        public readonly ?int $currentTrackId,
        public readonly int $referencePositionMs,
        public readonly int $referenceTimestampMs,
        public readonly bool $isPlaying,
        public readonly float $playbackRate,
        public readonly ?string $queueJson,
        public readonly bool $isActive,
        public readonly string $createdAt,
        public readonly string $updatedAt,
        public readonly int $activeListenersCount = 0,
        public readonly ?string $hostName = null,
        public readonly ?string $hostAvatar = null,
    ) {
    }

    /**
     * Calcula la posición teórica actual de reproducción (en milisegundos)
     * basándose en la referencia y el tiempo del servidor actual.
     */
    public function expectedPositionMs(int $serverNowMs): int
    {
        if (!$this->isPlaying) {
            return $this->referencePositionMs;
        }

        $elapsed = max(0, $serverNowMs - $this->referenceTimestampMs);
        return $this->referencePositionMs + (int) round($elapsed * $this->playbackRate);
    }

    /**
     * Deserializa la cola de reproducción compartida.
     *
     * @return list<int> IDs de pistas en cola
     */
    public function queueTrackIds(): array
    {
        if ($this->queueJson === null || trim($this->queueJson) === '') {
            return [];
        }
        $data = json_decode($this->queueJson, true);
        if (!is_array($data)) {
            return [];
        }
        return array_values(array_filter(array_map('intval', $data), fn ($id) => $id > 0));
    }

    /** @param array<string,mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            token: (string) $row['token'],
            name: (string) $row['name'],
            hostUserId: (int) $row['host_user_id'],
            currentTrackId: isset($row['current_track_id']) && $row['current_track_id'] !== null ? (int) $row['current_track_id'] : null,
            referencePositionMs: (int) ($row['reference_position_ms'] ?? 0),
            referenceTimestampMs: (int) ($row['reference_timestamp_ms'] ?? 0),
            isPlaying: (bool) ($row['is_playing'] ?? false),
            playbackRate: (float) ($row['playback_rate'] ?? 1.0),
            queueJson: isset($row['queue_json']) ? (string) $row['queue_json'] : null,
            isActive: (bool) ($row['is_active'] ?? true),
            createdAt: (string) ($row['created_at'] ?? ''),
            updatedAt: (string) ($row['updated_at'] ?? ''),
            activeListenersCount: (int) ($row['active_listeners_count'] ?? 0),
            hostName: isset($row['host_name']) ? (string) $row['host_name'] : null,
            hostAvatar: isset($row['host_avatar']) ? (string) $row['host_avatar'] : null,
        );
    }
}
