<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use PDOStatement;

/**
 * Acceso a base de datos mediante PDO (sin ORM).
 * Soporta MariaDB/MySQL (`driver = mysql`, por defecto en servidores Unix/Linux)
 * y SQLite embebido (`driver = sqlite`, por defecto en la app nativa de escritorio).
 *
 * - Conexión perezosa: no se abre hasta la primera consulta.
 * - Siempre consultas preparadas, sentencias nativas (sin emulación) y excepciones.
 * - Sesión de BD fijada en UTC (ADR 0003), utf8mb4 y modo SQL estricto.
 * - Los repositorios son los únicos que deberían construir SQL.
 */
class Database
{
    private ?PDO $pdo = null;

    /**
     * @param array{driver?:string,sqlite_path?:string,host?:string,port?:int,name?:string,user?:string,pass?:string,charset?:string,socket?:string} $config
     */
    public function __construct(private readonly array $config)
    {
    }

    public function driver(): string
    {
        $d = strtolower((string) ($this->config['driver'] ?? 'mysql'));
        return $d === 'sqlite' ? 'sqlite' : 'mysql';
    }

    public function isSqlite(): bool
    {
        return $this->driver() === 'sqlite';
    }

    public function insertIgnoreVerb(): string
    {
        return $this->isSqlite() ? 'INSERT OR IGNORE' : 'INSERT IGNORE';
    }

    /**
     * Genera la cláusula UPSERT compatible con MariaDB (`ON DUPLICATE KEY UPDATE`)
     * y SQLite (`ON CONFLICT(...) DO UPDATE SET ...`), convirtiendo `VALUES(col)` a `excluded.col`.
     */
    public function onConflictUpdate(string $conflictColumns, string $mysqlUpdateExpr): string
    {
        if (!$this->isSqlite()) {
            return 'ON DUPLICATE KEY UPDATE ' . $mysqlUpdateExpr;
        }
        $sqliteExpr = preg_replace('/\bVALUES\s*\(\s*([a-zA-Z0-9_]+)\s*\)/i', 'excluded.$1', $mysqlUpdateExpr) ?? $mysqlUpdateExpr;
        return "ON CONFLICT({$conflictColumns}) DO UPDATE SET {$sqliteExpr}";
    }

    public function hasTable(string $table): bool
    {
        try {
            if ($this->isSqlite()) {
                $res = $this->fetchValue(
                    "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = ?",
                    [$table]
                );
                return ((int) $res) > 0;
            }
            $res = $this->fetchValue(
                'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
                [$table]
            );
            return ((int) $res) > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    public function pdo(): PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }
        $c = $this->config;

        if ($this->isSqlite()) {
            $path = (string) ($c['sqlite_path'] ?? ':memory:');
            if ($path !== ':memory:') {
                $dir = dirname($path);
                if ($dir !== '' && !is_dir($dir)) {
                    @mkdir($dir, 0750, true);
                }
            }
            try {
                $options = [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::ATTR_STRINGIFY_FETCHES => false,
                ];
                $pdo = class_exists(\Pdo\Sqlite::class)
                    ? new \Pdo\Sqlite('sqlite:' . $path, null, null, $options)
                    : new PDO('sqlite:' . $path, null, null, $options);
            } catch (PDOException $e) {
                throw new DatabaseException('No se pudo abrir la base de datos SQLite: ' . $e->getMessage(), 0, null);
            }
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA journal_mode = WAL');
            $pdo->exec('PRAGMA synchronous = NORMAL');
            $pdo->exec('PRAGMA busy_timeout = 5000');
            $this->registerSqliteFunctions($pdo);
            return $this->pdo = $pdo;
        }

        $charset = $c['charset'] ?? 'utf8mb4';
        $dsn = !empty($c['socket'])
            ? sprintf('mysql:unix_socket=%s;dbname=%s;charset=%s', $c['socket'], $c['name'] ?? '', $charset)
            : sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $c['host'] ?? '127.0.0.1', $c['port'] ?? 3306, $c['name'] ?? '', $charset);

        try {
            $pdo = new PDO($dsn, (string) ($c['user'] ?? ''), (string) ($c['pass'] ?? ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ]);
        } catch (PDOException $e) {
            // Se relanza sin la contraseña que pueda venir en el mensaje/traza.
            throw new DatabaseException('No se pudo conectar con la base de datos: ' . $e->getMessage(), 0, null);
        }
        $pdo->exec(
            "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+00:00', "
            . "sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'"
        );
        return $this->pdo = $pdo;
    }

    private function registerSqliteFunctions(PDO $pdo): void
    {
        $register = static function (string $name, callable $cb, int $numArgs = -1) use ($pdo): void {
            if ($pdo instanceof \Pdo\Sqlite) {
                $pdo->createFunction($name, $cb, $numArgs);
            } elseif (method_exists($pdo, 'sqliteCreateFunction')) {
                $pdo->sqliteCreateFunction($name, $cb, $numArgs);
            }
        };
        $register('UTC_TIMESTAMP', static fn(): string => gmdate('Y-m-d H:i:s'), 0);
        $register('NOW', static fn(): string => gmdate('Y-m-d H:i:s'), 0);
        $register('CURDATE', static fn(): string => gmdate('Y-m-d'), 0);
        $register('LEAST', static function (mixed ...$args): mixed {
            $filtered = array_filter($args, static fn($v) => $v !== null);
            return $filtered === [] ? null : min($filtered);
        });
        $register('GREATEST', static function (mixed ...$args): mixed {
            $filtered = array_filter($args, static fn($v) => $v !== null);
            return $filtered === [] ? null : max($filtered);
        });
        $register('IF', static fn(mixed $cond, mixed $a, mixed $b): mixed => $cond ? $a : $b, 3);
        $register('DATE_FORMAT', static function (?string $dt, ?string $fmt): ?string {
            if ($dt === null || $fmt === null) {
                return null;
            }
            $ts = strtotime($dt . ' UTC');
            if ($ts === false) {
                return null;
            }
            $phpFmt = str_replace(['%Y', '%m', '%d', '%H', '%i', '%s'], ['Y', 'm', 'd', 'H', 'i', 's'], $fmt);
            return gmdate($phpFmt, $ts);
        }, 2);
    }

    /**
     * Ejecuta una sentencia preparada.
     *
     * @param array<int|string,mixed> $params posicionales (`?`) o con nombre (`:nombre`)
     */
    public function run(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /**
     * @param array<int|string,mixed> $params
     * @return list<array<string,mixed>>
     */
    public function fetchAll(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    /**
     * @param array<int|string,mixed> $params
     * @return array<string,mixed>|null
     */
    public function fetchOne(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /** @param array<int|string,mixed> $params */
    public function fetchValue(string $sql, array $params = []): mixed
    {
        $v = $this->run($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    /**
     * Ejecuta INSERT/UPDATE/DELETE y devuelve las filas afectadas.
     *
     * @param array<int|string,mixed> $params
     */
    public function execute(string $sql, array $params = []): int
    {
        return $this->run($sql, $params)->rowCount();
    }

    public function lastInsertId(): int
    {
        return (int) $this->pdo()->lastInsertId();
    }

    /**
     * Ejecuta `$fn` dentro de una transacción (commit si termina, rollback si lanza).
     * Atención: el DDL (CREATE/ALTER) hace commit implícito en MariaDB.
     *
     * @template T
     * @param callable(self):T $fn
     * @return T
     */
    public function transaction(callable $fn): mixed
    {
        $pdo = $this->pdo();
        $pdo->beginTransaction();
        try {
            $result = $fn($this);
            $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Comprueba que la base de datos responde. */
    public function ping(): bool
    {
        try {
            return (int) $this->fetchValue('SELECT 1') === 1;
        } catch (\Throwable) {
            return false;
        }
    }
}
