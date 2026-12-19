<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\PageRenderer;
use App\Core\Request;
use App\Core\Response;
use App\Models\UserPreferences;
use App\Repositories\FavoriteRepository;
use App\Repositories\TrackRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\SettingsService;

/**
 * Gestión de canciones favoritas, valoraciones 1–5 estrellas y listas automáticas
 * (Fase 5 · `/favoritos`).
 */
final class FavoriteController
{
    public function __construct(
        private readonly FavoriteRepository $favorites,
        private readonly TrackRepository $tracks,
        private readonly UserRepository $users,
        private readonly AuthService $auth,
        private readonly SettingsService $settings,
        private readonly PageRenderer $pages,
    ) {
    }

    public function index(Request $request): Response
    {
        $user = $this->auth->currentUser();
        $isRestricted = $user === null && (
            $this->settings->getBool('private_mode') || $this->settings->getBool('restrict_playlists')
        );

        $favTracks = ($user !== null) ? $this->favorites->listFavoriteTracks($user->id, 300) : [];
        $topRated = $isRestricted ? [] : $this->favorites->listTopRatedTracks(30);
        $mostPlayed = $isRestricted ? [] : $this->favorites->listMostPlayedTracks(30);

        $viewMode = strtolower((string) $request->query('view', ''));
        if (!in_array($viewMode, ['visual', 'technical'], true)) {
            $prefView = ($user !== null)
                ? $this->users->getPreferences($user->id)->defaultView
                : $this->settings->getString('default_view');
            $viewMode = str_contains($prefView, 'technical') ? 'technical' : 'visual';
        }

        $visibleColumns = ($user !== null)
            ? $this->users->getPreferences($user->id)->visibleTechnicalColumns()
            : UserPreferences::DEFAULT_TECHNICAL_COLUMNS;

        return $this->pages->render('pages/favorites', [
            'title' => 'Favoritos y valoraciones',
            'tracks' => $favTracks,
            'topRated' => $topRated,
            'mostPlayed' => $mostPlayed,
            'viewMode' => $viewMode,
            'visibleColumns' => $visibleColumns,
            'isRestricted' => $isRestricted,
        ]);
    }

    public function toggleLike(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            throw new HttpException(401, 'Inicia sesión para añadir o quitar favoritos.');
        }

        $trackId = (int) ($request->param('id') ?? $request->input('track_id', 0));
        if ($trackId <= 0) {
            throw new HttpException(400, 'ID de pista no válido.');
        }

        $track = $this->tracks->findById($trackId);
        if ($track === null || $track->isMissing) {
            throw new HttpException(404, 'Pista musical no encontrada.');
        }

        $force = null;
        if ($request->input('liked') !== null) {
            $force = !empty($request->input('liked')) && $request->input('liked') !== '0';
        }

        $isLiked = $this->favorites->toggleLike($user->id, $track->id, $force);

        return Response::json([
            'status' => 'ok',
            'track_id' => $track->id,
            'is_liked' => $isLiked,
        ]);
    }

    public function rateTrack(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            throw new HttpException(401, 'Inicia sesión para valorar canciones.');
        }

        $trackId = (int) ($request->param('id') ?? $request->input('track_id', 0));
        if ($trackId <= 0) {
            throw new HttpException(400, 'ID de pista no válido.');
        }

        $track = $this->tracks->findById($trackId);
        if ($track === null || $track->isMissing) {
            throw new HttpException(404, 'Pista musical no encontrada.');
        }

        $rating = (int) $request->input('rating', 0);
        if ($rating < 0 || $rating > 5) {
            throw new HttpException(422, 'La valoración debe ser un número entero entre 0 (sin valorar) y 5 estrellas.');
        }

        $res = $this->favorites->rateTrack($user->id, $track->id, $rating);

        return Response::json([
            'status' => 'ok',
            'track_id' => $track->id,
            'user_rating' => $res['user_rating'],
            'avg_rating' => $res['avg_rating'],
            'rating_count' => $res['rating_count'],
        ]);
    }

    /**
     * Devuelve la valoración actual de una pista para el usuario en sesión.
     */
    public function getTrackRating(Request $request): Response
    {
        $user = $this->auth->currentUser();
        $trackId = (int) ($request->param('id') ?? $request->input('track_id', 0));
        if ($trackId <= 0) {
            throw new HttpException(400, 'ID de pista no válido.');
        }

        $userRating = ($user !== null) ? $this->favorites->getUserRating($user->id, $trackId) : 0;
        $isLiked = ($user !== null) ? $this->favorites->isLiked($user->id, $trackId) : false;

        return Response::json([
            'status' => 'ok',
            'track_id' => $trackId,
            'user_rating' => $userRating,
            'rating' => $userRating,
            'is_liked' => $isLiked,
        ]);
    }
}
