<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Helpers\FormatHelper;
use App\Models\Artist;

/**
 * Persistencia y consulta de artistas (`artists`).
 */
final class ArtistRepository extends Repository
{
    public function findById(int $id): ?Artist
    {
        $sql = 'SELECT a.*, '
            . 'CASE WHEN a.track_count > 0 AND NOT EXISTS ('
            . "  SELECT 1 FROM tracks t WHERE t.artist_id = a.id AND t.is_missing = 0 AND LOWER(t.format) != 'flac'"
            . ') THEN 1 ELSE 0 END AS is_only_flac '
            . 'FROM artists a WHERE a.id = ?';
        $row = $this->db->fetchOne($sql, [$id]);
        return $row !== null ? Artist::fromRow($row) : null;
    }

    public function findByName(string $name): ?Artist
    {
        $sql = 'SELECT a.*, '
            . 'CASE WHEN a.track_count > 0 AND NOT EXISTS ('
            . "  SELECT 1 FROM tracks t WHERE t.artist_id = a.id AND t.is_missing = 0 AND LOWER(t.format) != 'flac'"
            . ') THEN 1 ELSE 0 END AS is_only_flac '
            . 'FROM artists a WHERE a.name = ?';
        $row = $this->db->fetchOne($sql, [trim($name)]);
        return $row !== null ? Artist::fromRow($row) : null;
    }

    public function findOrCreate(string $name, ?string $country = null): Artist
    {
        $name = trim($name);
        if ($name === '') {
            $name = 'Artista desconocido';
        }
        $existing = $this->findByName($name);
        if ($existing !== null) {
            if ($country !== null && $country !== '' && $existing->country === null) {
                $this->db->execute('UPDATE artists SET country = ? WHERE id = ?', [$country, $existing->id]);
                return $this->findById($existing->id) ?? $existing;
            }
            return $existing;
        }

        $sortName = FormatHelper::sortName($name);
        $this->db->execute(
            'INSERT INTO artists (name, sort_name, country) VALUES (?, ?, ?) '
            . $this->db->onConflictUpdate('name', 'country = COALESCE(artists.country, VALUES(country))'),
            [$name, $sortName, $country]
        );
        return $this->findByName($name) ?? throw new \RuntimeException("No se pudo crear el artista: {$name}");
    }

    /** @return list<Artist> */
    public function listFiltered(
        string $search = '',
        string $country = '',
        string $sort = 'sort_name',
        string $dir = 'asc',
        int $limit = 100,
        int $offset = 0,
        string $genre = '',
    ): array {
        if (!$this->hasTable('artists')) {
            return [];
        }
        [$where, $params] = $this->buildWhere($search, $country, $genre);
        $orderCol = match ($sort) {
            'name' => 'name',
            'tracks' => 'track_count',
            'albums' => 'album_count',
            'country' => 'country',
            'recent', 'created_at', 'id' => 'id',
            default => 'sort_name',
        };
        $orderDir = strtolower($dir) === 'desc' ? 'DESC' : 'ASC';
        $sql = 'SELECT artists.*, '
            . 'CASE WHEN artists.track_count > 0 AND NOT EXISTS ('
            . "  SELECT 1 FROM tracks t WHERE t.artist_id = artists.id AND t.is_missing = 0 AND LOWER(t.format) != 'flac'"
            . ') THEN 1 ELSE 0 END AS is_only_flac '
            . "FROM artists {$where} ORDER BY {$orderCol} {$orderDir}, name ASC LIMIT ? OFFSET ?";
        $params[] = max(1, min(500, $limit));
        $params[] = max(0, $offset);

        return array_map(Artist::fromRow(...), $this->db->fetchAll($sql, $params));
    }

    public function countFiltered(string $search = '', string $country = '', string $genre = ''): int
    {
        if (!$this->hasTable('artists')) {
            return 0;
        }
        [$where, $params] = $this->buildWhere($search, $country, $genre);
        return (int) $this->db->fetchValue("SELECT COUNT(*) FROM artists {$where}", $params);
    }

    public function setImagePath(int $artistId, string $imagePath): void
    {
        $this->db->execute('UPDATE artists SET image_path = ? WHERE id = ?', [$imagePath, $artistId]);
    }

    /**
     * Recalcula en bloque el número de canciones, álbumes y la portada de respaldo (`fallback_cover_path`)
     * de cada artista siguiendo la cadena de prioridad:
     * 1. Álbum más popular (por `popularity_score` / `play_count` en `track_stats`)
     * 2. Álbum más antiguo (`year > 0` ascendente)
     * 3. Primer álbum por orden alfabético (`title ASC`).
     */
    public function refreshCounts(): void
    {
        $this->db->execute(
            'UPDATE artists SET '
            . 'track_count = (SELECT COUNT(*) FROM tracks t WHERE t.artist_id = artists.id AND t.is_missing = 0), '
            . 'album_count = (SELECT COUNT(DISTINCT al.id) FROM albums al WHERE al.artist_id = artists.id), '
            . 'fallback_cover_path = COALESCE('
            . '  ('
            . '    SELECT al.cover_path '
            . '    FROM albums al '
            . '    LEFT JOIN tracks t ON t.album_id = al.id AND t.is_missing = 0 '
            . '    LEFT JOIN track_stats ts ON ts.track_id = t.id '
            . "    WHERE al.artist_id = artists.id AND al.cover_path IS NOT NULL AND al.cover_path != '' "
            . '    GROUP BY al.id '
            . '    ORDER BY '
            . '      COALESCE(SUM(ts.popularity_score), 0) DESC, '
            . '      COALESCE(SUM(ts.play_count), 0) DESC, '
            . '      CASE WHEN al.year IS NOT NULL AND al.year > 0 THEN 0 ELSE 1 END ASC, '
            . '      al.year ASC, '
            . '      al.title ASC '
            . '    LIMIT 1'
            . '  ), '
            . '  ('
            . '    SELECT t2.cover_path '
            . '    FROM tracks t2 '
            . '    LEFT JOIN albums al2 ON al2.id = t2.album_id '
            . '    LEFT JOIN track_stats ts2 ON ts2.track_id = t2.id '
            . "    WHERE t2.artist_id = artists.id AND t2.is_missing = 0 AND t2.cover_path IS NOT NULL AND t2.cover_path != '' "
            . '    ORDER BY '
            . '      COALESCE(ts2.popularity_score, 0) DESC, '
            . '      COALESCE(ts2.play_count, 0) DESC, '
            . '      CASE WHEN t2.year IS NOT NULL AND t2.year > 0 THEN 0 ELSE 1 END ASC, '
            . '      t2.year ASC, '
            . '      COALESCE(al2.title, t2.title) ASC '
            . '    LIMIT 1'
            . '  )'
            . ')'
        );
    }

    /** @return array{0:string,1:list<mixed>} */
    private function buildWhere(string $search, string $country, string $genre = ''): array
    {
        $conds = ['artists.track_count > 0'];
        $params = [];
        $search = trim($search);
        if ($search !== '') {
            $conds[] = 'name LIKE ?';
            $params[] = '%' . $search . '%';
        }
        $country = trim($country);
        if ($country !== '') {
            $conds[] = 'country = ?';
            $params[] = $country;
        }
        $genre = trim($genre);
        if ($genre !== '') {
            $conds[] = 'EXISTS (SELECT 1 FROM tracks t INNER JOIN track_genres tg ON tg.track_id = t.id INNER JOIN genres g ON g.id = tg.genre_id WHERE t.artist_id = artists.id AND t.is_missing = 0 AND (g.slug = ? OR g.name = ?))';
            $params[] = $genre;
            $params[] = $genre;
        }
        $where = $conds !== [] ? 'WHERE ' . implode(' AND ', $conds) : '';
        return [$where, $params];
    }
}
