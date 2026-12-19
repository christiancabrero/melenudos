<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * Persistencia de sesiones de reproducción por usuario/dispositivo (`playback_sessions`),
 * historial de escuchas (`playback_history`), estadísticas (`track_stats`) y caché de
 * transcodificación (`transcode_cache`).
 */
final class PlaybackRepository extends Repository
{
    public function hasPlaybackTables(): bool
    {
        return $this->hasTable('playback_sessions');
    }

    /**
     * @return array<string,mixed>|null
     */
    public function getSession(int $userId, string $deviceId): ?array
    {
        if (!$this->hasPlaybackTables()) {
            return null;
        }
        $deviceId = $this->sanitizeDeviceId($deviceId);
        return $this->db->fetchOne(
            'SELECT * FROM playback_sessions WHERE user_id = ? AND device_id = ? LIMIT 1',
            [$userId, $deviceId]
        );
    }

    /**
     * Devuelve la sesión más reciente del usuario si no se especifica un dispositivo con sesión previa.
     *
     * @return array<string,mixed>|null
     */
    public function getLatestSessionForUser(int $userId): ?array
    {
        if (!$this->hasPlaybackTables()) {
            return null;
        }
        return $this->db->fetchOne(
            'SELECT * FROM playback_sessions WHERE user_id = ? ORDER BY updated_at DESC LIMIT 1',
            [$userId]
        );
    }

    /**
     * Guarda el estado independiente de reproducción y cola para `(user_id, device_id)`.
     *
     * @param array{
     *   device_name?:string,
     *   current_track_id?:int|null,
     *   queue_ids?:list<int>,
     *   original_queue_ids?:list<int>,
     *   queue_index?:int,
     *   position_sec?:float,
     *   is_playing?:bool,
     *   volume?:int,
     *   is_muted?:bool,
     *   shuffle_enabled?:bool,
     *   repeat_mode?:string,
     *   stream_quality?:int
     * } $state
     */
    public function saveSession(int $userId, string $deviceId, array $state): void
    {
        if (!$this->hasPlaybackTables()) {
            return;
        }

        $deviceId = $this->sanitizeDeviceId($deviceId);
        $deviceName = mb_substr(trim((string) ($state['device_name'] ?? 'Navegador web')), 0, 120);
        if ($deviceName === '') {
            $deviceName = 'Navegador web';
        }

        $currentTrackId = isset($state['current_track_id']) && (int) $state['current_track_id'] > 0
            ? (int) $state['current_track_id']
            : null;
        if ($currentTrackId !== null) {
            $exists = $this->db->fetchValue('SELECT id FROM tracks WHERE id = ? AND is_missing = 0', [$currentTrackId]);
            if ($exists === null || $exists === false) {
                $currentTrackId = null;
            }
        }

        $queueIds = array_values(array_filter(
            array_map('intval', (array) ($state['queue_ids'] ?? [])),
            static fn(int $id): bool => $id > 0
        ));
        $origQueueIds = array_values(array_filter(
            array_map('intval', (array) ($state['original_queue_ids'] ?? $queueIds)),
            static fn(int $id): bool => $id > 0
        ));

        $queueJson = json_encode($queueIds, JSON_THROW_ON_ERROR);
        $origQueueJson = json_encode($origQueueIds, JSON_THROW_ON_ERROR);

        $queueIndex = max(0, (int) ($state['queue_index'] ?? 0));
        $positionSec = max(0.0, round((float) ($state['position_sec'] ?? 0.0), 3));
        $isPlaying = !empty($state['is_playing']) ? 1 : 0;
        $volume = max(0, min(100, (int) ($state['volume'] ?? 80)));
        $isMuted = !empty($state['is_muted']) ? 1 : 0;
        $shuffle = !empty($state['shuffle_enabled']) ? 1 : 0;
        $repeatMode = (string) ($state['repeat_mode'] ?? 'off');
        if (!in_array($repeatMode, ['off', 'all', 'one'], true)) {
            $repeatMode = 'off';
        }
        $quality = (int) ($state['stream_quality'] ?? 0);
        if (!in_array($quality, [0, 128, 192, 256, 320], true)) {
            $quality = 0;
        }

        $this->db->execute(
            'INSERT INTO playback_sessions ('
            . 'user_id, device_id, device_name, current_track_id, queue_json, original_queue_json, '
            . 'queue_index, position_sec, is_playing, volume, is_muted, shuffle_enabled, repeat_mode, stream_quality'
            . ') VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) '
            . $this->db->onConflictUpdate(
                'user_id, device_id',
                'device_name = VALUES(device_name), '
                . 'current_track_id = VALUES(current_track_id), '
                . 'queue_json = VALUES(queue_json), '
                . 'original_queue_json = VALUES(original_queue_json), '
                . 'queue_index = VALUES(queue_index), '
                . 'position_sec = VALUES(position_sec), '
                . 'is_playing = VALUES(is_playing), '
                . 'volume = VALUES(volume), '
                . 'is_muted = VALUES(is_muted), '
                . 'shuffle_enabled = VALUES(shuffle_enabled), '
                . 'repeat_mode = VALUES(repeat_mode), '
                . 'stream_quality = VALUES(stream_quality)'
            ),
            [
                $userId,
                $deviceId,
                $deviceName,
                $currentTrackId,
                $queueJson,
                $origQueueJson,
                $queueIndex,
                $positionSec,
                $isPlaying,
                $volume,
                $isMuted,
                $shuffle,
                $repeatMode,
                $quality,
            ]
        );
    }

    /**
     * Registra una reproducción en `playback_history` y actualiza `track_stats`.
     */
    public function recordPlay(
        int $trackId,
        ?int $userId,
        string $deviceId = '',
        int $playedSeconds = 0,
        bool $completed = true,
    ): void {
        if (!$this->hasTable('playback_history')) {
            return;
        }

        $deviceId = $this->sanitizeDeviceId($deviceId);
        $nowUtc = gmdate('Y-m-d H:i:s');

        $this->db->execute(
            'INSERT INTO playback_history (user_id, track_id, device_id, played_seconds, completed, played_at) '
            . 'VALUES (?, ?, ?, ?, ?, ?)',
            [
                $userId,
                $trackId,
                $deviceId,
                max(0, $playedSeconds),
                $completed ? 1 : 0,
                $nowUtc,
            ]
        );

        $uniqueListeners = (int) $this->db->fetchValue(
            'SELECT COUNT(DISTINCT user_id) FROM playback_history WHERE track_id = ? AND user_id IS NOT NULL',
            [$trackId]
        );

        $this->db->execute(
            'INSERT INTO track_stats (track_id, play_count, unique_listeners, popularity_score, last_played_at) '
            . 'VALUES (?, 1, ?, 1.50, ?) '
            . $this->db->onConflictUpdate(
                'track_id',
                'play_count = track_stats.play_count + 1, '
                . 'unique_listeners = ?, '
                . 'popularity_score = LEAST(9999.99, (track_stats.play_count + 1) * 1.5 + (track_stats.avg_rating * 5.0) + (? * 2.0)), '
                . 'last_played_at = ?'
            ),
            [
                $trackId,
                max(1, $uniqueListeners),
                $nowUtc,
                max(1, $uniqueListeners),
                max(1, $uniqueListeners),
                $nowUtc,
            ]
        );
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findTranscode(int $trackId, string $format, int $bitrate): ?array
    {
        if (!$this->hasTable('transcode_cache')) {
            return null;
        }
        return $this->db->fetchOne(
            'SELECT * FROM transcode_cache WHERE track_id = ? AND target_format = ? AND target_bitrate = ? LIMIT 1',
            [$trackId, strtolower($format), $bitrate]
        );
    }

    public function saveTranscode(
        int $trackId,
        string $format,
        int $bitrate,
        string $cacheFile,
        int $fileSize,
    ): void {
        if (!$this->hasTable('transcode_cache')) {
            return;
        }
        $nowUtc = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            'INSERT INTO transcode_cache (track_id, target_format, target_bitrate, cache_file, file_size, created_at, last_accessed_at) '
            . 'VALUES (?, ?, ?, ?, ?, ?, ?) '
            . $this->db->onConflictUpdate(
                'track_id, target_format, target_bitrate',
                'cache_file = VALUES(cache_file), '
                . 'file_size = VALUES(file_size), '
                . 'last_accessed_at = VALUES(last_accessed_at)'
            ),
            [$trackId, strtolower($format), $bitrate, $cacheFile, $fileSize, $nowUtc, $nowUtc]
        );
    }

    public function touchTranscode(int $id): void
    {
        if (!$this->hasTable('transcode_cache')) {
            return;
        }
        $this->db->execute(
            'UPDATE transcode_cache SET last_accessed_at = ? WHERE id = ?',
            [gmdate('Y-m-d H:i:s'), $id]
        );
    }

    /**
     * Devuelve el total de minutos reproducidos en toda la plataforma.
     */
    public function totalPlayedMinutes(): float
    {
        if (!$this->hasTable('playback_history')) {
            return 0.0;
        }
        $seconds = (int) $this->db->fetchValue('SELECT COALESCE(SUM(played_seconds), 0) FROM playback_history');
        return round($seconds / 60, 2);
    }

    /**
     * Devuelve los minutos reproducidos hoy por un usuario específico (o anónimo por device_id).
     */
    public function todayPlayedMinutes(?int $userId, string $deviceId = ''): float
    {
        if (!$this->hasTable('playback_history')) {
            return 0.0;
        }
        $todayStart = date('Y-m-d 00:00:00');
        if ($userId !== null && $userId > 0) {
            $seconds = (int) $this->db->fetchValue(
                'SELECT COALESCE(SUM(played_seconds), 0) FROM playback_history WHERE user_id = ? AND played_at >= ?',
                [$userId, $todayStart]
            );
        } else {
            $seconds = (int) $this->db->fetchValue(
                'SELECT COALESCE(SUM(played_seconds), 0) FROM playback_history WHERE user_id IS NULL AND device_id = ? AND played_at >= ?',
                [$this->sanitizeDeviceId($deviceId), $todayStart]
            );
        }
        return round($seconds / 60, 2);
    }

    /**
     * Estadísticas de reproducción agrupadas por artista.
     *
     * @return list<array<string,mixed>>
     */
    public function statsByArtist(int $limit = 25): array
    {
        if (!$this->hasTable('playback_history') || !$this->hasTable('tracks')) {
            return [];
        }
        $sql = "SELECT t.artist_id, COALESCE(ar.name, 'Desconocido') AS artist_name, "
            . 'COUNT(h.id) AS total_plays, '
            . 'ROUND(COALESCE(SUM(h.played_seconds), 0) / 60, 2) AS total_minutes '
            . 'FROM playback_history h '
            . 'JOIN tracks t ON t.id = h.track_id '
            . 'LEFT JOIN artists ar ON ar.id = t.artist_id '
            . 'GROUP BY t.artist_id, ar.name '
            . 'ORDER BY total_minutes DESC '
            . 'LIMIT ?';
        return $this->db->fetchAll($sql, [$limit]);
    }

    /**
     * Estadísticas de reproducción agrupadas por álbum.
     *
     * @return list<array<string,mixed>>
     */
    public function statsByAlbum(int $limit = 25): array
    {
        if (!$this->hasTable('playback_history') || !$this->hasTable('tracks')) {
            return [];
        }
        $sql = "SELECT t.album_id, COALESCE(al.title, 'Desconocido') AS album_title, "
            . "COALESCE(ar.name, 'Desconocido') AS artist_name, "
            . 'COUNT(h.id) AS total_plays, '
            . 'ROUND(COALESCE(SUM(h.played_seconds), 0) / 60, 2) AS total_minutes '
            . 'FROM playback_history h '
            . 'JOIN tracks t ON t.id = h.track_id '
            . 'LEFT JOIN albums al ON al.id = t.album_id '
            . 'LEFT JOIN artists ar ON ar.id = t.artist_id '
            . 'GROUP BY t.album_id, al.title, ar.name '
            . 'ORDER BY total_minutes DESC '
            . 'LIMIT ?';
        return $this->db->fetchAll($sql, [$limit]);
    }

    /**
     * Estadísticas de reproducción agrupadas por pista.
     *
     * @return list<array<string,mixed>>
     */
    public function statsByTrack(int $limit = 25): array
    {
        if (!$this->hasTable('playback_history') || !$this->hasTable('tracks')) {
            return [];
        }
        $sql = 'SELECT t.id AS track_id, t.title AS track_title, '
            . "COALESCE(ar.name, 'Desconocido') AS artist_name, "
            . "COALESCE(al.title, 'Desconocido') AS album_title, "
            . 'COUNT(h.id) AS total_plays, '
            . 'ROUND(COALESCE(SUM(h.played_seconds), 0) / 60, 2) AS total_minutes '
            . 'FROM playback_history h '
            . 'JOIN tracks t ON t.id = h.track_id '
            . 'LEFT JOIN artists ar ON ar.id = t.artist_id '
            . 'LEFT JOIN albums al ON al.id = t.album_id '
            . 'GROUP BY t.id, t.title, ar.name, al.title '
            . 'ORDER BY total_minutes DESC '
            . 'LIMIT ?';
        return $this->db->fetchAll($sql, [$limit]);
    }

    public function totalPlayedMinutesForUser(int $userId): float
    {
        if (!$this->hasTable('playback_history')) {
            return 0.0;
        }
        $seconds = (int) $this->db->fetchValue(
            'SELECT COALESCE(SUM(played_seconds), 0) FROM playback_history WHERE user_id = ?',
            [$userId]
        );
        return round($seconds / 60, 2);
    }

    public function todayPlayedMinutesForUser(int $userId): float
    {
        if (!$this->hasTable('playback_history')) {
            return 0.0;
        }
        $seconds = (int) $this->db->fetchValue(
            'SELECT COALESCE(SUM(played_seconds), 0) FROM playback_history WHERE user_id = ? AND played_at >= CURDATE()',
            [$userId]
        );
        return round($seconds / 60, 2);
    }

    public function monthPlayedMinutesForUser(int $userId): float
    {
        if (!$this->hasTable('playback_history')) {
            return 0.0;
        }
        $monthStart = gmdate('Y-m-01 00:00:00');
        $seconds = (int) $this->db->fetchValue(
            'SELECT COALESCE(SUM(played_seconds), 0) FROM playback_history WHERE user_id = ? AND played_at >= ?',
            [$userId, $monthStart]
        );
        return round($seconds / 60, 2);
    }

    public function totalPlaysForUser(int $userId): int
    {
        if (!$this->hasTable('playback_history')) {
            return 0;
        }
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM playback_history WHERE user_id = ?',
            [$userId]
        );
    }

    /** @return list<array<string,mixed>> */
    public function statsByArtistForUser(int $userId, int $limit = 25): array
    {
        if (!$this->hasTable('playback_history') || !$this->hasTable('tracks')) {
            return [];
        }
        $sql = "SELECT t.artist_id, COALESCE(ar.name, 'Desconocido') AS artist_name, "
            . 'COUNT(h.id) AS total_plays, '
            . 'ROUND(COALESCE(SUM(h.played_seconds), 0) / 60, 2) AS total_minutes '
            . 'FROM playback_history h '
            . 'JOIN tracks t ON t.id = h.track_id '
            . 'LEFT JOIN artists ar ON ar.id = t.artist_id '
            . 'WHERE h.user_id = ? '
            . 'GROUP BY t.artist_id, ar.name '
            . 'ORDER BY total_minutes DESC '
            . 'LIMIT ?';
        return $this->db->fetchAll($sql, [$userId, $limit]);
    }

    /** @return list<array<string,mixed>> */
    public function statsByAlbumForUser(int $userId, int $limit = 25): array
    {
        if (!$this->hasTable('playback_history') || !$this->hasTable('tracks')) {
            return [];
        }
        $sql = "SELECT t.album_id, COALESCE(al.title, 'Desconocido') AS album_title, "
            . "COALESCE(ar.name, 'Desconocido') AS artist_name, "
            . 'COUNT(h.id) AS total_plays, '
            . 'ROUND(COALESCE(SUM(h.played_seconds), 0) / 60, 2) AS total_minutes '
            . 'FROM playback_history h '
            . 'JOIN tracks t ON t.id = h.track_id '
            . 'LEFT JOIN albums al ON al.id = t.album_id '
            . 'LEFT JOIN artists ar ON ar.id = t.artist_id '
            . 'WHERE h.user_id = ? '
            . 'GROUP BY t.album_id, al.title, ar.name '
            . 'ORDER BY total_minutes DESC '
            . 'LIMIT ?';
        return $this->db->fetchAll($sql, [$userId, $limit]);
    }

    /** @return list<array<string,mixed>> */
    public function statsByTrackForUser(int $userId, int $limit = 25): array
    {
        if (!$this->hasTable('playback_history') || !$this->hasTable('tracks')) {
            return [];
        }
        $sql = 'SELECT t.id AS track_id, t.title AS track_title, '
            . "COALESCE(ar.name, 'Desconocido') AS artist_name, "
            . "COALESCE(al.title, 'Desconocido') AS album_title, "
            . 'COUNT(h.id) AS total_plays, '
            . 'ROUND(COALESCE(SUM(h.played_seconds), 0) / 60, 2) AS total_minutes '
            . 'FROM playback_history h '
            . 'JOIN tracks t ON t.id = h.track_id '
            . 'LEFT JOIN artists ar ON ar.id = t.artist_id '
            . 'LEFT JOIN albums al ON al.id = t.album_id '
            . 'WHERE h.user_id = ? '
            . 'GROUP BY t.id, t.title, ar.name, al.title '
            . 'ORDER BY total_minutes DESC '
            . 'LIMIT ?';
        return $this->db->fetchAll($sql, [$userId, $limit]);
    }

    /** @return list<array<string,mixed>> */
    public function dailyHistoryForUser(int $userId, int $days = 30): array
    {
        if (!$this->hasTable('playback_history')) {
            return [];
        }
        $cutoff = gmdate('Y-m-d 00:00:00', strtotime('-' . max(1, $days) . ' days'));
        $sql = 'SELECT DATE(played_at) AS play_date, DATE(played_at) AS day, '
            . 'COUNT(id) AS total_plays, COUNT(id) AS plays, '
            . 'ROUND(COALESCE(SUM(played_seconds), 0) / 60, 2) AS total_minutes, '
            . 'ROUND(COALESCE(SUM(played_seconds), 0) / 60, 2) AS minutes '
            . 'FROM playback_history '
            . 'WHERE user_id = ? AND played_at >= ? '
            . 'GROUP BY DATE(played_at) '
            . 'ORDER BY play_date DESC';
        return $this->db->fetchAll($sql, [$userId, $cutoff]);
    }

    /** @return list<array<string,mixed>> */
    public function monthlyHistoryForUser(int $userId, int $months = 12): array
    {
        if (!$this->hasTable('playback_history')) {
            return [];
        }
        $cutoff = gmdate('Y-m-01 00:00:00', strtotime('-' . max(1, $months) . ' months'));
        $sql = "SELECT DATE_FORMAT(played_at, '%Y-%m') AS play_month, DATE_FORMAT(played_at, '%Y-%m') AS month, "
            . 'COUNT(id) AS total_plays, COUNT(id) AS plays, '
            . 'ROUND(COALESCE(SUM(played_seconds), 0) / 60, 2) AS total_minutes, '
            . 'ROUND(COALESCE(SUM(played_seconds), 0) / 60, 2) AS minutes '
            . 'FROM playback_history '
            . 'WHERE user_id = ? AND played_at >= ? '
            . "GROUP BY DATE_FORMAT(played_at, '%Y-%m') "
            . 'ORDER BY play_month DESC';
        return $this->db->fetchAll($sql, [$userId, $cutoff]);
    }

    public function deleteTranscode(int $id): void
    {
        if (!$this->hasTable('transcode_cache')) {
            return;
        }
        $this->db->execute('DELETE FROM transcode_cache WHERE id = ?', [$id]);
    }

    public function totalCacheBytes(): int
    {
        if (!$this->hasTable('transcode_cache')) {
            return 0;
        }
        return (int) $this->db->fetchValue('SELECT COALESCE(SUM(file_size), 0) FROM transcode_cache');
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function listLeastRecentlyUsedTranscodes(int $limit = 50): array
    {
        if (!$this->hasTable('transcode_cache')) {
            return [];
        }
        return $this->db->fetchAll(
            'SELECT * FROM transcode_cache ORDER BY last_accessed_at ASC, id ASC LIMIT ?',
            [max(1, $limit)]
        );
    }

    private function sanitizeDeviceId(string $deviceId): string
    {
        $clean = preg_replace('/[^a-zA-Z0-9_-]/', '', trim($deviceId)) ?? '';
        return $clean !== '' ? substr($clean, 0, 64) : 'web-default';
    }
}
