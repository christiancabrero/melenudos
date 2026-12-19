<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Config;
use App\Core\Database;
use Tests\TestCase;

/** Base de las pruebas con MariaDB real (base `<DB_NAME>_test`). */
abstract class IntegrationTestCase extends TestCase
{
    protected Database $db;

    /** Solo se borran tablas si se ha comprobado que la conexión apunta a la base `_test`. */
    private bool $verifiedTestDatabase = false;

    protected function setUp(): void
    {
        parent::setUp();
        $cfg = new Config(dirname(__DIR__, 2) . '/config', dirname(__DIR__, 2));
        $db = new Database($cfg->get('database'));
        if (!$db->ping()) {
            $this->markTestSkipped('MariaDB de pruebas no disponible (¿scripts/install/04-database.sh?).');
        }
        // GUARDA DE SEGURIDAD: jamás operar sobre una base que no sea la de pruebas.
        $name = (string) $db->fetchValue('SELECT DATABASE()');
        if (!str_ends_with($name, '_test')) {
            $this->fail("ABORTADO: las pruebas apuntan a la base '{$name}', no a una base _test.");
        }
        $this->verifiedTestDatabase = true;
        $this->db = $db;
    }

    /** Elimina todas las tablas de la base de pruebas. */
    protected function dropAllTables(): void
    {
        $pdo = $this->db->pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($this->db->fetchAll('SHOW TABLES') as $row) {
            $pdo->exec('DROP TABLE IF EXISTS `' . str_replace('`', '``', (string) array_values($row)[0]) . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    protected function tearDown(): void
    {
        if ($this->verifiedTestDatabase) {
            $this->dropAllTables();
        }
        parent::tearDown();
    }
}
