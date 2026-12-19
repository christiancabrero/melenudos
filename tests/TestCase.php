<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Env;
use PHPUnit\Framework\TestCase as BaseTestCase;

/** Utilidades comunes de las pruebas. */
abstract class TestCase extends BaseTestCase
{
    /** @var list<string> directorios temporales a borrar al terminar */
    private array $tmpDirs = [];

    /** @var array<string,string> variables de entorno de la aplicación antes de cada prueba */
    private array $envSnapshot = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Cada prueba restaura el entorno: ninguna puede alterar la base de datos _test
        // ni las rutas que fijó tests/bootstrap.php para las demás.
        $this->envSnapshot = Env::dump();
    }

    protected function tmpDir(): string
    {
        $dir = sys_get_temp_dir() . '/melenudos-test-' . bin2hex(random_bytes(6));
        mkdir($dir, 0777, true);
        $this->tmpDirs[] = $dir;
        return $dir;
    }

    protected function tearDown(): void
    {
        Env::restore($this->envSnapshot);
        foreach ($this->tmpDirs as $dir) {
            $this->rmTree($dir);
        }
        $this->tmpDirs = [];
        parent::tearDown();
    }

    private function rmTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $f) {
            if ($f === '.' || $f === '..') {
                continue;
            }
            $p = $dir . '/' . $f;
            is_dir($p) && !is_link($p) ? $this->rmTree($p) : @unlink($p);
        }
        @rmdir($dir);
    }
}
