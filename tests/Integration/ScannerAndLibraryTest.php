<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Application;
use App\Core\Csrf;
use App\Core\Env;
use App\Core\MigrationRunner;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\ScanRepository;
use App\Repositories\TrackRepository;
use App\Services\ScannerService;

/**
 * Pruebas integrales de la Fase 3 (Módulos 2 y 3):
 * - Escáner musical recursivo (getID3 + FFprobe fallback, portadas, duplicados, archivos dañados)
 * - Escaneo incremental sin recalcular hashes ni duplicar pistas
 * - Reubicación/renombrado de archivos manteniendo el ID interno estable
 * - Verificación de integridad (`verify`)
 * - Rutas HTTP de Biblioteca (Visual Spotify + Técnica Cog), filtros, ordenación,
 *   inspector JSON de metadatos y persistencia de columnas personalizadas.
 */
final class ScannerAndLibraryTest extends IntegrationTestCase
{
    private string $storage;
    private string $musicDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dropAllTables();

        $runner = new MigrationRunner($this->db, dirname(__DIR__, 2) . '/database/migrations');
        $runner->migrate();

        $this->storage = $this->tmpDir();
        foreach (['logs', 'sessions', 'covers', 'avatars', 'transcodes'] as $d) {
            mkdir($this->storage . '/' . $d, 0775, true);
        }
        $this->musicDir = $this->tmpDir();

        Env::set('APP_ENV', 'testing');
        Env::set('STORAGE_PATH', $this->storage);
        Env::set('LIBRARY_PATH', $this->musicDir);
        Env::set('MAIL_TRANSPORT', 'memory');
    }

    private function createApp(): Application
    {
        return Application::create(dirname(__DIR__, 2), [
            'register_errors' => false,
            'session_native' => false,
        ]);
    }

    private function generateTestAudioLibrary(): void
    {
        $albumDir = $this->musicDir . '/Album/Unlucky Morpheus/2015 - Signs';
        $dupDir = $this->musicDir . '/Z_Duplicados';
        mkdir($albumDir, 0775, true);
        mkdir($dupDir, 0775, true);

        // Crear portada de carpeta cover.png (300x300)
        $im = imagecreatetruecolor(300, 300);
        $bg = imagecolorallocate($im, 30, 60, 120);
        imagefilledrectangle($im, 0, 0, 300, 300, $bg);
        imagepng($im, $albumDir . '/cover.png');
        unset($im);

        $ffmpeg = (string) Env::get('FFMPEG_BIN', '/opt/homebrew/bin/ffmpeg');
        if (!is_executable($ffmpeg)) {
            $ffmpeg = 'ffmpeg';
        }

        // Pista 1: FLAC lossless 44.1 kHz 16-bit con etiquetas Unicode/Japonés
        $flacPath = $albumDir . '/01. 霞色の旅路.flac';
        $cmdFlac = sprintf(
            '%s -y -v error -f lavfi -i "sine=frequency=440:sample_rate=44100:duration=2" '
            . '-c:a flac -sample_fmt s16 '
            . '-metadata title=%s -metadata artist=%s -metadata album=%s '
            . '-metadata album_artist=%s -metadata genre=%s -metadata date=2015 '
            . '-metadata track=1/8 -metadata disc=1 %s',
            escapeshellarg($ffmpeg),
            escapeshellarg('霞色の旅路'),
            escapeshellarg('Unlucky Morpheus'),
            escapeshellarg('Signs'),
            escapeshellarg('Unlucky Morpheus'),
            escapeshellarg('Power Metal; Symphonic Metal'),
            escapeshellarg($flacPath)
        );
        exec($cmdFlac);

        // Pista 2: MP3 192 kbps
        $mp3Path = $albumDir . '/02. Black Pentagram.mp3';
        $cmdMp3 = sprintf(
            '%s -y -v error -f lavfi -i "sine=frequency=523:sample_rate=44100:duration=3" '
            . '-c:a libmp3lame -b:a 192k '
            . '-metadata title=%s -metadata artist=%s -metadata album=%s '
            . '-metadata genre=%s -metadata date=2015 -metadata track=2 %s',
            escapeshellarg($ffmpeg),
            escapeshellarg('Black Pentagram'),
            escapeshellarg('Unlucky Morpheus'),
            escapeshellarg('Signs'),
            escapeshellarg('Power Metal'),
            escapeshellarg($mp3Path)
        );
        exec($cmdMp3);

        // Archivo duplicado exacto en otra subcarpeta
        copy($mp3Path, $dupDir . '/copia_exacta.mp3');

        // Archivo dañado / corrupto con extensión .mp3
        file_put_contents($dupDir . '/corrupto.mp3', 'ESTO_NO_ES_UN_ARCHIVO_MP3_VALIDO');
    }

    public function testScannerFullIncrementalMoveAndVerifyWorkflow(): void
    {
        $this->generateTestAudioLibrary();
        $app = $this->createApp();

        /** @var ScannerService $scanner */
        $scanner = $app->container()->get(ScannerService::class);
        /** @var TrackRepository $tracks */
        $tracks = $app->container()->get(TrackRepository::class);
        /** @var ScanRepository $scans */
        $scans = $app->container()->get(ScanRepository::class);

        // 1. Escaneo completo inicial
        $job1 = $scanner->run('full');
        $this->assertSame('completed', $job1->status);
        $this->assertSame(4, $job1->filesFound);
        $this->assertSame(2, $job1->tracksAdded, '2 pistas válidas indexadas');
        $this->assertSame(1, $job1->filesSkipped, '1 archivo duplicado omitido');
        $this->assertSame(1, $job1->filesErrored, '1 archivo corrupto con error');

        $errors = $scans->errorsForJob($job1->id);
        $errorTypes = array_column($errors, 'error_type');
        $this->assertContains('duplicate', $errorTypes);
        $this->assertContains('corrupted', $errorTypes);

        // Verificar metadatos extraídos y portada generada
        $summary = $tracks->summaryCounts();
        $this->assertSame(2, $summary['tracks']);
        $this->assertSame(1, $summary['albums']);
        $this->assertSame(1, $summary['artists']);
        $this->assertSame(2, $summary['genres'], 'Power Metal y Symphonic Metal');

        $flacTracks = $tracks->searchAndFilter(['format' => 'FLAC'])['items'];
        $this->assertCount(1, $flacTracks);
        $flac = $flacTracks[0];
        $this->assertSame('霞色の旅路', $flac->title);
        $this->assertSame('Unlucky Morpheus', $flac->artistName);
        $this->assertSame('Signs', $flac->albumTitle);
        $this->assertSame(2015, $flac->year);
        $this->assertSame(1, $flac->trackNumber);
        $this->assertSame(44100, $flac->sampleRate);
        $this->assertSame(16, $flac->bitDepth);
        $this->assertTrue($flac->isLossless);
        $this->assertNotNull($flac->coverPath);
        $this->assertFileExists($this->storage . '/covers/' . $flac->coverPath);

        // 2. Escaneo incremental sin cambios: omite archivos sin recalcular hashes
        unlink($this->musicDir . '/Z_Duplicados/copia_exacta.mp3');
        unlink($this->musicDir . '/Z_Duplicados/corrupto.mp3');

        $job2 = $scanner->run('incremental');
        $this->assertSame('completed', $job2->status);
        $this->assertSame(2, $job2->filesFound);
        $this->assertSame(2, $job2->filesSkipped);
        $this->assertSame(0, $job2->filesProcessed);

        // 3. Mover/renombrar un archivo conserva su ID interno estable sin duplicar la canción
        $originalId = $flac->id;
        $movedPath = $this->musicDir . '/Album/Unlucky Morpheus/2015 - Signs/01-renamed.flac';
        rename($flac->filePath, $movedPath);

        $job3 = $scanner->run('incremental');
        $this->assertSame(1, $job3->tracksUpdated);
        $this->assertSame(0, $job3->tracksAdded);
        $this->assertSame(2, $tracks->summaryCounts()['tracks']);

        $reloaded = $tracks->findById($originalId);
        $this->assertNotNull($reloaded);
        $this->assertSame($movedPath, $reloaded->filePath);
        $this->assertFalse($reloaded->isMissing);

        // 4. Eliminar archivo y ejecutar modo verify marca is_missing = 1
        unlink($movedPath);
        $job4 = $scanner->run('verify');
        $this->assertSame('completed', $job4->status);
        $this->assertTrue($tracks->findById($originalId)?->isMissing);
        $this->assertSame(1, $tracks->summaryCounts()['tracks']);
    }

    public function testLibraryHttpEndpointsFiltersSortingAndCustomColumns(): void
    {
        $this->generateTestAudioLibrary();
        $app = $this->createApp();

        // Crear cuenta administradora inicial
        $token = $app->container()->get(Csrf::class)->token();
        $app->handle(new Request('POST', '/instalacion', [], [
            Csrf::FIELD => $token,
            'site_name' => 'Melenudos',
            'username' => 'admin_test',
            'display_name' => 'Admin Test',
            'email' => 'admin@example.test',
            'password' => 'SuperSegura2026!',
            'password_confirm' => 'SuperSegura2026!',
        ]));

        // Ejecutar escaneo síncrono desde el controlador de administración
        $token = $app->container()->get(Csrf::class)->token();
        $scanResp = $app->handle(new Request('POST', '/admin/escaner/iniciar', [], [
            Csrf::FIELD => $token,
            'scan_type' => 'full',
            'sync' => '1',
        ]));
        $this->assertSame(302, $scanResp->status());

        // Vista visual (/biblioteca?view=visual) y vista técnica (/biblioteca?view=technical)
        $visual = $app->handle(new Request('GET', '/biblioteca', ['view' => 'visual']));
        $this->assertSame(200, $visual->status());
        $this->assertStringContainsString('Unlucky Morpheus', $visual->body());
        $this->assertStringContainsString('Signs', $visual->body());

        $tech = $app->handle(new Request('GET', '/biblioteca', ['view' => 'technical']));
        $this->assertSame(200, $tech->status());
        $this->assertStringContainsString('id="cog-tech-table"', $tech->body());
        $this->assertStringContainsString('霞色の旅路', $tech->body());

        // Verificar que el filtrado por género funciona en vista visual y técnica
        $visualGenre = $app->handle(new Request('GET', '/biblioteca', ['view' => 'visual', 'genre' => 'symphonic-metal']));
        $this->assertSame(200, $visualGenre->status());
        $this->assertStringContainsString('霞色の旅路', $visualGenre->body());
        $this->assertStringNotContainsString('Black Pentagram', $visualGenre->body());

        $techGenre = $app->handle(new Request('GET', '/biblioteca', ['view' => 'technical', 'genre' => 'symphonic-metal']));
        $this->assertSame(200, $techGenre->status());
        $this->assertStringContainsString('霞色の旅路', $techGenre->body());
        $this->assertStringNotContainsString('Black Pentagram', $techGenre->body());

        // Filtrado técnico en /canciones
        $losslessOnly = $app->handle(new Request('GET', '/canciones', [
            'lossless' => '1',
            'sort' => 'bitrate',
            'dir' => 'desc',
        ]));
        $this->assertSame(200, $losslessOnly->status());
        $this->assertStringContainsString('霞色の旅路', $losslessOnly->body());
        $this->assertStringNotContainsString('Black Pentagram', $losslessOnly->body());

        // Ficha de álbum, artista y géneros
        /** @var TrackRepository $trackRepo */
        $trackRepo = $app->container()->get(TrackRepository::class);
        $firstTrack = $trackRepo->searchAndFilter()['items'][0];

        $albumPage = $app->handle(new Request('GET', '/albumes/' . $firstTrack->albumId));
        $this->assertSame(200, $albumPage->status());
        $this->assertStringContainsString('Signs', $albumPage->body());

        $artistPage = $app->handle(new Request('GET', '/artistas/' . $firstTrack->artistId));
        $this->assertSame(200, $artistPage->status());
        $this->assertStringContainsString('Unlucky Morpheus', $artistPage->body());

        $genresPage = $app->handle(new Request('GET', '/generos'));
        $this->assertSame(200, $genresPage->status());
        $this->assertStringContainsString('Power Metal', $genresPage->body());

        // Entrega de portada normalizada (/portadas/{file})
        $coverUri = $firstTrack->coverUrl();
        $this->assertNotEmpty($coverUri);
        $coverResp = $app->handle(new Request('GET', $coverUri));
        $this->assertSame(200, $coverResp->status());
        $this->assertSame('image/jpeg', $coverResp->getHeader('Content-Type'));

        // Inspector JSON de metadatos (/api/canciones/{id})
        $jsonResp = $app->handle(new Request('GET', '/api/canciones/' . $firstTrack->id));
        $this->assertSame(200, $jsonResp->status());
        $payload = json_decode($jsonResp->body(), true);
        $this->assertSame($firstTrack->id, $payload['track']['id']);
        $this->assertArrayHasKey('sample_rate_formatted', $payload['track']);

        // Guardar columnas personalizadas (POST /api/preferencias/columnas)
        $colResp = $app->handle(new Request('POST', '/api/preferencias/columnas', [], [
            Csrf::FIELD => $app->container()->get(Csrf::class)->token(),
            'columns' => ['title', 'artist', 'codec', 'sample_rate', 'bit_depth', 'file_size'],
        ]));
        $this->assertSame(200, $colResp->status());
        $colData = json_decode($colResp->body(), true);
        $this->assertContains('file_size', $colData['columns']);

        // Estado JSON del escáner (/api/escaner/estado)
        $statusResp = $app->handle(new Request('GET', '/api/escaner/estado'));
        $this->assertSame(200, $statusResp->status());
        $statusData = json_decode($statusResp->body(), true);
        $this->assertFalse($statusData['is_running']);
        $this->assertSame(2, $statusData['summary']['tracks']);

        // Verificación de ordenación técnica por favorito y valoración
        $techFav = $app->handle(new Request('GET', '/biblioteca', ['view' => 'technical', 'sort' => 'favorite', 'dir' => 'desc']));
        $this->assertSame(200, $techFav->status());
        $this->assertStringContainsString('data-col="favorite"', $techFav->body());

        $techRating = $app->handle(new Request('GET', '/biblioteca', ['view' => 'technical', 'sort' => 'rating', 'dir' => 'desc']));
        $this->assertSame(200, $techRating->status());
        $this->assertStringContainsString('data-col="rating"', $techRating->body());

        // Verificación de filtros de directorio en explorer (formato y género)
        $dirExplorer = $trackRepo->directoryExplorer('', '', '', ['format' => 'FLAC']);
        $this->assertNotEmpty($dirExplorer['level1']);
        $this->assertCount(1, $dirExplorer['tracks']);

        // Verificación de cálculo isOnlyFlac en ArtistRepository
        /** @var \App\Repositories\ArtistRepository $artistRepo */
        $artistRepo = $app->container()->get(\App\Repositories\ArtistRepository::class);
        $artistObj = $artistRepo->findById($firstTrack->artistId);
        $this->assertNotNull($artistObj);
        $this->assertIsBool($artistObj->isOnlyFlac);
    }
}
