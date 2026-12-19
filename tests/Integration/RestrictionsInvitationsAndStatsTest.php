<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Application;
use App\Core\Csrf;
use App\Core\Env;
use App\Core\MigrationRunner;
use App\Core\Request;
use App\Models\User;
use App\Repositories\InvitationRepository;
use App\Repositories\PlaybackRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\TrackRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\SettingsService;

/**
 * Pruebas de integración de invitaciones/marketing, estadísticas (CSV),
 * límites de reproducción por rol y subida de favicon.
 */
final class RestrictionsInvitationsAndStatsTest extends IntegrationTestCase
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

    private function createApp(): Application
    {
        return Application::create(dirname(__DIR__, 2), [
            'register_errors' => false,
            'session_native' => false,
        ]);
    }

    private function createAdmin(Application $app): User
    {
        /** @var UserRepository $users */
        $users = $app->container()->get(UserRepository::class);
        return $users->create([
            'username' => 'admin_test',
            'email' => 'admin@test.com',
            'password_hash' => password_hash('PassWord!1234', PASSWORD_BCRYPT),
            'display_name' => 'Admin Test',
            'role' => 'admin',
            'email_verified' => true,
            'is_active' => true,
        ]);
    }

    private function createMember(Application $app, string $username = 'member_test'): User
    {
        /** @var UserRepository $users */
        $users = $app->container()->get(UserRepository::class);
        return $users->create([
            'username' => $username,
            'email' => $username . '@test.com',
            'password_hash' => password_hash('PassWord!1234', PASSWORD_BCRYPT),
            'display_name' => 'Member Test',
            'role' => 'member',
            'email_verified' => true,
            'is_active' => true,
        ]);
    }

    public function testInvitationLinkCanBeCreatedAndAllowsDirectRegistrationWithoutVerification(): void
    {
        $app = $this->createApp();
        $admin = $this->createAdmin($app);

        /** @var InvitationRepository $invRepo */
        $invRepo = $app->container()->get(InvitationRepository::class);
        $link = $invRepo->create('VIP-PROMO-123', 'Campaña VIP', 5, $admin->id);

        $this->assertSame('VIP-PROMO-123', $link->code);
        $this->assertSame('Campaña VIP', $link->label);
        $this->assertTrue($link->isValid());
        $this->assertSame(0, $link->usedCount);

        // Deshabilitar registro público general
        /** @var SettingsService $settings */
        $settings = $app->container()->get(SettingsService::class);
        $settings->set('registration_enabled', false);
        $settings->set('registration_mode', 'disabled');

        // Registro usando la invitación
        /** @var AuthService $auth */
        $auth = $app->container()->get(AuthService::class);
        $user = $auth->register([
            'username' => 'usuario_invitado',
            'display_name' => 'Invitado Especial',
            'email' => 'invitado@promo.com',
            'password' => 'PassWord!1234',
            'password_confirm' => 'PassWord!1234',
            'invitacion' => 'VIP-PROMO-123',
        ], '127.0.0.1', 'http://localhost');

        $this->assertTrue($user->isActive);
        $this->assertTrue($user->emailVerified);
        $this->assertSame('VIP-PROMO-123', $user->invitationCode);

        // Comprobar que se incrementó el uso
        $refreshed = $invRepo->findByCode('VIP-PROMO-123');
        $this->assertNotNull($refreshed);
        $this->assertSame(1, $refreshed->usedCount);
    }

    public function testInvitationCodeRegeneration(): void
    {
        $app = $this->createApp();
        /** @var InvitationRepository $invRepo */
        $invRepo = $app->container()->get(InvitationRepository::class);
        $link = $invRepo->create('OLD-CODE-999', 'Test Regen', 0);

        $updated = $invRepo->regenerateCode($link->id, 'NEW-CODE-777');
        $this->assertNotNull($updated);
        $this->assertSame('NEW-CODE-777', $updated->code);
        $this->assertNull($invRepo->findByCode('OLD-CODE-999'));
    }

    public function testAdminStatsCsvExport(): void
    {
        $app = $this->createApp();
        $admin = $this->createAdmin($app);

        // Iniciar sesión como admin
        /** @var AuthService $auth */
        $auth = $app->container()->get(AuthService::class);
        $auth->loginUser($admin);

        $req = new Request(
            'GET',
            '/admin/estadisticas/exportar?type=users',
            ['type' => 'users'],
            [],
            ['REMOTE_ADDR' => '127.0.0.1']
        );
        $res = $app->handle($req);

        $this->assertSame(200, $res->status());
        $this->assertStringContainsString('text/csv', (string) $res->getHeader('Content-Type'));
        $this->assertStringContainsString('attachment; filename="melenudos-stats-users-', (string) $res->getHeader('Content-Disposition'));
        $body = (string) $res->body();
        $this->assertStringContainsString('Usuario', $body);
        $this->assertStringContainsString('Nombre Visible', $body);
        $this->assertStringContainsString('Email', $body);
        $this->assertStringContainsString('admin_test', $body);
    }

    public function testFaviconUploadRejectsNonImageGracefullyWithout500(): void
    {
        $app = $this->createApp();
        $admin = $this->createAdmin($app);

        /** @var AuthService $auth */
        $auth = $app->container()->get(AuthService::class);
        $auth->loginUser($admin);
        $token = $app->container()->get(Csrf::class)->token();

        $dummyTextFile = $this->storage . '/not-an-image.txt';
        file_put_contents($dummyTextFile, 'this is plain text not png');

        $req = new Request(
            'POST',
            '/admin/favicon',
            [],
            ['_csrf' => $token],
            ['REMOTE_ADDR' => '127.0.0.1'],
            [],
            '',
            [
                'favicon' => [
                    'name' => 'favicon.png',
                    'type' => 'image/png',
                    'tmp_name' => $dummyTextFile,
                    'error' => UPLOAD_ERR_OK,
                    'size' => filesize($dummyTextFile),
                ],
            ]
        );
        $res = $app->handle($req);

        // Debe redirigir a /admin con mensaje flash sin error 500
        $this->assertSame(302, $res->status());
        $this->assertSame('/admin', $res->getHeader('Location'));
    }

    public function testGranularDailyListeningLimitBlocksStreamWhenExceeded(): void
    {
        $app = $this->createApp();
        $this->createAdmin($app);

        /** @var SettingsService $settings */
        $settings = $app->container()->get(SettingsService::class);
        $settings->set('limit_daily_min_anon', 10); // 10 minutos máx para anónimos

        // Simular que el anónimo ya ha escuchado 12 minutos hoy
        /** @var TrackRepository $tracks */
        $tracks = $app->container()->get(TrackRepository::class);
        $track = $tracks->upsert([
            'file_path' => $this->storage . '/track.mp3',
            'file_hash' => hash('sha256', 'mock_track'),
            'file_size' => 1024,
            'file_mtime' => time(),
            'file_modified_at' => date('Y-m-d H:i:s'),
            'title' => 'Test Track Limits',
            'artist' => 'Test Artist',
            'album' => 'Test Album',
            'format' => 'mp3',
            'codec' => 'mp3',
            'duration' => 180,
            'bitrate' => 320000,
            'sample_rate' => 44100,
            'bit_depth' => 16,
            'channels' => 2,
        ]);
        file_put_contents($track->filePath, 'mock mp3 bytes');

        /** @var PlaybackRepository $playback */
        $playback = $app->container()->get(PlaybackRepository::class);
        $playback->recordPlay($track->id, null, '127.0.0.1', 720, true); // 12 minutos

        $req = new Request(
            'GET',
            '/stream/' . $track->id,
            [],
            [],
            ['REMOTE_ADDR' => '127.0.0.1']
        );
        $res = $app->handle($req);

        $this->assertSame(429, $res->status());
    }

    public function testDedicatedUsersListPageAndIndividualUserStatsView(): void
    {
        $app = $this->createApp();
        $admin = $this->createAdmin($app);

        /** @var AuthService $auth */
        $auth = $app->container()->get(AuthService::class);
        $auth->loginUser($admin);

        // 1. Visitar /admin/usuarios
        $reqUsers = new Request('GET', '/admin/usuarios', [], [], ['REMOTE_ADDR' => '127.0.0.1']);
        $resUsers = $app->handle($reqUsers);
        $this->assertSame(200, $resUsers->status());
        $bodyUsers = (string) $resUsers->body();
        $this->assertStringContainsString('Gestión de Usuarios', $bodyUsers);
        $this->assertStringContainsString($admin->username, $bodyUsers);
        $this->assertStringContainsString('Invitación / Campaña', $bodyUsers);

        // 2. Visitar estadísticas individuales del usuario
        $reqUserStats = new Request('GET', '/admin/estadisticas/usuario/' . $admin->id, [], [], ['REMOTE_ADDR' => '127.0.0.1']);
        $resUserStats = $app->handle($reqUserStats);
        $this->assertSame(200, $resUserStats->status());
        $bodyStats = (string) $resUserStats->body();
        $this->assertStringContainsString('Estadísticas de ' . $admin->displayName, $bodyStats);
        $this->assertStringContainsString('Tiempo Total Escuchado', $bodyStats);
        $this->assertStringContainsString('Actividad Diaria', $bodyStats);
    }

    public function testIndividualUserStatsCsvExport(): void
    {
        $app = $this->createApp();
        $admin = $this->createAdmin($app);

        /** @var AuthService $auth */
        $auth = $app->container()->get(AuthService::class);
        $auth->loginUser($admin);

        $req = new Request(
            'GET',
            '/admin/estadisticas/usuario/' . $admin->id . '/exportar?type=tracks',
            ['type' => 'tracks'],
            [],
            ['REMOTE_ADDR' => '127.0.0.1']
        );
        $res = $app->handle($req);

        $this->assertSame(200, $res->status());
        $this->assertStringContainsString('text/csv', (string) $res->getHeader('Content-Type'));
        $this->assertStringContainsString('attachment; filename="melenudos-user-' . $admin->username . '-tracks-', (string) $res->getHeader('Content-Disposition'));
        $body = (string) $res->body();
        $this->assertStringContainsString('ID Pista', $body);
        $this->assertStringContainsString('Total Reproducciones', $body);
    }

    public function testTrackRatingEndpointReturnsRatingAndLikedState(): void
    {
        $app = $this->createApp();
        $user = $this->createMember($app);

        /** @var TrackRepository $tracks */
        $tracks = $app->container()->get(TrackRepository::class);
        $track = $tracks->upsert([
            'file_path' => $this->storage . '/rate_test.mp3',
            'file_hash' => hash('sha256', 'mock_rate_track'),
            'file_size' => 1024,
            'file_mtime' => time(),
            'file_modified_at' => date('Y-m-d H:i:s'),
            'title' => 'Track for Rating API',
            'artist' => 'Artist Rate',
            'album' => 'Album Rate',
            'format' => 'mp3',
            'codec' => 'mp3',
            'duration' => 120,
            'bitrate' => 320000,
            'sample_rate' => 44100,
            'bit_depth' => 16,
            'channels' => 2,
        ]);

        /** @var \App\Repositories\FavoriteRepository $favorites */
        $favorites = $app->container()->get(\App\Repositories\FavoriteRepository::class);
        $favorites->rateTrack($user->id, $track->id, 4);
        $favorites->toggleLike($user->id, $track->id, true);

        /** @var AuthService $auth */
        $auth = $app->container()->get(AuthService::class);
        $auth->loginUser($user);

        $req = new Request('GET', '/api/canciones/' . $track->id . '/rating', [], [], ['REMOTE_ADDR' => '127.0.0.1']);
        $res = $app->handle($req);

        $this->assertSame(200, $res->status());
        $data = json_decode((string) $res->body(), true);
        $this->assertSame('ok', $data['status']);
        $this->assertSame(4, $data['user_rating']);
        $this->assertTrue($data['is_liked']);
    }

    public function testFlacPlaybackRestrictionBlocksVisitors(): void
    {
        $app = $this->createApp();
        $this->createAdmin($app);

        /** @var SettingsService $settings */
        $settings = $app->container()->get(SettingsService::class);
        $settings->set('restrict_flac_playback', true);

        /** @var TrackRepository $tracks */
        $tracks = $app->container()->get(TrackRepository::class);
        $flacTrack = $tracks->upsert([
            'file_path' => $this->storage . '/lossless.flac',
            'file_hash' => hash('sha256', 'mock_flac_track'),
            'file_size' => 4096,
            'file_mtime' => time(),
            'file_modified_at' => date('Y-m-d H:i:s'),
            'title' => 'Hi-Res FLAC Track',
            'artist' => 'Lossless Artist',
            'album' => 'Lossless Album',
            'format' => 'flac',
            'codec' => 'flac',
            'duration' => 240,
            'bitrate' => 960000,
            'sample_rate' => 96000,
            'bit_depth' => 24,
            'channels' => 2,
            'is_lossless' => 1,
        ]);
        file_put_contents($flacTrack->filePath, 'mock flac bytes');

        // Petición anónima al stream de FLAC
        $reqStream = new Request('GET', '/stream/' . $flacTrack->id, [], [], ['REMOTE_ADDR' => '127.0.0.1']);
        $resStream = $app->handle($reqStream);
        $this->assertSame(403, $resStream->status());

        // Petición anónima a resolver cola con álbum FLAC
        $reqQueue = new Request(
            'POST',
            '/api/reproductor/resolver-cola',
            [],
            ['track_ids' => [$flacTrack->id]],
            ['REMOTE_ADDR' => '127.0.0.1']
        );
        $resQueue = $app->handle($reqQueue);
        $this->assertSame(403, $resQueue->status());

        // Para un usuario autenticado sí debe permitir el streaming
        $member = $this->createMember($app);
        /** @var AuthService $auth */
        $auth = $app->container()->get(AuthService::class);
        $auth->loginUser($member);

        $resMember = $app->handle($reqStream);
        $this->assertSame(200, $resMember->status());
    }
}
