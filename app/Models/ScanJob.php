<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Trabajo de escaneo de la biblioteca (`scan_jobs`).
 */
final readonly class ScanJob
{
    public function __construct(
        public int $id,
        public ?int $libraryRootId,
        public string $status,
        public string $scanType,
        public int $progressPercent,
        public int $filesFound,
        public int $filesProcessed,
        public int $filesSkipped,
        public int $filesErrored,
        public int $tracksAdded,
        public int $tracksUpdated,
        public int $tracksMissing,
        public int $executionMs,
        public string $startedAt,
        public ?string $finishedAt,
        public ?string $logPath,
    ) {
    }

    /** @param array<string,mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            libraryRootId: isset($row['library_root_id']) ? (int) $row['library_root_id'] : null,
            status: (string) $row['status'],
            scanType: (string) $row['scan_type'],
            progressPercent: (int) ($row['progress_percent'] ?? 0),
            filesFound: (int) ($row['files_found'] ?? 0),
            filesProcessed: (int) ($row['files_processed'] ?? 0),
            filesSkipped: (int) ($row['files_skipped'] ?? 0),
            filesErrored: (int) ($row['files_errored'] ?? 0),
            tracksAdded: (int) ($row['tracks_added'] ?? 0),
            tracksUpdated: (int) ($row['tracks_updated'] ?? 0),
            tracksMissing: (int) ($row['tracks_missing'] ?? 0),
            executionMs: (int) ($row['execution_ms'] ?? 0),
            startedAt: (string) $row['started_at'],
            finishedAt: isset($row['finished_at']) ? (string) $row['finished_at'] : null,
            logPath: isset($row['log_path']) ? (string) $row['log_path'] : null,
        );
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'library_root_id' => $this->libraryRootId,
            'status' => $this->status,
            'scan_type' => $this->scanType,
            'progress_percent' => $this->progressPercent,
            'files_found' => $this->filesFound,
            'files_processed' => $this->filesProcessed,
            'files_skipped' => $this->filesSkipped,
            'files_errored' => $this->filesErrored,
            'tracks_added' => $this->tracksAdded,
            'tracks_updated' => $this->tracksUpdated,
            'tracks_missing' => $this->tracksMissing,
            'execution_ms' => $this->executionMs,
            'execution_seconds' => round($this->executionMs / 1000, 2),
            'started_at' => $this->startedAt,
            'finished_at' => $this->finishedAt,
        ];
    }
}
