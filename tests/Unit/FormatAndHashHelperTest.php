<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Helpers\FormatHelper;
use App\Helpers\HashHelper;
use Tests\TestCase;

final class FormatAndHashHelperTest extends TestCase
{
    public function testPartialFileHashAndPathHash(): void
    {
        $dir = $this->tmpDir();
        $smallFile = $dir . '/small.bin';
        file_put_contents($smallFile, 'contenido-pequeno-123');

        $h1 = HashHelper::partialFileHash($smallFile);
        $this->assertSame(64, strlen($h1));
        $this->assertSame($h1, HashHelper::partialFileHash($smallFile));

        // Archivo grande (> 80 KB): el hash parcial lee cabecera (64 KB) + cola (16 KB) + tamaño
        $largeFileA = $dir . '/large-a.bin';
        $largeFileB = $dir . '/large-b.bin';
        $head = str_repeat('H', 65536);
        $midA = str_repeat('A', 50000);
        $midB = str_repeat('B', 50000);
        $tail = str_repeat('T', 16384);

        file_put_contents($largeFileA, $head . $midA . $tail);
        file_put_contents($largeFileB, $head . $midB . $tail);
        // Mismo tamaño, misma cabecera de 64 KB y misma cola de 16 KB → mismo hash parcial rápido
        $this->assertSame(HashHelper::partialFileHash($largeFileA), HashHelper::partialFileHash($largeFileB));

        // Si cambia un solo byte en la cola o el tamaño, el hash cambia
        file_put_contents($largeFileB, $head . $midB . $tail . 'X');
        $this->assertNotSame(HashHelper::partialFileHash($largeFileA), HashHelper::partialFileHash($largeFileB));

        $this->assertSame(64, strlen(HashHelper::pathHash('/Users/demo/Music/Sample Band/07. 霞色の旅路.mp3')));
    }

    public function testFormatHelperDurationsSizesAndAudioSpecs(): void
    {
        $this->assertSame('0:00', FormatHelper::duration(0));
        $this->assertSame('3:05', FormatHelper::duration(185.4));
        $this->assertSame('1:02:03', FormatHelper::duration(3723));

        $this->assertSame('0 s', FormatHelper::humanDuration(0));
        $this->assertSame('45 min', FormatHelper::humanDuration(2700));
        $this->assertSame('2 h 15 min', FormatHelper::humanDuration(8100));

        $this->assertSame('0 B', FormatHelper::fileSize(0));
        $this->assertSame('512 B', FormatHelper::fileSize(512));
        $this->assertSame('1,5 MB', FormatHelper::fileSize(1572864));

        $this->assertSame('320 kbps', FormatHelper::bitrate(320));
        $this->assertSame('—', FormatHelper::bitrate(null));
        $this->assertSame('44.1 kHz', FormatHelper::sampleRate(44100));
        $this->assertSame('96 kHz', FormatHelper::sampleRate(96000));
        $this->assertSame('24 bits', FormatHelper::bitDepth(24));
        $this->assertSame('Estéreo (2.0)', FormatHelper::channels(2));
        $this->assertSame('Mono (1.0)', FormatHelper::channels(1));
        $this->assertSame('Surround (5.1)', FormatHelper::channels(6));
    }

    public function testSlugAndSortNameHandleAccentsAndUnicode(): void
    {
        $this->assertSame('heavy-metal', FormatHelper::slug('Heavy Metal'));
        $this->assertSame('rock-espanol', FormatHelper::slug('Rock Español'));

        // Nombres exclusivamente en japonés producen un slug estable no vacío
        $jpSlug = FormatHelper::slug('霞色の旅路');
        $this->assertNotEmpty($jpSlug);
        $this->assertSame($jpSlug, FormatHelper::slug('霞色の旅路'));

        $this->assertSame('Beatles', FormatHelper::sortName('The Beatles'));
        $this->assertSame('Suaves', FormatHelper::sortName('Los Suaves'));
        $this->assertSame('Iron Maiden', FormatHelper::sortName('Iron Maiden'));
    }
}
