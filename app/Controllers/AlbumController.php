<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\PageRenderer;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\AlbumRepository;
use App\Repositories\TrackRepository;

/**
 * Listado y ficha detallada de álbumes (`/albumes` y `/albumes/{id}`).
 */
final class AlbumController
{
    private const PER_PAGE = 48;

    public function __construct(
        private readonly AlbumRepository $albums,
        private readonly TrackRepository $tracks,
        private readonly PageRenderer $pages,
    ) {
    }

    public function index(Request $request): Response
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'artist_id' => $request->query('artist_id', ''),
            'year' => $request->query('year', ''),
            'country' => trim((string) $request->query('country', '')),
        ];
        $sort = strtolower((string) $request->query('sort', 'recent'));
        $dir = strtolower((string) $request->query('dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $page = max(1, (int) $request->query('page', '1'));
        $offset = ($page - 1) * self::PER_PAGE;

        $total = $this->albums->countFiltered($filters);
        $items = $this->albums->listFiltered($filters, $sort, $dir, self::PER_PAGE, $offset);

        return $this->pages->render('pages/albums', [
            'title' => 'Álbumes',
            'albums' => $items,
            'totalAlbums' => $total,
            'page' => $page,
            'totalPages' => max(1, (int) ceil($total / self::PER_PAGE)),
            'filters' => $filters,
            'sort' => $sort,
            'dir' => $dir,
            'facets' => $this->tracks->distinctFacets(),
        ]);
    }

    public function show(Request $request): Response
    {
        $id = (int) $request->param('id', '0');
        $album = $id > 0 ? $this->albums->findById($id) : null;
        if ($album === null) {
            throw new HttpException(404, 'No hemos encontrado ese álbum.');
        }

        $tracks = $this->tracks->listByAlbum($album->id);
        $discs = [];
        foreach ($tracks as $track) {
            $discs[$track->discNumber][] = $track;
        }

        return $this->pages->render('pages/album', [
            'title' => $album->title,
            'album' => $album,
            'tracks' => $tracks,
            'discs' => $discs,
        ]);
    }
}
