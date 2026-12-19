<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Logger;
use Tests\TestCase;

final class LoggerTest extends TestCase
{
    private function read(string $dir): string
    {
        $files = glob($dir . '/*.log') ?: [];
        return $files ? (string) file_get_contents($files[0]) : '';
    }

    public function testWritesLineWithLevelRequestIdAndContext(): void
    {
        $dir = $this->tmpDir();
        $log = new Logger($dir, 'info');
        $log->setRequestId('abcd1234');
        $log->error("Línea 1\nLínea 2", ['ruta' => '/x']);
        $out = $this->read($dir);
        $this->assertMatchesRegularExpression('/^\[\d{4}-\d\d-\d\dT[\d:+]+\] ERROR \[abcd1234\] Línea 1 Línea 2 \{"ruta":"\/x"\}\n$/', $out);
    }

    public function testRespectsMinimumLevel(): void
    {
        $dir = $this->tmpDir();
        $log = new Logger($dir, 'warning');
        $log->info('no');
        $log->debug('no');
        $this->assertSame('', $this->read($dir));
        $log->warning('sí');
        $this->assertStringContainsString('WARNING', $this->read($dir));
    }

    public function testSerializesThrowableWithoutFullObject(): void
    {
        $dir = $this->tmpDir();
        $log = new Logger($dir);
        $log->error('fallo', ['exception' => new \RuntimeException('boom')]);
        $out = $this->read($dir);
        $this->assertStringContainsString('"class":"RuntimeException"', $out);
        $this->assertStringContainsString('"message":"boom"', $out);
    }

    public function testCreatesDirectory(): void
    {
        $dir = $this->tmpDir() . '/nuevo/sub';
        (new Logger($dir))->info('x');
        $this->assertDirectoryExists($dir);
    }
}
