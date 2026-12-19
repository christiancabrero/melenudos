<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Application;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Env;
use App\Core\MigrationRunner;
use App\Core\Platform;
use App\Core\Request;
use App\Repositories\AlbumRepository;
use App\Repositories\ArtistRepository;
use App\Repositories\FavoriteRepository;
use App\Repositories\GenreRepository;
use App\Repositories\PlaybackRepository;
use App\Repositories\PlayflowRepository;
use App\Repositories\PlaylistRepository;
use App\Repositories\ScanRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\TrackRepository;
use App\Services\AuthService;
use Tests\TestCase;

/**
 * Pruebas integrales del motor SQLite embebido (usado por la app nativa de escritorio)
 * y compatibilidad de rutas multiplataforma (macOS, Linux y Windows).
 */
final class SqliteAndCrossPlatformTest extends TestCase
{
    public function testPlatformWindowsAndUnixPaths(): void
    {
        $this->assertTrue(Platform::isAbsolutePath('/var/music'));
        $this->assertTrue(Platform::isAbsolutePath('C:\\Users\\Alice\\Music'));
        $this->assertTrue(Platform::isAbsolutePath('D:/Audio/FLAC'));
        $this->assertTrue(Platform::isAbsolutePath('\\\\NAS\\Music'));
        $this->assertFalse(Platform::isAbsolutePath('relative/music'));
        $this->assertFalse(Platform::isAbsolutePath(''));

        $this->assertSame('C:/Users/Alice/Music', Platform::normalizePath('C:\\Users\\Alice\\Music\\'));
        $this->assertSame('C:/', Platform::normalizePath('C:\\'));
        $this->assertSame('/', Platform::normalizePath('/'));

        $this->assertTrue(Platform::pathStartsWith('C:\\Users\\Alice\\Music\\Rock\\song.mp3', 'c:\\users\\alice\\music'));
        $this->assertTrue(Platform::pathStartsWith('D:/Music/Album/01.flac', 'D:\\Music'));
        $this->assertFalse(Platform::pathStartsWith('C:\\Users\\Alice\\Music2\\song.mp3', 'C:\\Users\\Alice\\Music'));
        $this->assertTrue(Platform::pathStartsWith('/home/user/Music/a.mp3', '/home/user/Music', false));
        $this->assertFalse(Platform::pathStartsWith('/home/user/music/a.mp3', '/home/user/Music', false));
    }

    public function testFullApplicationLifecycleOnEmbeddedSqlite(): void
    {
        $tmpDir = $this->tmpDir();
        foreach (['logs', 'sessions', 'covers', 'avatars', 'transcodes'] as $sub) {
            mkdir($tmpDir . DIRECTORY_SEPARATOR . $sub, 0750, true);
        }
        $sqliteFile = $tmpDir . DIRECTORY_SEPARATOR . 'melenudos.sqlite';

        $prevDriver = Env::get('DB_DRIVER');
        $prevSqlite = Env::get('DB_SQLITE_PATH');
        $prevStorage = Env::get('STORAGE_PATH');
        $prevLib = Env::get('LIBRARY_PATH');
        $prevMail = Env::get('MAIL_TRANSPORT');

        try {
            Env::set('APP_ENV', 'testing');
            Env::set('DB_DRIVER', 'sqlite');
            Env::set('DB_SQLITE_PATH', $sqliteFile);
            Env::set('STORAGE_PATH', $tmpDir);
            Env::set('LIBRARY_PATH', $tmpDir);
            Env::set('MAIL_TRANSPORT', 'memory');

            // 1. Migraciones SQLite (todas las 0001..0009)
            $db = new Database(['driver' => 'sqlite', 'sqlite_path' => $sqliteFile]);
            $this->assertTrue($db->isSqlite());
            $runner = new MigrationRunner($db, dirname(__DIR__, 2) . '/database/migrations');
            $applied = $runner->migrate();
            $this->assertCount(9, $applied);
            $this->assertSame([], $runner->migrate(), 'Las migraciones SQLite deben ser idempotentes');

            // 2. Arrancar aplicación completa contra SQLite
            $app = Application::create(dirname(__DIR__, 2), [
                'register_errors' => false,
                'session_native' => false,
            ]);

            // Instalación inicial (admin)
            $csrf = $app->container()->get(Csrf::class)->token();
            $resInstall = $app->handle(new Request('POST', '/instalacion', [], [
                Csrf::FIELD => $csrf,
                'site_name' => 'Melenudos Desktop Test',
                'username' => 'admin',
                'display_name' => 'Admin Local',
                'email' => 'admin@local.test',
                'password' => 'DesktopPass1234!',
                'password_confirm' => 'DesktopPass1234!',
            ]));
            $this->assertSame(302, $resInstall->status());

            // 3. Probar Settings upsert
            $settingsRepo = $app->container()->get(SettingsRepository::class);
            $settingsRepo->save('site_name', 'Melenudos SQLite');
            $settingsRepo->save('site_name', 'Melenudos SQLite Updated');
            $this->assertSame('Melenudos SQLite Updated', $settingsRepo->find('site_name')?->value);

            // 4. Probar Escáner / Repositorios con ruta estilo Windows
            $scanRepo = $app->container()->get(ScanRepository::class);
            $root = $scanRepo->addRoot('C:\\Users\\Demo\\Music', 'Windows Music');
            $artists = $app->container()->get(ArtistRepository::class);
            $albums = $app->container()->get(AlbumRepository::class);
            $genres = $app->container()->get(GenreRepository::class);
            $tracks = $app->container()->get(TrackRepository::class);

            $artist = $artists->findOrCreate('Iron Test', 'UK');
            $album = $albums->findOrCreate('Powerslave Test', $artist->id, 'Iron Test', 1984, 'UK', null);
            $genre = $genres->findOrCreate('Heavy Metal');

            $track = $tracks->upsert([
                'library_root_id' => $root->id,
                'title' => 'Aces High',
                'artist_id' => $artist->id,
                'album_id' => $album->id,
                'album_artist' => 'Iron Test',
                'genre_summary' => 'Heavy Metal',
                'year' => 1984,
                'country' => 'UK',
                'track_number' => 1,
                'disc_number' => 1,
                'duration' => 271.5,
                'format' => 'FLAC',
                'codec' => 'flac',
                'bitrate' => 1020,
                'sample_rate' => 44100,
                'bit_depth' => 16,
                'channels' => 2,
                'is_lossless' => true,
                'file_size' => 35000000,
                'file_path' => 'C:\\Users\\Demo\\Music\\Iron Test\\Powerslave\\01 Aces High.flac',
                'file_hash' => hash('sha256', 'aces-high-demo'),
                'file_modified_at' => gmdate('Y-m-d H:i:s'),
            ]);
            $genres->syncTrackGenres($track->id, [$genre->id]);
            $albums->refreshStats();
            $artists->refreshCounts();
            $genres->refreshCounts();

            // Verificar explorador de directorios con rutas Windows
            $dirTree = $tracks->directoryExplorer();
            $this->assertNotEmpty($dirTree['level1']);
            $this->assertSame('Iron Test', $dirTree['level1'][0]['name']);

            // 5. Probar Favoritos, Valoraciones, Listas, Historial y Playflow en SQLite
            $user = $app->container()->get(AuthService::class)->currentUser();
            $this->assertNotNull($user);

            $favs = $app->container()->get(FavoriteRepository::class);
            $this->assertTrue($favs->toggleLike($user->id, $track->id));
            $rated = $favs->rateTrack($user->id, $track->id, 5);
            $this->assertSame(5, $rated['user_rating']);
            $this->assertEquals(5.0, $rated['avg_rating']);

            $playlists = $app->container()->get(PlaylistRepository::class);
            $pl = $playlists->create($user->id, 'SQLite Rock', 'Demo', true);
            $playlists->addTracks($pl->id, [$track->id]);
            $this->assertCount(1, $playlists->listTracks($pl->id));

            $playback = $app->container()->get(PlaybackRepository::class);
            $playback->saveSession($user->id, 'dev-win', ['current_track_id' => $track->id, 'queue_ids' => [$track->id]]);
            $playback->recordPlay($track->id, $user->id, 'dev-win', 180, true);
            $this->assertGreaterThan(0.0, $playback->totalPlayedMinutesForUser($user->id));
            $this->assertNotEmpty($playback->dailyHistoryForUser($user->id, 30));
            $this->assertNotEmpty($playback->monthlyHistoryForUser($user->id, 12));

            $playflow = $app->container()->get(PlayflowRepository::class);
            $pf = $playflow->createSession('Sala SQLite', $user->id, $track->id, [$track->id]);
            $member = $playflow->upsertMember($pf->id, 'dev-win', 'Admin Local', null, $user->id, true, true);
            $this->assertSame('Admin Local', $member->displayName);

            // 6. Verificar páginas HTTP contra SQLite
            foreach (['/', '/biblioteca', '/canciones', '/albumes', '/artistas', '/listas', '/favoritos', '/playflow', '/health'] as $path) {
                $r = $app->handle(new Request('GET', $path, [], [], ['REMOTE_ADDR' => '127.0.0.1']));
                $this->assertSame(200, $r->status(), "Ruta {$path} debía devolver 200 en SQLite");
            }
        } finally {
            Env::set('DB_DRIVER', $prevDriver ?? 'mysql');
            if ($prevSqlite !== null) {
                Env::set('DB_SQLITE_PATH', $prevSqlite);
            }
            if ($prevStorage !== null) {
                Env::set('STORAGE_PATH', $prevStorage);
            }
            if ($prevLib !== null) {
                Env::set('LIBRARY_PATH', $prevLib);
            }
            if ($prevMail !== null) {
                Env::set('MAIL_TRANSPORT', $prevMail);
            }
        }
    }
}
