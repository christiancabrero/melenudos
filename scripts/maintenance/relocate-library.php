<?php

declare(strict_types=1);

/**
 * Script de mantenimiento para reubicar la ruta base de la biblioteca musical tras una migración.
 *
 * Ejemplo de uso:
 *   php scripts/maintenance/relocate-library.php /Users/user/Music /home/server/Music
 *   php scripts/maintenance/relocate-library.php --dry-run /Users/user/Music /media/music
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Este script solo puede ejecutarse desde la línea de comandos (CLI).\n");
    exit(1);
}

$base = dirname(__DIR__, 2);
require $base . '/vendor/autoload.php';

use App\Core\Application;
use App\Core\Database;
use App\Helpers\HashHelper;

$app = Application::create($base);
/** @var Database $db */
$db = $app->container()->get(Database::class);

$args = array_slice($argv, 1);
$isDryRun = false;
if (in_array('--dry-run', $args, true)) {
    $isDryRun = true;
    $args = array_values(array_filter($args, fn ($a) => $a !== '--dry-run'));
}

if (count($args) < 2) {
    echo "=== Reubicación de Biblioteca Musical (Melenudos) ===\n";
    echo "Uso: php scripts/maintenance/relocate-library.php [--dry-run] <antigua_ruta_base> <nueva_ruta_base>\n\n";
    echo "Ejemplo:\n";
    echo "  php scripts/maintenance/relocate-library.php /Users/user/Music /media/music\n";
    exit(1);
}

$oldBase = rtrim($args[0], '/');
$newBase = rtrim($args[1], '/');

echo "=== Reubicando rutas de Melenudos ===\n";
echo "  Ruta origen:  {$oldBase}\n";
echo "  Ruta destino: {$newBase}\n";
if ($isDryRun) {
    echo "  [MODO SIMULACIÓN - DRY RUN]\n";
}
echo "\n";

// 1. Reubicar library_roots
$roots = $db->fetchAll('SELECT id, path FROM library_roots');
$rootsUpdated = 0;
foreach ($roots as $r) {
    if (str_starts_with($r['path'], $oldBase)) {
        $newRootPath = $newBase . substr($r['path'], strlen($oldBase));
        echo "  [Raíz] {$r['path']} -> {$newRootPath}\n";
        if (!$isDryRun) {
            $db->execute('UPDATE library_roots SET path = ? WHERE id = ?', [$newRootPath, $r['id']]);
        }
        $rootsUpdated++;
    }
}

// 2. Reubicar pistas en tracks
$tracks = $db->fetchAll(
    'SELECT id, file_path FROM tracks WHERE file_path LIKE ?',
    [$oldBase . '/%']
);

$count = count($tracks);
echo "\nSe encontraron {$count} canciones para reubicar.\n";

if ($count > 0 && !$isDryRun) {
    $stmt = $db->pdo()->prepare('UPDATE tracks SET file_path = ?, file_path_hash = ?, is_missing = 0 WHERE id = ?');
    $db->pdo()->beginTransaction();

    $updated = 0;
    foreach ($tracks as $t) {
        $newPath = $newBase . substr($t['file_path'], strlen($oldBase));
        $newPathHash = HashHelper::pathHash($newPath);
        $stmt->execute([$newPath, $newPathHash, $t['id']]);
        $updated++;
        if ($updated % 1000 === 0) {
            echo "  Procesadas {$updated} / {$count} pistas...\n";
        }
    }

    $db->pdo()->commit();
    echo "✅ [OK] {$updated} pistas actualizadas con su nuevo hash de ruta.\n";
} elseif ($isDryRun) {
    echo "Simulación completada: se actualizarían {$count} pistas.\n";
}

echo "\nRecuerda actualizar LIBRARY_PATH en tu archivo .env con: {$newBase}\n\n";
