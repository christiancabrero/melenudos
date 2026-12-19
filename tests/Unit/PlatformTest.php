<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Platform;
use Tests\TestCase;

final class PlatformTest extends TestCase
{
    public function testHomeDirExistsAndDefaultLibraryIsMusicFolder(): void
    {
        $home = Platform::homeDir();
        $this->assertDirectoryExists($home);
        $this->assertSame($home . DIRECTORY_SEPARATOR . 'Music', Platform::defaultLibraryPath());
    }

    public function testExpandPath(): void
    {
        $home = Platform::homeDir();
        $this->assertSame($home . '/Music', Platform::expandPath('~/Music'));
        $this->assertSame($home, Platform::expandPath('~'));
        $this->assertSame('/srv/musica', Platform::expandPath('/srv/musica/'));
        $this->assertSame('/', Platform::expandPath('/'));
    }

    public function testHomeDirWorksWithoutEnvVariables(): void
    {
        // Simula PHP-FPM con clear_env=yes
        $saved = [getenv('HOME'), getenv('USERPROFILE')];
        putenv('HOME');
        putenv('USERPROFILE');
        try {
            $this->assertNotSame('', Platform::homeDir());
        } finally {
            foreach (['HOME', 'USERPROFILE'] as $i => $k) {
                if ($saved[$i] !== false) {
                    putenv("{$k}={$saved[$i]}");
                }
            }
        }
    }
}
