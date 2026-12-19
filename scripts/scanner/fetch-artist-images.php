<?php

declare(strict_types=1);

/**
 * Descarga opcional en segundo plano de imágenes públicas de artistas (Deezer API)
 * y recálculo de la cadena de respaldo de portadas de álbumes (`fallback_cover_path`).
 *
 * Uso:
 *   php scripts/scanner/fetch-artist-images.php [--limit=100] [--refresh-only]
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$base = dirname(__DIR__, 2);
require $base . '/vendor/autoload.php';

use App\Core\Application;
use App\Core\Database;
use App\Repositories\ArtistRepository;
use App\Services\CoverService;

$app = Application::create($base);
$c = $app->container();
/** @var Database $db */
$db = $c->get(Database::class);
/** @var ArtistRepository $artists */
$artists = $c->get(ArtistRepository::class);
/** @var CoverService $covers */
$covers = $c->get(CoverService::class);

$opts = getopt('', ['limit::', 'refresh-only']);
$limit = isset($opts['limit']) ? max(1, (int) $opts['limit']) : 150;
$refreshOnly = array_key_exists('refresh-only', $opts);

$artists->refreshCounts();

if ($refreshOnly) {
    $withCover = (int) $db->fetchValue(
        "SELECT COUNT(*) FROM artists WHERE (image_path IS NOT NULL AND image_path != '') OR (fallback_cover_path IS NOT NULL AND fallback_cover_path != '')"
    );
    $total = (int) $db->fetchValue('SELECT COUNT(*) FROM artists');
    echo "Cadena de respaldo recalculada: {$withCover}/{$total} artistas tienen imagen de portada.\n";
    exit(0);
}

$rows = $db->fetchAll(
    "SELECT id, name FROM artists WHERE (image_path IS NULL OR image_path = '') AND track_count > 0 ORDER BY track_count DESC, album_count DESC LIMIT ?",
    [$limit]
);

$downloaded = 0;
foreach ($rows as $r) {
    $id = (int) $r['id'];
    $name = (string) $r['name'];
    $saved = $covers->fetchPublicArtistImage($name);
    if ($saved !== null) {
        $artists->setImagePath($id, $saved);
        $downloaded++;
    }
    usleep(120_000);
}

echo "Imágenes públicas descargadas localmente: {$downloaded} de " . count($rows) . " artistas consultados.\n";
