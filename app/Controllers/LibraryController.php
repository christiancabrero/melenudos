<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\HttpException;
use App\Core\PageRenderer;
use App\Core\Request;
use App\Core\Response;
use App\Models\User;
use App\Repositories\AlbumRepository;
use App\Repositories\ArtistRepository;
use App\Repositories\GenreRepository;
use App\Repositories\TrackRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\CoverService;
use App\Services\SettingsService;

/**
 * Biblioteca musical (conmutador entre vista visual Spotify y vista técnica Cog),
 * listado técnico de canciones, inspector JSON de metadatos, columnas configurables
 * y entrega de portadas.
 */
final class LibraryController
{
    private const DEFAULT_PER_PAGE = 250;

    public function __construct(
        private readonly TrackRepository $tracks,
        private readonly AlbumRepository $albums,
        private readonly ArtistRepository $artists,
        private readonly GenreRepository $genres,
        private readonly UserRepository $users,
        private readonly AuthService $auth,
        private readonly CoverService $covers,
        private readonly SettingsService $settings,
        private readonly Config $config,
        private readonly PageRenderer $pages,
    ) {
    }

    public function index(Request $request): Response
    {
        $user = $this->auth->currentUser();
        $prefs = $user !== null ? $this->users->getPreferences($user->id) : null;

        $requestedView = strtolower((string) $request->query('view', ''));
        $validViews = ['visual', 'technical', 'dir_visual', 'dir_technical'];
        $viewMode = in_array($requestedView, $validViews, true)
            ? $requestedView
            : ($prefs?->defaultView ?? 'visual');
        if (!in_array($viewMode, $validViews, true)) {
            $viewMode = 'visual';
        }

        $summary = $this->tracks->summaryCounts();

        if ($viewMode === 'technical') {
            return $this->renderTechnicalPage($request, $user, $prefs?->customColumns, 'pages/library', [
                'title' => 'Biblioteca (Vista Técnica)',
                'viewMode' => 'technical',
                'summary' => $summary,
                'baseActionPath' => '/biblioteca',
            ]);
        }

        if ($viewMode === 'dir_visual' || $viewMode === 'dir_technical') {
            $dir1 = trim((string) $request->query('dir1', ''));
            $dir2 = trim((string) $request->query('dir2', ''));
            $q = trim((string) $request->query('q', ''));

            $filters = [
                'q' => $q,
                'genre' => trim((string) $request->query('genre', '')),
                'format' => trim((string) $request->query('format', '')),
                'codec' => trim((string) $request->query('codec', '')),
                'lossless' => $request->query('lossless', ''),
                'year_min' => $request->query('year_min', ''),
                'year_max' => $request->query('year_max', ''),
                'bitrate_min' => $request->query('bitrate_min', ''),
                'bitrate_max' => $request->query('bitrate_max', ''),
                'sample_rate' => $request->query('sample_rate', ''),
                'bit_depth' => $request->query('bit_depth', ''),
            ];
            $cleanFilters = array_filter($filters, static fn($v): bool => $v !== '' && $v !== null);

            $dirExplorer = $this->tracks->directoryExplorer($dir1, $dir2, $q, $cleanFilters);
            $facets = $this->tracks->distinctFacets();
            $genres = $this->genres->listAll();

            return $this->pages->render('pages/library', [
                'title' => $viewMode === 'dir_visual'
                    ? 'Biblioteca (Directorio Visual)'
                    : 'Biblioteca (Directorio Técnico)',
                'viewMode' => $viewMode,
                'summary' => $summary,
                'searchQuery' => $q,
                'dirExplorer' => $dirExplorer,
                'filters' => $filters,
                'facets' => $facets,
                'genres' => $genres,
                'restrictTechnicalAudio' => ($user === null && ($this->settings->getBool('private_mode') || $this->settings->getBool('restrict_technical_audio'))),
                'baseActionPath' => '/biblioteca',
            ]);
        }

        $q = trim((string) $request->query('q', ''));
        $genre = trim((string) $request->query('genre', ''));
        $visualFilters = ['q' => $q, 'genre' => $genre];

        $allGenres = $this->genres->listAll();
        if ($genre !== '') {
            $genreAlbumCount = $this->albums->countFiltered($visualFilters);
            $genreArtistCount = $this->artists->countFiltered($q, '', $genre);
            $recentAlbums = $this->albums->listFiltered($visualFilters, 'recent', 'desc', 200, 0);
            $topArtists = $this->artists->listFiltered($q, '', 'tracks', 'desc', 200, 0, $genre);
        } else {
            $genreAlbumCount = (int) $summary['albums'];
            $genreArtistCount = (int) $summary['artists'];
            $recentAlbums = $this->albums->listFiltered($visualFilters, 'recent', 'desc', 18, 0);
            $topArtists = $this->artists->listFiltered($q, '', 'tracks', 'desc', 12, 0, '');
        }
        $recentTracks = $this->tracks->searchAndFilter($visualFilters, 'created_at', 'desc', 20, 0)['items'];

        return $this->pages->render('pages/library', [
            'title' => 'Biblioteca',
            'viewMode' => 'visual',
            'summary' => $summary,
            'searchQuery' => $q,
            'selectedGenre' => $genre,
            'recentAlbums' => $recentAlbums,
            'recentTracks' => $recentTracks,
            'genres' => $allGenres,
            'topGenres' => array_slice($allGenres, 0, 18),
            'topArtists' => $topArtists,
            'genreAlbumCount' => $genreAlbumCount,
            'genreArtistCount' => $genreArtistCount,
            'baseActionPath' => '/biblioteca',
        ]);
    }

    public function tracks(Request $request): Response
    {
        $user = $this->auth->currentUser();
        $prefs = $user !== null ? $this->users->getPreferences($user->id) : null;

        return $this->renderTechnicalPage($request, $user, $prefs?->customColumns, 'pages/tracks', [
            'title' => 'Canciones',
            'viewMode' => 'technical',
            'summary' => $this->tracks->summaryCounts(),
            'baseActionPath' => '/canciones',
        ]);
    }

    public function trackDetailJson(Request $request): Response
    {
        $user = $this->auth->currentUser();
        $isRestricted = $this->settings->getBool('private_mode') || $this->settings->getBool('restrict_info');
        if ($user === null && $isRestricted) {
            throw new HttpException(403, 'Ficha técnica restringida para usuarios sin sesión.');
        }

        $id = (int) $request->param('id', '0');
        if ($id <= 0) {
            throw new HttpException(404, 'Canción no encontrada.');
        }
        $track = $this->tracks->findById($id);
        if ($track === null || $track->isMissing) {
            throw new HttpException(404, 'Canción no encontrada.');
        }

        return Response::json(['track' => $track->toDetailArray()]);
    }

    public function saveColumnsJson(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            throw new HttpException(401, 'Debes iniciar sesión para guardar tus columnas.');
        }

        $allDefs = (array) $this->config->get('library.technical_columns', []);
        $rawCols = $request->input('columns', []);
        if (!is_array($rawCols)) {
            throw new HttpException(400, 'Formato de columnas no válido.');
        }

        $validCols = [];
        foreach ($rawCols as $col) {
            if (is_string($col) && isset($allDefs[$col])) {
                $validCols[] = $col;
            }
        }
        if (!in_array('title', $validCols, true)) {
            array_unshift($validCols, 'title');
        }
        $validCols = array_values(array_unique($validCols));

        $prefs = $this->users->getPreferences($user->id);
        $this->users->savePreferences($user->id, [
            'default_view' => $prefs->defaultView,
            'default_quality' => $prefs->defaultQuality,
            'show_technical_info' => $prefs->showTechnicalInfo,
            'volume' => $prefs->volume,
            'shuffle' => $prefs->shuffle,
            'repeat_mode' => $prefs->repeatMode,
            'custom_columns' => $validCols,
        ]);

        return Response::json([
            'status' => 'ok',
            'columns' => $validCols,
        ]);
    }

    public function cover(Request $request): Response
    {
        $user = $this->auth->currentUser();
        $isRestricted = $this->settings->getBool('private_mode') || $this->settings->getBool('restrict_covers');
        if ($user === null && $isRestricted) {
            throw new HttpException(403, 'Portadas restringidas para usuarios sin sesión.');
        }

        $file = (string) $request->param('file', '');
        $path = $this->covers->resolveCoverFile($file);
        if ($path === null) {
            throw new HttpException(404);
        }

        $bytes = (string) file_get_contents($path);
        return new Response($bytes, 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Length' => (string) strlen($bytes),
            'Cache-Control' => 'private, max-age=2592000, immutable',
        ]);
    }

    /**
     * @param list<string>|null $userCustomColumns
     * @param array<string,mixed> $extraData
     */
    private function renderTechnicalPage(
        Request $request,
        ?User $user,
        ?array $userCustomColumns,
        string $template,
        array $extraData,
    ): Response {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'genre' => trim((string) $request->query('genre', '')),
            'artist_id' => $request->query('artist_id', ''),
            'album_id' => $request->query('album_id', ''),
            'year' => $request->query('year', ''),
            'year_min' => $request->query('year_min', ''),
            'year_max' => $request->query('year_max', ''),
            'country' => trim((string) $request->query('country', '')),
            'format' => trim((string) $request->query('format', '')),
            'codec' => trim((string) $request->query('codec', '')),
            'bitrate_min' => $request->query('bitrate_min', ''),
            'bitrate_max' => $request->query('bitrate_max', ''),
            'sample_rate' => $request->query('sample_rate', ''),
            'bit_depth' => $request->query('bit_depth', ''),
            'duration_min' => $request->query('duration_min', ''),
            'duration_max' => $request->query('duration_max', ''),
            'rating_min' => $request->query('rating_min', ''),
            'plays_min' => $request->query('plays_min', ''),
            'popularity_min' => $request->query('popularity_min', ''),
            'lossless' => $request->query('lossless', ''),
        ];

        $sort = strtolower((string) $request->query('sort', 'artist'));
        $dir = strtolower((string) $request->query('dir', 'asc')) === 'desc' ? 'desc' : 'asc';
        $requestedPerPage = (int) $request->query('per_page', (string) self::DEFAULT_PER_PAGE);
        $perPage = in_array($requestedPerPage, [100, 250, 500, 1000, 2000], true)
            ? $requestedPerPage
            : self::DEFAULT_PER_PAGE;
        $page = max(1, (int) $request->query('page', '1'));
        $offset = ($page - 1) * $perPage;

        $user = $this->auth->currentUser();
        $userId = $user !== null ? (int) $user->id : 0;
        $result = $this->tracks->searchAndFilter($filters, $sort, $dir, $perPage, $offset, $userId);
        $totalPages = max(1, (int) ceil($result['total'] / $perPage));

        $columnDefs = (array) $this->config->get('library.technical_columns', []);
        $visibleColumns = [];
        if (is_array($userCustomColumns) && $userCustomColumns !== []) {
            foreach ($userCustomColumns as $colKey) {
                if (isset($columnDefs[$colKey])) {
                    $visibleColumns[$colKey] = true;
                }
            }
        }
        if ($visibleColumns === []) {
            foreach ($columnDefs as $colKey => $def) {
                if (!empty($def['default'])) {
                    $visibleColumns[$colKey] = true;
                }
            }
        }

        return $this->pages->render($template, array_merge($extraData, [
            'tracks' => $result['items'],
            'totalTracks' => $result['total'],
            'page' => $page,
            'totalPages' => $totalPages,
            'perPage' => $perPage,
            'filters' => $filters,
            'sort' => $sort,
            'dir' => $dir,
            'facets' => $this->tracks->distinctFacets(),
            'genres' => $this->genres->listAll(),
            'columnDefs' => $columnDefs,
            'visibleColumns' => $visibleColumns,
            'restrictTechnicalAudio' => ($user === null && ($this->settings->getBool('private_mode') || $this->settings->getBool('restrict_technical_audio'))),
        ]));
    }
}
