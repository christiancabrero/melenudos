<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Track;

/**
 * Persistencia de canciones favoritas (`track_likes`) y valoraciones 1–5 estrellas (`track_ratings`),
 * con sincronización automática de `track_stats` (`avg_rating` y `popularity_score`).
 */
final class FavoriteRepository extends Repository
{
    private const SELECT_TRACK_SQL = 'SELECT t.*, '
        . "COALESCE(ar.name, 'Artista desconocido') AS artist_name, "
        . "COALESCE(al.title, 'Álbum desconocido') AS album_title, "
        . 'COALESCE(ts.play_count, 0) AS play_count, '
        . 'COALESCE(ts.avg_rating, 0.00) AS avg_rating, '
        . 'COALESCE(ts.popularity_score, 0.00) AS popularity_score '
        . 'FROM tracks t '
        . 'LEFT JOIN artists ar ON ar.id = t.artist_id '
        . 'LEFT JOIN albums al ON al.id = t.album_id '
        . 'LEFT JOIN track_stats ts ON ts.track_id = t.id';

    public function isLiked(int $userId, int $trackId): bool
    {
        $cnt = (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM track_likes WHERE user_id = ? AND track_id = ?',
            [$userId, $trackId]
        );
        return $cnt > 0;
    }

    /**
     * Conmuta (o fija) el estado de favorito de una pista para un usuario.
     */
    public function toggleLike(int $userId, int $trackId, ?bool $forceState = null): bool
    {
        $current = $this->isLiked($userId, $trackId);
        $next = $forceState ?? !$current;

        if ($next && !$current) {
            $this->db->execute(
                $this->db->insertIgnoreVerb() . ' INTO track_likes (user_id, track_id) VALUES (?, ?)',
                [$userId, $trackId]
            );
        } elseif (!$next && $current) {
            $this->db->execute(
                'DELETE FROM track_likes WHERE user_id = ? AND track_id = ?',
                [$userId, $trackId]
            );
        }

        $this->recalculateTrackStats($trackId);
        return $next;
    }

    /**
     * Devuelve el mapa `[track_id => true]` de canciones favoritas del usuario.
     *
     * @return array<int,bool>
     */
    public function likedMapForUser(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }
        try {
            $rows = $this->db->fetchAll(
                'SELECT track_id FROM track_likes WHERE user_id = ?',
                [$userId]
            );
            $map = [];
            foreach ($rows as $r) {
                $map[(int) $r['track_id']] = true;
            }
            return $map;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Devuelve el mapa `[track_id => rating]` de valoraciones del usuario.
     *
     * @return array<int,int>
     */
    public function ratingsMapForUser(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }
        try {
            $rows = $this->db->fetchAll(
                'SELECT track_id, rating FROM track_ratings WHERE user_id = ?',
                [$userId]
            );
            $map = [];
            foreach ($rows as $r) {
                $map[(int) $r['track_id']] = (int) $r['rating'];
            }
            return $map;
        } catch (\Throwable) {
            return [];
        }
    }

    public function getUserRating(int $userId, int $trackId): int
    {
        $val = $this->db->fetchValue(
            'SELECT rating FROM track_ratings WHERE user_id = ? AND track_id = ?',
            [$userId, $trackId]
        );
        return $val !== null ? (int) $val : 0;
    }

    /**
     * Guarda o elimina (`$rating === 0`) la valoración de 1 a 5 estrellas de un usuario sobre una pista.
     *
     * @return array{user_rating:int,avg_rating:float,rating_count:int}
     */
    public function rateTrack(int $userId, int $trackId, int $rating): array
    {
        $rating = max(0, min(5, $rating));
        if ($rating === 0) {
            $this->db->execute(
                'DELETE FROM track_ratings WHERE user_id = ? AND track_id = ?',
                [$userId, $trackId]
            );
        } else {
            $this->db->execute(
                'INSERT INTO track_ratings (user_id, track_id, rating) VALUES (?, ?, ?) '
                . $this->db->onConflictUpdate('user_id, track_id', 'rating = VALUES(rating), updated_at = UTC_TIMESTAMP()'),
                [$userId, $trackId, $rating]
            );
        }

        $stats = $this->recalculateTrackStats($trackId);
        return [
            'user_rating' => $rating,
            'avg_rating' => $stats['avg_rating'],
            'rating_count' => $stats['rating_count'],
        ];
    }

    /**
     * @return list<Track>
     */
    public function listFavoriteTracks(int $userId, int $limit = 300): array
    {
        if (!$this->hasTable('track_likes')) {
            return [];
        }
        $rows = $this->db->fetchAll(
            self::SELECT_TRACK_SQL
            . ' INNER JOIN track_likes tl ON tl.track_id = t.id AND tl.user_id = ? '
            . 'WHERE t.is_missing = 0 '
            . 'ORDER BY tl.created_at DESC, t.id DESC LIMIT ?',
            [$userId, $limit]
        );
        return array_map(Track::fromRow(...), $rows);
    }

    /**
     * @return list<Track>
     */
    public function listTopRatedTracks(int $limit = 50): array
    {
        if (!$this->hasTable('track_ratings')) {
            return [];
        }
        $rows = $this->db->fetchAll(
            self::SELECT_TRACK_SQL
            . ' WHERE t.is_missing = 0 AND COALESCE(ts.avg_rating, 0) > 0 '
            . 'ORDER BY ts.avg_rating DESC, ts.popularity_score DESC, t.title ASC LIMIT ?',
            [$limit]
        );
        return array_map(Track::fromRow(...), $rows);
    }

    /**
     * @return list<Track>
     */
    public function listMostPlayedTracks(int $limit = 50): array
    {
        if (!$this->hasTable('track_stats')) {
            return [];
        }
        $rows = $this->db->fetchAll(
            self::SELECT_TRACK_SQL
            . ' WHERE t.is_missing = 0 AND COALESCE(ts.play_count, 0) > 0 '
            . 'ORDER BY ts.play_count DESC, ts.popularity_score DESC, t.title ASC LIMIT ?',
            [$limit]
        );
        return array_map(Track::fromRow(...), $rows);
    }

    /**
     * Recalcula `avg_rating`, `rating_count`, `like_count` y `popularity_score` en `track_stats`.
     *
     * @return array{avg_rating:float,rating_count:int,like_count:int}
     */
    public function recalculateTrackStats(int $trackId): array
    {
        $ratingAgg = $this->db->fetchOne(
            'SELECT COUNT(*) AS cnt, COALESCE(AVG(rating), 0) AS avg_r FROM track_ratings WHERE track_id = ?',
            [$trackId]
        );
        $ratingCount = (int) ($ratingAgg['cnt'] ?? 0);
        $avgRating = round((float) ($ratingAgg['avg_r'] ?? 0.0), 2);

        $likeCount = (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM track_likes WHERE track_id = ?',
            [$trackId]
        );

        $playCount = (int) $this->db->fetchValue(
            'SELECT COALESCE(play_count, 0) FROM track_stats WHERE track_id = ?',
            [$trackId]
        );

        $popularity = round(($playCount * 1.5) + ($likeCount * 4.0) + ($avgRating * $ratingCount * 1.2), 2);

        $this->db->execute(
            'INSERT INTO track_stats (track_id, play_count, like_count, rating_count, avg_rating, popularity_score) '
            . 'VALUES (?, ?, ?, ?, ?, ?) '
            . $this->db->onConflictUpdate('track_id', 'like_count = VALUES(like_count), rating_count = VALUES(rating_count), avg_rating = VALUES(avg_rating), popularity_score = VALUES(popularity_score)'),
            [$trackId, $playCount, $likeCount, $ratingCount, $avgRating, $popularity]
        );

        return [
            'avg_rating' => $avgRating,
            'rating_count' => $ratingCount,
            'like_count' => $likeCount,
        ];
    }
}
