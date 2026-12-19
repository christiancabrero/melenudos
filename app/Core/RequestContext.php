<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Contenedor de la petición en curso.
 *
 * Los servicios que viven toda la ejecución (sesión, renderizado de páginas…) lo reciben
 * por constructor en lugar de la `Request` concreta, de modo que siempre ven la petición actual.
 */
final class RequestContext
{
    private ?Request $request = null;

    public function set(Request $request): void
    {
        $this->request = $request;
    }

    public function get(): Request
    {
        return $this->request ?? throw new \LogicException('No hay ninguna petición en curso.');
    }
}
