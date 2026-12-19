<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Track;
use App\Repositories\ArtistRepository;
use App\Repositories\FavoriteRepository;
use App\Repositories\PlaybackRepository;
use App\Repositories\PlaylistRepository;
use App\Repositories\TrackRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\SettingsService;

/**
 * Controlador JSON del reproductor HTML5 Audio y colas independientes por usuario y dispositivo
 * (Fase 4 · Módulo 4).
 */
final class PlayerController
{
    public function __construct(
        private readonly PlaybackRepository $playback,
        private readonly TrackRepository $tracks,
        private readonly ArtistRepository $artists,
        private readonly UserRepository $users,
        private readonly AuthService $auth,
        private readonly \App\Core\PageRenderer $pages,
        private readonly ?PlaylistRepository $playlists = null,
        private readonly ?FavoriteRepository $favorites = null,
        private readonly ?SettingsService $settings = null,
    ) {
    }

    /**
     * Vista de cola independiente en ventana/pestaña separada o menú lateral (`/cola`).
     */
    public function viewQueue(Request $request): Response
    {
        $user = $this->auth->currentUser();
        $queueTracks = [];
        $currentIndex = 0;

        if ($user !== null) {
            $deviceId = trim((string) $request->query('device_id', 'web-default'));
            $session = $this->playback->getSession($user->id, $deviceId);
            if ($session === null) {
                $session = $this->playback->getLatestSessionForUser($user->id);
            }
            if ($session !== null) {
                $queueIds = $this->decodeIds((string) ($session['queue_json'] ?? '[]'));
                $currentIndex = (int) ($session['queue_index'] ?? 0);
                $ratingsMap = ($this->favorites !== null) ? $this->favorites->ratingsMapForUser($user->id) : [];
                $likedMap = ($this->favorites !== null) ? $this->favorites->likedMapForUser($user->id) : [];
                $tracksById = [];
                foreach ($this->tracks->findByIds($queueIds) as $t) {
                    $tracksById[$t->id] = $t;
                }
                foreach ($queueIds as $id) {
                    if (isset($tracksById[$id])) {
                        $queueTracks[] = $this->formatQueueTrack(
                            $tracksById[$id],
                            false,
                            0,
                            $ratingsMap[$id] ?? 0,
                            !empty($likedMap[$id])
                        );
                    }
                }
            }
        }

        return $this->pages->render('pages/queue', [
            'title' => 'Cola de reproducción',
            'queueTracks' => $queueTracks,
            'currentIndex' => $currentIndex,
        ]);
    }

    /**
     * Recupera el estado de reproducción y cola para `(usuario, device_id)`.
     */
    public function getState(Request $request): Response
    {
        $user = $this->auth->currentUser();
        $deviceId = trim((string) $request->query('device_id', 'web-default'));

        if ($user === null) {
            return Response::json([
                'authenticated' => false,
                'state' => null,
            ]);
        }

        $prefs = $this->users->getPreferences($user->id);
        $session = $this->playback->getSession($user->id, $deviceId);
        if ($session === null && (string) $request->query('fallback_latest', '1') === '1') {
            $session = $this->playback->getLatestSessionForUser($user->id);
        }

        if ($session === null) {
            return Response::json([
                'authenticated' => true,
                'state' => [
                    'device_id' => $deviceId,
                    'current_track_id' => null,
                    'queue' => [],
                    'original_queue_ids' => [],
                    'queue_index' => 0,
                    'position_sec' => 0.0,
                    'is_playing' => false,
                    'volume' => $prefs->volume,
                    'is_muted' => false,
                    'shuffle_enabled' => $prefs->shuffle,
                    'repeat_mode' => $prefs->repeatMode,
                    'stream_quality' => $prefs->defaultQuality,
                ],
            ]);
        }

        $queueIds = $this->decodeIds((string) ($session['queue_json'] ?? '[]'));
        $origQueueIds = $this->decodeIds((string) ($session['original_queue_json'] ?? '[]'));
        $ratingsMap = ($this->favorites !== null) ? $this->favorites->ratingsMapForUser($user->id) : [];
        $likedMap = ($this->favorites !== null) ? $this->favorites->likedMapForUser($user->id) : [];
        $queueTracks = array_map(
            fn (Track $t) => $this->formatQueueTrack(
                $t,
                false,
                0,
                $ratingsMap[$t->id] ?? 0,
                !empty($likedMap[$t->id])
            ),
            $this->tracks->findByIds($queueIds)
        );

        return Response::json([
            'authenticated' => true,
            'state' => [
                'device_id' => (string) $session['device_id'],
                'current_track_id' => isset($session['current_track_id']) ? (int) $session['current_track_id'] : null,
                'queue' => $queueTracks,
                'original_queue_ids' => $origQueueIds,
                'queue_index' => (int) ($session['queue_index'] ?? 0),
                'position_sec' => (float) ($session['position_sec'] ?? 0.0),
                'is_playing' => (bool) (int) ($session['is_playing'] ?? 0),
                'volume' => (int) ($session['volume'] ?? $prefs->volume),
                'is_muted' => (bool) (int) ($session['is_muted'] ?? 0),
                'shuffle_enabled' => (bool) (int) ($session['shuffle_enabled'] ?? 0),
                'repeat_mode' => (string) ($session['repeat_mode'] ?? 'off'),
                'stream_quality' => (int) ($session['stream_quality'] ?? $prefs->defaultQuality),
            ],
        ]);
    }

    /**
     * Guarda el estado de reproducción y cola para `(usuario, device_id)`.
     */
    public function saveState(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::json(['status' => 'anonymous']);
        }

        $deviceId = trim((string) $request->input('device_id', 'web-default'));
        $queueIds = $this->normalizeIntArray($request->input('queue_ids', []));
        $origQueueIds = $this->normalizeIntArray($request->input('original_queue_ids', $queueIds));

        $this->playback->saveSession($user->id, $deviceId, [
            'device_name' => (string) $request->input('device_name', 'Navegador web'),
            'current_track_id' => $request->input('current_track_id'),
            'queue_ids' => $queueIds,
            'original_queue_ids' => $origQueueIds,
            'queue_index' => (int) $request->input('queue_index', 0),
            'position_sec' => (float) $request->input('position_sec', 0.0),
            'is_playing' => (string) $request->input('is_playing', '0') === '1' || $request->input('is_playing') === true,
            'volume' => (int) $request->input('volume', 80),
            'is_muted' => (string) $request->input('is_muted', '0') === '1' || $request->input('is_muted') === true,
            'shuffle_enabled' => (string) $request->input('shuffle_enabled', '0') === '1' || $request->input('shuffle_enabled') === true,
            'repeat_mode' => (string) $request->input('repeat_mode', 'off'),
            'stream_quality' => (int) $request->input('stream_quality', 0),
        ]);

        return Response::json(['status' => 'ok']);
    }

    /**
     * Resuelve pistas individuales, álbumes, artistas o carpetas de directorio en objetos
     * listos para la cola del reproductor.
     */
    public function resolveQueueTracks(Request $request): Response
    {
        $user = $this->auth->currentUser();
        $isAnon = ($user === null);

        if ($isAnon && $this->settings !== null) {
            $restricted = $this->settings->getBool('private_mode') || $this->settings->getBool('restrict_playback');
            if ($restricted) {
                throw new HttpException(401, 'La reproducción de audio está restringida a usuarios registrados.');
            }
        }

        $all = $request->all();
        $trackIds = $this->normalizeIntArray($all['track_ids'] ?? []);
        $albumIds = $this->normalizeIntArray($all['album_ids'] ?? []);
        $artistIds = $this->normalizeIntArray($all['artist_ids'] ?? []);
        $playlistIds = $this->normalizeIntArray($all['playlist_ids'] ?? []);
        $includeFavorites = !empty($all['favorites']) && $all['favorites'] !== '0';

        $rawDirs = $all['dir_paths'] ?? [];
        if (is_string($rawDirs) && $rawDirs !== '') {
            $decoded = json_decode($rawDirs, true);
            $rawDirs = is_array($decoded) ? $decoded : [$rawDirs];
        }
        $dirPaths = is_array($rawDirs) ? array_values(array_map('strval', $rawDirs)) : [];

        /** @var list<Track> $resolved */
        $resolved = [];
        $seen = [];

        $appendTracks = static function (array $list) use (&$resolved, &$seen): void {
            foreach ($list as $t) {
                if (!isset($seen[$t->id])) {
                    $seen[$t->id] = true;
                    $resolved[] = $t;
                }
            }
        };

        if ($trackIds !== []) {
            $appendTracks($this->tracks->findByIds($trackIds));
        }
        if ($albumIds !== []) {
            $appendTracks($this->tracks->listByAlbums($albumIds));
        }
        if ($artistIds !== []) {
            $appendTracks($this->tracks->listByArtists($artistIds));
        }
        if ($playlistIds !== [] && $this->playlists !== null) {
            $appendTracks($this->playlists->listTracksForPlaylists($playlistIds));
        }
        if ($includeFavorites && $user !== null && $this->favorites !== null) {
            $appendTracks($this->favorites->listFavoriteTracks($user->id));
        }
        if ($dirPaths !== []) {
            $appendTracks($this->tracks->listByDirectoryPaths($dirPaths));
        }

        $flacRestricted = $isAnon && $this->settings !== null
            && ($this->settings->getBool('private_mode') || $this->settings->getBool('restrict_flac_playback'));
        if ($flacRestricted) {
            $prevCount = count($resolved);
            $resolved = array_values(array_filter(
                $resolved,
                static fn (Track $t): bool => strtolower($t->format) !== 'flac' && !$t->isLossless
            ));
            if ($prevCount > 0 && empty($resolved)) {
                throw new HttpException(403, 'La reproducción de álbumes y pistas en formato FLAC está restringida a usuarios registrados.');
            }
        }

        $coversRestricted = $isAnon && $this->settings !== null
            && ($this->settings->getBool('private_mode') || $this->settings->getBool('restrict_covers'));

        $role = $user !== null ? $user->role : 'anon';
        $maxTrackSeconds = $this->settings !== null ? (int) $this->settings->get('limit_track_sec_' . $role) : 0;
        $ratingsMap = ($user !== null && $this->favorites !== null) ? $this->favorites->ratingsMapForUser($user->id) : [];
        $likedMap = ($user !== null && $this->favorites !== null) ? $this->favorites->likedMapForUser($user->id) : [];

        return Response::json([
            'tracks' => array_map(
                fn (Track $t) => $this->formatQueueTrack(
                    $t,
                    $coversRestricted,
                    $maxTrackSeconds,
                    $ratingsMap[$t->id] ?? 0,
                    !empty($likedMap[$t->id])
                ),
                $resolved
            ),
        ]);
    }

    /**
     * Registra un evento de reproducción (`playback_history` y `track_stats`).
     */
    public function recordPlayEvent(Request $request): Response
    {
        $trackId = (int) $request->input('track_id', 0);
        if ($trackId <= 0) {
            throw new HttpException(400, 'ID de pista no válido.');
        }

        $track = $this->tracks->findById($trackId);
        if ($track === null || $track->isMissing) {
            throw new HttpException(404, 'Pista no encontrada.');
        }

        $user = $this->auth->currentUser();
        $deviceId = trim((string) $request->input('device_id', 'web-default'));
        $playedSeconds = max(0, (int) $request->input('played_seconds', (int) round($track->duration)));
        $completed = (string) $request->input('completed', '1') !== '0';

        $this->playback->recordPlay($track->id, $user?->id, $deviceId, $playedSeconds, $completed);

        return Response::json([
            'status' => 'ok',
            'track_id' => $track->id,
        ]);
    }

    /**
     * @return array<string,mixed>
     */
    private function formatQueueTrack(
        Track $track,
        bool $coversRestricted = false,
        int $maxTrackSeconds = 0,
        int $userRating = 0,
        bool $isLiked = false
    ): array {
        return [
            'id' => $track->id,
            'title' => $track->title,
            'artist_id' => $track->artistId,
            'artist_name' => $track->artistName,
            'album_id' => $track->albumId,
            'album_title' => $track->albumTitle,
            'duration' => $track->duration,
            'max_seconds' => $maxTrackSeconds > 0 ? $maxTrackSeconds : null,
            'duration_formatted' => $track->formattedDuration(),
            'format' => $track->format,
            'codec' => $track->codec,
            'bitrate' => $track->bitrate,
            'bitrate_formatted' => $track->formattedBitrate(),
            'sample_rate' => $track->sampleRate,
            'sample_rate_formatted' => $track->formattedSampleRate(),
            'technical_badge' => $track->technicalBadge(),
            'is_lossless' => $track->isLossless,
            'cover_url' => $coversRestricted ? '' : $track->coverUrl(),
            'stream_url' => '/stream/' . $track->id,
            'rating' => $userRating,
            'user_rating' => $userRating,
            'is_liked' => $isLiked,
        ];
    }

    /**
     * @return list<int>
     */
    private function decodeIds(string $json): array
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return [];
        }
        return $this->normalizeIntArray($decoded);
    }

    /**
     * @return list<int>
     */
    private function normalizeIntArray(mixed $raw): array
    {
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : explode(',', $raw);
        }
        if (!is_array($raw)) {
            return [];
        }
        return array_values(array_filter(array_map('intval', $raw), static fn(int $v): bool => $v > 0));
    }
}
