<?php

declare(strict_types=1);

/**
 * CLI: Muestra el estado del último escaneo de biblioteca (o el escaneo en curso).
 *
 * Uso:
 *   php scripts/scanner/scan-status.php [--json]
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

$base = dirname(__DIR__, 2);
require $base . '/vendor/autoload.php';

use App\Core\Application;
use App\Repositories\ScanRepository;
use App\Services\ScannerService;

$opts = getopt('', ['json']);
$asJson = isset($opts['json']);

$app = Application::create($base);
$scanRepo = $app->container()->get(ScanRepository::class);
$scanner = $app->container()->get(ScannerService::class);

$latest = $scanRepo->latestJob();
$running = $scanner->isScanRunning();

if ($asJson) {
    echo json_encode([
        'is_running' => $running,
        'latest_job' => $latest?->toArray(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
    exit(0);
}

if ($latest === null) {
    echo "No se ha ejecutado ningún escaneo todavía.\n";
    exit(0);
}

printf(
    "Escaneo #%d (%s) · estado: %s%s\n"
    . "  Progreso:     %d%%\n"
    . "  Encontrados:  %d\n"
    . "  Procesados:   %d (+%d nuevas, ~%d actualizadas)\n"
    . "  Omitidos:     %d\n"
    . "  Errores:      %d\n"
    . "  Ausentes:     %d\n"
    . "  Tiempo:       %.2f s\n"
    . "  Inicio (UTC): %s\n",
    $latest->id,
    $latest->scanType,
    $latest->status,
    $running ? ' (proceso activo)' : '',
    $latest->progressPercent,
    $latest->filesFound,
    $latest->filesProcessed,
    $latest->tracksAdded,
    $latest->tracksUpdated,
    $latest->filesSkipped,
    $latest->filesErrored,
    $latest->tracksMissing,
    $latest->executionMs / 1000,
    $latest->startedAt
);
