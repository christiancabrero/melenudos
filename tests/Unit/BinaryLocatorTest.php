<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Config;
use App\Services\BinaryLocator;
use Tests\TestCase;

final class BinaryLocatorTest extends TestCase
{
    private function config(array $binaries = []): Config
    {
        $cfg = new Config($this->tmpDir(), '/p');
        $cfg->set('app.binaries', $binaries);
        return $cfg;
    }

    private function fakeBin(string $dir, string $name, bool $exec = true): string
    {
        $p = $dir . '/' . $name;
        file_put_contents($p, "#!/bin/sh\n");
        chmod($p, $exec ? 0755 : 0644);
        return $p;
    }

    public function testFindsInSearchDirs(): void
    {
        $d1 = $this->tmpDir();
        $d2 = $this->tmpDir();
        $bin = $this->fakeBin($d2, 'ffmpeg');
        $loc = new BinaryLocator($this->config(), [$d1, $d2]);
        $this->assertSame($bin, $loc->find('ffmpeg'));
        $this->assertNull($loc->find('ffprobe'));
    }

    public function testIgnoresNonExecutable(): void
    {
        $d = $this->tmpDir();
        $this->fakeBin($d, 'ffmpeg', false);
        $this->assertNull((new BinaryLocator($this->config(), [$d]))->find('ffmpeg'));
    }

    public function testConfiguredPathWinsAndMustBeValid(): void
    {
        $d = $this->tmpDir();
        $custom = $this->fakeBin($d, 'mi-ffmpeg');
        $this->assertSame($custom, (new BinaryLocator($this->config(['ffmpeg' => $custom]), []))->find('ffmpeg'));
        $this->assertNull((new BinaryLocator($this->config(['ffmpeg' => '/no/existe']), [$d]))->find('ffmpeg'));
    }

    public function testRejectsUnsafeNames(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new BinaryLocator($this->config(), []))->find('../bin/sh');
    }
}
