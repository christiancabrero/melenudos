<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\PageRenderer;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\GenreRepository;

/**
 * Clasificación musical por géneros (`/generos` y `/generos/{slug}`).
 */
final class GenreController
{
    public function __construct(
        private readonly GenreRepository $genres,
        private readonly PageRenderer $pages,
    ) {
    }

    public function index(Request $request): Response
    {
        return $this->pages->render('pages/genres', [
            'title' => 'Géneros',
            'genres' => $this->genres->listAll(),
        ]);
    }

    public function show(Request $request): Response
    {
        $slug = (string) $request->param('slug', '');
        $genre = $this->genres->findBySlug($slug);
        if ($genre === null) {
            throw new HttpException(404, 'Género no encontrado.');
        }

        return Response::redirect('/canciones?genre=' . rawurlencode($genre->slug));
    }
}
