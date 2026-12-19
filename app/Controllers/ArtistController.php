<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\PageRenderer;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\AlbumRepository;
use App\Repositories\ArtistRepository;
use App\Repositories\TrackRepository;

/**
 * Listado de artistas y ficha de discografía (`/artistas` y `/artistas/{id}`).
 */
final class ArtistController
{
    private const PER_PAGE = 48;

    public function __construct(
        private readonly ArtistRepository $artists,
        private readonly AlbumRepository $albums,
        private readonly TrackRepository $tracks,
        private readonly PageRenderer $pages,
    ) {
    }

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $country = trim((string) $request->query('country', ''));
        $sort = strtolower((string) $request->query('sort', 'sort_name'));
        $dir = strtolower((string) $request->query('dir', 'asc')) === 'desc' ? 'desc' : 'asc';
        $page = max(1, (int) $request->query('page', '1'));
        $offset = ($page - 1) * self::PER_PAGE;

        $total = $this->artists->countFiltered($q, $country);
        $items = $this->artists->listFiltered($q, $country, $sort, $dir, self::PER_PAGE, $offset);

        return $this->pages->render('pages/artists', [
            'title' => 'Artistas',
            'artists' => $items,
            'totalArtists' => $total,
            'page' => $page,
            'totalPages' => max(1, (int) ceil($total / self::PER_PAGE)),
            'searchQuery' => $q,
            'country' => $country,
            'sort' => $sort,
            'dir' => $dir,
            'facets' => $this->tracks->distinctFacets(),
        ]);
    }

    public function show(Request $request): Response
    {
        $id = (int) $request->param('id', '0');
        $artist = $id > 0 ? $this->artists->findById($id) : null;
        if ($artist === null) {
            throw new HttpException(404, 'No hemos encontrado ese artista.');
        }

        return $this->pages->render('pages/artist', [
            'title' => $artist->name,
            'artist' => $artist,
            'albums' => $this->albums->listByArtist($artist->id),
            'tracks' => $this->tracks->listByArtist($artist->id, 1000),
        ]);
    }
}
