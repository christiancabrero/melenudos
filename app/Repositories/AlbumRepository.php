<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Album;

/**
 * Persistencia y consulta de álbumes (`albums`).
 */
final class AlbumRepository extends Repository
{
    private const SELECT_SQL = 'SELECT al.*, ar.name AS artist_name, '
        . 'CASE '
        . "  WHEN al.track_count > 0 AND NOT EXISTS (SELECT 1 FROM tracks t WHERE t.album_id = al.id AND t.is_missing = 0 AND LOWER(t.format) != 'flac') THEN 'FLAC' "
        . "  WHEN al.track_count > 0 AND NOT EXISTS (SELECT 1 FROM tracks t WHERE t.album_id = al.id AND t.is_missing = 0 AND LOWER(t.format) != 'mp3') THEN 'MP3' "
        . '  ELSE NULL '
        . 'END AS format_badge '
        . 'FROM albums al LEFT JOIN artists ar ON ar.id = al.artist_id';

    public function findById(int $id): ?Album
    {
        $row = $this->db->fetchOne(self::SELECT_SQL . ' WHERE al.id = ?', [$id]);
        return $row !== null ? Album::fromRow($row) : null;
    }

    public function findByTitleAndArtist(string $title, string $albumArtist): ?Album
    {
        $row = $this->db->fetchOne(
            self::SELECT_SQL . ' WHERE al.title = ? AND al.album_artist = ?',
            [trim($title), trim($albumArtist)]
        );
        return $row !== null ? Album::fromRow($row) : null;
    }

    public function findOrCreate(
        string $title,
        ?int $artistId,
        string $albumArtist,
        ?int $year = null,
        ?string $country = null,
        ?string $coverPath = null,
    ): Album {
        $title = trim($title);
        if ($title === '') {
            $title = 'Álbum desconocido';
        }
        $albumArtist = trim($albumArtist);

        $existing = $this->findByTitleAndArtist($title, $albumArtist);
        if ($existing !== null) {
            if (($existing->coverPath === null && $coverPath !== null)
                || ($existing->year === null && $year !== null)
                || ($existing->country === null && $country !== null)
            ) {
                $this->db->execute(
                    'UPDATE albums SET '
                    . 'cover_path = COALESCE(cover_path, ?), '
                    . 'year = COALESCE(year, ?), '
                    . 'country = COALESCE(country, ?) '
                    . 'WHERE id = ?',
                    [$coverPath, $year, $country, $existing->id]
                );
                return $this->findById($existing->id) ?? $existing;
            }
            return $existing;
        }

        $this->db->execute(
            'INSERT INTO albums (title, artist_id, album_artist, year, country, cover_path) VALUES (?, ?, ?, ?, ?, ?) '
            . $this->db->onConflictUpdate(
                'title, album_artist',
                'artist_id = COALESCE(albums.artist_id, VALUES(artist_id)), '
                . 'year = COALESCE(albums.year, VALUES(year)), '
                . 'country = COALESCE(albums.country, VALUES(country)), '
                . 'cover_path = COALESCE(albums.cover_path, VALUES(cover_path))'
            ),
            [$title, $artistId, $albumArtist, $year, $country, $coverPath]
        );

        return $this->findByTitleAndArtist($title, $albumArtist)
            ?? throw new \RuntimeException("No se pudo crear el álbum: {$title}");
    }

    /** @return list<Album> */
    public function listByArtist(int $artistId): array
    {
        $rows = $this->db->fetchAll(
            self::SELECT_SQL . ' WHERE al.artist_id = ? ORDER BY al.year DESC, al.title ASC',
            [$artistId]
        );
        return array_map(Album::fromRow(...), $rows);
    }

    /**
     * @param array<string,mixed> $filters
     * @return list<Album>
     */
    public function listFiltered(
        array $filters = [],
        string $sort = 'recent',
        string $dir = 'desc',
        int $limit = 60,
        int $offset = 0,
    ): array {
        if (!$this->hasTable('albums')) {
            return [];
        }
        [$where, $params] = $this->buildWhere($filters);
        $orderDir = strtolower($dir) === 'asc' ? 'ASC' : 'DESC';
        $orderBy = match ($sort) {
            'title' => "al.title {$orderDir}, al.id ASC",
            'artist' => "al.album_artist {$orderDir}, al.title ASC",
            'year' => "al.year {$orderDir}, al.title ASC",
            'tracks' => "al.track_count {$orderDir}, al.title ASC",
            'duration' => "al.total_duration {$orderDir}, al.title ASC",
            default => "al.id {$orderDir}",
        };

        $sql = self::SELECT_SQL . " {$where} ORDER BY {$orderBy} LIMIT ? OFFSET ?";
        $params[] = max(1, min(500, $limit));
        $params[] = max(0, $offset);

        return array_map(Album::fromRow(...), $this->db->fetchAll($sql, $params));
    }

    /** @param array<string,mixed> $filters */
    public function countFiltered(array $filters = []): int
    {
        if (!$this->hasTable('albums')) {
            return 0;
        }
        [$where, $params] = $this->buildWhere($filters);
        return (int) $this->db->fetchValue(
            "SELECT COUNT(*) FROM albums al LEFT JOIN artists ar ON ar.id = al.artist_id {$where}",
            $params
        );
    }

    /** Recalcula totales de pistas, discos, duración y portada de todos los álbumes tras el escaneo. */
    public function refreshStats(): void
    {
        $this->db->execute(
            'UPDATE albums SET '
            . 'track_count = (SELECT COUNT(*) FROM tracks t WHERE t.album_id = albums.id AND t.is_missing = 0), '
            . 'disc_count = COALESCE((SELECT MAX(t.disc_number) FROM tracks t WHERE t.album_id = albums.id AND t.is_missing = 0), 1), '
            . 'total_duration = COALESCE((SELECT SUM(t.duration) FROM tracks t WHERE t.album_id = albums.id AND t.is_missing = 0), 0), '
            . 'cover_path = COALESCE(albums.cover_path, (SELECT t.cover_path FROM tracks t WHERE t.album_id = albums.id AND t.cover_path IS NOT NULL LIMIT 1)), '
            . 'year = COALESCE(albums.year, (SELECT MAX(t.year) FROM tracks t WHERE t.album_id = albums.id AND t.year IS NOT NULL)), '
            . 'country = COALESCE(albums.country, (SELECT t.country FROM tracks t WHERE t.album_id = albums.id AND t.country IS NOT NULL LIMIT 1))'
        );
    }

    /**
     * @param array<string,mixed> $filters
     * @return array{0:string,1:list<mixed>}
     */
    private function buildWhere(array $filters): array
    {
        $conds = ['al.track_count > 0'];
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $conds[] = '(al.title LIKE ? OR al.album_artist LIKE ? OR ar.name LIKE ?)';
            $like = '%' . $q . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        if (!empty($filters['artist_id'])) {
            $conds[] = 'al.artist_id = ?';
            $params[] = (int) $filters['artist_id'];
        }
        if (!empty($filters['year'])) {
            $conds[] = 'al.year = ?';
            $params[] = (int) $filters['year'];
        }
        $country = trim((string) ($filters['country'] ?? ''));
        if ($country !== '') {
            $conds[] = 'al.country = ?';
            $params[] = $country;
        }
        $genre = trim((string) ($filters['genre'] ?? ''));
        if ($genre !== '') {
            $conds[] = 'EXISTS (SELECT 1 FROM tracks t INNER JOIN track_genres tg ON tg.track_id = t.id INNER JOIN genres g ON g.id = tg.genre_id WHERE t.album_id = al.id AND t.is_missing = 0 AND (g.slug = ? OR g.name = ?))';
            $params[] = $genre;
            $params[] = $genre;
        }

        $where = $conds !== [] ? 'WHERE ' . implode(' AND ', $conds) : '';
        return [$where, $params];
    }
}
