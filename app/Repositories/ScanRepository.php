<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\LibraryRoot;
use App\Models\ScanJob;

/**
 * Persistencia de directorios raíz (`library_roots`), trabajos de escaneo (`scan_jobs`)
 * y errores/duplicados detectados (`scan_errors`).
 */
final class ScanRepository extends Repository
{
    public function ensureDefaultRoot(string $defaultPath, string $label = 'Biblioteca principal'): LibraryRoot
    {
        $path = rtrim($defaultPath, '/\\') ?: $defaultPath;
        $count = (int) $this->db->fetchValue('SELECT COUNT(*) FROM library_roots');
        if ($count === 0) {
            $this->db->execute(
                $this->db->insertIgnoreVerb() . ' INTO library_roots (path, label, is_active) VALUES (?, ?, 1)',
                [$path, $label]
            );
        }
        $row = $this->db->fetchOne('SELECT * FROM library_roots ORDER BY id ASC LIMIT 1');
        return $row !== null
            ? LibraryRoot::fromRow($row)
            : throw new \RuntimeException('No se pudo inicializar el directorio raíz de biblioteca.');
    }

    /** @return list<LibraryRoot> */
    public function listRoots(bool $onlyActive = false): array
    {
        $sql = 'SELECT * FROM library_roots' . ($onlyActive ? ' WHERE is_active = 1' : '') . ' ORDER BY id ASC';
        return array_map(LibraryRoot::fromRow(...), $this->db->fetchAll($sql));
    }

    public function findRoot(int $id): ?LibraryRoot
    {
        $row = $this->db->fetchOne('SELECT * FROM library_roots WHERE id = ?', [$id]);
        return $row !== null ? LibraryRoot::fromRow($row) : null;
    }

    public function addRoot(string $path, string $label): LibraryRoot
    {
        $path = rtrim(trim($path), '/\\') ?: trim($path);
        $label = trim($label) !== '' ? trim($label) : basename($path);
        $this->db->execute(
            'INSERT INTO library_roots (path, label, is_active) VALUES (?, ?, 1) '
            . $this->db->onConflictUpdate('path', 'label = VALUES(label), is_active = 1'),
            [$path, $label]
        );
        $row = $this->db->fetchOne('SELECT * FROM library_roots WHERE path = ?', [$path]);
        return $row !== null
            ? LibraryRoot::fromRow($row)
            : throw new \RuntimeException('No se pudo registrar el directorio de biblioteca.');
    }

    public function setRootActive(int $id, bool $active): void
    {
        $this->db->execute('UPDATE library_roots SET is_active = ? WHERE id = ?', [$active ? 1 : 0, $id]);
    }

    public function touchRootScan(int $id, string $nowUtc): void
    {
        $this->db->execute('UPDATE library_roots SET last_scan = ? WHERE id = ?', [$nowUtc, $id]);
    }

    public function createJob(?int $rootId, string $scanType, ?string $logPath = null): ScanJob
    {
        $this->db->execute(
            'INSERT INTO scan_jobs (library_root_id, status, scan_type, started_at, log_path) VALUES (?, "running", ?, ?, ?)',
            [$rootId, $scanType, gmdate('Y-m-d H:i:s'), $logPath]
        );
        return $this->findJob($this->db->lastInsertId())
            ?? throw new \RuntimeException('No se pudo crear el registro de escaneo.');
    }

    public function findJob(int $id): ?ScanJob
    {
        $row = $this->db->fetchOne('SELECT * FROM scan_jobs WHERE id = ?', [$id]);
        return $row !== null ? ScanJob::fromRow($row) : null;
    }

    public function latestJob(): ?ScanJob
    {
        $row = $this->db->fetchOne('SELECT * FROM scan_jobs ORDER BY id DESC LIMIT 1');
        return $row !== null ? ScanJob::fromRow($row) : null;
    }

    /** @return list<ScanJob> */
    public function recentJobs(int $limit = 10): array
    {
        $rows = $this->db->fetchAll('SELECT * FROM scan_jobs ORDER BY id DESC LIMIT ?', [max(1, min(100, $limit))]);
        return array_map(ScanJob::fromRow(...), $rows);
    }

    /**
     * @param array{
     *   progress_percent:int,
     *   files_found:int,
     *   files_processed:int,
     *   files_skipped:int,
     *   files_errored:int,
     *   tracks_added:int,
     *   tracks_updated:int,
     *   tracks_missing?:int
     * } $c
     */
    public function updateProgress(int $jobId, array $c): void
    {
        $this->db->execute(
            'UPDATE scan_jobs SET '
            . 'progress_percent = ?, files_found = ?, files_processed = ?, '
            . 'files_skipped = ?, files_errored = ?, tracks_added = ?, '
            . 'tracks_updated = ?, tracks_missing = ? '
            . 'WHERE id = ?',
            [
                max(0, min(100, $c['progress_percent'])),
                $c['files_found'],
                $c['files_processed'],
                $c['files_skipped'],
                $c['files_errored'],
                $c['tracks_added'],
                $c['tracks_updated'],
                $c['tracks_missing'] ?? 0,
                $jobId,
            ]
        );
    }

    /**
     * @param array{
     *   progress_percent:int,
     *   files_found:int,
     *   files_processed:int,
     *   files_skipped:int,
     *   files_errored:int,
     *   tracks_added:int,
     *   tracks_updated:int,
     *   tracks_missing?:int
     * } $c
     */
    public function finishJob(int $jobId, string $status, array $c, int $executionMs): ScanJob
    {
        $this->db->execute(
            'UPDATE scan_jobs SET '
            . 'status = ?, progress_percent = ?, files_found = ?, files_processed = ?, '
            . 'files_skipped = ?, files_errored = ?, tracks_added = ?, tracks_updated = ?, '
            . 'tracks_missing = ?, execution_ms = ?, finished_at = ? '
            . 'WHERE id = ?',
            [
                $status,
                $status === 'completed' ? 100 : max(0, min(100, $c['progress_percent'])),
                $c['files_found'],
                $c['files_processed'],
                $c['files_skipped'],
                $c['files_errored'],
                $c['tracks_added'],
                $c['tracks_updated'],
                $c['tracks_missing'] ?? 0,
                max(0, $executionMs),
                gmdate('Y-m-d H:i:s'),
                $jobId,
            ]
        );
        return $this->findJob($jobId)
            ?? throw new \RuntimeException('No se encontró el trabajo de escaneo finalizado.');
    }

    public function logError(int $jobId, string $filePath, string $errorType, string $message): void
    {
        $this->db->execute(
            'INSERT INTO scan_errors (scan_job_id, file_path, error_type, error_message) VALUES (?, ?, ?, ?)',
            [$jobId, mb_substr($filePath, 0, 750), $errorType, $message]
        );
    }

    /** @return list<array<string,mixed>> */
    public function errorsForJob(int $jobId, int $limit = 100): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM scan_errors WHERE scan_job_id = ? ORDER BY id ASC LIMIT ?',
            [$jobId, max(1, min(500, $limit))]
        );
    }
}
