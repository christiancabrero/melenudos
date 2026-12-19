<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\MigrationException;
use App\Core\MigrationRunner;

final class MigrationRunnerTest extends IntegrationTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = $this->tmpDir();
    }

    private function write(string $name, string $sql): void
    {
        file_put_contents($this->dir . '/' . $name, $sql);
    }

    private function runner(): MigrationRunner
    {
        return new MigrationRunner($this->db, $this->dir);
    }

    public function testAppliesPendingInOrderAndIsIdempotent(): void
    {
        $this->write('0002_add_col.sql', "ALTER TABLE a ADD COLUMN y INT NULL;");
        $this->write('0001_create_a.sql', "CREATE TABLE a (x INT);\nINSERT INTO a (x) VALUES (1); -- comentario ; con punto y coma\n");

        $this->assertSame(['0001', '0002'], $this->runner()->migrate());
        $this->assertSame([], $this->runner()->migrate(), 'segunda ejecución: nada pendiente');
        $this->assertSame(1, (int) $this->db->fetchValue('SELECT COUNT(*) FROM a'));
        $this->assertSame(['applied', 'applied'], array_column($this->runner()->status(), 'state'));
    }

    public function testNewMigrationsRunAfterPreviousOnes(): void
    {
        $this->write('0001_a.sql', 'CREATE TABLE a (x INT);');
        $this->runner()->migrate();
        $this->write('0002_b.sql', 'CREATE TABLE b (x INT);');
        $this->assertSame(['pending'], [$this->runner()->status()[1]['state']]);
        $this->assertSame(['0002'], $this->runner()->migrate());
    }

    public function testModifiedAppliedMigrationIsRejected(): void
    {
        $this->write('0001_a.sql', 'CREATE TABLE a (x INT);');
        $this->runner()->migrate();
        $this->write('0001_a.sql', 'CREATE TABLE a (x INT, z INT);');
        $this->assertSame('modified', $this->runner()->status()[0]['state']);

        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('ha cambiado');
        $this->runner()->migrate();
    }

    public function testMissingFileIsDetected(): void
    {
        $this->write('0001_a.sql', 'CREATE TABLE a (x INT);');
        $this->runner()->migrate();
        unlink($this->dir . '/0001_a.sql');
        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('Falta el fichero');
        $this->runner()->migrate();
    }

    public function testFailureStopsAndIsNotRecorded(): void
    {
        $this->write('0001_ok.sql', 'CREATE TABLE a (x INT);');
        $this->write('0002_mal.sql', "CREATE TABLE b (x INT);\nINSERT INTO tabla_inexistente VALUES (1);");
        $this->write('0003_nunca.sql', 'CREATE TABLE c (x INT);');
        try {
            $this->runner()->migrate();
            $this->fail('debía fallar');
        } catch (MigrationException $e) {
            $this->assertStringContainsString('0002', $e->getMessage());
            $this->assertStringContainsString('#2', $e->getMessage());
        }
        $states = array_column($this->runner()->status(), 'state', 'version');
        $this->assertSame(['0001' => 'applied', '0002' => 'pending', '0003' => 'pending'], $states);
        $this->assertSame([], $this->db->fetchAll("SHOW TABLES LIKE 'c'"));
    }

    public function testInvalidAndDuplicateNames(): void
    {
        $this->write('abc.sql', 'SELECT 1;');
        try {
            $this->runner()->status();
            $this->fail();
        } catch (MigrationException $e) {
            $this->assertStringContainsString('NNNN_descripcion.sql', $e->getMessage());
        }
    }

    public function testRealProjectMigrationsApplyCleanly(): void
    {
        $runner = new MigrationRunner($this->db, dirname(__DIR__, 2) . '/database/migrations');
        $applied = $runner->migrate();
        $this->assertContains('0001', $applied);
        $this->assertSame([], $runner->migrate());
        $this->assertSame('utf8mb4_unicode_ci', $this->db->fetchValue(
            "SELECT TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'settings'"
        ));
    }
}
