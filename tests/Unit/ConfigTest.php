<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Config;
use Tests\TestCase;

final class ConfigTest extends TestCase
{
    public function testLoadsFilesAndSupportsDotNotation(): void
    {
        $dir = $this->tmpDir();
        file_put_contents($dir . '/app.php', "<?php return ['name' => 'X', 'paths' => ['base' => \$basePath]];");
        file_put_contents($dir . '/routes.php', "<?php return static function () {};");
        $cfg = new Config($dir, '/proyecto');

        $this->assertSame('X', $cfg->get('app.name'));
        $this->assertSame('/proyecto', $cfg->get('app.paths.base'), 'los ficheros reciben $basePath');
        $this->assertNull($cfg->get('app.nada'));
        $this->assertSame('def', $cfg->get('app.nada.mas', 'def'));
        $this->assertNull($cfg->get('routes'), 'routes.php no es configuración');
    }

    public function testSetCreatesNestedKeys(): void
    {
        $cfg = new Config($this->tmpDir(), '/p');
        $cfg->set('a.b.c', 5);
        $this->assertSame(5, $cfg->get('a.b.c'));
    }

    public function testBasePath(): void
    {
        $cfg = new Config($this->tmpDir(), '/p');
        $this->assertSame('/p', $cfg->basePath());
        $this->assertSame('/p/storage', $cfg->basePath('/storage'));
    }

    public function testFileMustReturnArray(): void
    {
        $dir = $this->tmpDir();
        file_put_contents($dir . '/mal.php', '<?php return 5;');
        $this->expectException(\RuntimeException::class);
        new Config($dir, '/p');
    }
}
