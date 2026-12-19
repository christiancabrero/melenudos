<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\DatabaseException;
use App\Core\Database;

final class DatabaseTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->db->pdo()->exec('CREATE TABLE t (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(50) NOT NULL, n INT NULL, created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
    }

    public function testConnectionSettings(): void
    {
        $this->assertSame('+00:00', $this->db->fetchValue('SELECT @@session.time_zone'));
        $this->assertStringContainsString('STRICT_ALL_TABLES', (string) $this->db->fetchValue('SELECT @@session.sql_mode'));
        $this->assertSame('utf8mb4', $this->db->fetchValue('SELECT @@character_set_client'));
    }

    public function testCrudWithPreparedStatements(): void
    {
        $this->assertSame(1, $this->db->execute('INSERT INTO t (name, n) VALUES (?, ?)', ['Año Nuevo 🎸', 5]));
        $id = $this->db->lastInsertId();
        $this->assertGreaterThan(0, $id);

        $row = $this->db->fetchOne('SELECT name, n FROM t WHERE id = :id', ['id' => $id]);
        $this->assertSame('Año Nuevo 🎸', $row['name']);
        $this->assertSame(5, $row['n'], 'enteros nativos, sin emulación');

        $this->assertNull($this->db->fetchOne('SELECT * FROM t WHERE id = ?', [9999]));
        $this->assertSame(1, $this->db->fetchValue('SELECT COUNT(*) FROM t'));
        $this->assertCount(1, $this->db->fetchAll('SELECT * FROM t'));
    }

    public function testSqlInjectionPayloadIsStoredAsData(): void
    {
        $payload = "x'); DROP TABLE t; --";
        $this->db->execute('INSERT INTO t (name) VALUES (?)', [$payload]);
        $this->assertSame($payload, $this->db->fetchValue('SELECT name FROM t'));
        $this->assertSame(1, (int) $this->db->fetchValue('SELECT COUNT(*) FROM t'), 'la tabla sigue existiendo');
    }

    public function testStrictModeRejectsOverlongValues(): void
    {
        $this->expectException(\PDOException::class);
        $this->db->execute('INSERT INTO t (name) VALUES (?)', [str_repeat('a', 51)]);
    }

    public function testTransactionCommitAndRollback(): void
    {
        $this->db->transaction(fn(Database $db) => $db->execute('INSERT INTO t (name) VALUES (?)', ['ok']));
        try {
            $this->db->transaction(function (Database $db) {
                $db->execute('INSERT INTO t (name) VALUES (?)', ['perdido']);
                throw new \RuntimeException('fallo');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame(['ok'], array_column($this->db->fetchAll('SELECT name FROM t'), 'name'));
    }

    public function testFailedConnectionDoesNotLeakPassword(): void
    {
        $db = new Database(['host' => '127.0.0.1', 'port' => 3306, 'name' => 'melenudos_test', 'user' => 'nadie', 'pass' => 'SECRETO-123']);
        $this->assertFalse($db->ping());
        try {
            $db->pdo();
            $this->fail();
        } catch (DatabaseException $e) {
            $this->assertStringNotContainsString('SECRETO-123', $e->getMessage() . $e->getTraceAsString());
        }
    }
}
