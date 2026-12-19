<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Core\Env;
use App\Core\HttpException;
use App\Core\PageRenderer;
use App\Core\Request;
use App\Core\Response;
use App\Models\Track;
use App\Repositories\PlayflowRepository;
use App\Repositories\TrackRepository;
use App\Services\AuthService;
use App\Services\SettingsService;

/**
 * Controlador de Playflow: salas de escucha compartida en tiempo real y sincronización SSE.
 */
final class PlayflowController
{
    public function __construct(
        private readonly PageRenderer $renderer,
        private readonly PlayflowRepository $playflow,
        private readonly TrackRepository $tracks,
        private readonly AuthService $auth,
        private readonly SettingsService $settings,
        private readonly Csrf $csrf,
    ) {
    }

    /**
     * Vista general de Playflow: listado de salas activas y formulario de creación.
     */
    public function index(Request $request): Response
    {
        $sessions = $this->playflow->listActiveSessions();
        $currentUser = $this->auth->currentUser();

        $mySessions = [];
        $communitySessions = [];

        if ($currentUser !== null) {
            foreach ($sessions as $s) {
                if ($s->hostUserId === $currentUser->id) {
                    $mySessions[] = $s;
                } else {
                    $communitySessions[] = $s;
                }
            }
        } else {
            $communitySessions = $sessions;
        }

        return $this->renderer->render('pages/playflow', [
            'title' => 'Playflow · Escucha Compartida',
            'sessions' => $sessions,
            'mySessions' => $mySessions,
            'communitySessions' => $communitySessions,
            'currentUser' => $currentUser,
            'csrfToken' => $this->csrf->token(),
        ]);
    }

    /**
     * Crea una nueva sala de Playflow.
     */
    public function create(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            if ($request->wantsJson()) {
                throw new HttpException(401, 'Debes iniciar sesión para crear una sala de Playflow.');
            }
            return Response::redirect('/acceso?redirect=/playflow');
        }

        $name = trim((string) $request->post('name', ''));
        if ($name === '') {
            $name = 'Sala de ' . $user->displayName;
        }

        $initialTrackId = (int) $request->post('track_id', '0');
        if ($initialTrackId <= 0) {
            $initialTrackId = null;
        }

        $queueRaw = $request->post('queue');
        $queueIds = [];
        if (is_array($queueRaw)) {
            $queueIds = array_values(array_filter(array_map('intval', $queueRaw), fn ($id) => $id > 0));
        }

        $session = $this->playflow->createSession($name, $user->id, $initialTrackId, $queueIds);

        // Registrar al creador como host
        $deviceToken = trim((string) ($request->post('device_token') ?? bin2hex(random_bytes(16))));
        $this->playflow->upsertMember(
            sessionId: $session->id,
            deviceToken: $deviceToken,
            displayName: $user->displayName,
            avatarUrl: $user->avatarPath,
            userId: $user->id,
            isHost: true,
            isSynced: true
        );

        if ($request->wantsJson()) {
            return Response::json([
                'ok' => true,
                'token' => $session->token,
                'redirect' => '/playflow/' . $session->token,
            ]);
        }

        return Response::redirect('/playflow/' . $session->token);
    }

    /**
     * Pantalla de sala de escucha compartida en vivo.
     */
    public function room(Request $request): Response
    {
        $token = (string) $request->param('token', '');
        $session = $this->playflow->findByToken($token);
        if ($session === null || !$session->isActive) {
            throw new HttpException(404, 'La sala de Playflow no existe o ha finalizado.');
        }

        $currentUser = $this->auth->currentUser();
        $isHost = $currentUser !== null && $currentUser->id === $session->hostUserId;

        $currentTrack = null;
        if ($session->currentTrackId !== null) {
            $currentTrack = $this->tracks->findById($session->currentTrackId);
        }

        $members = $this->playflow->listMembers($session->id, 90);
        $queueTrackIds = $session->queueTrackIds();
        $queueTracks = [];
        if ($queueTrackIds !== []) {
            $foundTracks = [];
            foreach ($this->tracks->findByIds($queueTrackIds) as $t) {
                $foundTracks[$t->id] = $t;
            }
            foreach ($queueTrackIds as $tid) {
                if (isset($foundTracks[$tid])) {
                    $queueTracks[] = $foundTracks[$tid];
                }
            }
        }

        $serverNowMs = (int) round(microtime(true) * 1000);
        $currentExpectedPosMs = $session->expectedPositionMs($serverNowMs);

        $chatEnabled = $this->settings->isPlayflowChatEnabled();
        $messages = $chatEnabled ? $this->playflow->listMessages($session->id, 40) : [];

        return $this->renderer->render('pages/playflow-room', [
            'title' => $session->name . ' · Playflow',
            'session' => $session,
            'currentTrack' => $currentTrack,
            'queueTracks' => $queueTracks,
            'members' => $members,
            'isHost' => $isHost,
            'serverNowMs' => $serverNowMs,
            'currentExpectedPosMs' => $currentExpectedPosMs,
            'currentUser' => $currentUser,
            'csrfToken' => $this->csrf->token(),
            'chatEnabled' => $chatEnabled,
            'messages' => $messages,
        ]);
    }

    /**
     * Unirse como oyente a una sala existente.
     */
    public function join(Request $request): Response
    {
        $token = (string) $request->param('token', '');
        $session = $this->playflow->findByToken($token);
        if ($session === null || !$session->isActive) {
            throw new HttpException(404, 'Sala no encontrada.');
        }

        $user = $this->auth->currentUser();
        $deviceToken = trim((string) ($request->post('device_token') ?? ''));
        if ($deviceToken === '') {
            $deviceToken = bin2hex(random_bytes(16));
        }

        $displayName = trim((string) $request->post('display_name', ''));
        if ($displayName === '') {
            $displayName = $user !== null ? $user->displayName : 'Oyente ' . substr($deviceToken, 0, 4);
        }

        $avatarUrl = $user?->avatarPath;
        $isHost = $user !== null && $user->id === $session->hostUserId;

        $member = $this->playflow->upsertMember(
            sessionId: $session->id,
            deviceToken: $deviceToken,
            displayName: $displayName,
            avatarUrl: $avatarUrl,
            userId: $user?->id,
            isHost: $isHost,
            isSynced: true
        );

        // Notificar a la sala
        $this->playflow->recordEvent($session->id, 'member_joined', [
            'member_id' => $member->id,
            'display_name' => $member->displayName,
            'avatar_url' => $member->avatarUrl,
            'is_host' => $member->isHost,
        ]);

        $serverNowMs = (int) round(microtime(true) * 1000);

        return Response::json([
            'ok' => true,
            'device_token' => $deviceToken,
            'session' => [
                'token' => $session->token,
                'name' => $session->name,
                'current_track_id' => $session->currentTrackId,
                'position_ms' => $session->expectedPositionMs($serverNowMs),
                'is_playing' => $session->isPlaying,
                'playback_rate' => $session->playbackRate,
                'server_time_ms' => $serverNowMs,
            ],
        ]);
    }

    /**
     * Abandonar la sala.
     */
    public function leave(Request $request): Response
    {
        $token = (string) $request->param('token', '');
        $session = $this->playflow->findByToken($token);
        if ($session === null) {
            return Response::json(['ok' => true]);
        }

        $deviceToken = trim((string) $request->post('device_token', ''));
        if ($deviceToken !== '') {
            $this->playflow->removeMember($session->id, $deviceToken);
            $this->playflow->recordEvent($session->id, 'member_left', [
                'device_token' => $deviceToken,
            ]);
        }

        return Response::json(['ok' => true]);
    }

    /**
     * Heartbeat del cliente para mantener presencia e informar si está sincronizado.
     */
    public function heartbeat(Request $request): Response
    {
        $token = (string) $request->param('token', '');
        $session = $this->playflow->findByToken($token);
        if ($session === null || !$session->isActive) {
            return Response::json(['ok' => false, 'error' => 'closed'], 404);
        }

        $deviceToken = trim((string) $request->post('device_token', ''));
        $isSynced = (bool) $request->post('is_synced', true);

        if ($deviceToken !== '') {
            $this->playflow->updateMemberHeartbeat($session->id, $deviceToken, $isSynced);
        }

        $serverNowMs = (int) round(microtime(true) * 1000);
        return Response::json([
            'ok' => true,
            'server_time_ms' => $serverNowMs,
            'expected_position_ms' => $session->expectedPositionMs($serverNowMs),
            'is_playing' => $session->isPlaying,
            'current_track_id' => $session->currentTrackId,
        ]);
    }

    /**
     * Sincronización enviada por el DJ / Host (o delegados): play, pause, seek, track_change, queue_change.
     */
    public function sync(Request $request): Response
    {
        $token = (string) $request->param('token', '');
        $session = $this->playflow->findByToken($token);
        if ($session === null || !$session->isActive) {
            throw new HttpException(404, 'Sala no encontrada o inactiva.');
        }

        $user = $this->auth->currentUser();
        if ($user === null || $user->id !== $session->hostUserId) {
            throw new HttpException(403, 'Solo el DJ anfitrión de la sala puede controlar la reproducción compartida.');
        }

        $action = trim((string) $request->post('action', 'sync'));
        $trackId = $request->post('track_id') !== null ? (int) $request->post('track_id') : $session->currentTrackId;
        $positionMs = (int) $request->post('position_ms', '0');
        $isPlaying = (bool) $request->post('is_playing', false);
        $rate = (float) $request->post('playback_rate', '1.0');
        if ($rate <= 0.1 || $rate > 4.0) {
            $rate = 1.0;
        }

        $queueRaw = $request->post('queue');
        $queueIds = null;
        if (is_array($queueRaw)) {
            $queueIds = array_values(array_filter(array_map('intval', $queueRaw), fn ($id) => $id > 0));
        }

        $this->playflow->updatePlaybackState(
            sessionId: $session->id,
            trackId: $trackId,
            positionMs: $positionMs,
            isPlaying: $isPlaying,
            rate: $rate,
            queueTrackIds: $queueIds
        );

        $nowMs = (int) round(microtime(true) * 1000);

        // Emitir evento a todos los miembros de la sala mediante SSE
        $this->playflow->recordEvent($session->id, $action, [
            'track_id' => $trackId,
            'position_ms' => $positionMs,
            'is_playing' => $isPlaying,
            'playback_rate' => $rate,
            'queue' => $queueIds,
            'server_time_ms' => $nowMs,
        ]);

        return Response::json([
            'ok' => true,
            'action' => $action,
            'server_time_ms' => $nowMs,
        ]);
    }

    /**
     * Cierra la sala. Solo el host puede cerrarla.
     */
    public function close(Request $request): Response
    {
        $token = (string) $request->param('token', '');
        $session = $this->playflow->findByToken($token);
        if ($session === null) {
            throw new HttpException(404, 'Sala no encontrada.');
        }

        $user = $this->auth->currentUser();
        if ($user === null || ($user->id !== $session->hostUserId && $user->role !== 'admin')) {
            throw new HttpException(403, 'No tienes permisos para cerrar esta sala.');
        }

        $this->playflow->closeSession($session->id);

        if ($request->wantsJson()) {
            return Response::json(['ok' => true]);
        }

        return Response::redirect('/playflow');
    }

    /**
     * Elimina permanentemente la sala. Solo el anfitrión o un admin pueden eliminarla.
     */
    public function delete(Request $request): Response
    {
        $token = (string) $request->param('token', '');
        $session = $this->playflow->findByToken($token);
        if ($session === null) {
            throw new HttpException(404, 'Sala no encontrada.');
        }

        $user = $this->auth->currentUser();
        if ($user === null || ($user->id !== $session->hostUserId && $user->role !== 'admin')) {
            throw new HttpException(403, 'No tienes permisos para eliminar esta sala.');
        }

        $this->playflow->deleteSession($session->id);

        if ($request->wantsJson()) {
            return Response::json(['ok' => true]);
        }

        return Response::redirect('/playflow');
    }

    /**
     * Envía un mensaje de chat a la sala de Playflow.
     */
    public function chat(Request $request): Response
    {
        $token = (string) $request->param('token', '');
        $session = $this->playflow->findByToken($token);
        if ($session === null || !$session->isActive) {
            throw new HttpException(404, 'Sala no encontrada o inactiva.');
        }

        $user = $this->auth->currentUser();
        if ($user === null) {
            throw new HttpException(401, 'Debes iniciar sesión para participar en el chat.');
        }

        if (!$this->settings->isPlayflowChatEnabled()) {
            throw new HttpException(403, 'El chat de Playflow está deshabilitado por la administración.');
        }

        $message = trim((string) $request->post('message', ''));
        if ($message === '') {
            throw new HttpException(422, 'El mensaje no puede estar vacío.');
        }
        if (mb_strlen($message) > 500) {
            $message = mb_substr($message, 0, 500);
        }

        $msgData = $this->playflow->createMessage(
            sessionId: $session->id,
            userId: $user->id,
            displayName: $user->displayName,
            avatarUrl: $user->avatarPath,
            message: $message
        );

        return Response::json([
            'ok' => true,
            'message' => $msgData,
        ]);
    }

    /**
     * Añade pistas a la cola compartida de la sala.
     */
    public function addTracksToQueue(Request $request): Response
    {
        $token = (string) $request->param('token', '');
        $session = $this->playflow->findByToken($token);
        if ($session === null || !$session->isActive) {
            throw new HttpException(404, 'Sala no encontrada o inactiva.');
        }

        $user = $this->auth->currentUser();
        if ($user === null) {
            throw new HttpException(401, 'Debes iniciar sesión para modificar la cola.');
        }

        $trackIdsRaw = $request->post('track_ids');
        $trackIds = [];
        if (is_array($trackIdsRaw)) {
            $trackIds = array_values(array_filter(array_map('intval', $trackIdsRaw), fn ($id) => $id > 0));
        } elseif ($request->post('track_id') !== null) {
            $singleId = (int) $request->post('track_id');
            if ($singleId > 0) {
                $trackIds[] = $singleId;
            }
        }

        if ($trackIds === []) {
            throw new HttpException(422, 'No se proporcionaron canciones válidas para añadir.');
        }

        $updatedQueue = $this->playflow->addTracksToQueue($session->id, $trackIds);

        return Response::json([
            'ok' => true,
            'queue' => $updatedQueue,
            'count' => count($updatedQueue),
        ]);
    }

    /**
     * Devuelve información de la sala activa propia del usuario o la sala comunitaria activa.
     */
    public function myRoom(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::json(['active' => false, 'error' => 'unauthenticated']);
        }

        $mySession = $this->playflow->findActiveSessionByHost($user->id);
        if ($mySession !== null) {
            return Response::json([
                'active' => true,
                'is_host' => true,
                'token' => $mySession->token,
                'name' => $mySession->name,
            ]);
        }

        $activeSessions = $this->playflow->listActiveSessions(1);
        if ($activeSessions !== []) {
            return Response::json([
                'active' => true,
                'is_host' => false,
                'token' => $activeSessions[0]->token,
                'name' => $activeSessions[0]->name,
            ]);
        }

        return Response::json(['active' => false]);
    }

    /**
     * Canal Server-Sent Events (SSE) en tiempo real para sincronización de audio.
     */
    public function sse(Request $request): Response
    {
        $token = (string) $request->param('token', '');
        $session = $this->playflow->findByToken($token);
        if ($session === null || !$session->isActive) {
            throw new HttpException(404, 'Sala no encontrada.');
        }

        $rawLastId = $request->header('Last-Event-ID') ?? $request->query('last_event_id', '0');
        $lastEventId = max(0, (int) $rawLastId);

        $headers = [
            'Content-Type' => 'text/event-stream; charset=utf-8',
            'Cache-Control' => 'no-cache, no-transform',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ];

        // En entornos de testing no bloqueamos en bucle continuo para no suspender PHPUnit
        if (Env::get('APP_ENV') === 'testing' || $request->query('test_single') === '1') {
            $events = $this->playflow->getEventsSince($session->id, $lastEventId, 50);
            $output = "retry: 1500\n\n";
            foreach ($events as $event) {
                $output .= "id: {$event->id}\n";
                $output .= "event: {$event->eventType}\n";
                $output .= 'data: ' . json_encode($event->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n\n";
            }
            return new Response($output, 200, $headers);
        }

        // En ejecución web real: SSE streaming continuo con ventana de 25 segundos
        // Liberación regular de workers PHP-FPM con reconexión automática transparente
        if (function_exists('apache_setenv')) {
            @apache_setenv('no-gzip', '1');
        }
        @ini_set('zlib.output_compression', '0');
        @ini_set('implicit_flush', '1');

        header('Content-Type: text/event-stream; charset=utf-8');
        header('Cache-Control: no-cache, no-transform');
        header('Connection: keep-alive');
        header('X-Accel-Buffering: no');

        echo "retry: 1500\n\n";
        @ob_flush();
        @flush();

        $startTime = time();
        $windowSeconds = 25; // 25s por worker según docs/research/sse-playflow.md
        $lastHeartbeat = time();

        while ((time() - $startTime) < $windowSeconds) {
            if (connection_aborted()) {
                break;
            }

            $events = $this->playflow->getEventsSince($session->id, $lastEventId, 50);
            if ($events !== []) {
                foreach ($events as $event) {
                    echo "id: {$event->id}\n";
                    echo "event: {$event->eventType}\n";
                    echo 'data: ' . json_encode($event->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n\n";
                    $lastEventId = $event->id;
                }
                @ob_flush();
                @flush();
            }

            if ((time() - $lastHeartbeat) >= 8) {
                $nowMs = (int) round(microtime(true) * 1000);
                echo ": heartbeat {$nowMs}\n\n";
                @ob_flush();
                @flush();
                $lastHeartbeat = time();
            }

            usleep(400000); // 400ms polling en la BD MariaDB
        }

        if (function_exists('gc_collect_cycles')) {
            gc_collect_cycles();
        }

        exit(0);
    }

    /**
     * Endpoint ligero para calibración de reloj y latencia (RTT) entre clientes y servidor.
     */
    public function time(Request $request): Response
    {
        return Response::json([
            'server_time_ms' => (int) round(microtime(true) * 1000),
        ]);
    }
}
