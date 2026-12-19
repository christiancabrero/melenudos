<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Helpers\HashHelper;
use App\Models\Track;

/**
 * Persistencia, indexación, filtrado avanzado y ordenación de pistas musicales (`tracks`).
 */
final class TrackRepository extends Repository
{
    private const SELECT_SQL = 'SELECT t.*, '
        . "COALESCE(ar.name, 'Artista desconocido') AS artist_name, "
        . "COALESCE(al.title, 'Álbum desconocido') AS album_title, "
        . 'COALESCE(ts.play_count, 0) AS play_count, '
        . 'COALESCE(ts.avg_rating, 0.00) AS avg_rating, '
        . 'COALESCE(ts.popularity_score, 0.00) AS popularity_score '
        . 'FROM tracks t '
        . 'LEFT JOIN artists ar ON ar.id = t.artist_id '
        . 'LEFT JOIN albums al ON al.id = t.album_id '
        . 'LEFT JOIN track_stats ts ON ts.track_id = t.id';

    public function hasTracksTable(): bool
    {
        return $this->db->hasTable('tracks');
    }

    public function findById(int $id): ?Track
    {
        $row = $this->db->fetchOne(self::SELECT_SQL . ' WHERE t.id = ?', [$id]);
        return $row !== null ? Track::fromRow($row) : null;
    }

    public function findByPathHash(string $pathHash): ?Track
    {
        $row = $this->db->fetchOne(self::SELECT_SQL . ' WHERE t.file_path_hash = ?', [$pathHash]);
        return $row !== null ? Track::fromRow($row) : null;
    }

    public function findByFileHash(string $fileHash): ?Track
    {
        $row = $this->db->fetchOne(
            self::SELECT_SQL . ' WHERE t.file_hash = ? ORDER BY t.is_missing DESC, t.id ASC LIMIT 1',
            [$fileHash]
        );
        return $row !== null ? Track::fromRow($row) : null;
    }

    /**
     * Carga un índice ligero en memoria de las pistas registradas para comparar
     * mtime y tamaño en O(1) durante los escaneos incrementales.
     *
     * @return array<string,array{id:int,file_path:string,file_modified_at:string,file_size:int,file_hash:string,is_missing:bool}>
     */
    public function fetchPathIndex(?int $libraryRootId = null): array
    {
        $sql = 'SELECT id, file_path, file_path_hash, file_modified_at, file_size, file_hash, is_missing FROM tracks';
        $params = [];
        if ($libraryRootId !== null) {
            $sql .= ' WHERE library_root_id = ?';
            $params[] = $libraryRootId;
        }

        $index = [];
        foreach ($this->db->fetchAll($sql, $params) as $r) {
            $index[(string) $r['file_path_hash']] = [
                'id' => (int) $r['id'],
                'file_path' => (string) $r['file_path'],
                'file_modified_at' => (string) $r['file_modified_at'],
                'file_size' => (int) $r['file_size'],
                'file_hash' => (string) $r['file_hash'],
                'is_missing' => (bool) (int) $r['is_missing'],
            ];
        }
        return $index;
    }

    /**
     * Inserta o actualiza una pista sin duplicar su registro e inicializa `track_stats`.
     *
     * @param array<string,mixed> $data
     */
    public function upsert(array $data): Track
    {
        $filePath = (string) $data['file_path'];
        $pathHash = (string) ($data['file_path_hash'] ?? HashHelper::pathHash($filePath));

        $this->db->execute(
            'INSERT INTO tracks ('
            . 'library_root_id, title, artist_id, album_id, album_artist, genre_summary, '
            . 'year, country, track_number, disc_number, duration, format, codec, '
            . 'bitrate, sample_rate, bit_depth, channels, is_lossless, file_size, '
            . 'file_path, file_path_hash, file_hash, cover_path, has_embedded_cover, '
            . 'file_modified_at, is_missing'
            . ') VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0) '
            . $this->db->onConflictUpdate(
                'file_path_hash',
                'library_root_id = VALUES(library_root_id), '
                . 'title = VALUES(title), '
                . 'artist_id = VALUES(artist_id), '
                . 'album_id = VALUES(album_id), '
                . 'album_artist = VALUES(album_artist), '
                . 'genre_summary = VALUES(genre_summary), '
                . 'year = VALUES(year), '
                . 'country = VALUES(country), '
                . 'track_number = VALUES(track_number), '
                . 'disc_number = VALUES(disc_number), '
                . 'duration = VALUES(duration), '
                . 'format = VALUES(format), '
                . 'codec = VALUES(codec), '
                . 'bitrate = VALUES(bitrate), '
                . 'sample_rate = VALUES(sample_rate), '
                . 'bit_depth = VALUES(bit_depth), '
                . 'channels = VALUES(channels), '
                . 'is_lossless = VALUES(is_lossless), '
                . 'file_size = VALUES(file_size), '
                . 'file_path = VALUES(file_path), '
                . 'file_hash = VALUES(file_hash), '
                . 'cover_path = VALUES(cover_path), '
                . 'has_embedded_cover = VALUES(has_embedded_cover), '
                . 'file_modified_at = VALUES(file_modified_at), '
                . 'is_missing = 0'
            ),
            [
                $data['library_root_id'] ?? null,
                $data['title'],
                $data['artist_id'] ?? null,
                $data['album_id'] ?? null,
                $data['album_artist'] ?? null,
                $data['genre_summary'] ?? null,
                $data['year'] ?? null,
                $data['country'] ?? null,
                $data['track_number'] ?? null,
                $data['disc_number'] ?? 1,
                $data['duration'] ?? 0.0,
                $data['format'],
                $data['codec'],
                $data['bitrate'] ?? null,
                $data['sample_rate'] ?? null,
                $data['bit_depth'] ?? null,
                $data['channels'] ?? null,
                !empty($data['is_lossless']) ? 1 : 0,
                $data['file_size'] ?? 0,
                $filePath,
                $pathHash,
                $data['file_hash'],
                $data['cover_path'] ?? null,
                !empty($data['has_embedded_cover']) ? 1 : 0,
                $data['file_modified_at'],
            ]
        );

        $track = $this->findByPathHash($pathHash)
            ?? throw new \RuntimeException("No se pudo recuperar la pista insertada: {$filePath}");

        $this->db->execute($this->db->insertIgnoreVerb() . ' INTO track_stats (track_id) VALUES (?)', [$track->id]);
        return $track;
    }

    /**
     * Si un archivo se movió dentro de la biblioteca manteniendo su hash, actualiza su ruta
     * conservando el identificador interno estable (`tracks.id`).
     */
    public function relocateTrack(
        int $trackId,
        ?int $libraryRootId,
        string $newPath,
        string $newPathHash,
        string $fileModifiedAt,
    ): void {
        $this->db->execute(
            'UPDATE tracks SET library_root_id = ?, file_path = ?, file_path_hash = ?, file_modified_at = ?, is_missing = 0 WHERE id = ?',
            [$libraryRootId, $newPath, $newPathHash, $fileModifiedAt, $trackId]
        );
    }

    /**
     * Marca como ausentes (`is_missing = 1`) las pistas cuyos archivos ya no están en disco.
     *
     * @param list<int> $ids
     */
    public function markMissingByIds(array $ids): int
    {
        if ($ids === []) {
            return 0;
        }
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        return $this->db->execute(
            "UPDATE tracks SET is_missing = 1 WHERE id IN ({$placeholders})",
            array_values(array_map('intval', $ids))
        );
    }

    public function clearMissingFlag(int $trackId): void
    {
        $this->db->execute('UPDATE tracks SET is_missing = 0 WHERE id = ?', [$trackId]);
    }

    /** @return list<Track> */
    public function listByAlbum(int $albumId): array
    {
        $rows = $this->db->fetchAll(
            self::SELECT_SQL . ' WHERE t.album_id = ? AND t.is_missing = 0 '
            . 'ORDER BY t.disc_number ASC, COALESCE(t.track_number, 9999) ASC, t.title ASC',
            [$albumId]
        );
        return array_map(Track::fromRow(...), $rows);
    }

    /** @return list<Track> */
    public function listByArtist(int $artistId, int $limit = 200): array
    {
        $rows = $this->db->fetchAll(
            self::SELECT_SQL . ' WHERE t.artist_id = ? AND t.is_missing = 0 '
            . 'ORDER BY t.year DESC, t.album_id ASC, t.disc_number ASC, COALESCE(t.track_number, 9999) ASC LIMIT ?',
            [$artistId, max(1, min(1000, $limit))]
        );
        return array_map(Track::fromRow(...), $rows);
    }

    /**
     * Búsqueda, filtrado avanzado y ordenación ascendente/descendente (Módulo 3).
     *
     * @param array<string,mixed> $filters
     * @return array{items:list<Track>,total:int}
     */
    public function searchAndFilter(
        array $filters = [],
        string $sort = 'title',
        string $dir = 'asc',
        int $limit = 50,
        int $offset = 0,
        int $userId = 0,
    ): array {
        if (!$this->hasTracksTable()) {
            return ['items' => [], 'total' => 0];
        }
        [$whereSql, $params] = $this->buildFilterWhere($filters);

        $likeJoin = $userId > 0 ? "LEFT JOIN track_likes tl ON tl.track_id = t.id AND tl.user_id = {$userId} " : '';
        $ratingJoin = $userId > 0 ? "LEFT JOIN track_ratings tr ON tr.track_id = t.id AND tr.user_id = {$userId} " : '';

        $orderDir = strtolower($dir) === 'desc' ? 'DESC' : 'ASC';
        $orderBy = match ($sort) {
            'favorite', 'fav', 'is_liked' => ($userId > 0 ? "COALESCE(tl.track_id, 0) {$orderDir}, " : '') . 't.title ASC',
            'track_number' => "t.disc_number {$orderDir}, COALESCE(t.track_number, 9999) {$orderDir}, t.title ASC",
            'artist'       => "ar.name {$orderDir}, al.title ASC, COALESCE(t.track_number, 9999) ASC",
            'album'        => "al.title {$orderDir}, t.disc_number ASC, COALESCE(t.track_number, 9999) ASC",
            'album_artist' => "t.album_artist {$orderDir}, al.title ASC",
            'genre'        => "t.genre_summary {$orderDir}, t.title ASC",
            'year'         => "t.year {$orderDir}, al.title ASC, COALESCE(t.track_number, 9999) ASC",
            'country'      => "t.country {$orderDir}, ar.name ASC",
            'disc_number'  => "t.disc_number {$orderDir}, COALESCE(t.track_number, 9999) ASC",
            'duration'     => "t.duration {$orderDir}, t.title ASC",
            'format'       => "t.format {$orderDir}, t.bitrate DESC",
            'codec'        => "t.codec {$orderDir}, t.bitrate DESC",
            'bitrate'      => "t.bitrate {$orderDir}, t.title ASC",
            'sample_rate'  => "t.sample_rate {$orderDir}, t.bit_depth DESC",
            'bit_depth'    => "t.bit_depth {$orderDir}, t.sample_rate DESC",
            'channels'     => "t.channels {$orderDir}, t.title ASC",
            'file_size'    => "t.file_size {$orderDir}, t.title ASC",
            'rating'       => ($userId > 0 ? "COALESCE(tr.rating, ts.avg_rating, 0)" : "COALESCE(ts.avg_rating, 0)") . " {$orderDir}, t.title ASC",
            'plays'        => "COALESCE(ts.play_count, 0) {$orderDir}, t.title ASC",
            'popularity'   => "COALESCE(ts.popularity_score, 0) {$orderDir}, t.title ASC",
            'created_at'   => "t.created_at {$orderDir}, t.id {$orderDir}",
            default        => "t.title {$orderDir}, ar.name ASC",
        };

        $countSql = 'SELECT COUNT(*) FROM tracks t '
            . 'LEFT JOIN artists ar ON ar.id = t.artist_id '
            . 'LEFT JOIN albums al ON al.id = t.album_id '
            . 'LEFT JOIN track_stats ts ON ts.track_id = t.id '
            . $likeJoin
            . $ratingJoin
            . $whereSql;

        $total = (int) $this->db->fetchValue($countSql, $params);

        $queryParams = $params;
        $queryParams[] = max(1, min(2500, $limit));
        $queryParams[] = max(0, $offset);

        $rows = $this->db->fetchAll(
            self::SELECT_SQL . ' ' . $likeJoin . $ratingJoin . $whereSql . " ORDER BY {$orderBy} LIMIT ? OFFSET ?",
            $queryParams
        );

        return [
            'items' => array_map(Track::fromRow(...), $rows),
            'total' => $total,
        ];
    }

    /**
     * Valores únicos presentes en la biblioteca para poblar los selectores de filtros.
     *
     * @return array{
     *   formats:list<string>,
     *   codecs:list<string>,
     *   sample_rates:list<int>,
     *   bit_depths:list<int>,
     *   countries:list<string>,
     *   years:list<int>
     * }
     */
    public function distinctFacets(): array
    {
        if (!$this->hasTracksTable()) {
            return [
                'formats' => [],
                'codecs' => [],
                'sample_rates' => [],
                'bit_depths' => [],
                'countries' => [],
                'years' => [],
            ];
        }
        $formats = array_values(array_map(
            static fn(array $r): string => (string) $r['format'],
            $this->db->fetchAll('SELECT DISTINCT format FROM tracks WHERE is_missing = 0 ORDER BY format ASC')
        ));
        $codecs = array_values(array_map(
            static fn(array $r): string => (string) $r['codec'],
            $this->db->fetchAll('SELECT DISTINCT codec FROM tracks WHERE is_missing = 0 ORDER BY codec ASC')
        ));
        $sampleRates = array_values(array_map(
            static fn(array $r): int => (int) $r['sample_rate'],
            $this->db->fetchAll('SELECT DISTINCT sample_rate FROM tracks WHERE is_missing = 0 AND sample_rate IS NOT NULL ORDER BY sample_rate ASC')
        ));
        $bitDepths = array_values(array_map(
            static fn(array $r): int => (int) $r['bit_depth'],
            $this->db->fetchAll('SELECT DISTINCT bit_depth FROM tracks WHERE is_missing = 0 AND bit_depth IS NOT NULL ORDER BY bit_depth ASC')
        ));
        $countries = array_values(array_map(
            static fn(array $r): string => (string) $r['country'],
            $this->db->fetchAll("SELECT DISTINCT country FROM tracks WHERE is_missing = 0 AND country IS NOT NULL AND country != '' ORDER BY country ASC")
        ));
        $years = array_values(array_map(
            static fn(array $r): int => (int) $r['year'],
            $this->db->fetchAll('SELECT DISTINCT year FROM tracks WHERE is_missing = 0 AND year IS NOT NULL ORDER BY year DESC')
        ));

        return [
            'formats' => $formats,
            'codecs' => $codecs,
            'sample_rates' => $sampleRates,
            'bit_depths' => $bitDepths,
            'countries' => $countries,
            'years' => $years,
        ];
    }

    /**
     * Recupera pistas por IDs manteniendo el orden indicado.
     *
     * @param list<int> $ids
     * @return list<Track>
     */
    public function findByIds(array $ids): array
    {
        $cleanIds = array_values(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0));
        if ($cleanIds === [] || !$this->hasTracksTable()) {
            return [];
        }
        $unique = array_values(array_unique($cleanIds));
        $placeholders = implode(', ', array_fill(0, count($unique), '?'));
        $rows = $this->db->fetchAll(
            self::SELECT_SQL . " WHERE t.id IN ({$placeholders}) AND t.is_missing = 0",
            $unique
        );
        $byId = [];
        foreach ($rows as $row) {
            $t = Track::fromRow($row);
            $byId[$t->id] = $t;
        }
        $ordered = [];
        foreach ($cleanIds as $id) {
            if (isset($byId[$id])) {
                $ordered[] = $byId[$id];
            }
        }
        return $ordered;
    }

    /**
     * @param list<int> $albumIds
     * @return list<Track>
     */
    public function listByAlbums(array $albumIds): array
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $albumIds), static fn(int $id): bool => $id > 0)));
        if ($cleanIds === [] || !$this->hasTracksTable()) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($cleanIds), '?'));
        $rows = $this->db->fetchAll(
            self::SELECT_SQL . " WHERE t.album_id IN ({$placeholders}) AND t.is_missing = 0 "
            . 'ORDER BY t.album_id ASC, t.disc_number ASC, COALESCE(t.track_number, 9999) ASC, t.title ASC',
            $cleanIds
        );
        return array_map(Track::fromRow(...), $rows);
    }

    /**
     * @param list<int> $artistIds
     * @return list<Track>
     */
    public function listByArtists(array $artistIds): array
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $artistIds), static fn(int $id): bool => $id > 0)));
        if ($cleanIds === [] || !$this->hasTracksTable()) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($cleanIds), '?'));
        $rows = $this->db->fetchAll(
            self::SELECT_SQL . " WHERE t.artist_id IN ({$placeholders}) AND t.is_missing = 0 "
            . 'ORDER BY t.artist_id ASC, t.year ASC, t.album_id ASC, t.disc_number ASC, COALESCE(t.track_number, 9999) ASC',
            $cleanIds
        );
        return array_map(Track::fromRow(...), $rows);
    }

    /**
     * Construye el árbol de directorios en columnas (estilo Finder / Miller Columns: Nivel 1, Nivel 2/3 y pistas)
     * para las vistas `dir_visual` y `dir_technical`.
     *
     * @return array{
     *   level1:list<array{name:string,path:string,track_count:int,subfolder_count:int,cover_url:string}>,
     *   level2:list<array{name:string,path:string,depth:int,track_count:int,cover_url:string}>,
     *   selected_dir1:string,
     *   selected_dir2:string,
     *   active_path:string,
     *   tracks:list<Track>
     * }
     * @param array<string,mixed> $filters
     */
    public function directoryExplorer(
        string $selectedDir1 = '',
        string $selectedDir2 = '',
        string $search = '',
        array $filters = [],
    ): array {
        if (!$this->hasTracksTable()) {
            return [
                'level1' => [],
                'level2' => [],
                'selected_dir1' => '',
                'selected_dir2' => '',
                'active_path' => '',
                'tracks' => [],
            ];
        }

        $roots = [];
        foreach ($this->db->fetchAll('SELECT id, path FROM library_roots') as $r) {
            $roots[(int) $r['id']] = rtrim(str_replace('\\', '/', (string) $r['path']), '/');
        }

        $mergedFilters = $filters;
        $search = trim($search);
        if ($search !== '' && empty($mergedFilters['q'])) {
            $mergedFilters['q'] = $search;
        }

        [$filterWhere, $params] = $this->buildFilterWhere($mergedFilters);
        $sql = 'SELECT t.id, t.library_root_id, t.file_path, t.cover_path FROM tracks t '
            . 'LEFT JOIN artists ar ON ar.id = t.artist_id '
            . 'LEFT JOIN albums al ON al.id = t.album_id '
            . $filterWhere;
        $rows = $this->db->fetchAll($sql, $params);

        /** @var array<string,array{name:string,path:string,tracks:list<int>,subfolders:array<string,array{name:string,path:string,depth:int,tracks:list<int>,cover:?string}>,cover:?string}> $tree */
        $tree = [];

        foreach ($rows as $row) {
            $trackId = (int) $row['id'];
            $rootId = isset($row['library_root_id']) ? (int) $row['library_root_id'] : 0;
            $fullPath = str_replace('\\', '/', (string) $row['file_path']);
            $coverPath = isset($row['cover_path']) && $row['cover_path'] !== '' ? (string) $row['cover_path'] : null;

            $rootPrefix = $roots[$rootId] ?? '';
            if ($rootPrefix !== '' && \App\Core\Platform::pathStartsWith($fullPath, $rootPrefix)) {
                $relPath = ltrim(substr($fullPath, strlen($rootPrefix)), '/');
            } else {
                // Fallback: últimos 2 o 3 segmentos del directorio
                $partsFallback = explode('/', ltrim($fullPath, '/'));
                $relPath = implode('/', array_slice($partsFallback, max(0, count($partsFallback) - 3)));
            }

            $dirRel = dirname($relPath);
            if ($dirRel === '.' || $dirRel === '') {
                $segments = ['(Raíz)'];
            } else {
                $segments = array_values(array_filter(explode('/', $dirRel), static fn(string $s): bool => $s !== ''));
            }

            $d1 = $segments[0] ?? '(Raíz)';
            if (!isset($tree[$d1])) {
                $tree[$d1] = [
                    'name' => $d1,
                    'path' => $d1,
                    'tracks' => [],
                    'subfolders' => [],
                    'cover' => null,
                ];
            }
            $tree[$d1]['tracks'][] = $trackId;
            if ($tree[$d1]['cover'] === null && $coverPath !== null) {
                $tree[$d1]['cover'] = $coverPath;
            }

            if (count($segments) >= 2) {
                // Nivel 2 (y si hay Nivel 3 como CD1/CD2, también lo registramos con depth 2)
                $d2Name = $segments[1];
                $d2Path = $d1 . '/' . $d2Name;
                if (!isset($tree[$d1]['subfolders'][$d2Path])) {
                    $tree[$d1]['subfolders'][$d2Path] = [
                        'name' => $d2Name,
                        'path' => $d2Path,
                        'depth' => 1,
                        'tracks' => [],
                        'cover' => null,
                    ];
                }
                $tree[$d1]['subfolders'][$d2Path]['tracks'][] = $trackId;
                if ($tree[$d1]['subfolders'][$d2Path]['cover'] === null && $coverPath !== null) {
                    $tree[$d1]['subfolders'][$d2Path]['cover'] = $coverPath;
                }

                if (count($segments) >= 3) {
                    $d3Name = implode(' / ', array_slice($segments, 2));
                    $d3Path = $d2Path . '/' . implode('/', array_slice($segments, 2));
                    if (!isset($tree[$d1]['subfolders'][$d3Path])) {
                        $tree[$d1]['subfolders'][$d3Path] = [
                            'name' => $d2Name . ' › ' . $d3Name,
                            'path' => $d3Path,
                            'depth' => 2,
                            'tracks' => [],
                            'cover' => null,
                        ];
                    }
                    $tree[$d1]['subfolders'][$d3Path]['tracks'][] = $trackId;
                    if ($tree[$d1]['subfolders'][$d3Path]['cover'] === null && $coverPath !== null) {
                        $tree[$d1]['subfolders'][$d3Path]['cover'] = $coverPath;
                    }
                }
            }
        }

        uksort($tree, 'strnatcasecmp');

        if ($selectedDir1 === '' || !isset($tree[$selectedDir1])) {
            $selectedDir1 = (string) (array_key_first($tree) ?? '');
        }

        $level1 = [];
        foreach ($tree as $d1Key => $node) {
            $level1[] = [
                'name' => $node['name'],
                'path' => $node['path'],
                'track_count' => count($node['tracks']),
                'subfolder_count' => count($node['subfolders']),
                'cover_url' => $node['cover'] !== null ? '/portadas/' . rawurlencode(basename($node['cover'])) : '',
            ];
        }

        $level2 = [];
        $activeTrackIds = [];
        $activePath = $selectedDir1;

        if ($selectedDir1 !== '' && isset($tree[$selectedDir1])) {
            $subs = $tree[$selectedDir1]['subfolders'];
            uksort($subs, 'strnatcasecmp');
            foreach ($subs as $subPath => $subNode) {
                $level2[] = [
                    'name' => $subNode['name'],
                    'path' => $subNode['path'],
                    'depth' => $subNode['depth'],
                    'track_count' => count($subNode['tracks']),
                    'cover_url' => $subNode['cover'] !== null ? '/portadas/' . rawurlencode(basename($subNode['cover'])) : '',
                ];
            }

            if ($selectedDir2 !== '' && isset($subs[$selectedDir2])) {
                $activeTrackIds = $subs[$selectedDir2]['tracks'];
                $activePath = $selectedDir2;
            } else {
                $selectedDir2 = '';
                $activeTrackIds = $tree[$selectedDir1]['tracks'];
            }
        }

        $tracks = [];
        if ($activeTrackIds !== []) {
            $sliceIds = array_slice($activeTrackIds, 0, 500);
            $placeholders = implode(', ', array_fill(0, count($sliceIds), '?'));
            $sql = self::SELECT_SQL . " WHERE t.id IN ({$placeholders}) AND t.is_missing = 0 ";
            $params = $sliceIds;

            if ($filters !== []) {
                [$fWhere, $fParams] = $this->buildFilterWhere($filters);
                if ($fWhere !== '') {
                    $sql .= ' AND ' . preg_replace('/^\s*WHERE\s+/i', '', $fWhere) . ' ';
                    $params = array_merge($params, $fParams);
                }
            }

            $sql .= 'ORDER BY t.album_id ASC, t.disc_number ASC, COALESCE(t.track_number, 9999) ASC, t.title ASC';
            $tRows = $this->db->fetchAll($sql, $params);
            $tracks = array_map(Track::fromRow(...), $tRows);
        }

        return [
            'level1' => $level1,
            'level2' => $level2,
            'selected_dir1' => $selectedDir1,
            'selected_dir2' => $selectedDir2,
            'active_path' => $activePath,
            'tracks' => $tracks,
        ];
    }

    /**
     * Devuelve todas las pistas pertenecientes a una o varias rutas relativas del explorador de directorios.
     *
     * @param list<string> $dirPaths
     * @return list<Track>
     */
    public function listByDirectoryPaths(array $dirPaths): array
    {
        $cleanPaths = array_values(array_filter(array_map('trim', $dirPaths), static fn(string $p): bool => $p !== ''));
        if ($cleanPaths === [] || !$this->hasTracksTable()) {
            return [];
        }

        $matchedIds = [];
        foreach ($cleanPaths as $p) {
            $parts = explode('/', $p, 2);
            $d1 = $parts[0];
            $d2 = isset($parts[1]) ? $p : '';
            $exp = $this->directoryExplorer($d1, $d2);
            foreach ($exp['tracks'] as $track) {
                $matchedIds[$track->id] = $track;
            }
        }
        return array_values($matchedIds);
    }

    /**
     * Resumen general de contadores de la biblioteca.
     *
     * @return array{tracks:int,albums:int,artists:int,genres:int,total_duration:float,total_size:int}
     */
    public function summaryCounts(): array
    {
        if (!$this->hasTracksTable()) {
            return ['tracks' => 0, 'albums' => 0, 'artists' => 0, 'genres' => 0, 'total_duration' => 0.0, 'total_size' => 0];
        }
        $tRow = $this->db->fetchOne(
            'SELECT COUNT(*) AS cnt, COALESCE(SUM(duration), 0) AS dur, COALESCE(SUM(file_size), 0) AS sz '
            . 'FROM tracks WHERE is_missing = 0'
        );
        return [
            'tracks' => (int) ($tRow['cnt'] ?? 0),
            'albums' => (int) $this->db->fetchValue('SELECT COUNT(*) FROM albums WHERE track_count > 0'),
            'artists' => (int) $this->db->fetchValue('SELECT COUNT(*) FROM artists WHERE track_count > 0'),
            'genres' => (int) $this->db->fetchValue('SELECT COUNT(*) FROM genres WHERE track_count > 0'),
            'total_duration' => (float) ($tRow['dur'] ?? 0.0),
            'total_size' => (int) ($tRow['sz'] ?? 0),
        ];
    }

    /**
     * @param array<string,mixed> $filters
     * @return array{0:string,1:list<mixed>}
     */
    private function buildFilterWhere(array $filters): array
    {
        $conds = ['t.is_missing = 0'];
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $conds[] = '(t.title LIKE ? OR ar.name LIKE ? OR al.title LIKE ? OR t.album_artist LIKE ? OR t.genre_summary LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like, $like);
        }

        if (!empty($filters['artist_id'])) {
            $conds[] = 't.artist_id = ?';
            $params[] = (int) $filters['artist_id'];
        }

        if (!empty($filters['album_id'])) {
            $conds[] = 't.album_id = ?';
            $params[] = (int) $filters['album_id'];
        }

        $genre = trim((string) ($filters['genre'] ?? ''));
        if ($genre !== '') {
            if (ctype_digit($genre)) {
                $conds[] = 'EXISTS (SELECT 1 FROM track_genres tg WHERE tg.track_id = t.id AND tg.genre_id = ?)';
                $params[] = (int) $genre;
            } else {
                $conds[] = 'EXISTS (SELECT 1 FROM track_genres tg INNER JOIN genres g ON g.id = tg.genre_id WHERE tg.track_id = t.id AND (g.slug = ? OR g.name = ?))';
                $params[] = $genre;
                $params[] = $genre;
            }
        }

        if (isset($filters['year']) && $filters['year'] !== '') {
            $conds[] = 't.year = ?';
            $params[] = (int) $filters['year'];
        }
        if (isset($filters['year_min']) && $filters['year_min'] !== '') {
            $conds[] = 't.year >= ?';
            $params[] = (int) $filters['year_min'];
        }
        if (isset($filters['year_max']) && $filters['year_max'] !== '') {
            $conds[] = 't.year <= ?';
            $params[] = (int) $filters['year_max'];
        }

        $country = trim((string) ($filters['country'] ?? ''));
        if ($country !== '') {
            $conds[] = 't.country = ?';
            $params[] = $country;
        }

        $format = trim((string) ($filters['format'] ?? ''));
        if ($format !== '') {
            $conds[] = 't.format = ?';
            $params[] = strtoupper($format);
        }

        $codec = trim((string) ($filters['codec'] ?? ''));
        if ($codec !== '') {
            $conds[] = 't.codec = ?';
            $params[] = $codec;
        }

        if (isset($filters['bitrate_min']) && $filters['bitrate_min'] !== '') {
            $conds[] = 't.bitrate >= ?';
            $params[] = (int) $filters['bitrate_min'];
        }
        if (isset($filters['bitrate_max']) && $filters['bitrate_max'] !== '') {
            $conds[] = 't.bitrate <= ?';
            $params[] = (int) $filters['bitrate_max'];
        }

        if (isset($filters['sample_rate']) && $filters['sample_rate'] !== '') {
            $conds[] = 't.sample_rate = ?';
            $params[] = (int) $filters['sample_rate'];
        }

        if (isset($filters['bit_depth']) && $filters['bit_depth'] !== '') {
            $conds[] = 't.bit_depth = ?';
            $params[] = (int) $filters['bit_depth'];
        }

        if (isset($filters['duration_min']) && $filters['duration_min'] !== '') {
            $conds[] = 't.duration >= ?';
            $params[] = (float) $filters['duration_min'];
        }
        if (isset($filters['duration_max']) && $filters['duration_max'] !== '') {
            $conds[] = 't.duration <= ?';
            $params[] = (float) $filters['duration_max'];
        }

        if (isset($filters['rating_min']) && $filters['rating_min'] !== '') {
            $conds[] = 'COALESCE(ts.avg_rating, 0) >= ?';
            $params[] = (float) $filters['rating_min'];
        }

        if (isset($filters['plays_min']) && $filters['plays_min'] !== '') {
            $conds[] = 'COALESCE(ts.play_count, 0) >= ?';
            $params[] = (int) $filters['plays_min'];
        }

        if (isset($filters['popularity_min']) && $filters['popularity_min'] !== '') {
            $conds[] = 'COALESCE(ts.popularity_score, 0) >= ?';
            $params[] = (float) $filters['popularity_min'];
        }

        if (isset($filters['lossless']) && $filters['lossless'] !== '') {
            $conds[] = 't.is_lossless = ?';
            $params[] = ((string) $filters['lossless'] === '1') ? 1 : 0;
        }

        return ['WHERE ' . implode(' AND ', $conds), $params];
    }
}
