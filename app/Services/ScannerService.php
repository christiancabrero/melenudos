<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Logger;
use App\Helpers\HashHelper;
use App\Models\Album;
use App\Models\Artist;
use App\Models\Genre;
use App\Models\LibraryRoot;
use App\Models\ScanJob;
use App\Repositories\AlbumRepository;
use App\Repositories\ArtistRepository;
use App\Repositories\GenreRepository;
use App\Repositories\ScanRepository;
use App\Repositories\TrackRepository;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Escáner recursivo de la biblioteca musical (Módulo 2).
 *
 * - Explora los directorios activos de `library_roots`.
 * - Detecta formatos, duplicados por hash parcial SHA-256, archivos movidos y archivos dañados.
 * - Extrae metadatos con `MetadataService` y portadas con `CoverService`.
 * - Actualiza `scan_jobs` con porcentaje de progreso, contadores, errores y tiempo de ejecución.
 * - NUNCA modifica, renombra ni elimina los archivos musicales originales.
 */
final class ScannerService
{
    /** @var array<string,Artist> */
    private array $artistCache = [];

    /** @var array<string,Album> */
    private array $albumCache = [];

    /** @var array<string,Genre> */
    private array $genreCache = [];

    public function __construct(
        private readonly ScanRepository $scans,
        private readonly TrackRepository $tracks,
        private readonly ArtistRepository $artists,
        private readonly AlbumRepository $albums,
        private readonly GenreRepository $genres,
        private readonly MetadataService $metadata,
        private readonly CoverService $covers,
        private readonly Config $config,
        private readonly Logger $logger,
    ) {
    }

    /**
     * Garantiza que el directorio por defecto (`~/Music` o `LIBRARY_PATH`) exista en `library_roots`.
     */
    public function ensureDefaultRoot(): LibraryRoot
    {
        $defaultPath = (string) $this->config->get('app.paths.library');
        return $this->scans->ensureDefaultRoot($defaultPath, 'Biblioteca principal');
    }

    /**
     * ¿Hay un escaneo ejecutándose en este instante (comprobado por cerrojo de sistema)?
     */
    public function isScanRunning(): bool
    {
        $lockFile = $this->lockFilePath();
        if (!is_file($lockFile)) {
            return false;
        }
        $fp = @fopen($lockFile, 'c+');
        if ($fp === false) {
            return false;
        }
        $canLock = flock($fp, LOCK_EX | LOCK_NB);
        if ($canLock) {
            flock($fp, LOCK_UN);
        }
        fclose($fp);
        return !$canLock;
    }

    /**
     * Lanza el script CLI de escaneo en segundo plano desde la interfaz web.
     */
    public function launchBackgroundScan(string $scanType = 'incremental', ?int $rootId = null): bool
    {
        if ($this->isScanRunning()) {
            return false;
        }
        $scanType = in_array($scanType, ['full', 'incremental', 'verify'], true) ? $scanType : 'incremental';
        $script = (string) $this->config->get('app.paths.base') . DIRECTORY_SEPARATOR . 'scripts' . DIRECTORY_SEPARATOR . 'scanner' . DIRECTORY_SEPARATOR . 'scan.php';
        $phpBin = $this->resolveCliPhpBinary();

        $cmd = escapeshellarg($phpBin) . ' ' . escapeshellarg($script)
            . ' --type=' . escapeshellarg($scanType);
        if ($rootId !== null && $rootId > 0) {
            $cmd .= ' --root=' . (int) $rootId;
        }
        $logOut = (string) $this->config->get('app.paths.logs') . DIRECTORY_SEPARATOR . 'scanner-cli.log';

        if (\App\Core\Platform::isWindows()) {
            // En Windows no existe nohup/&: lanzamos proceso desacoplado con start /B
            $winCmd = 'start /B "" ' . $cmd . ' >> ' . escapeshellarg($logOut) . ' 2>&1';
            $handle = @popen($winCmd, 'r');
            if (is_resource($handle)) {
                @pclose($handle);
            }
            return true;
        }

        $fullCmd = 'nohup ' . $cmd . ' >> ' . escapeshellarg($logOut) . ' 2>&1 &';
        @exec($fullCmd);
        return true;
    }

    private function resolveCliPhpBinary(): string
    {
        $envPhp = getenv('MELENUDOS_PHP_BIN');
        if (is_string($envPhp) && $envPhp !== '' && is_file($envPhp)) {
            return $envPhp;
        }
        $isWin = \App\Core\Platform::isWindows();
        if (PHP_BINARY !== '' && is_file(PHP_BINARY)) {
            $base = strtolower(basename(PHP_BINARY));
            if ($base === 'php' || $base === 'php.exe') {
                return PHP_BINARY;
            }
        }
        if (!$isWin) {
            foreach (['/opt/homebrew/bin/php', '/usr/local/bin/php', '/usr/bin/php'] as $candidate) {
                if (is_file($candidate) && is_executable($candidate)) {
                    return $candidate;
                }
            }
        }
        return $isWin ? 'php.exe' : 'php';
    }

    /**
     * Ejecuta un escaneo sincrónico (`incremental`, `full` o `verify`).
     *
     * @param callable(array<string,int>):void|null $onProgress callback opcional para CLI
     */
    public function run(
        string $scanType = 'incremental',
        ?int $rootId = null,
        ?int $maxFiles = null,
        ?callable $onProgress = null,
    ): ScanJob {
        $scanType = in_array($scanType, ['full', 'incremental', 'verify'], true) ? $scanType : 'incremental';
        $this->ensureDefaultRoot();

        $lockFp = $this->acquireLock();
        if ($lockFp === null) {
            throw new \RuntimeException('Ya hay un escaneo de biblioteca en curso.');
        }

        $t0 = hrtime(true);
        $this->artistCache = [];
        $this->albumCache = [];
        $this->genreCache = [];
        $this->covers->clearCache();

        $logPath = (string) $this->config->get('app.paths.logs') . '/scanner-' . gmdate('Y-m-d') . '.log';
        $job = $this->scans->createJob($rootId, $scanType, $logPath);

        $counters = [
            'progress_percent' => 0,
            'files_found' => 0,
            'files_processed' => 0,
            'files_skipped' => 0,
            'files_errored' => 0,
            'tracks_added' => 0,
            'tracks_updated' => 0,
            'tracks_missing' => 0,
        ];

        try {
            if ($scanType === 'verify') {
                $counters = $this->runVerification($job->id, $rootId, $counters, $onProgress);
            } else {
                $counters = $this->runDirectoryScan($job->id, $scanType, $rootId, $maxFiles, $counters, $onProgress);
            }

            $this->artists->refreshCounts();
            $this->albums->refreshStats();
            $this->genres->refreshCounts();

            $elapsedMs = (int) round((hrtime(true) - $t0) / 1_000_000);
            $finished = $this->scans->finishJob($job->id, 'completed', $counters, $elapsedMs);

            $this->logger->info('Escaneo de biblioteca completado', [
                'job_id' => $job->id,
                'type' => $scanType,
                'found' => $counters['files_found'],
                'processed' => $counters['files_processed'],
                'skipped' => $counters['files_skipped'],
                'errored' => $counters['files_errored'],
                'added' => $counters['tracks_added'],
                'updated' => $counters['tracks_updated'],
                'missing' => $counters['tracks_missing'],
                'ms' => $elapsedMs,
            ]);

            return $finished;
        } catch (\Throwable $e) {
            $elapsedMs = (int) round((hrtime(true) - $t0) / 1_000_000);
            $this->scans->logError($job->id, '', 'unreadable', 'Error fatal de escáner: ' . $e->getMessage());
            $this->scans->finishJob($job->id, 'failed', $counters, $elapsedMs);
            $this->logger->error('Fallo fatal durante el escaneo de biblioteca', [
                'job_id' => $job->id,
                'exception' => $e,
            ]);
            throw $e;
        } finally {
            flock($lockFp, LOCK_UN);
            fclose($lockFp);
        }
    }

    /**
     * @param array<string,int> $counters
     * @param callable(array<string,int>):void|null $onProgress
     * @return array<string,int>
     */
    private function runDirectoryScan(
        int $jobId,
        string $scanType,
        ?int $rootId,
        ?int $maxFiles,
        array $counters,
        ?callable $onProgress,
    ): array {
        $roots = $rootId !== null
            ? array_values(array_filter([$this->scans->findRoot($rootId)]))
            : $this->scans->listRoots(true);

        if ($roots === []) {
            return $counters;
        }

        $extensions = array_flip(array_map(
            'strtolower',
            (array) $this->config->get('library.extensions', ['mp3', 'flac', 'wav', 'aac', 'm4a', 'ogg', 'opus', 'wma'])
        ));

        /** @var list<array{root_id:int,path:string}> $discovered */
        $discovered = [];
        foreach ($roots as $root) {
            if (!is_dir($root->path) || !is_readable($root->path)) {
                $this->scans->logError(
                    $jobId,
                    $root->path,
                    'unreadable',
                    'El directorio raíz no existe o no tiene permisos de lectura.'
                );
                $counters['files_errored']++;
                continue;
            }

            $dirIt = new RecursiveDirectoryIterator(
                $root->path,
                FilesystemIterator::SKIP_DOTS | FilesystemIterator::FOLLOW_SYMLINKS
            );
            $it = new RecursiveIteratorIterator(
                $dirIt,
                RecursiveIteratorIterator::LEAVES_ONLY,
                RecursiveIteratorIterator::CATCH_GET_CHILD
            );

            foreach ($it as $fileInfo) {
                if (!$fileInfo->isFile()) {
                    continue;
                }
                $filename = $fileInfo->getFilename();
                // Ignorar ficheros ocultos de macOS (._* o .DS_Store)
                if ($filename === '' || $filename[0] === '.') {
                    continue;
                }
                $ext = strtolower($fileInfo->getExtension());
                if (!isset($extensions[$ext])) {
                    continue;
                }
                $discovered[] = [
                    'root_id' => $root->id,
                    'path' => $fileInfo->getPathname(),
                ];
                if ($maxFiles !== null && $maxFiles > 0 && count($discovered) >= $maxFiles) {
                    break 2;
                }
            }
        }

        usort($discovered, static fn(array $a, array $b): int => strcmp($a['path'], $b['path']));

        $totalFound = count($discovered);
        $counters['files_found'] = $totalFound;
        $this->scans->updateProgress($jobId, $counters);

        // Índice en memoria de pistas conocidas para comparar mtime/size y hashes en O(1)
        $pathIndex = $this->tracks->fetchPathIndex($rootId);
        /** @var array<string,array{id:int,file_path:string,is_missing:bool}> $hashMap */
        $hashMap = [];
        foreach ($pathIndex as $entry) {
            if ($entry['file_hash'] !== '') {
                $hashMap[$entry['file_hash']] = [
                    'id' => $entry['id'],
                    'file_path' => $entry['file_path'],
                    'is_missing' => $entry['is_missing'],
                ];
            }
        }

        $seenPathHashes = [];
        $relocatedIds = [];

        foreach ($discovered as $idx => $item) {
            $filePath = $item['path'];
            $itemRootId = $item['root_id'];
            $pathHash = HashHelper::pathHash($filePath);
            $seenPathHashes[$pathHash] = true;

            $mtime = @filemtime($filePath);
            $fileSize = @filesize($filePath);
            if ($mtime === false || $fileSize === false || !is_readable($filePath)) {
                $this->scans->logError($jobId, $filePath, 'unreadable', 'No se pudo leer el archivo o sus atributos.');
                $counters['files_errored']++;
                $this->maybeReportProgress($jobId, $idx + 1, $totalFound, $counters, $onProgress);
                continue;
            }

            $mtimeUtc = gmdate('Y-m-d H:i:s', $mtime);
            $known = $pathIndex[$pathHash] ?? null;

            // En escaneo incremental, si fecha de modificación y tamaño no han cambiado, se omite.
            if (
                $scanType === 'incremental'
                && $known !== null
                && $known['file_modified_at'] === $mtimeUtc
                && $known['file_size'] === (int) $fileSize
            ) {
                if ($known['is_missing']) {
                    $this->tracks->clearMissingFlag($known['id']);
                }
                $counters['files_skipped']++;
                $this->maybeReportProgress($jobId, $idx + 1, $totalFound, $counters, $onProgress);
                continue;
            }

            try {
                $fileHash = HashHelper::partialFileHash($filePath);
            } catch (\Throwable $e) {
                $this->scans->logError($jobId, $filePath, 'unreadable', $e->getMessage());
                $counters['files_errored']++;
                $this->maybeReportProgress($jobId, $idx + 1, $totalFound, $counters, $onProgress);
                continue;
            }

            // Si la ruta es nueva pero el hash de contenido ya existe en otra ruta:
            if ($known === null && isset($hashMap[$fileHash])) {
                $dup = $hashMap[$fileHash];
                if ($dup['file_path'] !== $filePath) {
                    if (!is_file($dup['file_path'])) {
                        // El archivo se movió o renombró: actualizamos su ruta conservando su ID estable.
                        $this->tracks->relocateTrack($dup['id'], $itemRootId, $filePath, $pathHash, $mtimeUtc);
                        $relocatedIds[$dup['id']] = true;
                        $hashMap[$fileHash]['file_path'] = $filePath;
                        $hashMap[$fileHash]['is_missing'] = false;
                        $counters['files_processed']++;
                        $counters['tracks_updated']++;
                        $this->maybeReportProgress($jobId, $idx + 1, $totalFound, $counters, $onProgress);
                        continue;
                    }

                    // El archivo original sigue existiendo: es un duplicado real, no duplicamos la canción.
                    $this->scans->logError(
                        $jobId,
                        $filePath,
                        'duplicate',
                        'Archivo duplicado de: ' . $dup['file_path']
                    );
                    $counters['files_skipped']++;
                    $this->maybeReportProgress($jobId, $idx + 1, $totalFound, $counters, $onProgress);
                    continue;
                }
            }

            try {
                $meta = $this->metadata->extract($filePath);
            } catch (\Throwable $e) {
                $this->scans->logError($jobId, $filePath, 'corrupted', $e->getMessage());
                $counters['files_errored']++;
                $this->maybeReportProgress($jobId, $idx + 1, $totalFound, $counters, $onProgress);
                continue;
            }

            $coverPath = $this->covers->storeCover($meta['embedded_cover'], $filePath);
            $hasEmbedded = $meta['embedded_cover'] !== null;
            unset($meta['embedded_cover']);

            $artist = $this->resolveArtist($meta['artist'], $meta['country'], $filePath);
            $album = $this->resolveAlbum(
                $meta['album'],
                $artist->id,
                $meta['album_artist'],
                $meta['year'],
                $meta['country'],
                $coverPath
            );
            $genreIds = $this->resolveGenres($meta['genres']);

            $track = $this->tracks->upsert([
                'library_root_id' => $itemRootId,
                'title' => $meta['title'],
                'artist_id' => $artist->id,
                'album_id' => $album->id,
                'album_artist' => $meta['album_artist'],
                'genre_summary' => $meta['genre_summary'],
                'year' => $meta['year'],
                'country' => $meta['country'],
                'track_number' => $meta['track_number'],
                'disc_number' => $meta['disc_number'],
                'duration' => $meta['duration'],
                'format' => $meta['format'],
                'codec' => $meta['codec'],
                'bitrate' => $meta['bitrate'],
                'sample_rate' => $meta['sample_rate'],
                'bit_depth' => $meta['bit_depth'],
                'channels' => $meta['channels'],
                'is_lossless' => $meta['is_lossless'],
                'file_size' => (int) $fileSize,
                'file_path' => $filePath,
                'file_path_hash' => $pathHash,
                'file_hash' => $fileHash,
                'cover_path' => $coverPath ?? $album->coverPath,
                'has_embedded_cover' => $hasEmbedded,
                'file_modified_at' => $mtimeUtc,
            ]);

            $this->genres->syncTrackGenres($track->id, $genreIds);

            $hashMap[$fileHash] = [
                'id' => $track->id,
                'file_path' => $filePath,
                'is_missing' => false,
            ];

            $counters['files_processed']++;
            if ($known === null) {
                $counters['tracks_added']++;
            } else {
                $counters['tracks_updated']++;
            }

            if (($idx + 1) % 250 === 0) {
                gc_collect_cycles();
            }
            $this->maybeReportProgress($jobId, $idx + 1, $totalFound, $counters, $onProgress);
        }

        // Detectar pistas huérfanas/ausentes si se escaneó todo el directorio sin límite maxFiles
        if ($maxFiles === null) {
            $missingIds = [];
            foreach ($pathIndex as $pHash => $entry) {
                if (!isset($seenPathHashes[$pHash]) && !isset($relocatedIds[$entry['id']]) && !is_file($entry['file_path'])) {
                    $missingIds[] = $entry['id'];
                    $this->scans->logError($jobId, $entry['file_path'], 'missing', 'El archivo ya no se encuentra en su ruta física.');
                }
            }
            if ($missingIds !== []) {
                $counters['tracks_missing'] = $this->tracks->markMissingByIds($missingIds);
            }
        }

        $nowUtc = gmdate('Y-m-d H:i:s');
        foreach ($roots as $root) {
            $this->scans->touchRootScan($root->id, $nowUtc);
        }

        $counters['progress_percent'] = 100;
        $this->scans->updateProgress($jobId, $counters);
        if ($onProgress !== null) {
            $onProgress($counters);
        }

        return $counters;
    }

    /**
     * Modo `verify`: comprueba que todas las pistas registradas siguen existiendo en disco.
     *
     * @param array<string,int> $counters
     * @param callable(array<string,int>):void|null $onProgress
     * @return array<string,int>
     */
    private function runVerification(int $jobId, ?int $rootId, array $counters, ?callable $onProgress): array
    {
        $pathIndex = $this->tracks->fetchPathIndex($rootId);
        $total = count($pathIndex);
        $counters['files_found'] = $total;

        $missingIds = [];
        $idx = 0;
        foreach ($pathIndex as $entry) {
            $idx++;
            if (is_file($entry['file_path']) && is_readable($entry['file_path'])) {
                if ($entry['is_missing']) {
                    $this->tracks->clearMissingFlag($entry['id']);
                    $counters['tracks_updated']++;
                }
                $counters['files_processed']++;
            } else {
                $missingIds[] = $entry['id'];
                $this->scans->logError($jobId, $entry['file_path'], 'missing', 'El archivo no existe en disco.');
            }
            $this->maybeReportProgress($jobId, $idx, $total, $counters, $onProgress);
        }

        if ($missingIds !== []) {
            $counters['tracks_missing'] = $this->tracks->markMissingByIds($missingIds);
        }
        $counters['progress_percent'] = 100;
        return $counters;
    }

    private function resolveArtist(string $name, ?string $country, ?string $audioFilePath = null): Artist
    {
        $key = mb_strtolower(trim($name));
        if (isset($this->artistCache[$key])) {
            $artist = $this->artistCache[$key];
        } else {
            $artist = $this->artists->findOrCreate($name, $country);
            $this->artistCache[$key] = $artist;
        }

        if ($artist->imagePath === null && $audioFilePath !== null) {
            $localImg = $this->covers->resolveLocalArtistImage($audioFilePath);
            if ($localImg !== null) {
                $this->artists->setImagePath($artist->id, $localImg);
                $artist = $this->artists->findById($artist->id) ?? $artist;
                $this->artistCache[$key] = $artist;
            }
        }

        return $artist;
    }

    private function resolveAlbum(
        string $title,
        ?int $artistId,
        string $albumArtist,
        ?int $year,
        ?string $country,
        ?string $coverPath,
    ): Album {
        $key = mb_strtolower(trim($title) . '|' . trim($albumArtist));
        if (isset($this->albumCache[$key])) {
            $cached = $this->albumCache[$key];
            if ($cached->coverPath === null && $coverPath !== null) {
                return $this->albumCache[$key] = $this->albums->findOrCreate(
                    $title,
                    $artistId,
                    $albumArtist,
                    $year,
                    $country,
                    $coverPath
                );
            }
            return $cached;
        }
        return $this->albumCache[$key] = $this->albums->findOrCreate(
            $title,
            $artistId,
            $albumArtist,
            $year,
            $country,
            $coverPath
        );
    }

    /**
     * @param list<string> $names
     * @return list<int>
     */
    private function resolveGenres(array $names): array
    {
        $ids = [];
        foreach ($names as $name) {
            $key = mb_strtolower(trim($name));
            if ($key === '') {
                continue;
            }
            if (!isset($this->genreCache[$key])) {
                $this->genreCache[$key] = $this->genres->findOrCreate($name);
            }
            $ids[] = $this->genreCache[$key]->id;
        }
        return $ids;
    }

    /**
     * @param array<string,int> $counters
     * @param callable(array<string,int>):void|null $onProgress
     */
    private function maybeReportProgress(
        int $jobId,
        int $current,
        int $total,
        array &$counters,
        ?callable $onProgress,
    ): void {
        $counters['progress_percent'] = $total > 0 ? (int) floor(($current / $total) * 100) : 100;
        if ($current === $total || $current % 25 === 0) {
            $this->scans->updateProgress($jobId, $counters);
            if ($onProgress !== null) {
                $onProgress($counters);
            }
        }
    }

    /** @return resource|null */
    private function acquireLock()
    {
        $lockPath = $this->lockFilePath();
        $dir = dirname($lockPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $fp = @fopen($lockPath, 'c+');
        if ($fp === false) {
            return null;
        }
        if (!flock($fp, LOCK_EX | LOCK_NB)) {
            fclose($fp);
            return null;
        }
        ftruncate($fp, 0);
        fwrite($fp, (string) getmypid() . "\n");
        fflush($fp);
        return $fp;
    }

    private function lockFilePath(): string
    {
        return rtrim((string) $this->config->get('app.paths.storage'), '/') . '/run/scanner.lock';
    }
}
