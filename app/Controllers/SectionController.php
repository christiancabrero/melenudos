<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\HttpException;
use App\Core\PageRenderer;
use App\Core\Request;
use App\Core\Response;

/**
 * Página «próximamente» de las secciones de la navegación todavía sin implementar.
 * Desaparece sección a sección según avanzan las fases.
 */
final class SectionController
{
    public function __construct(
        private readonly PageRenderer $pages,
        private readonly Config $config,
    ) {
    }

    public function show(Request $request): Response
    {
        foreach ((array) $this->config->get('navigation', []) as $item) {
            if ($item['path'] === $request->path()) {
                return $this->pages->render('pages/section', ['title' => $item['label'], 'section' => $item]);
            }
        }
        throw new HttpException(404);
    }
}
