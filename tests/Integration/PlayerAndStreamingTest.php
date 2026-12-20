<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Application;
use App\Core\Csrf;
use App\Core\Env;
use App\Core\MigrationRunner;
use App\Core\Request;
use App\Repositories\AlbumRepository;
use App\Repositories\ArtistRepository;
use App\Repositories\PlaybackRepository;
use App\Repositories\TrackRepository;
use App\Services\ScannerService;

/**
 * Pruebas integrales de Mejoras Pre-Fase 4 y Fase 4 (Módulos 4 y 5):
 * - Preferencias personales: font_scale, accent_color, pagination_mode y 4 vistas
 * - Logotipo personalizado del proyecto desde administración y fallback al icono de guitarra
 * - Cadena de fallback de imagen de artista (foto local/API > álbum más popular > más antiguo > alfabético > iniciales)
 * - Explorador de directorios en árbol (Visual directorio y Técnica directorio)
 * - Filtrado multi-álbum en la vista de artista
 * - Resolución de colas (pistas, álbumes, artistas, carpetas), sesiones independientes por dispositivo e historial
 * - Streaming HTTP 200 OK y 206 Partial Content (Range) y transcodificación FFmpeg bajo demanda con caché.
 */
final class PlayerAndStreamingTest extends IntegrationTestCase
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
        foreach (['logs', 'sessions', 'covers', 'covers/artists', 'avatars', 'transcodes'] as $d) {
            mkdir($this->storage . '/' . $d, 0775, true);
        }
        $this->musicDir = $this->tmpDir();

        Env::set('APP_ENV', 'testing');
        Env::set('STORAGE_PATH', $this->storage);
        Env::set('LIBRARY_PATH', $this->musicDir);
        Env::set('MAIL_TRANSPORT', 'memory');
        Env::set('STREAM_ACCEL_REDIRECT', 'false');
    }

    private function createApp(): Application
    {
        return Application::create(dirname(__DIR__, 2), [
            'register_errors' => false,
            'session_native' => false,
        ]);
    }

    private function seedMusicLibrary(): void
    {
        $ffmpeg = (string) Env::get('FFMPEG_BIN', '/opt/homebrew/bin/ffmpeg');
        if (!is_executable($ffmpeg)) {
            $ffmpeg = 'ffmpeg';
        }

        // Artista con dos álbumes en años distintos (1998 y 2020) para verificar fallback de imagen y filtro multi-álbum
        $album1998 = $this->musicDir . '/Metal/Stratovarius/1998 - Destiny';
        $album2020 = $this->musicDir . '/Metal/Stratovarius/2020 - Survive';
        mkdir($album1998, 0775, true);
        mkdir($album2020, 0775, true);

        // Portadas distintas para ambos álbumes
        $im1 = imagecreatetruecolor(240, 240);
        imagefilledrectangle($im1, 0, 0, 240, 240, imagecolorallocate($im1, 180, 40, 40));
        imagepng($im1, $album1998 . '/cover.png');
        unset($im1);

        $im2 = imagecreatetruecolor(240, 240);
        imagefilledrectangle($im2, 0, 0, 240, 240, imagecolorallocate($im2, 40, 140, 90));
        imagepng($im2, $album2020 . '/cover.png');
        unset($im2);

        // Pista FLAC en álbum 1998
        $flacPath = $album1998 . '/01. S.O.S.flac';
        exec(sprintf(
            '%s -y -v error -f lavfi -i "sine=frequency=440:sample_rate=44100:duration=2" '
            . '-c:a flac -sample_fmt s16 '
            . '-metadata title=%s -metadata artist=%s -metadata album=%s '
            . '-metadata album_artist=%s -metadata genre=%s -metadata date=1998 -metadata track=1 %s',
            escapeshellarg($ffmpeg),
            escapeshellarg('S.O.S.'),
            escapeshellarg('Stratovarius'),
            escapeshellarg('Destiny'),
            escapeshellarg('Stratovarius'),
            escapeshellarg('Power Metal'),
            escapeshellarg($flacPath)
        ));

        // Pista MP3 en álbum 2020
        $mp3Path = $album2020 . '/01. Survive.mp3';
        exec(sprintf(
            '%s -y -v error -f lavfi -i "sine=frequency=523:sample_rate=44100:duration=2" '
            . '-c:a libmp3lame -b:a 192k '
            . '-metadata title=%s -metadata artist=%s -metadata album=%s '
            . '-metadata album_artist=%s -metadata genre=%s -metadata date=2020 -metadata track=1 %s',
            escapeshellarg($ffmpeg),
            escapeshellarg('Survive'),
            escapeshellarg('Stratovarius'),
            escapeshellarg('Survive'),
            escapeshellarg('Stratovarius'),
            escapeshellarg('Power Metal'),
            escapeshellarg($mp3Path)
        ));
    }

    private function bootAuthenticatedAdmin(Application $app): void
    {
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
    }

    public function testAppearancePreferencesLogoAndFourDirectoryViews(): void
    {
        $this->seedMusicLibrary();
        $app = $this->createApp();
        $this->bootAuthenticatedAdmin($app);

        /** @var ScannerService $scanner */
        $scanner = $app->container()->get(ScannerService::class);
        $scanner->run('full');

        // 1. Actualizar preferencias personales desde Administración (font_scale, accent_color, pagination_mode, default_view)
        $token = $app->container()->get(Csrf::class)->token();
        $prefResp = $app->handle(new Request('POST', '/admin/apariencia', [], [
            Csrf::FIELD => $token,
            'default_view' => 'dir_visual',
            'font_scale' => 'large',
            'accent_color' => 'emerald',
            'pagination_mode' => 'infinite',
            'default_quality' => '320',
            'volume' => '80',
            'repeat_mode' => 'off',
        ]));
        $this->assertSame(302, $prefResp->status());

        // Verificar que el layout aplica las clases font-scale-large y accent-emerald y la vista por defecto dir_visual
        $libResp = $app->handle(new Request('GET', '/biblioteca'));
        $this->assertSame(200, $libResp->status());
        $this->assertStringContainsString('font-scale-large', $libResp->body());
        $this->assertStringContainsString('accent-emerald', $libResp->body());
        $this->assertStringContainsString('class="dir-explorer-section"', $libResp->body());
        $this->assertStringContainsString('Stratovarius', $libResp->body());

        // Verificar también la 4ª vista: Técnica modo directorio (?view=dir_technical) con ruta seleccionada
        $dirTech = $app->handle(new Request('GET', '/biblioteca', [
            'view' => 'dir_technical',
            'dir1' => 'Metal',
            'dir2' => 'Metal/Stratovarius',
        ]));
        $this->assertSame(200, $dirTech->status());
        $this->assertStringContainsString('class="dir-explorer-section"', $dirTech->body());
        $this->assertStringContainsString('1998 - Destiny', $dirTech->body());
        $this->assertStringContainsString('2020 - Survive', $dirTech->body());
        $this->assertStringContainsString('S.O.S.', $dirTech->body());

        // 2. Subir logotipo personalizado del proyecto y luego restaurar icono de guitarra
        $logoFile = $this->storage . '/test-logo.png';
        $im = imagecreatetruecolor(160, 160);
        imagefilledrectangle($im, 0, 0, 160, 160, imagecolorallocate($im, 255, 138, 61));
        imagepng($im, $logoFile);
        unset($im);

        $uploadResp = $app->handle(new Request('POST', '/admin/logo', [], [
            Csrf::FIELD => $app->container()->get(Csrf::class)->token(),
        ], [], [], '', [
            'logo' => [
                'name' => 'logo.png',
                'type' => 'image/png',
                'tmp_name' => $logoFile,
                'error' => UPLOAD_ERR_OK,
                'size' => filesize($logoFile),
            ],
        ]));
        $this->assertSame(302, $uploadResp->status());

        $logoGet = $app->handle(new Request('GET', '/logo-sitio'));
        $this->assertSame(200, $logoGet->status());
        $this->assertSame('image/png', $logoGet->getHeader('Content-Type'));

        $pageWithLogo = $app->handle(new Request('GET', '/biblioteca'));
        $this->assertStringContainsString('/logo-sitio?v=', $pageWithLogo->body());

        // Eliminar logo personalizado -> vuelve el fallback del icono oficial de Melenudos
        $delResp = $app->handle(new Request('POST', '/admin/logo/eliminar', [], [
            Csrf::FIELD => $app->container()->get(Csrf::class)->token(),
        ]));
        $this->assertSame(302, $delResp->status());

        $pageFallback = $app->handle(new Request('GET', '/biblioteca'));
        $this->assertStringContainsString('/assets/images/melenudos-icon.svg', $pageFallback->body());
        $this->assertStringNotContainsString('fa-guitar', $pageFallback->body());
    }

    public function testArtistCoverFallbackChainAndMultiAlbumFiltering(): void
    {
        $this->seedMusicLibrary();
        $app = $this->createApp();
        $this->bootAuthenticatedAdmin($app);

        /** @var ScannerService $scanner */
        $scanner = $app->container()->get(ScannerService::class);
        $scanner->run('full');

        /** @var ArtistRepository $artistRepo */
        $artistRepo = $app->container()->get(ArtistRepository::class);
        /** @var AlbumRepository $albumRepo */
        $albumRepo = $app->container()->get(AlbumRepository::class);
        /** @var TrackRepository $trackRepo */
        $trackRepo = $app->container()->get(TrackRepository::class);

        $artists = $artistRepo->listFiltered();
        $this->assertCount(1, $artists);
        $artist = $artists[0];

        // Sin reproducciones aún, el fallback debe elegir el álbum más antiguo (1998 - Destiny)
        $albums = $albumRepo->listByArtist($artist->id);
        $this->assertCount(2, $albums);
        $album1998 = null;
        $album2020 = null;
        foreach ($albums as $alb) {
            if ($alb->year === 1998) {
                $album1998 = $alb;
            } elseif ($alb->year === 2020) {
                $album2020 = $alb;
            }
        }
        $this->assertNotNull($album1998);
        $this->assertNotNull($album2020);
        $this->assertSame($album1998->coverPath, $artist->fallbackCoverPath);

        // Si el álbum de 2020 se convierte en el más popular, el fallback pasa al álbum más popular
        $tracks2020 = $trackRepo->listByAlbum($album2020->id);
        $this->assertNotEmpty($tracks2020);
        /** @var PlaybackRepository $playbackRepo */
        $playbackRepo = $app->container()->get(PlaybackRepository::class);
        $playbackRepo->recordPlay($tracks2020[0]->id, 1, 'dev-test', 120, true);

        $artistRepo->refreshCounts();
        $updatedArtist = $artistRepo->findById($artist->id);
        $this->assertNotNull($updatedArtist);
        $this->assertSame($album2020->coverPath, $updatedArtist->fallbackCoverPath);

        // Si existe imagen propia del artista descargada en covers/artists/, tiene prioridad máxima
        $artistRepo->setImagePath($artist->id, 'artists/stratovarius.jpg');
        $withOwnPhoto = $artistRepo->findById($artist->id);
        $this->assertSame('/portadas/stratovarius.jpg', $withOwnPhoto?->imageUrl());

        // Verificar que la página de artista soporta filtrado interactivo de uno o varios álbumes
        $artistPage = $app->handle(new Request('GET', '/artistas/' . $artist->id));
        $this->assertSame(200, $artistPage->status());
        $this->assertStringContainsString('id="artist-clear-album-filter"', $artistPage->body());
        $this->assertStringContainsString('js-artist-album-filter', $artistPage->body());
    }

    public function testPlayerQueueResolutionIndependentSessionsAndStreamingWithTranscode(): void
    {
        $this->seedMusicLibrary();
        $app = $this->createApp();
        $this->bootAuthenticatedAdmin($app);

        /** @var ScannerService $scanner */
        $scanner = $app->container()->get(ScannerService::class);
        $scanner->run('full');

        /** @var TrackRepository $trackRepo */
        $trackRepo = $app->container()->get(TrackRepository::class);
        $allTracks = $trackRepo->searchAndFilter()['items'];
        $this->assertCount(2, $allTracks);

        $flacTrack = null;
        $mp3Track = null;
        foreach ($allTracks as $t) {
            if ($t->format === 'FLAC') {
                $flacTrack = $t;
            } else {
                $mp3Track = $t;
            }
        }
        $this->assertNotNull($flacTrack);
        $this->assertNotNull($mp3Track);

        // 1. Resolver cola por carpeta (dir_paths), por artista (artist_ids), por álbum y por IDs de pista
        $resolveDir = $app->handle(new Request('GET', '/api/reproductor/resolver-cola', [
            'dir_paths' => ['Metal/Stratovarius'],
        ]));
        $this->assertSame(200, $resolveDir->status());
        $dirPayload = json_decode($resolveDir->body(), true);
        $this->assertCount(2, $dirPayload['tracks']);

        $resolveArtist = $app->handle(new Request('GET', '/api/reproductor/resolver-cola', [
            'artist_ids' => (string) $flacTrack->artistId,
        ]));
        $this->assertSame(200, $resolveArtist->status());
        $this->assertCount(2, json_decode($resolveArtist->body(), true)['tracks']);

        // 2. Guardar y recuperar sesiones de reproducción independientes por (user_id, device_id)
        $csrf = $app->container()->get(Csrf::class)->token();
        $saveDesktop = $app->handle(new Request('POST', '/api/reproductor/estado', [], [
            Csrf::FIELD => $csrf,
            'device_id' => 'mac-mini-desktop',
            'device_name' => 'Mac mini Desktop',
            'current_track_id' => (string) $flacTrack->id,
            'position_sec' => '42.5',
            'is_playing' => '1',
            'shuffle_enabled' => '0',
            'repeat_mode' => 'all',
            'volume' => '85',
            'is_muted' => '0',
            'stream_quality' => '0',
            'queue_ids' => [$flacTrack->id, $mp3Track->id],
            'queue_index' => '0',
        ]));
        $this->assertSame(200, $saveDesktop->status());

        $saveMobile = $app->handle(new Request('POST', '/api/reproductor/estado', [], [
            Csrf::FIELD => $csrf,
            'device_id' => 'iphone-safari',
            'device_name' => 'iPhone Safari',
            'current_track_id' => (string) $mp3Track->id,
            'position_sec' => '15.0',
            'is_playing' => '0',
            'shuffle_enabled' => '1',
            'repeat_mode' => 'one',
            'volume' => '60',
            'is_muted' => '0',
            'stream_quality' => '192',
            'queue_ids' => [$mp3Track->id],
            'queue_index' => '0',
        ]));
        $this->assertSame(200, $saveMobile->status());

        // Verificar que cada dispositivo recupera su propia cola y posición sin pisar al otro
        $getDesktop = $app->handle(new Request('GET', '/api/reproductor/estado', [
            'device_id' => 'mac-mini-desktop',
        ]));
        $desktopData = json_decode($getDesktop->body(), true)['state'];
        $this->assertSame($flacTrack->id, $desktopData['current_track_id']);
        $this->assertEqualsWithDelta(42.5, $desktopData['position_sec'], 0.01);
        $this->assertCount(2, $desktopData['queue']);

        $getMobile = $app->handle(new Request('GET', '/api/reproductor/estado', [
            'device_id' => 'iphone-safari',
        ]));
        $mobileData = json_decode($getMobile->body(), true)['state'];
        $this->assertSame($mp3Track->id, $mobileData['current_track_id']);
        $this->assertSame(192, $mobileData['stream_quality']);
        $this->assertCount(1, $mobileData['queue']);

        // 3. Registrar evento de reproducción completada (/api/reproductor/evento)
        $eventResp = $app->handle(new Request('POST', '/api/reproductor/evento', [], [
            Csrf::FIELD => $csrf,
            'track_id' => (string) $flacTrack->id,
            'device_id' => 'mac-mini-desktop',
            'completed' => '1',
            'played_seconds' => '120',
        ]));
        $this->assertSame(200, $eventResp->status());
        $this->assertSame('ok', json_decode($eventResp->body(), true)['status']);

        // 4. Streaming directo (200 OK) y con HTTP Range (206 Partial Content)
        $streamFull = $app->handle(new Request('GET', '/stream/' . $mp3Track->id, [
            'quality' => '0',
        ]));
        $this->assertSame(200, $streamFull->status());
        $this->assertSame('bytes', $streamFull->getHeader('Accept-Ranges'));
        $this->assertSame('audio/mpeg', $streamFull->getHeader('Content-Type'));
        $fullSize = strlen($streamFull->body());
        $this->assertGreaterThan(1000, $fullSize);

        // Petición Range parcial de los primeros 512 bytes
        $streamRange = $app->handle(new Request(
            'GET',
            '/stream/' . $mp3Track->id,
            ['quality' => '0'],
            [],
            ['HTTP_RANGE' => 'bytes=0-511']
        ));
        $this->assertSame(206, $streamRange->status());
        $this->assertSame('512', $streamRange->getHeader('Content-Length'));
        $this->assertSame(sprintf('bytes 0-511/%d', $fullSize), $streamRange->getHeader('Content-Range'));
        $this->assertSame(512, strlen($streamRange->body()));
        $this->assertSame(substr($streamFull->body(), 0, 512), $streamRange->body());

        // Range fuera de límites -> 416 Range Not Satisfiable
        $streamInvalidRange = $app->handle(new Request(
            'GET',
            '/stream/' . $mp3Track->id,
            ['quality' => '0'],
            [],
            ['HTTP_RANGE' => 'bytes=99999999-100000000']
        ));
        $this->assertSame(416, $streamInvalidRange->status());

        // 5. Transcodificación bajo demanda de FLAC a MP3 128 kbps con caché en disco
        $transcodeResp = $app->handle(new Request('GET', '/stream/' . $flacTrack->id, [
            'quality' => '128',
        ]));
        $this->assertSame(200, $transcodeResp->status());
        $this->assertSame('audio/mpeg', $transcodeResp->getHeader('Content-Type'));
        $this->assertSame('transcoded', $transcodeResp->getHeader('X-Stream-Mode'));
        $this->assertGreaterThan(1000, strlen($transcodeResp->body()));
    }
}
