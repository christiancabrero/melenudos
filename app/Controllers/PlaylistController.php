<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\PageRenderer;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\Playlist;
use App\Repositories\PlaylistRepository;
use App\Repositories\TrackRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\SettingsService;

/**
 * Gestión de listas de reproducción personales y públicas (Fase 4 · `/listas`).
 */
final class PlaylistController
{
    public function __construct(
        private readonly PlaylistRepository $playlists,
        private readonly TrackRepository $tracks,
        private readonly UserRepository $users,
        private readonly AuthService $auth,
        private readonly SettingsService $settings,
        private readonly PageRenderer $pages,
        private readonly Session $session,
    ) {
    }

    public function index(Request $request): Response
    {
        $user = $this->auth->currentUser();
        $isRestricted = $user === null && (
            $this->settings->getBool('private_mode') || $this->settings->getBool('restrict_playlists')
        );

        $myPlaylists = ($user !== null) ? $this->playlists->listByUser($user->id) : [];
        $publicPlaylists = $isRestricted ? [] : $this->playlists->listPublic($user?->id, 40);

        return $this->pages->render('pages/playlists', [
            'title' => 'Listas de reproducción',
            'myPlaylists' => $myPlaylists,
            'publicPlaylists' => $publicPlaylists,
            'isRestricted' => $isRestricted,
        ]);
    }

    public function show(Request $request): Response
    {
        $id = (int) $request->param('id', '0');
        $playlist = $id > 0 ? $this->playlists->findById($id) : null;
        if ($playlist === null) {
            throw new HttpException(404, 'La lista de reproducción solicitada no existe.');
        }

        $user = $this->auth->currentUser();
        $isOwner = ($user !== null && ($user->id === $playlist->userId || $user->isAdmin()));
        if (!$playlist->isPublic && !$isOwner) {
            throw new HttpException(403, 'Esta lista de reproducción es privada.');
        }

        $tracks = $this->playlists->listTracks($playlist->id);

        if ($this->isExplicitJsonRequest($request)) {
            return $this->showJson($request);
        }
        $viewMode = strtolower((string) $request->query('view', ''));
        if (!in_array($viewMode, ['visual', 'technical'], true)) {
            $prefView = ($user !== null)
                ? $this->users->getPreferences($user->id)->defaultView
                : $this->settings->getString('default_view');
            $viewMode = str_contains($prefView, 'technical') ? 'technical' : 'visual';
        }

        $visibleColumns = ($user !== null)
            ? $this->users->getPreferences($user->id)->visibleTechnicalColumns()
            : \App\Models\UserPreferences::DEFAULT_TECHNICAL_COLUMNS;

        return $this->pages->render('pages/playlist', [
            'title' => $playlist->name,
            'playlist' => $playlist,
            'tracks' => $tracks,
            'isOwner' => $isOwner,
            'viewMode' => $viewMode,
            'visibleColumns' => $visibleColumns,
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            throw new HttpException(401, 'Inicia sesión para crear una lista de reproducción.');
        }

        $name = trim((string) $request->input('name', ''));
        $description = trim((string) $request->input('description', ''));
        $isPublic = !empty($request->input('is_public')) && $request->input('is_public') !== '0';

        if ($name === '' || mb_strlen($name) > 140) {
            if ($this->isJsonRequest($request)) {
                return Response::json(['error' => 'El nombre de la lista debe tener entre 1 y 140 caracteres.'], 422);
            }
            $this->session->set('_flash', [
                'type' => 'error',
                'message' => 'El nombre de la lista debe tener entre 1 y 140 caracteres.',
            ]);
            return Response::redirect('/listas');
        }

        $playlist = $this->playlists->create($user->id, $name, $description, $isPublic);

        $trackIds = $this->resolveRequestedTrackIds($request->all());
        $addedCount = 0;
        if ($trackIds !== []) {
            $addedCount = $this->playlists->addTracks($playlist->id, $trackIds);
            $playlist = $this->playlists->findById($playlist->id) ?? $playlist;
        }

        if ($this->isJsonRequest($request)) {
            return Response::json([
                'status' => 'ok',
                'playlist' => $playlist->toArray(),
                'added_count' => $addedCount,
            ], 201);
        }

        $this->session->set('_flash', [
            'type' => 'info',
            'message' => $addedCount > 0
                ? "Lista «{$playlist->name}» creada con {$addedCount} pistas."
                : "Lista «{$playlist->name}» creada.",
        ]);
        return Response::redirect('/listas/' . $playlist->id);
    }

    public function update(Request $request): Response
    {
        $playlist = $this->requireOwnedPlaylist($request);
        $name = trim((string) $request->input('name', $playlist->name));
        $description = trim((string) $request->input('description', ''));
        $isPublic = !empty($request->input('is_public')) && $request->input('is_public') !== '0';

        if ($name === '' || mb_strlen($name) > 140) {
            $this->session->set('_flash', [
                'type' => 'error',
                'message' => 'El nombre de la lista debe tener entre 1 y 140 caracteres.',
            ]);
            return Response::redirect('/listas/' . $playlist->id);
        }

        $updated = $this->playlists->update($playlist->id, $name, $description, $isPublic);
        if ($this->isJsonRequest($request)) {
            return Response::json([
                'status' => 'ok',
                'playlist' => ($updated ?? $playlist)->toArray(),
            ]);
        }

        $this->session->set('_flash', [
            'type' => 'info',
            'message' => 'Lista de reproducción actualizada.',
        ]);
        return Response::redirect('/listas/' . $playlist->id);
    }

    public function delete(Request $request): Response
    {
        $playlist = $this->requireOwnedPlaylist($request);
        $this->playlists->delete($playlist->id);

        if ($this->isJsonRequest($request)) {
            return Response::json(['status' => 'ok']);
        }

        $this->session->set('_flash', [
            'type' => 'info',
            'message' => "Lista «{$playlist->name}» eliminada.",
        ]);
        return Response::redirect('/listas');
    }

    public function addTracksJson(Request $request): Response
    {
        $playlist = $this->requireOwnedPlaylist($request);
        $trackIds = $this->resolveRequestedTrackIds($request->all());
        $added = $this->playlists->addTracks($playlist->id, $trackIds);
        $updated = $this->playlists->findById($playlist->id) ?? $playlist;

        return Response::json([
            'status' => 'ok',
            'added_count' => $added,
            'playlist' => $updated->toArray(),
        ]);
    }

    public function removeTrack(Request $request): Response
    {
        $playlist = $this->requireOwnedPlaylist($request);
        $trackId = (int) ($request->param('trackId') ?? $request->input('track_id', 0));
        if ($trackId > 0) {
            $this->playlists->removeTrack($playlist->id, $trackId);
        }

        $updated = $this->playlists->findById($playlist->id) ?? $playlist;
        if ($this->isJsonRequest($request)) {
            return Response::json([
                'status' => 'ok',
                'playlist' => $updated->toArray(),
            ]);
        }

        $this->session->set('_flash', [
            'type' => 'info',
            'message' => 'Pista eliminada de la lista.',
        ]);
        return Response::redirect('/listas/' . $playlist->id);
    }

    public function reorderTracks(Request $request): Response
    {
        $playlist = $this->requireOwnedPlaylist($request);
        $orderedIds = $this->normalizeIntArray($request->input('track_ids', []));
        if ($orderedIds !== []) {
            $this->playlists->reorderTracks($playlist->id, $orderedIds);
        }

        return Response::json([
            'status' => 'ok',
            'message' => 'Orden de pistas actualizado.',
        ]);
    }

    public function listUserPlaylistsJson(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            throw new HttpException(401, 'Inicia sesión para gestionar tus listas.');
        }

        $lists = array_map(
            static fn (Playlist $p): array => $p->toArray(),
            $this->playlists->listByUser($user->id)
        );
        return Response::json(['playlists' => $lists]);
    }

    private function requireOwnedPlaylist(Request $request): Playlist
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            throw new HttpException(401, 'Inicia sesión para modificar listas de reproducción.');
        }

        $id = (int) ($request->param('id') ?? $request->input('playlist_id', 0));
        $playlist = $id > 0 ? $this->playlists->findById($id) : null;
        if ($playlist === null) {
            throw new HttpException(404, 'Lista de reproducción no encontrada.');
        }

        if ($playlist->userId !== $user->id && !$user->isAdmin()) {
            throw new HttpException(403, 'No tienes permiso para modificar esta lista.');
        }

        return $playlist;
    }

    /**
     * @param array<string,mixed> $all
     * @return list<int>
     */
    private function resolveRequestedTrackIds(array $all): array
    {
        $trackIds = $this->normalizeIntArray($all['track_ids'] ?? []);
        $albumIds = $this->normalizeIntArray($all['album_ids'] ?? []);
        $artistIds = $this->normalizeIntArray($all['artist_ids'] ?? []);

        $rawDirs = $all['dir_paths'] ?? [];
        if (is_string($rawDirs) && $rawDirs !== '') {
            $decoded = json_decode($rawDirs, true);
            $rawDirs = is_array($decoded) ? $decoded : [$rawDirs];
        }
        $dirPaths = is_array($rawDirs) ? array_values(array_map('strval', $rawDirs)) : [];

        $resolved = $trackIds;
        if ($albumIds !== []) {
            foreach ($this->tracks->listByAlbums($albumIds) as $t) {
                $resolved[] = $t->id;
            }
        }
        if ($artistIds !== []) {
            foreach ($this->tracks->listByArtists($artistIds) as $t) {
                $resolved[] = $t->id;
            }
        }
        if ($dirPaths !== []) {
            foreach ($this->tracks->listByDirectoryPaths($dirPaths) as $t) {
                $resolved[] = $t->id;
            }
        }

        return array_values(array_unique(array_filter($resolved, static fn (int $id): bool => $id > 0)));
    }

    /**
     * @return list<int>
     */
    private function normalizeIntArray(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = trim($raw);
            if ($raw === '') {
                return [];
            }
            if (str_starts_with($raw, '[')) {
                $decoded = json_decode($raw, true);
                $raw = is_array($decoded) ? $decoded : explode(',', $raw);
            } else {
                $raw = explode(',', $raw);
            }
        }
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $v) {
            $id = (int) $v;
            if ($id > 0) {
                $out[] = $id;
            }
        }
        return array_values(array_unique($out));
    }

    public function showJson(Request $request): Response
    {
        $id = (int) $request->param('id', '0');
        $playlist = $id > 0 ? $this->playlists->findById($id) : null;
        if ($playlist === null) {
            throw new HttpException(404, 'La lista de reproducción solicitada no existe.');
        }

        $user = $this->auth->currentUser();
        $isOwner = ($user !== null && ($user->id === $playlist->userId || $user->isAdmin()));
        if (!$playlist->isPublic && !$isOwner) {
            throw new HttpException(403, 'Esta lista de reproducción es privada.');
        }

        $tracks = $this->playlists->listTracks($playlist->id);

        return Response::json([
            'id' => $playlist->id,
            'name' => $playlist->name,
            'track_ids' => array_map(fn ($t) => (int) $t->id, $tracks),
            'tracks' => array_map(fn ($t) => [
                'id' => $t->id,
                'title' => $t->title,
                'artist_name' => $t->artistName,
                'duration' => $t->duration,
            ], $tracks),
        ]);
    }

    private function isJsonRequest(Request $request): bool
    {
        return $this->isExplicitJsonRequest($request);
    }

    private function isExplicitJsonRequest(Request $request): bool
    {
        $accept = strtolower((string) $request->header('Accept', ''));
        return str_starts_with($request->path(), '/api/')
            || $request->query('format') === 'json'
            || (str_contains($accept, 'application/json') && !$request->isPartial() && !str_contains($accept, 'text/html'));
    }
}
