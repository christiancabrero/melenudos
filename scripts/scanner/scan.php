<?php

declare(strict_types=1);

/**
 * CLI: Escáner de biblioteca musical de Melenudos.
 *
 * Uso:
 *   php scripts/scanner/scan.php [--type=incremental|full|verify] [--root=ID|RUTA] [--limit=N] [--quiet]
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

ini_set('memory_limit', '512M');

$base = dirname(__DIR__, 2);
require $base . '/vendor/autoload.php';

use App\Core\Application;
use App\Core\Platform;
use App\Repositories\ScanRepository;
use App\Services\ScannerService;

$opts = getopt('', ['type::', 'root::', 'limit::', 'quiet', 'help']);
if (isset($opts['help'])) {
    echo "Uso: php scripts/scanner/scan.php [--type=incremental|full|verify] [--root=ID|RUTA] [--limit=N] [--quiet]\n";
    exit(0);
}

$type = strtolower((string) ($opts['type'] ?? 'incremental'));
if (!in_array($type, ['incremental', 'full', 'verify'], true)) {
    fwrite(STDERR, "Tipo no válido: {$type}. Usa incremental, full o verify.\n");
    exit(2);
}

$quiet = isset($opts['quiet']);
$limit = isset($opts['limit']) && (int) $opts['limit'] > 0 ? (int) $opts['limit'] : null;

$app = Application::create($base);
$scanner = $app->container()->get(ScannerService::class);
$scanRepo = $app->container()->get(ScanRepository::class);

$rootId = null;
if (isset($opts['root']) && (string) $opts['root'] !== '') {
    $rawRoot = (string) $opts['root'];
    if (ctype_digit($rawRoot)) {
        $rootId = (int) $rawRoot;
    } else {
        $expanded = Platform::expandPath($rawRoot);
        if (!is_dir($expanded)) {
            fwrite(STDERR, "El directorio no existe: {$expanded}\n");
            exit(2);
        }
        $root = $scanRepo->addRoot($expanded, basename($expanded));
        $rootId = $root->id;
    }
}

try {
    if (!$quiet) {
        echo "Iniciando escaneo ({$type})…\n";
    }
    $job = $scanner->run(
        $type,
        $rootId,
        $limit,
        $quiet ? null : static function (array $c): void {
            printf(
                "\r  [%3d%%] encontrados: %d | procesados: %d | omitidos: %d | errores: %d   ",
                $c['progress_percent'],
                $c['files_found'],
                $c['files_processed'],
                $c['files_skipped'],
                $c['files_errored']
            );
        }
    );

    if (!$quiet) {
        echo "\n";
        printf(
            "Escaneo #%d (%s) finalizado en %.2f s:\n"
            . "  Archivos encontrados: %d\n"
            . "  Archivos procesados:  %d (nuevas: %d, actualizadas: %d)\n"
            . "  Archivos omitidos:    %d\n"
            . "  Errores / duplicados: %d\n"
            . "  Pistas ausentes:      %d\n",
            $job->id,
            $job->status,
            $job->executionMs / 1000,
            $job->filesFound,
            $job->filesProcessed,
            $job->tracksAdded,
            $job->tracksUpdated,
            $job->filesSkipped,
            $job->filesErrored,
            $job->tracksMissing
        );
    }
    exit(0);
} catch (\Throwable $e) {
    fwrite(STDERR, "\nError en el escaneo: " . $e->getMessage() . "\n");
    exit(1);
}
