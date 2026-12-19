<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Playlist;
use App\Models\Track;

/**
 * Persistencia de listas de reproducción (`playlists` y `playlist_tracks`).
 */
final class PlaylistRepository extends Repository
{
    private const SELECT_SQL = "SELECT p.*, COALESCE(u.display_name, u.username, 'Usuario') AS owner_name "
        . 'FROM playlists p '
        . 'LEFT JOIN users u ON u.id = p.user_id';

    private const SELECT_TRACK_SQL = 'SELECT t.*, '
        . "COALESCE(ar.name, 'Artista desconocido') AS artist_name, "
        . "COALESCE(al.title, 'Álbum desconocido') AS album_title, "
        . 'COALESCE(ts.play_count, 0) AS play_count, '
        . 'COALESCE(ts.avg_rating, 0.00) AS avg_rating, '
        . 'COALESCE(ts.popularity_score, 0.00) AS popularity_score '
        . 'FROM playlist_tracks pt '
        . 'INNER JOIN tracks t ON t.id = pt.track_id '
        . 'LEFT JOIN artists ar ON ar.id = t.artist_id '
        . 'LEFT JOIN albums al ON al.id = t.album_id '
        . 'LEFT JOIN track_stats ts ON ts.track_id = t.id';

    public function findById(int $id): ?Playlist
    {
        if (!$this->hasTable('playlists')) {
            return null;
        }
        $row = $this->db->fetchOne(self::SELECT_SQL . ' WHERE p.id = ?', [$id]);
        return $row !== null ? Playlist::fromRow($row) : null;
    }

    /** @return list<Playlist> */
    public function listByUser(int $userId): array
    {
        if (!$this->hasTable('playlists')) {
            return [];
        }
        $rows = $this->db->fetchAll(
            self::SELECT_SQL . ' WHERE p.user_id = ? ORDER BY p.updated_at DESC, p.id DESC',
            [$userId]
        );
        return array_map(Playlist::fromRow(...), $rows);
    }

    /** @return list<Playlist> */
    public function listPublic(?int $excludeUserId = null, int $limit = 40): array
    {
        if (!$this->hasTable('playlists')) {
            return [];
        }
        if ($excludeUserId !== null && $excludeUserId > 0) {
            $rows = $this->db->fetchAll(
                self::SELECT_SQL . ' WHERE p.is_public = 1 AND p.user_id <> ? ORDER BY p.updated_at DESC, p.id DESC LIMIT ?',
                [$excludeUserId, $limit]
            );
        } else {
            $rows = $this->db->fetchAll(
                self::SELECT_SQL . ' WHERE p.is_public = 1 ORDER BY p.updated_at DESC, p.id DESC LIMIT ?',
                [$limit]
            );
        }
        return array_map(Playlist::fromRow(...), $rows);
    }

    public function create(int $userId, string $name, ?string $description = null, bool $isPublic = false): Playlist
    {
        $name = trim($name);
        $description = $description !== null && trim($description) !== '' ? trim($description) : null;
        $this->db->execute(
            'INSERT INTO playlists (user_id, name, description, is_public) VALUES (?, ?, ?, ?)',
            [$userId, $name, $description, $isPublic ? 1 : 0]
        );
        $id = (int) $this->db->lastInsertId();
        return $this->findById($id) ?? new Playlist($id, $userId, 'Usuario', $name, $description, null, $isPublic, 0, 0.0, '', '');
    }

    public function update(int $playlistId, string $name, ?string $description = null, bool $isPublic = false): ?Playlist
    {
        $name = trim($name);
        $description = $description !== null && trim($description) !== '' ? trim($description) : null;
        $this->db->execute(
            'UPDATE playlists SET name = ?, description = ?, is_public = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?',
            [$name, $description, $isPublic ? 1 : 0, $playlistId]
        );
        return $this->findById($playlistId);
    }

    public function delete(int $playlistId): void
    {
        $this->db->execute('DELETE FROM playlists WHERE id = ?', [$playlistId]);
    }

    /**
     * Añade una lista de IDs de pistas a la lista de reproducción, evitando duplicados,
     * y recalcula `track_count`, `total_duration` y `cover_path`.
     *
     * @param list<int> $trackIds
     * @return int número de pistas nuevas añadidas
     */
    public function addTracks(int $playlistId, array $trackIds): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $trackIds), static fn (int $v): bool => $v > 0)));
        if ($ids === []) {
            return 0;
        }

        $maxPos = (int) $this->db->fetchValue(
            'SELECT COALESCE(MAX(position), 0) FROM playlist_tracks WHERE playlist_id = ?',
            [$playlistId]
        );

        $added = 0;
        foreach ($ids as $tId) {
            $exists = (int) $this->db->fetchValue(
                'SELECT COUNT(*) FROM playlist_tracks WHERE playlist_id = ? AND track_id = ?',
                [$playlistId, $tId]
            );
            if ($exists > 0) {
                continue;
            }
            $trackExists = (int) $this->db->fetchValue(
                'SELECT COUNT(*) FROM tracks WHERE id = ? AND is_missing = 0',
                [$tId]
            );
            if ($trackExists === 0) {
                continue;
            }
            $maxPos++;
            $this->db->execute(
                'INSERT INTO playlist_tracks (playlist_id, track_id, position) VALUES (?, ?, ?)',
                [$playlistId, $tId, $maxPos]
            );
            $added++;
        }

        $this->recalculateStats($playlistId);
        return $added;
    }

    public function removeTrack(int $playlistId, int $trackId): void
    {
        $this->db->execute(
            'DELETE FROM playlist_tracks WHERE playlist_id = ? AND track_id = ?',
            [$playlistId, $trackId]
        );
        $this->recalculateStats($playlistId);
    }

    /**
     * Actualiza el orden de las pistas de una lista de reproducción.
     *
     * @param list<int> $orderedTrackIds
     */
    public function reorderTracks(int $playlistId, array $orderedTrackIds): void
    {
        $pos = 1;
        foreach ($orderedTrackIds as $trackId) {
            $tId = (int) $trackId;
            if ($tId <= 0) {
                continue;
            }
            $this->db->execute(
                'UPDATE playlist_tracks SET position = ? WHERE playlist_id = ? AND track_id = ?',
                [$pos, $playlistId, $tId]
            );
            $pos++;
        }
        $this->db->execute('UPDATE playlists SET updated_at = UTC_TIMESTAMP() WHERE id = ?', [$playlistId]);
    }

    /** @return list<Track> */
    public function listTracks(int $playlistId): array
    {
        $rows = $this->db->fetchAll(
            self::SELECT_TRACK_SQL . ' WHERE pt.playlist_id = ? AND t.is_missing = 0 ORDER BY pt.position ASC, pt.id ASC',
            [$playlistId]
        );
        return array_map(Track::fromRow(...), $rows);
    }

    /**
     * @param list<int> $playlistIds
     * @return list<Track>
     */
    public function listTracksForPlaylists(array $playlistIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $playlistIds), static fn (int $v): bool => $v > 0)));
        if ($ids === []) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $rows = $this->db->fetchAll(
            self::SELECT_TRACK_SQL . " WHERE pt.playlist_id IN ({$placeholders}) AND t.is_missing = 0 ORDER BY pt.playlist_id ASC, pt.position ASC",
            $ids
        );
        return array_map(Track::fromRow(...), $rows);
    }

    public function recalculateStats(int $playlistId): void
    {
        $agg = $this->db->fetchOne(
            'SELECT COUNT(*) AS cnt, COALESCE(SUM(t.duration), 0) AS dur '
            . 'FROM playlist_tracks pt '
            . 'INNER JOIN tracks t ON t.id = pt.track_id '
            . 'WHERE pt.playlist_id = ? AND t.is_missing = 0',
            [$playlistId]
        );
        $cnt = (int) ($agg['cnt'] ?? 0);
        $dur = (float) ($agg['dur'] ?? 0.0);

        $coverPath = $this->db->fetchValue(
            'SELECT t.cover_path FROM playlist_tracks pt '
            . 'INNER JOIN tracks t ON t.id = pt.track_id '
            . "WHERE pt.playlist_id = ? AND t.is_missing = 0 AND t.cover_path IS NOT NULL AND t.cover_path <> '' "
            . 'ORDER BY pt.position ASC LIMIT 1',
            [$playlistId]
        );

        $this->db->execute(
            'UPDATE playlists SET track_count = ?, total_duration = ?, cover_path = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?',
            [$cnt, $dur, is_string($coverPath) && $coverPath !== '' ? $coverPath : null, $playlistId]
        );
    }
}
