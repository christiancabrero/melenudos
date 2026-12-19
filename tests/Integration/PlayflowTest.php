<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Application;
use App\Core\Env;
use App\Core\MigrationRunner;
use App\Core\Request;
use App\Models\User;
use App\Repositories\PlayflowRepository;
use App\Repositories\TrackRepository;
use App\Services\AuthService;

/**
 * Pruebas de integración de Playflow: sesiones compartidas, sincronización SSE, reloj y presencia.
 */
final class PlayflowTest extends IntegrationTestCase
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
        /** @var \App\Repositories\UserRepository $users */
        $users = $app->container()->get(\App\Repositories\UserRepository::class);
        return $users->create([
            'username' => 'admin_playflow',
            'email' => 'admin@playflow.com',
            'password_hash' => password_hash('SecurePass1234!', PASSWORD_BCRYPT),
            'display_name' => 'Host DJ',
            'role' => 'admin',
            'email_verified' => true,
            'is_active' => true,
        ]);
    }

    public function testPlayflowSessionCreationAndRoomAccess(): void
    {
        $app = $this->createApp();
        $host = $this->createAdmin($app);

        /** @var AuthService $auth */
        $auth = $app->container()->get(AuthService::class);
        $auth->loginUser($host);

        /** @var \App\Core\Csrf $csrf */
        $csrf = $app->container()->get(\App\Core\Csrf::class);
        $csrfToken = $csrf->token();

        // 1. Crear sala vía POST /playflow/crear
        $reqCreate = new Request(
            'POST',
            '/playflow/crear',
            [],
            [
                'name' => 'Sesión Rock Clásico',
                '_csrf' => $csrfToken,
            ],
            ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']
        );
        $resCreate = $app->handle($reqCreate);
        $this->assertSame(200, $resCreate->status());

        $data = json_decode((string) $resCreate->body(), true);
        $this->assertTrue($data['ok']);
        $this->assertNotEmpty($data['token']);
        $token = $data['token'];

        // 2. Acceder al índice de salas
        $reqIndex = new Request('GET', '/playflow', [], [], ['REMOTE_ADDR' => '127.0.0.1']);
        $resIndex = $app->handle($reqIndex);
        $this->assertSame(200, $resIndex->status());
        $this->assertStringContainsString('Sesión Rock Clásico', (string) $resIndex->body());

        // 3. Acceder a la sala en vivo
        $reqRoom = new Request('GET', '/playflow/' . $token, [], [], ['REMOTE_ADDR' => '127.0.0.1']);
        $resRoom = $app->handle($reqRoom);
        $this->assertSame(200, $resRoom->status());
        $this->assertStringContainsString('data-token="' . $token . '"', (string) $resRoom->body());
        $this->assertStringContainsString('Eres el DJ Anfitrión', (string) $resRoom->body());
    }

    public function testListenerJoinHeartbeatAndSseSyncEvents(): void
    {
        $app = $this->createApp();
        $host = $this->createAdmin($app);

        /** @var PlayflowRepository $playflow */
        $playflow = $app->container()->get(PlayflowRepository::class);

        /** @var TrackRepository $tracks */
        $tracks = $app->container()->get(TrackRepository::class);
        $track = $tracks->upsert([
            'file_path' => $this->storage . '/track_pf.mp3',
            'file_hash' => hash('sha256', 'mock_track_pf'),
            'file_size' => 2048,
            'file_mtime' => time(),
            'file_modified_at' => date('Y-m-d H:i:s'),
            'title' => 'Stairway to Heaven',
            'artist' => 'Led Zeppelin',
            'album' => 'Led Zeppelin IV',
            'format' => 'mp3',
            'codec' => 'mp3',
            'duration' => 482,
            'bitrate' => 320000,
            'sample_rate' => 44100,
            'bit_depth' => 16,
            'channels' => 2,
        ]);
        file_put_contents($track->filePath, 'mock mp3 bytes');

        $session = $playflow->createSession('Sala Zeppelin', $host->id, $track->id, [$track->id]);

        // 1. Comprobar calibración de reloj /api/time
        $reqTime = new Request('GET', '/api/time', [], [], ['REMOTE_ADDR' => '127.0.0.1']);
        $resTime = $app->handle($reqTime);
        $this->assertSame(200, $resTime->status());
        $timeData = json_decode((string) $resTime->body(), true);
        $this->assertArrayHasKey('server_time_ms', $timeData);
        $this->assertGreaterThan(0, $timeData['server_time_ms']);

        // 2. Unirse como oyente
        /** @var \App\Core\Csrf $csrf */
        $csrf = $app->container()->get(\App\Core\Csrf::class);
        $csrfToken = $csrf->token();

        $reqJoin = new Request(
            'POST',
            '/playflow/' . $session->token . '/unirse',
            [],
            [
                'display_name' => 'Oyente Amigo',
                'device_token' => 'dev_abc_123',
                '_csrf' => $csrfToken,
            ],
            ['REMOTE_ADDR' => '127.0.0.1']
        );
        $resJoin = $app->handle($reqJoin);
        $this->assertSame(200, $resJoin->status());
        $joinData = json_decode((string) $resJoin->body(), true);
        $this->assertTrue($joinData['ok']);
        $this->assertSame('dev_abc_123', $joinData['device_token']);

        // 3. El host emite sincronización (Play a los 45 segundos)
        /** @var AuthService $auth */
        $auth = $app->container()->get(AuthService::class);
        $auth->loginUser($host);
        $hostCsrfToken = $csrf->token();

        $reqSync = new Request(
            'POST',
            '/playflow/' . $session->token . '/sync',
            [],
            [
                'action' => 'play',
                'track_id' => $track->id,
                'position_ms' => 45000,
                'is_playing' => 1,
                'playback_rate' => 1.0,
                '_csrf' => $hostCsrfToken,
            ],
            ['REMOTE_ADDR' => '127.0.0.1']
        );
        $resSync = $app->handle($reqSync);
        $this->assertSame(200, $resSync->status());
        $syncData = json_decode((string) $resSync->body(), true);
        $this->assertTrue($syncData['ok']);

        // 4. Oyente recibe eventos vía SSE
        $reqSse = new Request(
            'GET',
            '/playflow/' . $session->token . '/sse',
            ['test_single' => '1', 'last_event_id' => '0'],
            [],
            ['REMOTE_ADDR' => '127.0.0.1']
        );
        $resSse = $app->handle($reqSse);
        $this->assertSame(200, $resSse->status());
        $this->assertStringContainsString('text/event-stream', (string) $resSse->getHeader('Content-Type'));
        $sseBody = (string) $resSse->body();
        $this->assertStringContainsString('event: play', $sseBody);
        $this->assertStringContainsString('"position_ms":45000', $sseBody);

        // 5. Oyente envía heartbeat
        $reqHeartbeat = new Request(
            'POST',
            '/playflow/' . $session->token . '/heartbeat',
            [],
            [
                'device_token' => 'dev_abc_123',
                'is_synced' => 1,
                '_csrf' => $hostCsrfToken,
            ],
            ['REMOTE_ADDR' => '127.0.0.1']
        );
        $resHeartbeat = $app->handle($reqHeartbeat);
        $this->assertSame(200, $resHeartbeat->status());
        $hbData = json_decode((string) $resHeartbeat->body(), true);
        $this->assertTrue($hbData['ok']);
        $this->assertTrue($hbData['is_playing']);

        // 6. Cerrar sala
        $reqClose = new Request(
            'POST',
            '/playflow/' . $session->token . '/cerrar',
            [],
            ['_csrf' => $hostCsrfToken],
            ['REMOTE_ADDR' => '127.0.0.1']
        );
        $resClose = $app->handle($reqClose);
        $this->assertSame(302, $resClose->status());
        $this->assertSame('/playflow', $resClose->getHeader('Location'));
    }

    public function testPlayflowChatQueueAdditionDeletionAndMyRoom(): void
    {
        $app = $this->createApp();
        $host = $this->createAdmin($app);

        /** @var AuthService $auth */
        $auth = $app->container()->get(AuthService::class);
        $auth->loginUser($host);

        /** @var \App\Core\Csrf $csrf */
        $csrf = $app->container()->get(\App\Core\Csrf::class);
        $csrfToken = $csrf->token();

        /** @var TrackRepository $tracks */
        $tracks = $app->container()->get(TrackRepository::class);
        $track1 = $tracks->upsert([
            'file_path' => $this->storage . '/track_pf_1.mp3',
            'file_hash' => hash('sha256', 'mock_track_pf_1'),
            'file_size' => 2048,
            'file_mtime' => time(),
            'file_modified_at' => date('Y-m-d H:i:s'),
            'title' => 'Song 1',
            'artist' => 'Artist 1',
            'album' => 'Album 1',
            'format' => 'mp3',
            'codec' => 'mp3',
            'duration' => 200,
            'bitrate' => 320000,
            'sample_rate' => 44100,
            'bit_depth' => 16,
            'channels' => 2,
        ]);
        $track2 = $tracks->upsert([
            'file_path' => $this->storage . '/track_pf_2.mp3',
            'file_hash' => hash('sha256', 'mock_track_pf_2'),
            'file_size' => 2048,
            'file_mtime' => time(),
            'file_modified_at' => date('Y-m-d H:i:s'),
            'title' => 'Song 2',
            'artist' => 'Artist 2',
            'album' => 'Album 2',
            'format' => 'mp3',
            'codec' => 'mp3',
            'duration' => 240,
            'bitrate' => 320000,
            'sample_rate' => 44100,
            'bit_depth' => 16,
            'channels' => 2,
        ]);

        /** @var PlayflowRepository $playflow */
        $playflow = $app->container()->get(PlayflowRepository::class);
        $session = $playflow->createSession('Sala de Prueba', $host->id, $track1->id, [$track1->id]);

        // 1. GET /playflow/mi-sala
        $reqMyRoom = new Request('GET', '/playflow/mi-sala', [], [], ['REMOTE_ADDR' => '127.0.0.1']);
        $resMyRoom = $app->handle($reqMyRoom);
        $this->assertSame(200, $resMyRoom->status());
        $myRoomData = json_decode((string) $resMyRoom->body(), true);
        $this->assertTrue($myRoomData['active']);
        $this->assertTrue($myRoomData['is_host']);
        $this->assertSame($session->token, $myRoomData['token']);

        // 2. POST /playflow/{token}/cola/anadir
        $reqAddQueue = new Request(
            'POST',
            '/playflow/' . $session->token . '/cola/anadir',
            [],
            [
                'track_ids' => [$track2->id],
                '_csrf' => $csrfToken,
            ],
            ['REMOTE_ADDR' => '127.0.0.1']
        );
        $resAddQueue = $app->handle($reqAddQueue);
        $this->assertSame(200, $resAddQueue->status());
        $queueData = json_decode((string) $resAddQueue->body(), true);
        $this->assertTrue($queueData['ok']);
        $this->assertSame([$track1->id, $track2->id], $queueData['queue']);

        // 3. POST /playflow/{token}/chat
        $reqChat = new Request(
            'POST',
            '/playflow/' . $session->token . '/chat',
            [],
            [
                'message' => '¡Hola a todos en la sala!',
                '_csrf' => $csrfToken,
            ],
            ['REMOTE_ADDR' => '127.0.0.1']
        );
        $resChat = $app->handle($reqChat);
        $this->assertSame(200, $resChat->status());
        $chatData = json_decode((string) $resChat->body(), true);
        $this->assertTrue($chatData['ok']);
        $this->assertSame('¡Hola a todos en la sala!', $chatData['message']['message']);
        $this->assertSame('Host DJ', $chatData['message']['display_name']);

        // 4. Verificar SSE incluye queue_change y chat_message
        $reqSse = new Request(
            'GET',
            '/playflow/' . $session->token . '/sse',
            ['test_single' => '1', 'last_event_id' => '0'],
            [],
            ['REMOTE_ADDR' => '127.0.0.1']
        );
        $resSse = $app->handle($reqSse);
        $this->assertSame(200, $resSse->status());
        $sseBody = (string) $resSse->body();
        $this->assertStringContainsString('event: queue_change', $sseBody);
        $this->assertStringContainsString('event: chat_message', $sseBody);
        $this->assertStringContainsString('¡Hola a todos en la sala!', $sseBody);

        // 5. POST /playflow/{token}/eliminar
        $reqDelete = new Request(
            'POST',
            '/playflow/' . $session->token . '/eliminar',
            [],
            ['_csrf' => $csrfToken],
            ['REMOTE_ADDR' => '127.0.0.1']
        );
        $resDelete = $app->handle($reqDelete);
        $this->assertSame(302, $resDelete->status());
        $this->assertSame('/playflow', $resDelete->getHeader('Location'));
        $this->assertNull($playflow->findByToken($session->token));
    }
}
