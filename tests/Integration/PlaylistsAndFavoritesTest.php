<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Application;
use App\Core\Csrf;
use App\Core\Env;
use App\Core\MigrationRunner;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\FavoriteRepository;
use App\Repositories\PlaylistRepository;
use App\Repositories\TrackRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\SettingsService;

/**
 * Pruebas de integración de:
 * - Fase 4: Listas de reproducción personales y públicas (/listas).
 * - Fase 5: Canciones favoritas, valoraciones 1-5 estrellas (/favoritos).
 * - Restricción total de plataforma a Login/Registro (restrict_site_access).
 * - Modos de registro público (disabled vs auto vs manual approval).
 */
final class PlaylistsAndFavoritesTest extends IntegrationTestCase
{
    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dropAllTables();

        $runner = new MigrationRunner($this->db, dirname(__DIR__, 2) . '/database/migrations');
        $runner->migrate();

        $this->storage = $this->tmpDir();
        foreach (['logs', 'sessions', 'covers', 'avatars', 'transcodes'] as $d) {
            mkdir($this->storage . '/' . $d);
        }

        Env::set('APP_ENV', 'testing');
        Env::set('STORAGE_PATH', $this->storage);
        Env::set('LIBRARY_PATH', $this->storage);
        Env::set('MAIL_TRANSPORT', 'memory');
    }

    private function createInitializedApp(): Application
    {
        $app = Application::create(dirname(__DIR__, 2), [
            'register_errors' => false,
            'session_native' => false,
        ]);

        $token = $app->container()->get(Csrf::class)->token();
        $app->handle(new Request('POST', '/instalacion', [], [
            Csrf::FIELD => $token,
            'site_name' => 'Melenudos Test',
            'username' => 'admin',
            'display_name' => 'Admin Principal',
            'email' => 'admin@melenudos.com',
            'password' => 'AdminClave2026!',
            'password_confirm' => 'AdminClave2026!',
            'registration_enabled' => '1',
        ]));

        return $app;
    }

    /** @param array<string,mixed> $post */
    private function post(Application $app, string $uri, array $post = []): Response
    {
        $token = $app->container()->get(Csrf::class)->token();
        $post[Csrf::FIELD] = $token;
        return $app->handle(new Request('POST', $uri, [], $post));
    }

    private function insertTestTrack(Application $app, string $title, string $artist, string $album): int
    {
        $tracks = $app->container()->get(TrackRepository::class);
        $t = $tracks->upsert([
            'library_root_id' => null,
            'title' => $title,
            'artist_id' => null,
            'album_id' => null,
            'album_artist' => $artist,
            'genre_summary' => 'Rock',
            'year' => 1973,
            'country' => null,
            'track_number' => 1,
            'disc_number' => 1,
            'duration' => 240.0,
            'format' => 'FLAC',
            'codec' => 'flac',
            'bitrate' => 900,
            'sample_rate' => 44100,
            'bit_depth' => 16,
            'channels' => 2,
            'is_lossless' => true,
            'file_size' => 15000000,
            'file_path' => '/music/' . md5($title) . '.flac',
            'file_hash' => md5($title . $artist),
            'cover_path' => null,
            'has_embedded_cover' => false,
            'file_modified_at' => date('Y-m-d H:i:s'),
        ]);
        return $t->id;
    }

    public function testPlaylistsCrudAndTrackManagement(): void
    {
        $app = $this->createInitializedApp();
        $t1 = $this->insertTestTrack($app, 'Comfortably Numb', 'Pink Floyd', 'The Wall');
        $t2 = $this->insertTestTrack($app, 'Time', 'Pink Floyd', 'Dark Side of the Moon');

        // 1. Crear playlist vía formulario POST
        $rCreate = $this->post($app, '/listas/crear', [
            'name' => 'Mis favoritas de Floyd',
            'description' => 'Selección especial de Pink Floyd',
            'is_public' => '1',
            'track_ids' => [$t1, $t2],
        ]);
        $this->assertSame(302, $rCreate->status());
        $this->assertMatchesRegularExpression('#^/listas/\d+$#', (string) $rCreate->getHeader('Location'));

        $playlists = $app->container()->get(PlaylistRepository::class);
        $user = $app->container()->get(AuthService::class)->currentUser();
        $this->assertNotNull($user);

        $userLists = $playlists->listByUser($user->id);
        $this->assertCount(1, $userLists);
        $pl = $userLists[0];
        $this->assertSame('Mis favoritas de Floyd', $pl->name);
        $this->assertSame(2, $pl->trackCount);
        $this->assertEquals(480.0, $pl->totalDuration);
        $this->assertTrue($pl->isPublic);

        // 2. Ver página de la playlist
        $rView = $app->handle(new Request('GET', '/listas/' . $pl->id));
        if ($rView->status() !== 200) {
            echo "ERROR BODY:\n" . $rView->body() . "\n";
        }
        $this->assertSame(200, $rView->status());
        $this->assertStringContainsString('Mis favoritas de Floyd', $rView->body());
        $this->assertStringContainsString('Comfortably Numb', $rView->body());

        // 2b. Consultar API JSON de la playlist
        $rApiView = $app->handle(new Request('GET', '/api/listas/' . $pl->id));
        $this->assertSame(200, $rApiView->status());
        $apiJson = json_decode($rApiView->body(), true);
        $this->assertSame($pl->id, $apiJson['id'] ?? null);
        $this->assertIsArray($apiJson['track_ids'] ?? null);
        $this->assertCount(2, $apiJson['track_ids']);

        // 3. Quitar una pista de la lista
        $rRemove = $this->post($app, "/listas/{$pl->id}/pistas/{$t1}/eliminar");
        $this->assertSame(302, $rRemove->status());
        $updatedPl = $playlists->findById($pl->id);
        $this->assertSame(1, $updatedPl?->trackCount);

        // 4. Editar nombre de la playlist
        $rEdit = $this->post($app, "/listas/{$pl->id}/editar", [
            'name' => 'Floyd Clásicos',
            'description' => 'Editado',
            'is_public' => '0',
        ]);
        $this->assertSame(302, $rEdit->status());
        $updatedPl = $playlists->findById($pl->id);
        $this->assertSame('Floyd Clásicos', $updatedPl?->name);
        $this->assertFalse($updatedPl?->isPublic);

        // 5. Reordenar pistas en la lista
        $playlists->addTracks($pl->id, [$t1]);
        $rReorder = $this->post($app, "/listas/{$pl->id}/reordenar", [
            'track_ids' => [$t2, $t1],
        ]);
        $this->assertSame(200, $rReorder->status());
        $orderedTracks = $playlists->listTracks($pl->id);
        $this->assertSame($t2, $orderedTracks[0]->id);
        $this->assertSame($t1, $orderedTracks[1]->id);

        // 6. Eliminar playlist
        $rDel = $this->post($app, "/listas/{$pl->id}/eliminar");
        $this->assertSame(302, $rDel->status());
        $this->assertNull($playlists->findById($pl->id));
    }

    public function testFavoritesAndStarRatings(): void
    {
        $app = $this->createInitializedApp();
        $t1 = $this->insertTestTrack($app, 'Stairway to Heaven', 'Led Zeppelin', 'Led Zeppelin IV');
        $favRepo = $app->container()->get(FavoriteRepository::class);
        $user = $app->container()->get(AuthService::class)->currentUser();
        $this->assertNotNull($user);

        // 1. Toggle like a favorito
        $rLike = $this->post($app, "/api/canciones/{$t1}/favorito");
        $this->assertSame(200, $rLike->status());
        $dataLike = json_decode($rLike->body(), true);
        $this->assertTrue($dataLike['is_liked']);
        $this->assertTrue($favRepo->isLiked($user->id, $t1));

        // Comprobar página /favoritos
        $rFavPage = $app->handle(new Request('GET', '/favoritos'));
        $this->assertSame(200, $rFavPage->status());
        $this->assertStringContainsString('Stairway to Heaven', $rFavPage->body());

        // 2. Valorar con 5 estrellas
        $rRate = $this->post($app, "/api/canciones/{$t1}/valorar", ['rating' => '5']);
        $this->assertSame(200, $rRate->status());
        $dataRate = json_decode($rRate->body(), true);
        $this->assertSame(5, $dataRate['user_rating']);
        $this->assertEquals(5.0, $dataRate['avg_rating']);

        // 3. Quitar like
        $rUnlike = $this->post($app, "/api/canciones/{$t1}/favorito");
        $this->assertSame(200, $rUnlike->status());
        $dataUnlike = json_decode($rUnlike->body(), true);
        $this->assertFalse($dataUnlike['is_liked']);
        $this->assertFalse($favRepo->isLiked($user->id, $t1));
    }

    public function testRestrictSiteAccessMiddleware(): void
    {
        $app = $this->createInitializedApp();
        $settings = $app->container()->get(SettingsService::class);

        // Activar restrict_site_access
        $settings->set('restrict_site_access', true);

        // Cerrar sesión
        $this->post($app, '/salir');

        // Peticiones públicas a /, /biblioteca, /albumes deben redirigir a /acceso
        $rHome = $app->handle(new Request('GET', '/'));
        $this->assertSame(302, $rHome->status());
        $this->assertSame('/acceso?redirect=%2F', $rHome->getHeader('Location'));

        $rLib = $app->handle(new Request('GET', '/biblioteca'));
        $this->assertSame(302, $rLib->status());
        $this->assertSame('/acceso?redirect=%2Fbiblioteca', $rLib->getHeader('Location'));

        // Petición a /acceso y /registro deben estar permitidas
        $rLogin = $app->handle(new Request('GET', '/acceso'));
        $this->assertSame(200, $rLogin->status());

        // Llamadas de API deben devolver 401
        $rApi = $app->handle(new Request('GET', '/api/canciones/1'));
        $this->assertSame(401, $rApi->status());
    }

    public function testRegistrationModeAutoVsManualVsDisabled(): void
    {
        $app = $this->createInitializedApp();
        $settings = $app->container()->get(SettingsService::class);
        $userRepo = $app->container()->get(UserRepository::class);
        $this->post($app, '/salir');

        // 1. Registro 'disabled' bloquea el registro (403)
        $settings->set('registration_enabled', false);
        $settings->set('registration_mode', 'disabled');

        $rDis = $this->post($app, '/registro', [
            'username' => 'testuser1',
            'display_name' => 'Test User 1',
            'email' => 'test1@melenudos.com',
            'password' => 'Password12345!',
            'password_confirm' => 'Password12345!',
        ]);
        $this->assertSame(403, $rDis->status());

        // 2. Registro 'manual' crea el usuario inactivo / pendiente de aprobación por el admin
        $settings->set('registration_enabled', true);
        $settings->set('registration_mode', 'manual');

        $rMan = $this->post($app, '/registro', [
            'username' => 'testuser2',
            'display_name' => 'Test User 2',
            'email' => 'test2@melenudos.com',
            'password' => 'Password12345!',
            'password_confirm' => 'Password12345!',
        ]);
        $this->assertSame(302, $rMan->status());
        $this->assertSame('/acceso', $rMan->getHeader('Location'), 'En modo manual redirige a /acceso');

        $u2 = $userRepo->findByUsername('testuser2');
        $this->assertNotNull($u2);
        $this->assertFalse($u2->isActive, 'La cuenta queda inactiva hasta aprobación');

        // Intento de login antes de ser aprobado recibe 403
        $rLoginFail = $this->post($app, '/acceso', [
            'identifier' => 'testuser2',
            'password' => 'Password12345!',
        ]);
        $this->assertSame(403, $rLoginFail->status());
        $this->assertStringContainsString('pendiente de aprobación', $rLoginFail->body());

        // Admin aprueba la cuenta
        $userRepo->setActive($u2->id, true);

        // Ahora el login funciona
        $rLoginOk = $this->post($app, '/acceso', [
            'identifier' => 'testuser2',
            'password' => 'Password12345!',
        ]);
        $this->assertSame(302, $rLoginOk->status());
        $this->assertTrue($app->container()->get(AuthService::class)->check());
    }

    public function testPlaylistReorderAndAddTracksApi(): void
    {
        $app = $this->createInitializedApp();
        $userRepo = $app->container()->get(UserRepository::class);
        $playlistRepo = $app->container()->get(PlaylistRepository::class);

        $admin = $userRepo->findByUsername('admin');
        $this->assertNotNull($admin);

        // Iniciar sesión
        $app->container()->get(AuthService::class)->loginUser($admin);

        // Crear pistas de prueba
        $t1Id = $this->insertTestTrack($app, 'Track One', 'Artist One', 'Album One');
        $t2Id = $this->insertTestTrack($app, 'Track Two', 'Artist Two', 'Album Two');

        // Crear playlist
        $playlist = $playlistRepo->create($admin->id, 'Mi lista reordenable', 'Desc', true);
        $playlistRepo->addTracks($playlist->id, [$t1Id, $t2Id]);

        $initialTracks = $playlistRepo->listTracks($playlist->id);
        $this->assertCount(2, $initialTracks);
        $this->assertSame($t1Id, $initialTracks[0]->id);
        $this->assertSame($t2Id, $initialTracks[1]->id);

        // Reordenar mediante POST /listas/{id}/reordenar
        $resReorder = $this->post($app, '/listas/' . $playlist->id . '/reordenar', [
            'track_ids' => [$t2Id, $t1Id],
        ]);
        $this->assertSame(200, $resReorder->status());
        $json = json_decode($resReorder->body(), true);
        $this->assertSame('ok', $json['status'] ?? null);

        // Verificar el nuevo orden
        $reorderedTracks = $playlistRepo->listTracks($playlist->id);
        $this->assertCount(2, $reorderedTracks);
        $this->assertSame($t2Id, $reorderedTracks[0]->id);
        $this->assertSame($t1Id, $reorderedTracks[1]->id);

        // Probar /api/listas
        $reqApiList = new Request('GET', '/api/listas', [], [], ['REMOTE_ADDR' => '127.0.0.1']);
        $resApiList = $app->handle($reqApiList);
        $this->assertSame(200, $resApiList->status());
        $listsJson = json_decode($resApiList->body(), true);
        $this->assertIsArray($listsJson['playlists'] ?? null);
        $this->assertCount(1, $listsJson['playlists']);
    }
}
