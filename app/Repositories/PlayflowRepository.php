<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\PlayflowEvent;
use App\Models\PlayflowMember;
use App\Models\PlayflowSession;

/**
 * Persistencia de salas, miembros y eventos de sincronización de Playflow.
 */
final class PlayflowRepository extends Repository
{
    /** @return list<PlayflowSession> */
    public function listActiveSessions(int $limit = 50): array
    {
        if (!$this->hasTable('playflow_sessions')) {
            return [];
        }

        $cutoffMs = (int) round((microtime(true) - 120) * 1000);
        $rows = $this->db->fetchAll(
            'SELECT s.*,
                    COUNT(DISTINCT m.id) as active_listeners_count,
                    u.display_name as host_name,
                    u.avatar_path as host_avatar
             FROM playflow_sessions s
             LEFT JOIN playflow_members m ON m.session_id = s.id AND m.last_seen_ms >= ?
             LEFT JOIN users u ON u.id = s.host_user_id
             WHERE s.is_active = 1
             GROUP BY s.id, u.display_name, u.avatar_path
             ORDER BY s.updated_at DESC
             LIMIT ?',
            [$cutoffMs, $limit]
        );
        return array_map(PlayflowSession::fromRow(...), $rows);
    }

    public function findActiveSessionByHost(int $hostUserId): ?PlayflowSession
    {
        if (!$this->hasTable('playflow_sessions')) {
            return null;
        }
        $row = $this->db->fetchOne(
            'SELECT * FROM playflow_sessions WHERE host_user_id = ? AND is_active = 1 ORDER BY updated_at DESC LIMIT 1',
            [$hostUserId]
        );
        return $row !== null ? PlayflowSession::fromRow($row) : null;
    }

    public function findById(int $id): ?PlayflowSession
    {
        if (!$this->hasTable('playflow_sessions')) {
            return null;
        }

        $row = $this->db->fetchOne('SELECT * FROM playflow_sessions WHERE id = ? LIMIT 1', [$id]);
        return $row !== null ? PlayflowSession::fromRow($row) : null;
    }

    public function findByToken(string $token): ?PlayflowSession
    {
        if (!$this->hasTable('playflow_sessions')) {
            return null;
        }

        $row = $this->db->fetchOne('SELECT * FROM playflow_sessions WHERE token = ? LIMIT 1', [trim($token)]);
        return $row !== null ? PlayflowSession::fromRow($row) : null;
    }

    /**
     * Crea una nueva sala de escucha compartida.
     *
     * @param list<int> $queueTrackIds
     */
    public function createSession(
        string $name,
        int $hostUserId,
        ?int $initialTrackId = null,
        array $queueTrackIds = []
    ): PlayflowSession {
        $token = bin2hex(random_bytes(16));
        $nowMs = (int) round(microtime(true) * 1000);
        $queueJson = $queueTrackIds !== [] ? json_encode(array_values($queueTrackIds)) : null;

        $this->db->execute(
            'INSERT INTO playflow_sessions (token, name, host_user_id, current_track_id, reference_position_ms, reference_timestamp_ms, is_playing, playback_rate, queue_json, is_active) '
            . 'VALUES (?, ?, ?, ?, 0, ?, 0, 1.00, ?, 1)',
            [$token, trim($name), $hostUserId, $initialTrackId, $nowMs, $queueJson]
        );

        $id = $this->db->lastInsertId();
        $session = $this->findById($id);
        if ($session === null) {
            throw new \RuntimeException('No se pudo crear la sesión de Playflow.');
        }

        // Registrar evento inicial de sala creada
        $this->recordEvent($session->id, 'session_created', [
            'name' => $session->name,
            'host_user_id' => $hostUserId,
            'track_id' => $initialTrackId,
        ]);

        return $session;
    }

    /**
     * Actualiza el estado de reproducción emitido por el host DJ.
     *
     * @param list<int>|null $queueTrackIds
     */
    public function updatePlaybackState(
        int $sessionId,
        ?int $trackId,
        int $positionMs,
        bool $isPlaying,
        float $rate = 1.00,
        ?array $queueTrackIds = null
    ): void {
        $nowMs = (int) round(microtime(true) * 1000);

        if ($queueTrackIds !== null) {
            $queueJson = json_encode(array_values($queueTrackIds));
            $this->db->execute(
                'UPDATE playflow_sessions SET current_track_id = ?, reference_position_ms = ?, reference_timestamp_ms = ?, is_playing = ?, playback_rate = ?, queue_json = ?, updated_at = NOW() WHERE id = ?',
                [$trackId, max(0, $positionMs), $nowMs, $isPlaying ? 1 : 0, $rate, $queueJson, $sessionId]
            );
        } else {
            $this->db->execute(
                'UPDATE playflow_sessions SET current_track_id = ?, reference_position_ms = ?, reference_timestamp_ms = ?, is_playing = ?, playback_rate = ?, updated_at = NOW() WHERE id = ?',
                [$trackId, max(0, $positionMs), $nowMs, $isPlaying ? 1 : 0, $rate, $sessionId]
            );
        }
    }

    public function closeSession(int $sessionId): void
    {
        $this->db->execute('UPDATE playflow_sessions SET is_active = 0, is_playing = 0, updated_at = NOW() WHERE id = ?', [$sessionId]);
        $this->recordEvent($sessionId, 'session_closed', []);
    }

    public function deleteSession(int $sessionId): void
    {
        $this->recordEvent($sessionId, 'session_closed', ['deleted' => true]);
        $this->db->execute('DELETE FROM playflow_sessions WHERE id = ?', [$sessionId]);
    }

    /**
     * Añade pistas al final de la cola compartida de la sala.
     *
     * @param list<int> $trackIds
     * @return list<int> Cola actualizada
     */
    public function addTracksToQueue(int $sessionId, array $trackIds): array
    {
        $session = $this->findById($sessionId);
        if ($session === null) {
            return [];
        }
        $currentQueue = $session->queueTrackIds();
        foreach ($trackIds as $tid) {
            $tid = (int) $tid;
            if ($tid > 0) {
                $currentQueue[] = $tid;
            }
        }
        $currentQueue = array_values($currentQueue);
        $queueJson = json_encode($currentQueue);

        $this->db->execute(
            'UPDATE playflow_sessions SET queue_json = ?, updated_at = NOW() WHERE id = ?',
            [$queueJson, $sessionId]
        );

        $nowMs = (int) round(microtime(true) * 1000);
        $this->recordEvent($sessionId, 'queue_change', [
            'queue' => $currentQueue,
            'server_time_ms' => $nowMs,
        ]);

        return $currentQueue;
    }

    /**
     * Guarda un mensaje de chat en la sala y emite evento SSE.
     *
     * @return array<string,mixed>
     */
    public function createMessage(int $sessionId, int $userId, string $displayName, ?string $avatarUrl, string $message): array
    {
        $this->db->execute(
            'INSERT INTO playflow_messages (session_id, user_id, display_name, avatar_url, message, created_at) VALUES (?, ?, ?, ?, ?, NOW())',
            [$sessionId, $userId, $displayName, $avatarUrl, trim($message)]
        );
        $id = $this->db->lastInsertId();
        $now = date('Y-m-d H:i:s');
        $timeFormatted = date('H:i');

        $msgData = [
            'id' => $id,
            'session_id' => $sessionId,
            'user_id' => $userId,
            'display_name' => $displayName,
            'avatar_url' => $avatarUrl,
            'message' => trim($message),
            'created_at' => $now,
            'time' => $timeFormatted,
        ];

        $this->recordEvent($sessionId, 'chat_message', $msgData);

        return $msgData;
    }

    /**
     * Obtiene los últimos mensajes del chat de la sala.
     *
     * @return list<array<string,mixed>>
     */
    public function listMessages(int $sessionId, int $limit = 50): array
    {
        if (!$this->hasTable('playflow_messages')) {
            return [];
        }
        $rows = $this->db->fetchAll(
            'SELECT id, session_id, user_id, display_name, avatar_url, message, created_at FROM playflow_messages WHERE session_id = ? ORDER BY id DESC LIMIT ?',
            [$sessionId, $limit]
        );
        $rows = array_reverse($rows);
        return array_map(function ($r) {
            $r['time'] = !empty($r['created_at']) ? date('H:i', strtotime((string) $r['created_at'])) : '';
            return $r;
        }, $rows);
    }

    /**
     * Registra un evento en la sala para su entrega SSE a todos los miembros.
     *
     * @param array<string,mixed> $payload
     */
    public function recordEvent(int $sessionId, string $eventType, array $payload): PlayflowEvent
    {
        $nowMs = (int) round(microtime(true) * 1000);
        $payloadJson = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $this->db->execute(
            'INSERT INTO playflow_events (session_id, event_type, payload_json, server_time_ms, created_at) VALUES (?, ?, ?, ?, NOW())',
            [$sessionId, $eventType, $payloadJson, $nowMs]
        );

        $id = $this->db->lastInsertId();
        return new PlayflowEvent(
            id: $id,
            sessionId: $sessionId,
            eventType: $eventType,
            payload: $payload,
            serverTimeMs: $nowMs,
            createdAt: date('Y-m-d H:i:s')
        );
    }

    /**
     * Obtiene los eventos ocurridos con id > $lastEventId.
     *
     * @return list<PlayflowEvent>
     */
    public function getEventsSince(int $sessionId, int $lastEventId, int $limit = 50): array
    {
        if (!$this->hasTable('playflow_events')) {
            return [];
        }

        $rows = $this->db->fetchAll(
            'SELECT * FROM playflow_events WHERE session_id = ? AND id > ? ORDER BY id ASC LIMIT ?',
            [$sessionId, $lastEventId, $limit]
        );
        return array_map(PlayflowEvent::fromRow(...), $rows);
    }

    /**
     * Registra o actualiza el estado de presencia de un miembro en la sala.
     */
    public function upsertMember(
        int $sessionId,
        string $deviceToken,
        string $displayName,
        ?string $avatarUrl,
        ?int $userId,
        bool $isHost,
        bool $isSynced
    ): PlayflowMember {
        $nowMs = (int) round(microtime(true) * 1000);

        $this->db->execute(
            'INSERT INTO playflow_members (session_id, user_id, device_token, display_name, avatar_url, is_host, is_synced, last_seen_ms, created_at) '
            . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW()) '
            . $this->db->onConflictUpdate('session_id, device_token', 'display_name = VALUES(display_name), avatar_url = VALUES(avatar_url), is_host = VALUES(is_host), is_synced = VALUES(is_synced), last_seen_ms = VALUES(last_seen_ms)'),
            [$sessionId, $userId, $deviceToken, $displayName, $avatarUrl, $isHost ? 1 : 0, $isSynced ? 1 : 0, $nowMs]
        );

        $row = $this->db->fetchOne(
            'SELECT * FROM playflow_members WHERE session_id = ? AND device_token = ? LIMIT 1',
            [$sessionId, $deviceToken]
        );

        if ($row === null) {
            throw new \RuntimeException('No se pudo registrar el miembro de Playflow.');
        }

        return PlayflowMember::fromRow($row);
    }

    public function updateMemberHeartbeat(int $sessionId, string $deviceToken, bool $isSynced = true): void
    {
        $nowMs = (int) round(microtime(true) * 1000);
        $this->db->execute(
            'UPDATE playflow_members SET last_seen_ms = ?, is_synced = ? WHERE session_id = ? AND device_token = ?',
            [$nowMs, $isSynced ? 1 : 0, $sessionId, $deviceToken]
        );
    }

    public function removeMember(int $sessionId, string $deviceToken): void
    {
        $this->db->execute(
            'DELETE FROM playflow_members WHERE session_id = ? AND device_token = ?',
            [$sessionId, $deviceToken]
        );
    }

    /**
     * Devuelve la lista de miembros activos vistos en los últimos $activeWindowSec segundos.
     *
     * @return list<PlayflowMember>
     */
    public function listMembers(int $sessionId, int $activeWindowSec = 60): array
    {
        if (!$this->hasTable('playflow_members')) {
            return [];
        }

        $cutoffMs = (int) round((microtime(true) - $activeWindowSec) * 1000);
        $rows = $this->db->fetchAll(
            'SELECT * FROM playflow_members WHERE session_id = ? AND last_seen_ms >= ? ORDER BY is_host DESC, id ASC',
            [$sessionId, $cutoffMs]
        );

        return array_map(PlayflowMember::fromRow(...), $rows);
    }
}
