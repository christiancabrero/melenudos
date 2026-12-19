<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Helpers\FormatHelper;
use App\Models\Genre;

/**
 * Persistencia y consulta de géneros musicales (`genres` y `track_genres`).
 */
final class GenreRepository extends Repository
{
    public function findById(int $id): ?Genre
    {
        $row = $this->db->fetchOne('SELECT * FROM genres WHERE id = ?', [$id]);
        return $row !== null ? Genre::fromRow($row) : null;
    }

    public function findBySlug(string $slug): ?Genre
    {
        $row = $this->db->fetchOne('SELECT * FROM genres WHERE slug = ?', [trim($slug)]);
        return $row !== null ? Genre::fromRow($row) : null;
    }

    public function findByName(string $name): ?Genre
    {
        $row = $this->db->fetchOne('SELECT * FROM genres WHERE name = ?', [trim($name)]);
        return $row !== null ? Genre::fromRow($row) : null;
    }

    public function findOrCreate(string $name): Genre
    {
        $name = trim($name);
        if ($name === '') {
            $name = 'Sin clasificar';
        }
        $existing = $this->findByName($name);
        if ($existing !== null) {
            return $existing;
        }

        $slug = FormatHelper::slug($name);
        $bySlug = $this->findBySlug($slug);
        if ($bySlug !== null && mb_strtolower($bySlug->name) !== mb_strtolower($name)) {
            $slug .= '-' . substr(hash('sha256', $name), 0, 6);
        }

        $this->db->execute(
            $this->db->insertIgnoreVerb() . ' INTO genres (name, slug) VALUES (?, ?)',
            [$name, $slug]
        );
        return $this->findByName($name) ?? $this->findBySlug($slug)
            ?? throw new \RuntimeException("No se pudo crear el género: {$name}");
    }

    /** @return list<Genre> */
    public function listAll(): array
    {
        if (!$this->hasTable('genres')) {
            return [];
        }
        $rows = $this->db->fetchAll('SELECT * FROM genres ORDER BY track_count DESC, name ASC');
        return array_map(Genre::fromRow(...), $rows);
    }

    /**
     * Sincroniza la relación N:M entre una pista y sus géneros.
     *
     * @param list<int> $genreIds
     */
    public function syncTrackGenres(int $trackId, array $genreIds): void
    {
        $this->db->execute('DELETE FROM track_genres WHERE track_id = ?', [$trackId]);
        $unique = array_values(array_unique(array_map('intval', $genreIds)));
        foreach ($unique as $gid) {
            if ($gid > 0) {
                $this->db->execute(
                    $this->db->insertIgnoreVerb() . ' INTO track_genres (track_id, genre_id) VALUES (?, ?)',
                    [$trackId, $gid]
                );
            }
        }
    }

    /** Recalcula el número de pistas de cada género tras un escaneo. */
    public function refreshCounts(): void
    {
        $this->db->execute(
            'UPDATE genres SET track_count = ('
            . 'SELECT COUNT(*) FROM track_genres tg '
            . 'INNER JOIN tracks t ON t.id = tg.track_id '
            . 'WHERE tg.genre_id = genres.id AND t.is_missing = 0'
            . ')'
        );
    }
}
