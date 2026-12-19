<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;

/**
 * Comprobaciones de estado del sistema.
 *
 * Devuelve solo booleanos: no expone rutas, versiones ni mensajes internos.
 * `ok` = todo correcto · `degraded` = algo no crítico falla · `down` = sin base de datos.
 */
final class HealthService
{
    public function __construct(
        private readonly Database $db,
        private readonly Config $config,
        private readonly BinaryLocator $binaries,
    ) {
    }

    /** @return array{status:string,checks:array<string,bool>} */
    public function check(): array
    {
        $checks = [
            'database' => $this->db->ping(),
            'storage' => $this->storageWritable(),
            'library' => is_dir((string) $this->config->get('app.paths.library')),
            'ffmpeg' => $this->binaries->find('ffmpeg') !== null,
        ];

        $status = !$checks['database'] ? 'down'
            : (in_array(false, $checks, true) ? 'degraded' : 'ok');

        return ['status' => $status, 'checks' => $checks];
    }

    private function storageWritable(): bool
    {
        foreach (['logs', 'sessions', 'covers', 'transcodes'] as $sub) {
            $dir = $this->config->get('app.paths.storage') . DIRECTORY_SEPARATOR . $sub;
            if (!is_dir($dir) || !is_writable($dir)) {
                return false;
            }
        }
        return true;
    }
}
