<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Migraciones SQL versionadas (solo «hacia delante»).
 *
 * - Ficheros `database/migrations/NNNN_descripcion.sql` (NNNN = 4 dígitos; orden numérico).
 * - Se registran en `schema_migrations` con el checksum SHA-256 del fichero.
 * - Una migración ya aplicada NO se puede editar (el checksum cambiaría): se crea una nueva.
 * - Un bloqueo `GET_LOCK` evita que dos procesos migren a la vez.
 * - El DDL de MariaDB hace commit implícito: no hay rollback automático. Por eso cada
 *   migración debe ser pequeña y usar `IF NOT EXISTS` donde sea posible.
 */
final class MigrationRunner
{
    private const LOCK = 'melenudos_migrations';

    public function __construct(
        private readonly Database $db,
        private readonly string $dir,
    ) {
    }

    private function effectiveDir(): string
    {
        if ($this->db->isSqlite()) {
            $sqliteDir = rtrim($this->dir, '/\\') . '_sqlite';
            if (is_dir($sqliteDir)) {
                return $sqliteDir;
            }
        }
        return $this->dir;
    }

    /**
     * Estado de cada migración.
     *
     * @return list<array{version:string,name:string,state:string}> state: applied|pending|modified|missing
     */
    public function status(): array
    {
        $this->ensureTable();
        $files = $this->files();
        $applied = $this->applied();
        $out = [];

        foreach ($files as $version => $f) {
            $state = !isset($applied[$version]) ? 'pending'
                : (hash_equals($applied[$version]['checksum'], $f['checksum']) ? 'applied' : 'modified');
            $out[$version] = ['version' => $version, 'name' => $f['name'], 'state' => $state];
        }
        foreach ($applied as $version => $a) {
            if (!isset($files[$version])) {
                $out[$version] = ['version' => $version, 'name' => $a['name'], 'state' => 'missing'];
            }
        }
        ksort($out);
        return array_values($out);
    }

    /**
     * Aplica las migraciones pendientes en orden.
     *
     * @return list<string> versiones aplicadas
     * @throws MigrationException si hay migraciones modificadas/ausentes o una sentencia falla
     */
    public function migrate(): array
    {
        $this->ensureTable();
        $useMysqlLock = !$this->db->isSqlite();
        if ($useMysqlLock && (int) $this->db->fetchValue('SELECT GET_LOCK(?, 10)', [self::LOCK]) !== 1) {
            throw new MigrationException('No se pudo obtener el bloqueo de migraciones (¿otro proceso migrando?).');
        }
        try {
            $status = $this->status();
            foreach ($status as $s) {
                if ($s['state'] === 'modified') {
                    throw new MigrationException("La migración {$s['version']} ({$s['name']}) ya estaba aplicada y su fichero ha cambiado. Crea una migración nueva en lugar de editarla.");
                }
                if ($s['state'] === 'missing') {
                    throw new MigrationException("Falta el fichero de la migración ya aplicada {$s['version']} ({$s['name']}).");
                }
            }
            $files = $this->files();
            $done = [];
            foreach ($status as $s) {
                if ($s['state'] !== 'pending') {
                    continue;
                }
                $this->apply($s['version'], $files[$s['version']]);
                $done[] = $s['version'];
            }
            return $done;
        } finally {
            if ($useMysqlLock) {
                $this->db->run('SELECT RELEASE_LOCK(?)', [self::LOCK]);
            }
        }
    }

    /** @param array{name:string,path:string,checksum:string} $file */
    private function apply(string $version, array $file): void
    {
        $sql = (string) file_get_contents($file['path']);
        $start = hrtime(true);
        foreach (SqlStatementSplitter::split($sql) as $n => $stmt) {
            try {
                $this->db->pdo()->exec($stmt);
            } catch (\PDOException $e) {
                throw new MigrationException(
                    sprintf('Fallo en la migración %s (%s), sentencia #%d: %s', $version, $file['name'], $n + 1, $e->getMessage()),
                    0,
                    $e
                );
            }
        }
        $ms = (int) ((hrtime(true) - $start) / 1_000_000);
        $this->db->execute(
            'INSERT INTO schema_migrations (version, name, checksum, execution_ms) VALUES (?, ?, ?, ?)',
            [$version, $file['name'], $file['checksum'], $ms]
        );
    }

    private function ensureTable(): void
    {
        if ($this->db->isSqlite()) {
            $this->db->pdo()->exec(
                "CREATE TABLE IF NOT EXISTS schema_migrations (
                    version      TEXT    NOT NULL PRIMARY KEY,
                    name         TEXT    NOT NULL,
                    checksum     TEXT    NOT NULL,
                    execution_ms INTEGER NOT NULL DEFAULT 0,
                    applied_at   TEXT    NOT NULL DEFAULT (datetime('now'))
                )"
            );
            return;
        }
        $this->db->pdo()->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                version      VARCHAR(10)  NOT NULL,
                name         VARCHAR(190) NOT NULL,
                checksum     CHAR(64)     NOT NULL,
                execution_ms INT UNSIGNED NOT NULL DEFAULT 0,
                applied_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (version)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    /** @return array<string,array{name:string,checksum:string}> */
    private function applied(): array
    {
        $out = [];
        foreach ($this->db->fetchAll('SELECT version, name, checksum FROM schema_migrations ORDER BY version') as $r) {
            $out[(string) $r['version']] = ['name' => (string) $r['name'], 'checksum' => (string) $r['checksum']];
        }
        return $out;
    }

    /** @return array<string,array{name:string,path:string,checksum:string}> */
    private function files(): array
    {
        $out = [];
        $dir = $this->effectiveDir();
        foreach (glob(rtrim($dir, '/\\') . '/*.sql') ?: [] as $path) {
            if (!preg_match('/^(\d{4})_([a-z0-9_]+)\.sql$/', basename($path), $m)) {
                throw new MigrationException('Nombre de migración no válido (usa NNNN_descripcion.sql): ' . basename($path));
            }
            if (isset($out[$m[1]])) {
                throw new MigrationException("Versión de migración duplicada: {$m[1]}");
            }
            $out[$m[1]] = [
                'name' => $m[2],
                'path' => $path,
                'checksum' => hash_file('sha256', $path) ?: '',
            ];
        }
        ksort($out);
        return $out;
    }
}
